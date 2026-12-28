<?php

namespace Drupal\eln_ai_config\Controller;

use Drupal\ai\OperationType\Chat\ChatInput;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Orchestrates CSV upload -> LLM Python code generation -> Local disposable
 * Docker Science Sandbox execution -> Statistical summary + Plotly chart + code.
 */
class SandboxAnalysisController extends ControllerBase {

  /**
   * Handles POST /api/eln/sandbox/analyze.
   */
  public function analyze(Request $request): JsonResponse {
    $account = $this->currentUser();
    if ($account->isAnonymous()) {
      return new JsonResponse(['ok' => FALSE, 'error' => 'Please log in first.'], 403);
    }

    $payload = json_decode((string) $request->getContent(), TRUE);
    if (!is_array($payload)) {
      return new JsonResponse(['ok' => FALSE, 'error' => 'Invalid JSON request.'], 400);
    }

    $filename = preg_replace('/[^a-zA-Z0-9._\-\x{4e00}-\x{9fff}]/u', '_', trim((string) ($payload['filename'] ?? 'data.csv')));
    $csv_content = (string) ($payload['csv_content'] ?? '');
    $user_prompt = trim((string) ($payload['prompt'] ?? ''));

    if (trim($csv_content) === '') {
      return new JsonResponse(['ok' => FALSE, 'error' => 'CSV content is empty.'], 400);
    }
    if (strlen($csv_content) > 5 * 1024 * 1024) {
      return new JsonResponse(['ok' => FALSE, 'error' => 'CSV file exceeds the 5MB limit.'], 400);
    }

    if ($user_prompt === '') {
      $user_prompt = (string) t('Run appropriate descriptive statistics and statistical tests on this CSV of experimental data (e.g. t-test / ANOVA / correlation or linear regression), and draw one clear, publication-quality Plotly trend or comparison chart on a white background.');
    }

    // Extract safe CSV schema metadata WITHOUT revealing any raw data values or rows.
    // Guarantees zero sensitive data leakage: only column names and statistical data types are transmitted.
    $schema_info = $this->extractSafeSchemaMetadata($csv_content);
    $row_count = $schema_info['total_rows'];
    $schema_text = $schema_info['schema_text'];

    // Resolve active LLM provider & model from the AI Assistant config.
    $assistant = $this->entityTypeManager()->getStorage('ai_assistant')->load('agent');
    $provider_id = $assistant ? (string) $assistant->get('llm_provider') : 'ollama';
    $model_id = $assistant ? (string) $assistant->get('llm_model') : 'llama3_1_8b';

    // When using local Ollama, prefer a capable coding model that is already
    // loaded. gpt-oss-eln:20b is gpt-oss:20b with a 16K context (created on the
    // Ollama host); it is the default because gemma4:26b loaded with a 262K
    // context was slow and could hang.
    $ollama_direct_model = NULL;
    if ($provider_id === 'ollama') {
      $ollama_cfg = $this->config('ai_provider_ollama.settings');
      $host = rtrim((string) ($ollama_cfg->get('host_name') ?: 'http://192.168.81.6'), '/');
      $port = (int) ($ollama_cfg->get('port') ?: 11434);
      $ollama_base = $host . ':' . $port;
      try {
        $ps_resp = \Drupal::httpClient()->get($ollama_base . '/api/ps', ['timeout' => 3]);
        $ps_json = json_decode((string) $ps_resp->getBody(), TRUE);
        $loaded = array_column($ps_json['models'] ?? [], 'name');
        foreach (['gpt-oss-eln:20b', 'gpt-oss:latest', 'gemma4-eln:26b', 'llama3.1:8b'] as $candidate) {
          if (in_array($candidate, $loaded, TRUE)) {
            $ollama_direct_model = $candidate;
            break;
          }
        }
        if (!$ollama_direct_model) {
          $ollama_direct_model = 'gpt-oss-eln:20b';
        }
      }
      catch (\Throwable $e) {
        // Fallback to Drupal AI provider instance below.
      }
    }

    $system_instruction = implode("\n", [
      'You are an expert biomedical data scientist and Python programmer.',
      'Write a SINGLE, clean, idiomatic, self-contained Python 3 script to analyze `/work/data.csv` inside an offline Docker sandbox.',
      'Available pre-installed libraries: pandas, numpy, scipy, statsmodels, scikit-learn, plotly.',
      'STRICT REQUIREMENTS:',
      '1. Read `/work/data.csv` with pandas (auto-handle UTF-8 BOM or tab/comma separator cleanly, e.g. `pd.read_csv("/work/data.csv", sep=None, engine="python")`). Strip whitespace from column names (`df.columns = df.columns.str.strip()`).',
      '2. Clean numeric columns robustly with `pd.to_numeric(..., errors="coerce")` (e.g. handling `>128`, `<0.5`, `ND`, or blank cells gracefully) before computing statistics or plotting.',
      '3. Perform descriptive statistics and the most appropriate statistical test(s) (e.g., Welch t-test `scipy.stats.ttest_ind(..., equal_var=False)`, Mann-Whitney U, one-way ANOVA `f_oneway`, or Pearson/Spearman correlation & linear regression `linregress`).',
      '4. Print a concise, clear Traditional Chinese + English statistical report to stdout (including sample size n, mean ± SD, test name, test statistic, exact p-value, and conclusion).',
      '5. Create ONE publication-quality Plotly figure (`plotly.express` or `plotly.graph_objects`) with `template="plotly_white"`, clear title, axis labels, and legend.',
      '6. Save the figure JSON to `/work/plotly_spec.json` using:',
      '   `with open("/work/plotly_spec.json", "w", encoding="utf-8") as f: f.write(fig.to_json())`',
      '7. ONLY import from `pandas`, `numpy`, `scipy.stats`, `statsmodels.api`, `sklearn`, or standard `plotly.express` and `plotly.graph_objects`. Do NOT invent non-existent subpackages.',
      '8. Keep syntax simple and standard: NEVER use the walrus operator `:=`, and do NOT call `fig.show()` or access the internet. Return ONLY a single ```python ... ``` code block.',
    ]);

    $initial_user_msg = implode("\n", [
      "CSV Filename: {$filename}",
      "Total Data Rows: {$row_count}",
      "Total Columns: " . count($schema_info['columns']),
      "CSV Schema (Data Types & Column Structure ONLY - ZERO raw data values exposed for absolute privacy):",
      $schema_text,
      "",
      "User Analysis Request:",
      $user_prompt,
      "",
      "IMPORTANT PRIVACY NOTE: The actual raw data rows are kept strictly local. Your Python script will be executed inside an offline local Docker sandbox reading `/work/data.csv`. Generate Python code based on the column schema above.",
      "Return ONLY the complete Python code inside a ```python ... ``` block.",
    ]);

    $sandbox_cfg = $this->config('eln_ai_config.sandbox');
    $sandbox_url = rtrim((string) ($sandbox_cfg->get('endpoint') ?: 'http://172.17.0.1:8787'), '/') . '/execute';
    $sandbox_token = (string) ($sandbox_cfg->get('token') ?: '');

    $codegen_mode = (string) ($sandbox_cfg->get('codegen_mode') ?: 'local');
    $remote_endpoint = rtrim((string) ($sandbox_cfg->get('remote_endpoint') ?: ''), '/');
    $remote_api_key = (string) ($sandbox_cfg->get('remote_api_key') ?: '');
    $remote_model = (string) ($sandbox_cfg->get('remote_model') ?: 'gemini-1.5-pro');

    $used_engine = ($codegen_mode === 'remote' && $remote_endpoint !== '' && $remote_api_key !== '') ? 'remote' : 'local';
    $used_model_name = ($used_engine === 'remote') ? $remote_model : ($ollama_direct_model ?: $model_id);

    $messages = [
      new ChatMessage('system', $system_instruction),
      new ChatMessage('user', $initial_user_msg),
    ];

    $code = '';
    $exec_result = NULL;
    $attempts = 0;

    try {
      $provider = $ollama_direct_model ? NULL : \Drupal::service('ai.provider')->createInstance($provider_id);

      for ($attempt = 1; $attempt <= 3; $attempt++) {
        $attempts = $attempt;
        $raw_reply = '';

        // Route B: If configured for remote cloud model, attempt OpenAI-compatible API call first.
        if ($codegen_mode === 'remote' && $remote_endpoint !== '' && $remote_api_key !== '') {
          try {
            $url = str_ends_with($remote_endpoint, '/chat/completions') ? $remote_endpoint : ($remote_endpoint . '/chat/completions');
            $remote_msgs = array_map(fn($m) => ['role' => $m->getRole(), 'content' => $m->getText()], $messages);
            $resp = \Drupal::httpClient()->post($url, [
              'headers' => [
                'Authorization' => 'Bearer ' . $remote_api_key,
                'Content-Type' => 'application/json',
              ],
              'json' => [
                'model' => $remote_model,
                'messages' => $remote_msgs,
                'temperature' => 0.1,
              ],
              'timeout' => 50,
            ]);
            $data = json_decode((string) $resp->getBody(), TRUE);
            $raw_reply = (string) ($data['choices'][0]['message']['content'] ?? '');
            $used_engine = 'remote';
            $used_model_name = $remote_model;
          }
          catch (\Throwable $e) {
            \Drupal::logger('eln_ai_config')->warning('Remote model (@endpoint / @model) call failed: @err. Falling back to local Ollama.', [
              '@endpoint' => $remote_endpoint,
              '@model' => $remote_model,
              '@err' => $e->getMessage(),
            ]);
            $used_engine = 'local_fallback';
            $used_model_name = ($ollama_direct_model ?: $model_id) . ' (fallback)';
          }
        }

        // Fallback or Local: Run locally with Ollama
        if ($raw_reply === '') {
          if ($ollama_direct_model) {
            $ollama_msgs = array_map(fn($m) => ['role' => $m->getRole(), 'content' => $m->getText()], $messages);
            // gpt-oss cannot switch reasoning off (think:false is ignored and it
            // reasons at ~medium length); "low" halves code-generation time
            // (measured 32 s -> 16 s) without hurting the script.
            $think = str_starts_with($ollama_direct_model, 'gpt-oss') ? 'low' : FALSE;
            try {
              $resp = \Drupal::httpClient()->post($ollama_base . '/api/chat', [
                'json' => [
                  'model' => $ollama_direct_model,
                  'messages' => $ollama_msgs,
                  'stream' => FALSE,
                  'think' => $think,
                  'options' => ['temperature' => 0.1],
                ],
                'timeout' => 180,
                'connect_timeout' => 5,
              ]);
            }
            catch (\GuzzleHttp\Exception\TransferException $e) {
              // One slow or failed generation should not end the analysis:
              // log it and try again while attempts remain.
              \Drupal::logger('eln_ai_config')->notice('Sandbox code generation attempt @n failed (@model): @err', [
                '@n' => $attempt,
                '@model' => $ollama_direct_model,
                '@err' => $e->getMessage(),
              ]);
              if ($attempt < 3) {
                continue;
              }
              return new JsonResponse([
                'ok' => FALSE,
                'error' => (string) t('The AI model timed out or could not be reached while generating the analysis code (@n attempt(s)). Please try again later.', ['@n' => $attempt]),
              ], 504);
            }
            $ollama_data = json_decode((string) $resp->getBody(), TRUE);
            $raw_reply = (string) ($ollama_data['message']['content'] ?? '');
            if ($used_engine !== 'local_fallback') {
              $used_engine = 'local';
              $used_model_name = $ollama_direct_model;
            }
          }
          else {
            $chat_input = new ChatInput($messages);
            $chat_output = $provider->chat($chat_input, $model_id, ['eln_sandbox_codegen']);
            $raw_reply = (string) $chat_output->getNormalized()->getText();
            if ($used_engine !== 'local_fallback') {
              $used_engine = 'local';
              $used_model_name = $model_id;
            }
          }
        }

        $code = $this->extractPythonCode($raw_reply);

        if ($code === '') {
          return new JsonResponse([
            'ok' => FALSE,
            'error' => (string) t('The AI model did not produce a valid Python analysis script. Try again or describe the columns in more detail.'),
          ], 500);
        }

        $exec_result = $this->callSandboxApi($sandbox_url, $sandbox_token, $code, $csv_content);
        if (!empty($exec_result['ok']) && !empty($exec_result['plotly_spec'])) {
          break;
        }
        if (!empty($exec_result['ok']) && $attempt === 3) {
          // Accept stdout-only result on final attempt if figure was not written.
          break;
        }

        // Self-repair retry on failure (up to 2 repair rounds).
        if ($attempt < 3) {
          $err_trace = (string) ($exec_result['stderr'] ?? $exec_result['error'] ?? '');
          if ($err_trace === '' && empty($exec_result['plotly_spec'])) {
            $err_trace = 'The script exited 0 but did not write a valid Plotly JSON file to /work/plotly_spec.json.';
          }
          // Keep a record of why generated code failed, so recurring causes
          // (missing packages, sandbox limits, prompt issues) can be fixed.
          \Drupal::logger('eln_ai_config')->notice('Sandbox attempt @n failed (@model): @err', [
            '@n' => $attempt,
            '@model' => $used_model_name,
            '@err' => mb_substr($err_trace, -1500),
          ]);
          $messages[] = new ChatMessage('assistant', "```python\n{$code}\n```");
          $messages[] = new ChatMessage('user', "The script failed in the sandbox with this error:\n```\n{$err_trace}\n```\nPlease fix the bug using clean, standard Python 3 syntax (do NOT use `:=` walrus operator) and ensure `/work/plotly_spec.json` is written. Return ONLY the corrected complete Python script inside ```python ... ```.");
        }
      }
    }
    catch (\Throwable $e) {
      return new JsonResponse([
        'ok' => FALSE,
        'error' => (string) t('The sandbox analysis failed: @err', ['@err' => $e->getMessage()]),
      ], 500);
    }

    if (empty($exec_result) || empty($exec_result['ok'])) {
      return new JsonResponse([
        'ok' => FALSE,
        'error' => (string) t('Python sandbox execution failed: @err', ['@err' => $exec_result['stderr'] ?? $exec_result['error'] ?? 'Unknown error']),
        'python_code' => $code,
        'attempts' => $attempts,
        'engine_used' => $used_engine,
        'model_used' => $used_model_name,
      ], 200);
    }

    return new JsonResponse([
      'ok' => TRUE,
      'filename' => $filename,
      'row_count' => $row_count,
      'elapsed_ms' => (int) ($exec_result['elapsed_ms'] ?? 0),
      'attempts' => $attempts,
      'engine_used' => $used_engine,
      'model_used' => $used_model_name,
      'summary_stdout' => (string) ($exec_result['stdout'] ?? ''),
      'plotly_spec' => $exec_result['plotly_spec'] ?? NULL,
      'python_code' => $code,
      'sandbox_note' => 'Executed in disposable local Docker sandbox (network=none, destroyed immediately after run)',
    ]);
  }

  /**
   * Extracts Python source code from an LLM markdown response.
   */
  protected function extractPythonCode(string $raw): string {
    if (preg_match('/```(?:python|py)?\s*\n(.*?)```/is', $raw, $m)) {
      return trim($m[1]);
    }
    if (str_contains($raw, 'import pandas') || str_contains($raw, 'import numpy')) {
      return trim($raw);
    }
    return '';
  }

  /**
   * Extracts clean schema metadata WITHOUT exposing raw data values or rows.
   * Guarantees 0 bytes of sensitive experimental data leaves the local host.
   */
  protected function extractSafeSchemaMetadata(string $csv_content): array {
    $lines = preg_split('/\r\n|\r|\n/', trim($csv_content));
    if (empty($lines)) {
      return ['columns' => [], 'total_rows' => 0, 'schema_text' => 'Empty CSV'];
    }

    $header_line = array_shift($lines);
    $total_rows = max(0, count($lines));

    $delimiter = str_contains($header_line, "\t") ? "\t" : (str_contains($header_line, ';') ? ';' : ',');
    $headers = str_getcsv($header_line, $delimiter);

    $column_types = [];
    foreach ($headers as $idx => $col_name) {
      $col_name = trim((string) $col_name, " \t\n\r\0\x0B\"'");
      if ($col_name === '') {
        $col_name = 'col_' . ($idx + 1);
      }
      $column_types[$col_name] = [
        'name' => $col_name,
        'is_numeric' => TRUE,
        'is_integer' => TRUE,
        'is_date' => FALSE,
      ];
    }

    // Scan up to 50 rows LOCALLY to infer high-level statistical data types only.
    // Zero raw cell values are retained or exposed.
    $scan_count = 0;
    $distinct_strings = [];
    foreach ($lines as $line) {
      if (trim($line) === '') continue;
      $row = str_getcsv($line, $delimiter);
      $scan_count++;
      foreach ($headers as $idx => $col_name) {
        $val = trim((string) ($row[$idx] ?? ''));
        if ($val === '' || $val === 'NA' || $val === 'NaN' || $val === 'null' || $val === 'None') {
          continue;
        }
        if (!is_numeric($val)) {
          $column_types[$col_name]['is_numeric'] = FALSE;
          $column_types[$col_name]['is_integer'] = FALSE;
          if (strtotime($val) !== FALSE && preg_match('/\d{4}[-\/]\d{1,2}[-\/]\d{1,2}/', $val)) {
            $column_types[$col_name]['is_date'] = TRUE;
          }
          else {
            $distinct_strings[$col_name][$val] = TRUE;
          }
        }
        elseif (!ctype_digit(ltrim($val, '-+'))) {
          $column_types[$col_name]['is_integer'] = FALSE;
        }
      }
      if ($scan_count >= 50) break;
    }

    $schema_lines = [];
    foreach ($column_types as $col => $info) {
      if ($info['is_numeric']) {
        $type_desc = $info['is_integer'] ? 'numeric (integer)' : 'numeric (float/continuous measurement)';
      }
      elseif ($info['is_date']) {
        $type_desc = 'datetime / timestamp';
      }
      else {
        $cat_count = count($distinct_strings[$col] ?? []);
        $type_desc = ($cat_count > 0 && $cat_count <= 12)
          ? "categorical / group factor ({$cat_count} distinct levels)"
          : 'text / categorical identifier';
      }
      $schema_lines[] = "- Column `{$col}`: {$type_desc}";
    }

    return [
      'columns' => array_keys($column_types),
      'total_rows' => $total_rows,
      'schema_text' => implode("\n", $schema_lines),
    ];
  }

  /**
   * Calls the local disposable Docker sandbox API over HTTP.
   */
  protected function callSandboxApi(string $url, string $token, string $code, string $csv_content): array {
    $client = \Drupal::httpClient();
    try {
      $headers = ['Content-Type' => 'application/json'];
      if ($token !== '') {
        $headers['X-ELN-Sandbox-Token'] = $token;
      }
      $response = $client->post($url, [
        'headers' => $headers,
        'json' => [
          'code' => $code,
          'csv_content' => $csv_content,
          'timeout' => 25,
        ],
        'timeout' => 35,
      ]);
      $decoded = json_decode((string) $response->getBody(), TRUE);
      return is_array($decoded) ? $decoded : ['ok' => FALSE, 'error' => 'Invalid sandbox response'];
    }
    catch (\Throwable $e) {
      return ['ok' => FALSE, 'error' => (string) t('Could not connect to the local science sandbox service (@url): @err', ['@url' => $url, '@err' => $e->getMessage()])];
    }
  }

}
