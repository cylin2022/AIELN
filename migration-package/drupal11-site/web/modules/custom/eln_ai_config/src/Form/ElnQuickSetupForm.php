<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Form;

use Drupal\Core\Database\Database;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;
use Drupal\user\Entity\User;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Unified Quick Setup & Management Control Center for AiELN.
 *
 * Covers:
 * 1. Lab basic information with brief
 * 2. LLM provider, model selection
 * 3. Create User with proper privilege
 * 4. Content create / Manage
 * 5. Whole system Backup / Restore / Transfer
 */
final class ElnQuickSetupForm extends FormBase {

  /**
   * Entity type manager.
   */
  protected ?EntityTypeManagerInterface $entityTypeManager = NULL;

  public function __construct(?EntityTypeManagerInterface $entityTypeManager = NULL) {
    $this->entityTypeManager = $entityTypeManager ?? (\Drupal::hasService('entity_type.manager') ? \Drupal::entityTypeManager() : NULL);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'eln_quick_setup_form';
  }

  /**
   * Helper to get EntityTypeManager safely after serialization.
   */
  protected function entityTypeManager(): EntityTypeManagerInterface {
    return $this->entityTypeManager ?? \Drupal::entityTypeManager();
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attached']['library'][] = 'eln_ai_config/settings';
    $form['#attached']['library'][] = 'eln_ai_config/quick_setup';
    $form['#attributes']['class'][] = 'eln-quick-setup-control-center';

    $sections = ['lab', 'llm', 'users', 'content', 'backup', 'mail'];
    $active_section = (string) \Drupal::request()->query->get('section', 'lab');
    if ($form_state->get('llm_test_result') || $form_state->get('remote_test_result')) {
      $active_section = 'llm';
    }
    if ($feedback = $form_state->get('operation_feedback')) {
      $active_section = $feedback['section'];
    }
    if (!in_array($active_section, $sections, TRUE) && $active_section !== 'all') {
      $active_section = 'lab';
    }
    $is_open = fn(string $key): bool => $active_section === $key || $active_section === 'all';

    // -------------------------------------------------------------------------
    // Gather the live status shown on the overview tiles.
    // -------------------------------------------------------------------------
    $site_config = $this->configFactory()->get('system.site');
    $lab_config = $this->configFactory()->get('eln_ai_config.lab_info');

    $assistant = $this->entityTypeManager()->getStorage('ai_assistant')->load('agent');
    $ollama_config = $this->configFactory()->get('ai_provider_ollama.settings');
    $ai_settings = $this->configFactory()->get('ai.settings');
    $current_provider = $assistant ? (string) $assistant->get('llm_provider') : 'ollama';
    $current_model = $assistant ? (string) $assistant->get('llm_model') : 'llama3_1_8b';
    $ollama_host = (string) ($ollama_config->get('host_name') ?: 'http://192.168.81.6');
    $ollama_port = (int) ($ollama_config->get('port') ?: 11434);
    $current_embed = (string) ($ai_settings->get('default_providers.embeddings.model_id') ?: 'nomic-embed-text:latest');

    $sandbox_config = $this->configFactory()->get('eln_ai_config.sandbox');
    $codegen_mode = (string) ($sandbox_config->get('codegen_mode') ?: 'local');
    $remote_preset = (string) ($sandbox_config->get('remote_preset') ?: 'gemini');
    $remote_endpoint = (string) ($sandbox_config->get('remote_endpoint') ?: 'https://generativelanguage.googleapis.com/v1beta/openai');
    $remote_api_key = (string) ($sandbox_config->get('remote_api_key') ?: '');
    $remote_model = (string) ($sandbox_config->get('remote_model') ?: 'gemini-1.5-pro');

    $mail_cfg = $this->config('eln_ai_config.mail');
    $pm_cfg = $this->config('private_message.settings');
    $has_saved_pass = !empty($mail_cfg->get('password'));
    $mail_enabled = (bool) ($mail_cfg->get('enabled') ?? FALSE);

    $user_storage = $this->entityTypeManager()->getStorage('user');
    $user_count = (int) $user_storage->getQuery()->accessCheck(FALSE)->condition('uid', 0, '>')->count()->execute();
    $node_count = (int) $this->entityTypeManager()->getStorage('node')->getQuery()->accessCheck(FALSE)->count()->execute();

    $forum_terms = $this->entityTypeManager()->getStorage('taxonomy_term')->loadTree('forums', 0, 2, FALSE);
    $notebook_options = [];
    foreach ($forum_terms as $term) {
      $notebook_options[$term->tid] = str_repeat('— ', (int) $term->depth) . $term->name;
    }

    $backup_dir = dirname(DRUPAL_ROOT) . '/private/backups';
    $backup_files = [];
    if (is_dir($backup_dir)) {
      $backup_files = glob($backup_dir . '/*.{sql,sql.gz,tar.gz}', GLOB_BRACE) ?: [];
      usort($backup_files, fn($a, $b) => filemtime($b) <=> filemtime($a));
    }
    $last_backup = $backup_files ? date('Y-m-d', (int) filemtime($backup_files[0])) : NULL;

    $model_short = $current_model;

    // -------------------------------------------------------------------------
    // Header + section tiles (doubles as tab navigation).
    // -------------------------------------------------------------------------
    $tiles = [
      'lab' => ['🏛️', $this->t('實驗室資訊'), (string) ($site_config->get('name') ?: 'AiELN'), 'ok'],
      'llm' => ['🤖', $this->t('AI 模型'), $model_short, 'ok'],
      'users' => ['👥', $this->t('成員與權限'), $this->t('@n 位成員', ['@n' => $user_count]), 'ok'],
      'content' => ['📝', $this->t('筆記本與內容'), $this->t('@n 筆紀錄 · @m 本筆記本', ['@n' => $node_count, '@m' => count($notebook_options)]), 'ok'],
      'backup' => ['💾', $this->t('備份與還原'), $last_backup ? $this->t('上次備份 @d', ['@d' => $last_backup]) : $this->t('尚未備份'), $last_backup ? 'ok' : 'warn'],
      'mail' => ['📧', $this->t('Email 通知'), $mail_enabled ? $this->t('已啟用') : $this->t('未啟用'), $mail_enabled ? 'ok' : 'off'],
    ];
    $tiles_html = '';
    foreach ($tiles as $key => [$icon, $label, $status, $state]) {
      $tiles_html .= sprintf(
        '<a href="?section=%1$s#section-%1$s" class="eln-qs-tile eln-qs-tilebtn%5$s" data-qs-tab="%1$s">
          <span class="eln-qs-tile-icon" aria-hidden="true">%2$s</span>
          <span class="eln-qs-tile-text"><strong>%3$s</strong><small><i class="eln-qs-dot eln-qs-dot--%6$s"></i>%4$s</small></span>
        </a>',
        $key,
        $icon,
        htmlspecialchars((string) $label),
        htmlspecialchars((string) $status),
        $is_open($key) ? ' is-active' : '',
        $state
      );
    }

    if (ElnSystemUpdatesForm::canManageUpdates($this->currentUser())) {
      $updates_url = Url::fromRoute('eln_ai_config.system_updates')->toString();
      $tiles_html .= '<a href="' . htmlspecialchars($updates_url) . '" class="eln-qs-tile"><span class="eln-qs-tile-icon" aria-hidden="true">🔄</span><span class="eln-qs-tile-text"><strong>' . $this->t('系統更新') . '</strong><small>' . $this->t('檢查版本與更新') . '</small></span></a>';
    }

    $form['hero'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-hero']],
      'header' => [
        '#markup' => '
          <div class="eln-qs-hero-inner">
            <div>
              <h1 class="eln-qs-title">' . $this->t('快速設定與管理中心') . '</h1>
            </div>
            <div class="eln-qs-hero-actions">
              <a href="/forum" class="eln-qs-btn eln-qs-btn--ghost">📓 ' . $this->t('實驗筆記本') . '</a>
              <a href="/node/add/forum" class="eln-qs-btn eln-qs-btn--primary">➕ ' . $this->t('新增實驗紀錄') . '</a>
            </div>
          </div>
          <nav class="eln-qs-tiles" aria-label="Quick Setup Sections">' . $tiles_html . '</nav>
        ',
      ],
    ];

    // =========================================================================
    // SECTION 1: Lab Basic Information
    // =========================================================================
    $form['section_lab'] = $this->sectionCard('lab', '🏛️', $this->t('實驗室資訊'), $this->t('首頁資訊與 AI 助手的實驗室背景。'), $is_open('lab'));

    $form['section_lab']['basic'] = $this->panel('🪪', $this->t('基本資料'), 'eln-qs-grid-2');
    $form['section_lab']['basic']['lab_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('實驗室名稱'),
      '#default_value' => $site_config->get('name') ?: 'AiELN',
      '#required' => TRUE,
    ];
    $form['section_lab']['basic']['lab_slogan'] = [
      '#type' => 'textfield',
      '#title' => $this->t('標語'),
      '#default_value' => $site_config->get('slogan') ?: 'AI-First Electronic Lab Notebook',
    ];
    $form['section_lab']['basic']['lab_institution'] = [
      '#type' => 'textfield',
      '#title' => $this->t('所屬機構 / 系所'),
      '#default_value' => $lab_config->get('institution') ?: 'Research Laboratory',
      '#placeholder' => 'Academia Sinica',
    ];
    $form['section_lab']['basic']['lab_pi'] = [
      '#type' => 'textfield',
      '#title' => $this->t('主持人 (PI)'),
      '#default_value' => $lab_config->get('pi_name') ?: '',
      '#placeholder' => 'Prof. C.Y. Lin',
    ];

    $form['section_lab']['contact'] = $this->panel('📮', $this->t('聯絡方式'), 'eln-qs-grid-2');
    $form['section_lab']['contact']['lab_mail'] = [
      '#type' => 'email',
      '#title' => $this->t('聯絡信箱'),
      '#default_value' => $site_config->get('mail') ?: 'admin@example.com',
    ];
    $form['section_lab']['contact']['lab_website'] = [
      '#type' => 'textfield',
      '#title' => $this->t('網站連結'),
      '#default_value' => $lab_config->get('website') ?: '',
      '#placeholder' => 'https://',
    ];

    $form['section_lab']['brief'] = $this->panel('📄', $this->t('實驗室簡介'));
    $form['section_lab']['brief']['lab_brief'] = [
      '#type' => 'textarea',
      '#title' => $this->t('研究方向與簡介'),
      '#title_display' => 'invisible',
      '#rows' => 4,
      '#default_value' => $lab_config->get('brief') ?: '本實驗室採用 AiELN 智慧電子實驗紀錄系統，結合大型語言模型 (LLM) 與 RAG 向量檢索技術，集中管理實驗數據、專題筆記本與研究文獻。',
    ];
    $form['section_lab']['brief']['show_brief_on_forum'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('在筆記本首頁顯示簡介橫幅'),
      '#default_value' => $lab_config->get('show_brief_on_forum') ?? FALSE,
      '#wrapper_attributes' => ['class' => ['eln-qs-switch']],
    ];

    $form['section_lab']['actions'] = [
      '#type' => 'actions',
      'save_lab' => [
        '#type' => 'submit',
        '#value' => '💾 ' . $this->t('儲存'),
        '#submit' => ['::submitLabInfo'],
        '#limit_validation_errors' => [['lab_name'], ['lab_slogan'], ['lab_institution'], ['lab_pi'], ['lab_mail'], ['lab_website'], ['lab_brief'], ['show_brief_on_forum']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
    ];

    // =========================================================================
    // SECTION 2: Hybrid AI routing
    // =========================================================================
    $available_models = [
      'llama3_1_8b' => 'llama3.1:8b（快速，推薦）',
      'llama3_1_70b' => 'llama3.1:70b（深度推理）',
      'gpt_oss_20b' => 'gpt-oss:20b',
      'gpt_oss_120b' => 'gpt-oss:120b',
    ];
    try {
      $ollama_provider = \Drupal::service('ai.provider')->createInstance('ollama');
      $live_models = $ollama_provider->getConfiguredModels('chat');
      if (!empty($live_models)) {
        foreach ($live_models as $m_id => $m_name) {
          $available_models[$m_id] = $m_name . ' (' . $m_id . ')';
        }
      }
    }
    catch (\Throwable $e) {
      // Keep fallback list if offline.
    }

    $form['section_llm'] = $this->sectionCard('llm', '🤖', $this->t('AI 模型'), $this->t('分別設定對話搜尋與數據分析。'), $is_open('llm'));

    // ---- Route A ----
    $form['section_llm']['route_a'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-route-panel', 'eln-qs-route-panel--a'], 'id' => 'eln-qs-route-a'],
      'head' => [
        '#markup' => '<div class="eln-qs-route-head"><span class="eln-qs-route-tag">A</span><div><h3>' . $this->t('對話與筆記本搜尋') . '</h3><p>' . $this->t('設定問答與筆記本搜尋使用的模型。') . '</p></div></div>',
      ],
    ];
    $form['section_llm']['route_a']['grid'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-3']],
    ];
    $form['section_llm']['route_a']['grid']['llm_provider'] = [
      '#type' => 'select',
      '#title' => '☁️ ' . $this->t('供應商'),
      '#options' => [
        'ollama' => 'Ollama（地端 / 內網）',
        'openai' => 'OpenAI / vLLM',
        'litellm' => 'LiteLLM Proxy',
        'gemini' => 'Google Gemini',
        'anthropic' => 'Anthropic Claude',
      ],
      '#default_value' => $current_provider ?: 'ollama',
    ];
    $form['section_llm']['route_a']['grid']['llm_model'] = [
      '#type' => 'select',
      '#title' => '🧠 ' . $this->t('對話模型'),
      '#options' => $available_models,
      '#default_value' => isset($available_models[$current_model]) ? $current_model : array_key_first($available_models),
    ];
    $form['section_llm']['route_a']['grid']['embedding_model'] = [
      '#type' => 'select',
      '#title' => '🔎 ' . $this->t('搜尋向量模型'),
      '#options' => [
        'nomic-embed-text:latest' => 'nomic-embed-text（預設）',
        'bge-m3:latest' => 'bge-m3（多語系）',
      ],
      '#default_value' => $current_embed ?: 'nomic-embed-text:latest',
    ];
    $form['section_llm']['route_a']['grid']['ollama_host'] = [
      '#type' => 'textfield',
      '#title' => '🖥️ ' . $this->t('Ollama 主機'),
      '#default_value' => $ollama_host,
      '#placeholder' => 'http://192.168.81.6',
    ];
    $form['section_llm']['route_a']['grid']['ollama_port'] = [
      '#type' => 'number',
      '#title' => '🔌 ' . $this->t('連接埠'),
      '#default_value' => $ollama_port,
      '#min' => 1,
      '#max' => 65535,
    ];
    $form['section_llm']['route_a']['grid']['llm_temperature'] = [
      '#type' => 'number',
      '#title' => '🌡️ ' . $this->t('創意程度 (Temperature)'),
      '#step' => 0.1,
      '#min' => 0,
      '#max' => 2,
      '#default_value' => $assistant ? ($assistant->get('llm_configuration')['temperature'] ?? 0.7) : 0.7,
      '#description' => $this->t('0 = 穩定精確，越高越有變化'),
    ];

    $agent_cfg = $this->configFactory()->get('ai_agents.ai_agent.agent');
    $form['section_llm']['route_a']['advanced'] = [
      '#type' => 'details',
      '#title' => '⚙️ ' . $this->t('進階：AI 助手系統提示詞'),
      '#open' => FALSE,
      '#attributes' => ['class' => ['eln-qs-advanced']],
      'system_prompt' => [
        '#type' => 'textarea',
        '#title' => $this->t('系統提示詞 (System Prompt)'),
        '#title_display' => 'invisible',
        '#rows' => 3,
        '#default_value' => $agent_cfg->get('system_prompt') ?: 'You are the AiELN intelligent laboratory assistant. Help researchers with experimental records, scientific questions, data analysis, and lab notebook search.',
      ],
    ];

    foreach (['embedding_model', 'ollama_host', 'ollama_port', 'llm_temperature'] as $field) {
      $form['section_llm']['route_a']['advanced'][$field] = $form['section_llm']['route_a']['grid'][$field];
      unset($form['section_llm']['route_a']['grid'][$field]);
    }
    $form['section_llm']['route_a']['advanced']['#title'] = $this->t('進階：主機、搜尋與提示詞');

    $form['section_llm']['route_a']['actions'] = [
      '#type' => 'actions',
      'save_llm' => [
        '#type' => 'submit',
        '#value' => '💾 ' . $this->t('儲存對話設定'),
        '#submit' => ['::submitLlmSettings'],
        '#limit_validation_errors' => [['llm_provider'], ['llm_model'], ['ollama_host'], ['ollama_port'], ['embedding_model'], ['llm_temperature'], ['system_prompt']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
      'test_llm' => [
        '#name' => 'test_llm',
        '#type' => 'submit',
        '#value' => '🔌 ' . $this->t('測試連線'),
        '#submit' => ['::submitTestLlmConnection'],
        '#limit_validation_errors' => [['llm_provider'], ['llm_model'], ['ollama_host'], ['ollama_port']],
        '#attributes' => ['class' => ['eln-qs-btn-secondary'], 'title' => $this->t('送一句話給模型，確認能正常回覆')],
        '#ajax' => [
          'callback' => '::ajaxLlmTestResult',
          'wrapper' => 'eln-qs-llm-test-result',
          'progress' => ['type' => 'throbber', 'message' => $this->t('測試中，首次連線可能超過 30 秒…')],
        ],
      ],
    ];
    $form['section_llm']['route_a']['actions']['save_llm']['#attributes']['title'] = $this->t('儲存供應商、模型與主機設定');
    $form['section_llm']['route_a']['actions']['test_result'] = $this->resultWrapper('eln-qs-llm-test-result', $form_state->get('llm_test_result'));

    // ---- Route B ----
    $form['section_llm']['route_b'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-route-panel', 'eln-qs-route-panel--b'], 'id' => 'eln-qs-route-b'],
      'head' => [
        '#markup' => '<div class="eln-qs-route-head"><span class="eln-qs-route-tag">B</span><div><h3>' . $this->t('數據分析 (CSV)') . '</h3><p>' . $this->t('模型產生程式，本機沙盒執行分析。') . '</p></div></div>',
      ],
    ];

    $form['section_llm']['route_b']['sandbox_codegen_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('由哪個模型產生分析程式？'),
      '#options' => [
        'remote' => '<span class="eln-qs-opt-icon">🌐</span><strong>' . $this->t('雲端模型') . '</strong><small>' . $this->t('統計與繪圖品質較好（推薦）') . '</small>',
        'local' => '<span class="eln-qs-opt-icon">🔒</span><strong>' . $this->t('地端模型') . '</strong><small>' . $this->t('完全不連外，適合機密專案') . '</small>',
      ],
      '#default_value' => $codegen_mode,
      '#attributes' => ['class' => ['eln-qs-option-cards']],
    ];

    $remote_visible = ['visible' => [':input[name="sandbox_codegen_mode"]' => ['value' => 'remote']]];
    $form['section_llm']['route_b']['remote'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-2', 'eln-qs-remote-fields']],
      '#states' => $remote_visible,
    ];
    $form['section_llm']['route_b']['remote']['sandbox_remote_preset'] = [
      '#type' => 'select',
      '#title' => '☁️ ' . $this->t('雲端服務'),
      '#options' => [
        'gemini' => 'Google Gemini',
        'openai' => 'OpenAI',
        'groq' => 'Groq',
        'deepseek' => 'DeepSeek',
        'custom' => $this->t('自訂（OpenAI 相容）'),
      ],
      '#default_value' => $remote_preset,
      '#description' => $this->t('選擇後自動帶入端點與模型'),
    ];
    $form['section_llm']['route_b']['remote']['sandbox_remote_model'] = [
      '#type' => 'textfield',
      '#title' => '🧠 ' . $this->t('模型名稱'),
      '#default_value' => $remote_model,
      '#placeholder' => 'gemini-1.5-pro',
    ];
    $form['section_llm']['route_b']['remote']['sandbox_remote_endpoint'] = [
      '#type' => 'textfield',
      '#title' => '🔗 ' . $this->t('API 端點'),
      '#default_value' => $remote_endpoint,
      '#placeholder' => 'https://api.openai.com/v1',
    ];
    $form['section_llm']['route_b']['remote']['sandbox_remote_api_key'] = [
      '#type' => 'password',
      '#title' => '🔑 ' . $this->t('API 金鑰'),
      '#default_value' => $remote_api_key,
      '#description' => ($remote_api_key !== '') ? $this->t('✅ 已儲存，不變更請留空') : $this->t('貼上 Gemini / OpenAI / Groq 的 API Key'),
    ];

    $form['section_llm']['route_b']['details'] = [
      '#type' => 'details',
      '#title' => $this->t('資料傳送與沙盒說明'),
      '#open' => FALSE,
      '#attributes' => ['class' => ['eln-qs-advanced']],
      'privacy' => ['#markup' => '<p>' . $this->t('雲端模式僅傳送欄位名稱與型別；原始數據留在本機。程式於斷網容器中執行，雲端連線失敗時改用地端模型。') . '</p>'],
    ];
    $form['section_llm']['route_b']['details']['sandbox_info'] = [
      '#markup' => '<p class="eln-qs-note">🐳 ' . $this->t('沙盒服務：') . '<code>' . htmlspecialchars((string) ($sandbox_config->get('endpoint') ?: 'http://172.17.0.1:8787')) . '</code>' . $this->t('（系統自動管理）') . '</p>',
    ];

    $form['section_llm']['route_b']['route_b_actions'] = [
      '#type' => 'actions',
      'save_sandbox_hybrid' => [
        '#type' => 'submit',
        '#value' => '💾 ' . $this->t('儲存分析設定'),
        '#submit' => ['::submitSandboxHybridSettings'],
        '#limit_validation_errors' => [['sandbox_codegen_mode'], ['sandbox_remote_preset'], ['sandbox_remote_endpoint'], ['sandbox_remote_api_key'], ['sandbox_remote_model']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit'], 'title' => $this->t('儲存分析程式的產生方式與雲端設定')],
      ],
      'test_remote_llm' => [
        '#name' => 'test_remote_llm',
        '#type' => 'submit',
        '#value' => '⚡ ' . $this->t('測試雲端連線'),
        '#submit' => ['::submitTestRemoteConnection'],
        '#limit_validation_errors' => [['sandbox_remote_endpoint'], ['sandbox_remote_api_key'], ['sandbox_remote_model']],
        '#attributes' => ['class' => ['eln-qs-btn-secondary'], 'title' => $this->t('用目前填寫的端點與金鑰呼叫雲端模型')],
        '#states' => $remote_visible,
        '#ajax' => [
          'callback' => '::ajaxRemoteTestResult',
          'wrapper' => 'eln-qs-remote-test-result',
          'progress' => ['type' => 'throbber', 'message' => $this->t('測試中…')],
        ],
      ],
    ];
    $form['section_llm']['route_b']['route_b_actions']['remote_test_result_box'] = $this->resultWrapper('eln-qs-remote-test-result', $form_state->get('remote_test_result'));

    // =========================================================================
    // SECTION 3: Users & privileges
    // =========================================================================
    $form['section_users'] = $this->sectionCard('users', '👥', $this->t('成員與權限'), $this->t('新增成員帳號、指派角色，並可直接開放筆記本。'), $is_open('users'), [
      ['/admin/people', '📋 ' . $this->t('全部成員')],
      ['/admin/people/permissions', '🔐 ' . $this->t('權限設定')],
    ]);

    $form['section_users']['create_box'] = $this->panel('➕', $this->t('新增成員'));
    $form['section_users']['create_box']['grid'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-3']],
    ];
    $form['section_users']['create_box']['grid']['new_username'] = [
      '#type' => 'textfield',
      '#title' => '👤 ' . $this->t('登入帳號'),
      '#placeholder' => 'researcher01',
    ];
    $form['section_users']['create_box']['grid']['new_user_mail'] = [
      '#type' => 'email',
      '#title' => '✉️ ' . $this->t('Email'),
      '#placeholder' => 'researcher@lab.org',
    ];
    $form['section_users']['create_box']['grid']['new_user_pass'] = [
      '#type' => 'password',
      '#title' => '🔑 ' . $this->t('初始密碼'),
    ];
    $form['section_users']['create_box']['grid']['new_user_fullname'] = [
      '#type' => 'textfield',
      '#title' => '🪪 ' . $this->t('姓名'),
      '#placeholder' => '王小明',
    ];
    $form['section_users']['create_box']['grid']['new_user_affiliation'] = [
      '#type' => 'textfield',
      '#title' => '🎓 ' . $this->t('職稱 / 組別'),
      '#placeholder' => $this->t('博士後研究員'),
    ];

    $role_cards = [
      'lab_member' => ['🔬', $this->t('實驗室成員'), $this->t('寫筆記、用 AI 助手、上傳數據')],
      'project_leader' => ['⭐', $this->t('計畫主持人'), $this->t('管理筆記本成員與貼文')],
      'content_editor' => ['📝', $this->t('內容編輯'), $this->t('發布公告、活動與相簿')],
      'property_supplies_viewer' => ['🔎', $this->t('資產與耗材：僅查詢'), $this->t('僅可查詢與檢視紀錄')],
      'property_supplies' => ['📦', $this->t('資產與耗材：管理'), $this->t('查詢、新增、修改與刪除')],
      'administrator' => ['🛡️', $this->t('系統管理員'), $this->t('全部設定、帳號與備份')],
    ];
    $role_options = [];
    foreach ($role_cards as $rid => [$icon, $name, $desc]) {
      $role_options[$rid] = '<span class="eln-qs-opt-icon">' . $icon . '</span><strong>' . $name . '</strong><small>' . $desc . '</small>';
    }
    $form['section_users']['create_box']['new_user_roles'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('角色（可複選）'),
      '#options' => $role_options,
      '#default_value' => ['lab_member'],
      '#attributes' => ['class' => ['eln-qs-option-cards', 'eln-qs-option-cards--5']],
    ];

    if (!empty($notebook_options)) {
      $form['section_users']['create_box']['assign_notebooks'] = [
        '#type' => 'select',
        '#title' => '📓 ' . $this->t('開放筆記本（選填）'),
        '#options' => $notebook_options,
        '#multiple' => TRUE,
        '#size' => 5,
        '#description' => $this->t('按住 Ctrl / ⌘ 可多選'),
      ];
    }

    $form['section_users']['create_box']['actions'] = [
      '#type' => 'actions',
      'create_user' => [
        '#type' => 'submit',
        '#value' => '👤 ' . $this->t('建立成員'),
        '#submit' => ['::submitCreateUser'],
        '#limit_validation_errors' => [['new_username'], ['new_user_mail'], ['new_user_pass'], ['new_user_fullname'], ['new_user_affiliation'], ['new_user_roles'], ['assign_notebooks']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
    ];

    $uids = $user_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('uid', 0, '>')
      ->sort('created', 'DESC')
      ->range(0, 10)
      ->execute();
    $role_labels = [];
    foreach ($this->entityTypeManager()->getStorage('user_role')->loadMultiple() as $rid => $role) {
      $role_labels[$rid] = (string) $role->label();
    }
    $user_rows = [];
    foreach ($user_storage->loadMultiple($uids) as $u) {
      $roles = array_diff($u->getRoles(), ['authenticated']);
      $fullname = ($u->hasField('field_account_name') && !$u->get('field_account_name')->isEmpty())
        ? $u->get('field_account_name')->value
        : '—';
      $uid_int = (int) $u->id();
      $actions_html = sprintf('<a href="/user/%d/edit" class="eln-qs-table-action" title="%s">✏️</a>', $uid_int, $this->t('編輯'));
      if ($uid_int > 1 && $uid_int !== (int) $this->currentUser()->id() && $u->access('delete', $this->currentUser())) {
        $actions_html .= sprintf(' <a href="/user/%d/cancel?destination=/admin/eln-quick-setup%%3Fsection%%3Dusers" class="eln-qs-table-action eln-qs-table-action--danger" title="%s">🗑️</a>', $uid_int, $this->t('刪除 / 取消帳號'));
      }
      $user_rows[] = [
        ['data' => ['#markup' => '<strong>' . htmlspecialchars($u->getAccountName()) . '</strong><br><small class="eln-qs-muted">' . htmlspecialchars((string) $fullname) . '</small>']],
        $u->getEmail() ?: '—',
        ['data' => ['#markup' => implode(' ', array_map(fn($r) => '<span class="eln-qs-role-chip">' . htmlspecialchars($role_labels[$r] ?? $r) . '</span>', $roles ?: ['authenticated']))]],
        ['data' => ['#markup' => $u->isActive() ? '<span class="eln-qs-chip eln-qs-chip--safe">● ' . $this->t('啟用') . '</span>' : '<span class="eln-qs-chip">○ ' . $this->t('停用') . '</span>']],
        ['data' => ['#markup' => $actions_html]],
      ];
    }

    $form['section_users']['list'] = $this->panel('📋', $this->t('最近加入的成員'));
    $form['section_users']['list']['recent_users'] = [
      '#type' => 'table',
      '#header' => [$this->t('成員'), 'Email', $this->t('角色'), $this->t('狀態'), ''],
      '#rows' => $user_rows,
      '#empty' => $this->t('尚無成員'),
      '#attributes' => ['class' => ['eln-qs-table']],
    ];

    // =========================================================================
    // SECTION 4: Notebooks & content
    // =========================================================================
    $form['section_content'] = $this->sectionCard('content', '📝', $this->t('筆記本與內容'), $this->t('建立筆記本、撰寫實驗紀錄，或管理既有內容。'), $is_open('content'));

    $action_cards = [
      ['/node/add/forum', '🧪', $this->t('新增實驗紀錄'), $this->t('撰寫步驟、數據與圖表')],
      ['/forum', '📓', $this->t('瀏覽筆記本'), $this->t('查看所有研究專題')],
      ['/admin/content', '🗂️', $this->t('管理全部內容'), $this->t('篩選、發布、編輯、刪除')],
      ['/admin/structure/forum', '🏗️', $this->t('筆記本架構'), $this->t('調整層級與排序')],
    ];
    $cards_html = '';
    foreach ($action_cards as [$href, $icon, $title, $desc]) {
      $cards_html .= sprintf('<a href="%s" class="eln-qs-action-card eln-qs-cardbtn"><span class="eln-qs-action-icon">%s</span><div><strong>%s</strong><small>%s</small></div></a>', $href, $icon, $title, $desc);
    }
    $form['section_content']['quick_links'] = [
      '#markup' => '<div class="eln-qs-action-cards">' . $cards_html . '</div>',
    ];

    $form['section_content']['new_notebook_box'] = $this->panel('📁', $this->t('新增筆記本'));
    $form['section_content']['new_notebook_box']['grid'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-3']],
      'notebook_name' => [
        '#type' => 'textfield',
        '#title' => $this->t('名稱'),
        '#placeholder' => $this->t('CRISPR 基因編輯專案'),
      ],
      'notebook_desc' => [
        '#type' => 'textfield',
        '#title' => $this->t('簡介'),
        '#placeholder' => $this->t('導向 RNA 設計與轉染效率'),
      ],
      'notebook_parent' => [
        '#type' => 'select',
        '#title' => $this->t('放在哪個分類下'),
        '#options' => [0 => $this->t('— 最上層 —')] + $notebook_options,
        '#default_value' => 0,
      ],
    ];
    $form['section_content']['new_notebook_box']['actions'] = [
      '#type' => 'actions',
      'create_notebook' => [
        '#type' => 'submit',
        '#value' => '➕ ' . $this->t('建立筆記本'),
        '#submit' => ['::submitCreateNotebook'],
        '#limit_validation_errors' => [['notebook_name'], ['notebook_desc'], ['notebook_parent']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
    ];

    $nids = $this->entityTypeManager()->getStorage('node')->getQuery()
      ->accessCheck(FALSE)
      ->sort('changed', 'DESC')
      ->range(0, 10)
      ->execute();
    $node_rows = [];
    foreach ($this->entityTypeManager()->getStorage('node')->loadMultiple($nids) as $node) {
      $notebook_label = '—';
      if ($node->hasField('taxonomy_forums') && !$node->get('taxonomy_forums')->isEmpty() && $node->get('taxonomy_forums')->entity) {
        $notebook_label = $node->get('taxonomy_forums')->entity->label();
      }
      $node_rows[] = [
        ['data' => ['#markup' => sprintf('<a href="%s"><strong>%s</strong></a><br><small class="eln-qs-muted">📓 %s</small>', $node->toUrl()->toString(), htmlspecialchars((string) $node->label()), htmlspecialchars((string) $notebook_label))]],
        $node->getOwner() ? $node->getOwner()->getDisplayName() : '—',
        \Drupal::service('date.formatter')->format($node->getChangedTime(), 'short'),
        ['data' => ['#markup' => $node->isPublished() ? '<span class="eln-qs-chip eln-qs-chip--safe">' . $this->t('已發布') . '</span>' : '<span class="eln-qs-chip eln-qs-chip--warn">' . $this->t('草稿') . '</span>']],
        ['data' => ['#markup' => sprintf('<a href="/node/%1$d/edit" class="eln-qs-table-action" title="%2$s">✏️</a> <a href="/node/%1$d/delete" class="eln-qs-table-action eln-qs-table-action--danger" title="%3$s">🗑️</a>', (int) $node->id(), $this->t('編輯'), $this->t('刪除'))]],
      ];
    }

    $form['section_content']['list'] = $this->panel('🕒', $this->t('最近更新'));
    $form['section_content']['list']['recent_nodes'] = [
      '#type' => 'table',
      '#header' => [$this->t('標題'), $this->t('作者'), $this->t('更新時間'), $this->t('狀態'), ''],
      '#rows' => $node_rows,
      '#empty' => $this->t('目前尚無實驗紀錄'),
      '#attributes' => ['class' => ['eln-qs-table']],
    ];

    // =========================================================================
    // SECTION 5: Backup / restore / transfer
    // =========================================================================
    $form['section_backup'] = $this->sectionCard('backup', '💾', $this->t('備份與還原'), $this->t('定期備份資料庫，需要時可還原或搬到新主機。'), $is_open('backup'));

    $form['section_backup']['row'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-2', 'eln-qs-grid--top']],
    ];

    $form['section_backup']['row']['backup_box'] = $this->panel('📦', $this->t('建立備份'));
    $form['section_backup']['row']['backup_box']['backup_tag'] = [
      '#type' => 'textfield',
      '#title' => $this->t('備註（選填）'),
      '#placeholder' => 'milestone_20261118',
      '#maxlength' => 40,
    ];
    $form['section_backup']['row']['backup_box']['actions'] = [
      '#type' => 'actions',
      'create_db_backup' => [
        '#type' => 'submit',
        '#value' => '🗄️ ' . $this->t('備份資料庫'),
        '#submit' => ['::submitCreateDatabaseBackup'],
        '#limit_validation_errors' => [['backup_tag']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
      'create_config_backup' => [
        '#type' => 'submit',
        '#value' => '⚙️ ' . $this->t('匯出系統設定'),
        '#submit' => ['::submitCreateConfigBackup'],
        '#limit_validation_errors' => [['backup_tag']],
        '#attributes' => ['class' => ['eln-qs-btn-secondary']],
      ],
    ];

    $backup_rows = [];
    $backup_options = [];
    foreach ($backup_files as $file) {
      $fname = basename($file);
      $size_mb = number_format(filesize($file) / 1048576, 2) . ' MB';
      $mtime = date('Y-m-d H:i', (int) filemtime($file));
      $dl_url = Url::fromRoute('eln_ai_config.backup_download', ['filename' => $fname])->toString();
      $is_db = str_ends_with($fname, '.sql') || str_ends_with($fname, '.sql.gz');
      if ($is_db) {
        $backup_options[$fname] = $fname . ' (' . $size_mb . ', ' . $mtime . ')';
      }
      $backup_rows[] = [
        ['data' => ['#markup' => ($is_db ? '🗄️ ' : '⚙️ ') . htmlspecialchars($fname)]],
        $size_mb,
        $mtime,
        ['data' => ['#markup' => sprintf('<a href="%s" class="eln-qs-table-action" title="%s">⬇️</a>', $dl_url, $this->t('下載'))]],
      ];
    }

    $form['section_backup']['row']['restore_box'] = $this->panel('🔄', $this->t('還原資料庫'));
    $form['section_backup']['row']['restore_box']['#attributes']['class'][] = 'eln-qs-panel--danger';
    if (!empty($backup_options)) {
      $form['section_backup']['row']['restore_box']['restore_filename'] = [
        '#type' => 'select',
        '#title' => $this->t('選擇備份檔'),
        '#options' => $backup_options,
      ];
      $form['section_backup']['row']['restore_box']['confirm_restore'] = [
        '#type' => 'checkbox',
        '#title' => '⚠️ ' . $this->t('我了解目前的資料會被覆蓋'),
      ];
      $form['section_backup']['row']['restore_box']['actions'] = [
        '#type' => 'actions',
        'restore_db' => [
          '#type' => 'submit',
          '#value' => '🔄 ' . $this->t('開始還原'),
          '#submit' => ['::submitRestoreDatabaseBackup'],
          '#limit_validation_errors' => [['restore_filename'], ['confirm_restore']],
          '#attributes' => ['class' => ['eln-qs-btn-danger']],
          '#states' => ['disabled' => [':input[name="confirm_restore"]' => ['checked' => FALSE]]],
        ],
      ];
    }
    else {
      $form['section_backup']['row']['restore_box']['empty'] = [
        '#markup' => '<p class="eln-qs-empty">📭 ' . $this->t('還沒有可用的資料庫備份。') . '</p>',
      ];
    }

    $form['section_backup']['files'] = $this->panel('🗃️', $this->t('備份檔案'));
    $form['section_backup']['files']['backups_table'] = [
      '#type' => 'table',
      '#header' => [$this->t('檔案'), $this->t('大小'), $this->t('建立時間'), ''],
      '#rows' => $backup_rows,
      '#empty' => $this->t('尚無備份，請先按「備份資料庫」。'),
      '#attributes' => ['class' => ['eln-qs-table']],
    ];

    $form['section_backup']['transfer_guide'] = [
      '#type' => 'details',
      '#title' => '🚚 ' . $this->t('搬移到新主機（指令參考）'),
      '#open' => FALSE,
      '#attributes' => ['class' => ['eln-qs-advanced']],
      'guide' => [
        '#markup' => '
          <div class="eln-qs-steps eln-qs-steps--2">
            <div class="eln-qs-step"><span class="eln-qs-step-num">1</span><div><strong>' . $this->t('舊主機：匯出') . '</strong>
<pre><code>docker exec eln-system mysqldump -u root drupal | gzip > aieln_db_backup.sql.gz
docker commit eln-system eln-all-in-one:transfer
docker save eln-all-in-one:transfer | gzip > aieln_container_image.tar.gz</code></pre></div></div>
            <div class="eln-qs-step"><span class="eln-qs-step-num">2</span><div><strong>' . $this->t('新主機：載入並啟動') . '</strong>
<pre><code>gunzip -c aieln_container_image.tar.gz | docker load
docker compose -f llm-service/docker-compose.yml up -d</code></pre></div></div>
          </div>',
      ],
    ];

    // =========================================================================
    // SECTION 6: Email notifications
    // =========================================================================
    $form['section_mail'] = $this->sectionCard('mail', '📧', $this->t('Email 通知'), $this->t('用 Gmail 寄送貼文分享、站內訊息與密碼重設通知。'), $is_open('mail'));

    $form['section_mail']['gmail_guide'] = [
      '#weight' => 110,
      '#type' => 'details',
      '#title' => $this->t('如何取得 Gmail 應用程式密碼？'),
      '#open' => FALSE,
      '#attributes' => ['class' => ['eln-qs-advanced']],
      'steps' => [
        '#markup' => '
          <div class="eln-qs-steps">
            <div class="eln-qs-step"><span class="eln-qs-step-num">1</span><div><strong>' . $this->t('開啟兩步驟驗證') . '</strong><small>' . $this->t('Google 帳戶 → 安全性') . '</small></div></div>
            <div class="eln-qs-step"><span class="eln-qs-step-num">2</span><div><strong>' . $this->t('建立應用程式密碼') . '</strong><small>' . $this->t('名稱填 AiELN，取得 16 碼密碼') . '</small></div></div>
            <div class="eln-qs-step"><span class="eln-qs-step-num">3</span><div><strong>' . $this->t('填入下方並測試') . '</strong><small>' . $this->t('儲存後按「寄測試信」') . '</small></div></div>
          </div>',
      ],
    ];

    $form['section_mail']['switches'] = $this->panel('🎚️', $this->t('開關'), 'eln-qs-grid-2');
    $form['section_mail']['switches']['smtp_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('啟用 Email 寄信'),
      '#default_value' => $mail_enabled,
      '#wrapper_attributes' => ['class' => ['eln-qs-switch']],
    ];
    $form['section_mail']['switches']['pm_email_notify'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('站內訊息 / 貼文分享時寄 Email'),
      '#default_value' => (bool) ($pm_cfg->get('enable_notifications') ?? FALSE),
      '#wrapper_attributes' => ['class' => ['eln-qs-switch']],
    ];

    $form['section_mail']['row'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-2', 'eln-qs-grid--top']],
    ];
    $form['section_mail']['row']['account'] = $this->panel('👤', $this->t('寄件帳號'));
    $form['section_mail']['row']['account']['smtp_username'] = [
      '#type' => 'email',
      '#title' => $this->t('Gmail 帳號'),
      '#default_value' => $mail_cfg->get('username') ?: '',
      '#placeholder' => 'yourlab.aieln@gmail.com',
    ];
    $form['section_mail']['row']['account']['smtp_password'] = [
      '#type' => 'password',
      '#title' => $this->t('應用程式密碼'),
      '#description' => $has_saved_pass ? $this->t('✅ 已儲存，不變更請留空') : $this->t('16 碼，不含空格'),
    ];
    $form['section_mail']['row']['account']['smtp_from_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('寄件者名稱'),
      '#default_value' => $mail_cfg->get('from_name') ?: 'AiELN Lab Notification',
    ];

    $form['section_mail']['row']['server'] = [
      '#type' => 'details',
      '#title' => $this->t('進階 SMTP 設定'),
      '#open' => FALSE,
      '#attributes' => ['class' => ['eln-qs-advanced']],
    ];
    $form['section_mail']['row']['server']['smtp_host'] = [
      '#type' => 'textfield',
      '#title' => $this->t('SMTP 主機'),
      '#default_value' => $mail_cfg->get('host') ?: 'smtp.gmail.com',
      '#placeholder' => 'smtp.gmail.com',
    ];
    $form['section_mail']['row']['server']['smtp_port'] = [
      '#type' => 'number',
      '#title' => $this->t('連接埠'),
      '#default_value' => (int) ($mail_cfg->get('port') ?: 587),
    ];
    $form['section_mail']['row']['server']['smtp_encryption'] = [
      '#type' => 'select',
      '#title' => $this->t('加密方式'),
      '#options' => [
        'tls' => 'TLS（587，Gmail 推薦）',
        'ssl' => 'SSL（465）',
      ],
      '#default_value' => $mail_cfg->get('encryption') ?: 'tls',
    ];

    $form['section_mail']['save_actions'] = [
      '#type' => 'actions',
      '#weight' => 100,
      'save_mail' => [
        '#type' => 'submit',
        '#value' => '💾 ' . $this->t('儲存'),
        '#submit' => ['::submitSaveMailSettings'],
        '#limit_validation_errors' => [['smtp_enabled'], ['pm_email_notify'], ['smtp_host'], ['smtp_port'], ['smtp_encryption'], ['smtp_from_name'], ['smtp_username'], ['smtp_password']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
    ];

    $form['section_mail']['test_box'] = $this->panel('✉️', $this->t('測試已儲存的寄信設定'), 'eln-qs-inline-form');
    $form['section_mail']['test_box']['smtp_test_to'] = [
      '#type' => 'email',
      '#title' => $this->t('收件者'),
      '#default_value' => $this->currentUser()->getEmail() ?: '',
      '#placeholder' => 'your.email@example.com',
    ];
    $form['section_mail']['test_box']['actions'] = [
      '#type' => 'actions',
      'send_test_mail' => [
        '#type' => 'submit',
        '#value' => '✉️ ' . $this->t('寄測試信'),
        '#submit' => ['::submitSendTestEmail'],
        '#limit_validation_errors' => [['smtp_test_to']],
        '#attributes' => ['class' => ['eln-qs-btn-secondary']],
      ],
    ];

    // Keep account settings, optional server settings and save in one panel.
    $form['section_mail']['row']['account']['#attributes']['class'][] = 'eln-qs-grid-2';
    $form['section_mail']['row']['account']['server'] = $form['section_mail']['row']['server'];
    $form['section_mail']['row']['account']['save_actions'] = $form['section_mail']['save_actions'];
    unset($form['section_mail']['row']['server'], $form['section_mail']['save_actions']);

    $operation_paths = [
      'save_lab' => ['section_lab', 'actions'],
      'save_llm' => ['section_llm', 'route_a', 'actions'],
      'save_sandbox_hybrid' => ['section_llm', 'route_b', 'route_b_actions'],
      'create_user' => ['section_users', 'create_box', 'actions'],
      'create_notebook' => ['section_content', 'new_notebook_box', 'actions'],
      'create_db_backup' => ['section_backup', 'row', 'backup_box', 'actions'],
      'create_config_backup' => ['section_backup', 'row', 'backup_box', 'actions'],
      'restore_db' => ['section_backup', 'row', 'restore_box', 'actions'],
      'save_mail' => ['section_mail', 'row', 'account', 'save_actions'],
      'send_test_mail' => ['section_mail', 'test_box', 'actions'],
    ];
    foreach ($operation_paths as $operation => $path) {
      $actions = &\Drupal\Component\Utility\NestedArray::getValue($form, $path);
      if (!isset($actions[$operation])) {
        unset($actions);
        continue;
      }
      $section = substr($path[0], strlen('section_'));
      $actions[$operation]['#name'] = $operation;
      $actions[$operation]['#qs_operation'] = $operation;
      $actions[$operation]['#qs_section'] = $section;
      if ($feedback && $feedback['operation'] === $operation) {
        $actions['feedback'] = $this->resultWrapper('eln-qs-operation-feedback', $feedback);
        $actions['feedback']['#attributes']['data-qs-feedback'] = 'true';
      }
      unset($actions);
    }

    return $form;
  }

  /**
   * Rebuilds the page with feedback beside the submitted operation.
   */
  protected function operationFeedback(FormStateInterface $form_state, bool $ok, $message): void {
    $form_state->set('llm_test_result', NULL);
    $form_state->set('remote_test_result', NULL);
    $trigger = $form_state->getTriggeringElement();
    $form_state->set('operation_feedback', [
      'operation' => $trigger['#qs_operation'],
      'section' => $trigger['#qs_section'],
      'ok' => $ok,
      'message' => $message,
    ]);
    $form_state->setRebuild(TRUE);
  }

  /**
   * Builds a top-level section card (a <details> element that JS turns into a tab).
   */
  protected function sectionCard(string $key, string $icon, $title, $description, bool $open, array $links = []): array {
    $links_html = '';
    foreach ($links as [$href, $label]) {
      $links_html .= sprintf('<a href="%s" class="eln-qs-btn eln-qs-btn--soft">%s</a>', $href, $label);
    }
    return [
      '#type' => 'details',
      '#title' => $icon . ' ' . $title,
      '#open' => $open,
      '#attributes' => ['id' => 'section-' . $key, 'class' => ['eln-qs-card'], 'data-qs-section' => $key],
      'section_head' => [
        '#markup' => sprintf(
          '<div class="eln-qs-section-head"><span class="eln-qs-section-icon" aria-hidden="true">%s</span><div class="eln-qs-section-text"><h2>%s</h2><p>%s</p></div>%s</div>',
          $icon,
          $title,
          $description,
          $links_html ? '<div class="eln-qs-section-links">' . $links_html . '</div>' : ''
        ),
        '#weight' => -100,
      ],
    ];
  }

  /**
   * Builds a titled panel container used to group related fields.
   */
  protected function panel(string $icon, $title, string $body_class = ''): array {
    $panel = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-panel']],
      'panel_head' => [
        '#markup' => '<div class="eln-qs-panel-head"><span aria-hidden="true">' . $icon . '</span>' . $title . '</div>',
      ],
    ];
    if ($body_class !== '') {
      $panel['#attributes']['class'][] = $body_class;
    }
    return $panel;
  }

  /**
   * Wrapper (always rendered) that AJAX test results are swapped into.
   */
  protected function resultWrapper(string $id, $result): array {
    $wrapper = [
      '#type' => 'container',
      '#attributes' => ['id' => $id, 'class' => ['eln-qs-result-slot'], 'aria-live' => 'polite', 'aria-atomic' => 'true', 'tabindex' => '-1'],
      // Results follow the buttons within their action group.
      '#weight' => 101,
    ];
    if (is_array($result)) {
      $wrapper['box'] = $this->resultBox($result);
    }
    return $wrapper;
  }

  /**
   * AJAX callback: route A test result.
   */
  public function ajaxLlmTestResult(array &$form, FormStateInterface $form_state): array {
    return $form['section_llm']['route_a']['actions']['test_result'];
  }

  /**
   * AJAX callback: route B test result.
   */
  public function ajaxRemoteTestResult(array &$form, FormStateInterface $form_state): array {
    return $form['section_llm']['route_b']['route_b_actions']['remote_test_result_box'];
  }

  /**
   * Builds the success / failure message box for a connection test.
   */
  protected function resultBox(array $result): array {
    $ok = !empty($result['ok']);
    return [
      '#type' => 'inline_template',
      '#template' => '<div class="eln-qs-result eln-qs-result--{{ state }}" role="status"><div>{{ message }}</div></div>',
      '#context' => [
        'state' => $ok ? 'ok' : 'error',
        'message' => $result['message'],
      ],
    ];
  }

  /**
   * Section 1 Submit: Save Lab Basic Information & Brief.
   */
  public function submitLabInfo(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('您沒有修改系統基本資訊的權限。'));
      return;
    }

    $this->configFactory()->getEditable('system.site')
      ->set('name', trim((string) $form_state->getValue('lab_name')))
      ->set('slogan', trim((string) $form_state->getValue('lab_slogan')))
      ->set('mail', trim((string) $form_state->getValue('lab_mail')))
      ->save();

    $this->configFactory()->getEditable('eln_ai_config.lab_info')
      ->set('institution', trim((string) $form_state->getValue('lab_institution')))
      ->set('pi_name', trim((string) $form_state->getValue('lab_pi')))
      ->set('website', trim((string) $form_state->getValue('lab_website')))
      ->set('brief', trim((string) $form_state->getValue('lab_brief')))
      ->set('show_brief_on_forum', (bool) $form_state->getValue('show_brief_on_forum'))
      ->save();

    $this->operationFeedback($form_state, TRUE, $this->t('已儲存實驗室資訊。'));
  }

  /**
   * Section 2 Submit: Save LLM Provider & Model Selection.
   */
  public function submitLlmSettings(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer ai providers') && !$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('您沒有變更 AI 模型設定的權限。'));
      return;
    }

    $provider = trim((string) $form_state->getValue('llm_provider')) ?: 'ollama';
    $model = trim((string) $form_state->getValue('llm_model')) ?: 'llama3_1_8b';
    $host = rtrim(trim((string) $form_state->getValue('ollama_host')), '/') ?: 'http://192.168.81.6';
    $port = (int) ($form_state->getValue('ollama_port') ?: 11434);
    $embed_model = trim((string) $form_state->getValue('embedding_model')) ?: 'nomic-embed-text:latest';
    $temp = (float) ($form_state->getValue('llm_temperature') ?? 0.7);
    $sys_prompt = trim((string) $form_state->getValue('system_prompt'));

    // 1. Save Ollama host/port.
    $this->configFactory()->getEditable('ai_provider_ollama.settings')
      ->set('host_name', $host)
      ->set('port', $port)
      ->save();

    // 2. Synchronize default providers in ai.settings.
    $ai_cfg = $this->configFactory()->getEditable('ai.settings');
    foreach (['chat', 'chat_with_complex_json', 'chat_with_image_vision', 'chat_with_structured_response', 'chat_with_tools'] as $op) {
      $ai_cfg->set("default_providers.$op", [
        'provider_id' => $provider,
        'model_id' => $model,
      ]);
    }
    $ai_cfg->set('default_providers.embeddings', [
      'provider_id' => 'ollama',
      'model_id' => $embed_model,
    ]);
    $ai_cfg->save();

    // 3. Ensure external moderation is cleared so local Ollama calls are never blocked by cloud keys.
    $this->configFactory()->getEditable('ai.external_moderation')
      ->set('moderations', [])
      ->save();

    // 4. Update assistant entity.
    $assistant = $this->entityTypeManager()->getStorage('ai_assistant')->load('agent');
    if ($assistant) {
      $assistant->set('llm_provider', $provider);
      $assistant->set('llm_model', $model);
      $llm_conf = $assistant->get('llm_configuration') ?: [];
      $llm_conf['temperature'] = $temp;
      $assistant->set('llm_configuration', $llm_conf);
      $assistant->save();
    }

    // 5. Update agent system prompt.
    if ($sys_prompt !== '') {
      $this->configFactory()->getEditable('ai_agents.ai_agent.agent')
        ->set('system_prompt', $sys_prompt)
        ->set('tools', ['ai_search:rag_search' => TRUE])
        ->save();
    }

    // Clear stale assistant thread caches.
    \Drupal::database()->delete('key_value_expire')
      ->condition('collection', '%ai_assistant%', 'LIKE')
      ->execute();

    $this->operationFeedback($form_state, TRUE, $this->t('已儲存對話設定：@provider / @model。', [
      '@provider' => $provider,
      '@model' => $model,
    ]));
  }

  /**
   * Section 2 Test: Live LLM connection test.
   */
  public function submitTestLlmConnection(array &$form, FormStateInterface $form_state): void {
    $form_state->set('operation_feedback', NULL);
    $provider_id = trim((string) $form_state->getValue('llm_provider')) ?: 'ollama';
    $model_id = trim((string) $form_state->getValue('llm_model')) ?: 'llama3_1_8b';

    try {
      $t0 = microtime(TRUE);
      $provider = \Drupal::service('ai.provider')->createInstance($provider_id);
      $input = new \Drupal\ai\OperationType\Chat\ChatInput([
        new \Drupal\ai\OperationType\Chat\ChatMessage('user', '請用繁體中文回覆「AiELN LLM 連線正常」七個字。'),
      ]);
      $output = $provider->chat($input, $model_id, ['eln_quick_setup_test']);
      $reply = trim($output->getNormalized()->getText());
      $ms = round((microtime(TRUE) - $t0) * 1000);
      $msg = (string) $this->t('✅ LLM 連線測試成功！(@provider / @model，延遲 @ms ms) 模型回覆：「@reply」', [
        '@provider' => $provider_id,
        '@model' => $model_id,
        '@ms' => $ms,
        '@reply' => $reply,
      ]);
      $form_state->set('llm_test_result', ['ok' => TRUE, 'message' => $msg]);
      $form_state->setRebuild(TRUE);
    }
    catch (\Throwable $e) {
      $msg = (string) $this->t('❌ LLM 連線測試失敗：@err', [
        '@err' => $e->getMessage(),
      ]);
      $form_state->set('llm_test_result', ['ok' => FALSE, 'message' => $msg]);
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * Section 2 Submit: Save Route B Sandbox Hybrid Settings.
   */
  public function submitSandboxHybridSettings(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer ai providers') && !$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('您沒有變更 AI 模型設定的權限。'));
      return;
    }

    $mode = trim((string) $form_state->getValue('sandbox_codegen_mode')) ?: 'local';
    $preset = trim((string) $form_state->getValue('sandbox_remote_preset')) ?: 'gemini';
    $endpoint = rtrim(trim((string) $form_state->getValue('sandbox_remote_endpoint')), '/');
    $api_key = trim((string) $form_state->getValue('sandbox_remote_api_key'));
    $model = trim((string) $form_state->getValue('sandbox_remote_model')) ?: 'gemini-1.5-pro';

    $cfg = $this->configFactory()->getEditable('eln_ai_config.sandbox');
    $cfg->set('codegen_mode', $mode)
      ->set('remote_preset', $preset)
      ->set('remote_endpoint', $endpoint)
      ->set('remote_model', $model);

    if ($api_key !== '') {
      $cfg->set('remote_api_key', $api_key);
    }
    $cfg->save();

    $mode_label = ($mode === 'remote') ? $this->t('遠端雲端模型 (Remote)') : $this->t('地端離線模型 (Local)');
    $this->operationFeedback($form_state, TRUE, $this->t('已儲存分析設定：@mode / @model。', [
      '@mode' => $mode_label,
      '@model' => ($mode === 'remote') ? $model : 'Ollama',
    ]));
  }

  /**
   * Section 2 Test: Test remote LLM connection for Route B.
   */
  public function submitTestRemoteConnection(array &$form, FormStateInterface $form_state): void {
    $form_state->set('operation_feedback', NULL);
    $sandbox_cfg = $this->configFactory()->get('eln_ai_config.sandbox');
    $endpoint = rtrim(trim((string) $form_state->getValue('sandbox_remote_endpoint')), '/');
    $api_key = trim((string) $form_state->getValue('sandbox_remote_api_key'));
    $model = trim((string) $form_state->getValue('sandbox_remote_model')) ?: 'gemini-1.5-pro';

    if ($api_key === '') {
      $api_key = (string) ($sandbox_cfg->get('remote_api_key') ?: '');
    }

    if ($endpoint === '') {
      $msg = (string) $this->t('❌ 請先填寫遠端 API 端點網址 (Remote Base URL)。');
      $form_state->set('remote_test_result', ['ok' => FALSE, 'message' => $msg]);
      $form_state->setRebuild(TRUE);
      return;
    }

    if ($api_key === '') {
      $msg = (string) $this->t('❌ 請先填寫遠端 API 金鑰 (Remote API Key)。');
      $form_state->set('remote_test_result', ['ok' => FALSE, 'message' => $msg]);
      $form_state->setRebuild(TRUE);
      return;
    }

    $url = str_ends_with($endpoint, '/chat/completions') ? $endpoint : ($endpoint . '/chat/completions');

    try {
      $t0 = microtime(TRUE);
      $client = \Drupal::httpClient();
      $response = $client->post($url, [
        'headers' => [
          'Authorization' => 'Bearer ' . $api_key,
          'Content-Type' => 'application/json',
        ],
        'json' => [
          'model' => $model,
          'messages' => [
            ['role' => 'user', 'content' => '請用繁體中文回覆「AiELN 遠端模型連線成功」八個字。'],
          ],
          'max_tokens' => 60,
          'temperature' => 0.1,
        ],
        'timeout' => 15,
      ]);
      $data = json_decode((string) $response->getBody(), TRUE);
      $reply = trim((string) ($data['choices'][0]['message']['content'] ?? 'OK'));
      $ms = round((microtime(TRUE) - $t0) * 1000);
      $msg = (string) $this->t('✅ 遠端大模型連線成功！(@model，延遲 @ms ms) 模型回覆：「@reply」', [
        '@model' => $model,
        '@ms' => $ms,
        '@reply' => $reply,
      ]);
      $form_state->set('remote_test_result', ['ok' => TRUE, 'message' => $msg]);
      $form_state->setRebuild(TRUE);
    }
    catch (\Throwable $e) {
      $msg = (string) $this->t('❌ 遠端模型連線測試失敗：@err', [
        '@err' => $e->getMessage(),
      ]);
      $form_state->set('remote_test_result', ['ok' => FALSE, 'message' => $msg]);
      $form_state->setRebuild(TRUE);
    }
  }

  /**
   * Section 3 Submit: Create User with Proper Privilege.
   */
  public function submitCreateUser(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer users')) {
      $this->operationFeedback($form_state, FALSE, $this->t('您沒有建立使用者的權限。'));
      return;
    }

    $username = trim((string) $form_state->getValue('new_username'));
    $mail = trim((string) $form_state->getValue('new_user_mail'));
    $pass = (string) $form_state->getValue('new_user_pass');
    $fullname = trim((string) $form_state->getValue('new_user_fullname'));
    $affiliation = trim((string) $form_state->getValue('new_user_affiliation'));
    $roles = array_filter((array) $form_state->getValue('new_user_roles'));
    $notebooks = array_filter((array) $form_state->getValue('assign_notebooks'));

    if ($username === '' || $mail === '' || $pass === '') {
      $this->operationFeedback($form_state, FALSE, $this->t('請填寫完整的「登入帳號」、「電子郵件」與「初始登入密碼」。'));
      return;
    }

    $existing = $this->entityTypeManager()->getStorage('user')->loadByProperties(['name' => $username]);
    if (!empty($existing)) {
      $this->operationFeedback($form_state, FALSE, $this->t('帳號名稱「@name」已存在，請使用其他名稱。', ['@name' => $username]));
      return;
    }

    $user = User::create([
      'name' => $username,
      'mail' => $mail,
      'pass' => $pass,
      'status' => 1,
      'roles' => array_values($roles),
    ]);

    if ($fullname !== '' && $user->hasField('field_account_name')) {
      $user->set('field_account_name', $fullname);
    }
    if ($affiliation !== '' && $user->hasField('field_account_affiliation')) {
      $user->set('field_account_affiliation', $affiliation);
    }
    $user->save();

    // Assign user to selected private/project notebooks if specified.
    $assigned_names = [];
    if (!empty($notebooks)) {
      $terms = $this->entityTypeManager()->getStorage('taxonomy_term')->loadMultiple(array_keys($notebooks));
      foreach ($terms as $term) {
        if ($term->hasField('field_members')) {
          $current_members = array_column($term->get('field_members')->getValue(), 'target_id');
          if (!in_array($user->id(), $current_members)) {
            $term->get('field_members')->appendItem(['target_id' => $user->id()]);
            $term->save();
          }
          $assigned_names[] = $term->label();
        }
      }
    }

    $this->operationFeedback($form_state, TRUE, $this->t('已建立成員「@name」。角色：@roles @nb', [
      '@name' => $username,
      '@uid' => $user->id(),
      '@roles' => !empty($roles) ? implode(', ', array_keys($roles)) : 'authenticated',
      '@nb' => !empty($assigned_names) ? '，並加入筆記本：' . implode('、', $assigned_names) : '',
    ]));
  }

  /**
   * Section 4 Submit: Quick Create Notebook (Forum Category).
   */
  public function submitCreateNotebook(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer taxonomy') && !$this->currentUser()->hasPermission('administer forums') && !$this->currentUser()->hasPermission('administer nodes')) {
      $this->operationFeedback($form_state, FALSE, $this->t('您沒有建立筆記本分類的權限。'));
      return;
    }

    $name = trim((string) $form_state->getValue('notebook_name'));
    $desc = trim((string) $form_state->getValue('notebook_desc'));
    $parent = (int) ($form_state->getValue('notebook_parent') ?: 0);

    if ($name === '') {
      $this->operationFeedback($form_state, FALSE, $this->t('請輸入新筆記本名稱。'));
      return;
    }

    $term = Term::create([
      'vid' => 'forums',
      'name' => $name,
      'description' => [
        'value' => $desc,
        'format' => 'basic_html',
      ],
      'parent' => [$parent],
    ]);
    if ($term->hasField('field_project_leader')) {
      $term->set('field_project_leader', ['target_id' => $this->currentUser()->id()]);
    }
    $term->save();

    $this->operationFeedback($form_state, TRUE, $this->t('已建立筆記本「@name」。', [
      '@name' => $name,
      '@tid' => $term->id(),
    ]));
  }

  /**
   * Section 5 Submit: Create Full Database Backup (.sql.gz).
   */
  public function submitCreateDatabaseBackup(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('您沒有執行系統備份的權限。'));
      return;
    }

    $backup_dir = dirname(DRUPAL_ROOT) . '/private/backups';
    if (!is_dir($backup_dir)) {
      @mkdir($backup_dir, 0750, TRUE);
    }

    $tag = preg_replace('/[^a-zA-Z0-9_\-]/', '_', trim((string) $form_state->getValue('backup_tag')));
    $suffix = $tag !== '' ? '_' . $tag : '';
    $filename = sprintf('aieln_db_%s%s.sql.gz', date('Ymd_His'), $suffix);
    $filepath = $backup_dir . '/' . $filename;

    $db_info = Database::getConnectionInfo('default')['default'] ?? [];
    $db_name = $db_info['database'] ?? 'drupal';
    $db_user = $db_info['username'] ?? 'drupal';
    $db_pass = $db_info['password'] ?? 'drupal';
    $db_host = $db_info['host'] ?? '127.0.0.1';

    $cmd = sprintf(
      'MYSQL_PWD=%s mysqldump --single-transaction --quick -h %s -u %s %s | gzip -1 > %s 2>&1',
      escapeshellarg((string) $db_pass),
      escapeshellarg((string) $db_host),
      escapeshellarg((string) $db_user),
      escapeshellarg((string) $db_name),
      escapeshellarg($filepath)
    );

    exec($cmd, $output, $ret);
    if ($ret === 0 && is_file($filepath) && filesize($filepath) > 100) {
      $size_mb = number_format(filesize($filepath) / 1048576, 2);
      $dl_url = Url::fromRoute('eln_ai_config.backup_download', ['filename' => $filename])->toString();
      $this->operationFeedback($form_state, TRUE, $this->t('備份完成：@file（@size MB） <a href="@url">下載備份</a>', [
        '@file' => $filename,
        '@size' => $size_mb,
        '@url' => $dl_url,
      ]));
    }
    else {
      $this->operationFeedback($form_state, FALSE, $this->t('備份建立失敗：@out', ['@out' => implode("\n", $output)]));
    }
  }

  /**
   * Section 5 Submit: Export Active Drupal Configuration (.tar.gz).
   */
  public function submitCreateConfigBackup(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('您沒有匯出系統設定的權限。'));
      return;
    }

    $backup_dir = dirname(DRUPAL_ROOT) . '/private/backups';
    if (!is_dir($backup_dir)) {
      @mkdir($backup_dir, 0750, TRUE);
    }

    $tag = preg_replace('/[^a-zA-Z0-9_\-]/', '_', trim((string) $form_state->getValue('backup_tag')));
    $suffix = $tag !== '' ? '_' . $tag : '';
    $filename = sprintf('aieln_config_%s%s.tar.gz', date('Ymd_His'), $suffix);
    $filepath = $backup_dir . '/' . $filename;

    $archiver = new \Drupal\Core\Archiver\ArchiveTar($filepath, 'gz');
    $storage = \Drupal::service('config.storage');
    foreach ($storage->listAll() as $name) {
      $data = \Drupal\Component\Serialization\Yaml::encode($storage->read($name));
      $archiver->addString("$name.yml", $data);
    }

    if (is_file($filepath)) {
      $dl_url = Url::fromRoute('eln_ai_config.backup_download', ['filename' => $filename])->toString();
      $this->operationFeedback($form_state, TRUE, $this->t('設定已匯出：@file <a href="@url">下載設定</a>', [
        '@file' => $filename,
        '@url' => $dl_url,
      ]));
    }
  }

  /**
   * Section 5 Submit: Restore Database from Snapshot.
   */
  public function submitRestoreDatabaseBackup(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('您沒有執行系統還原的權限。'));
      return;
    }

    if (!$form_state->getValue('confirm_restore')) {
      $this->operationFeedback($form_state, FALSE, $this->t('請先勾選「我了解還原將會以此備份覆寫目前的資料庫內容」確認框。'));
      return;
    }

    $filename = basename((string) $form_state->getValue('restore_filename'));
    $filepath = dirname(DRUPAL_ROOT) . '/private/backups/' . $filename;
    if (!is_file($filepath)) {
      $this->operationFeedback($form_state, FALSE, $this->t('找不到指定的備份檔案。'));
      return;
    }

    $db_info = Database::getConnectionInfo('default')['default'] ?? [];
    $db_name = $db_info['database'] ?? 'drupal';
    $db_user = $db_info['username'] ?? 'drupal';
    $db_pass = $db_info['password'] ?? 'drupal';
    $db_host = $db_info['host'] ?? '127.0.0.1';

    if (str_ends_with($filename, '.gz')) {
      $cmd = sprintf(
        'gunzip -c %s | MYSQL_PWD=%s mysql -h %s -u %s %s 2>&1',
        escapeshellarg($filepath),
        escapeshellarg((string) $db_pass),
        escapeshellarg((string) $db_host),
        escapeshellarg((string) $db_user),
        escapeshellarg((string) $db_name)
      );
    }
    else {
      $cmd = sprintf(
        'MYSQL_PWD=%s mysql -h %s -u %s %s < %s 2>&1',
        escapeshellarg((string) $db_pass),
        escapeshellarg((string) $db_host),
        escapeshellarg((string) $db_user),
        escapeshellarg((string) $db_name),
        escapeshellarg($filepath)
      );
    }

    exec($cmd, $output, $ret);
    if ($ret === 0) {
      drupal_flush_all_caches();
      $this->operationFeedback($form_state, TRUE, $this->t('✅ 已成功從備份檔「@file」還原系統資料庫並重整快取！', ['@file' => $filename]));
    }
    else {
      $this->operationFeedback($form_state, FALSE, $this->t('還原失敗：@out', ['@out' => implode("\n", $output)]));
    }
  }

  /**
   * Section 6 Submit: Save Gmail / SMTP Mail Server Settings.
   */
  public function submitSaveMailSettings(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('您沒有修改寄信伺服器設定的權限。'));
      return;
    }

    $enabled = (bool) $form_state->getValue('smtp_enabled');
    $pm_notify = (bool) $form_state->getValue('pm_email_notify');
    $host = trim((string) $form_state->getValue('smtp_host')) ?: 'smtp.gmail.com';
    $port = (int) ($form_state->getValue('smtp_port') ?: 587);
    $encryption = (string) ($form_state->getValue('smtp_encryption') ?: 'tls');
    $from_name = trim((string) $form_state->getValue('smtp_from_name')) ?: 'AiELN Lab Notification';
    $username = trim((string) $form_state->getValue('smtp_username'));
    $new_pass = preg_replace('/\s+/', '', (string) $form_state->getValue('smtp_password'));

    $mail_cfg = $this->configFactory()->getEditable('eln_ai_config.mail');
    $mail_cfg
      ->set('enabled', $enabled)
      ->set('host', $host)
      ->set('port', $port)
      ->set('encryption', $encryption)
      ->set('from_name', $from_name)
      ->set('username', $username);
    if ($new_pass !== '') {
      $mail_cfg->set('password', $new_pass);
    }
    $mail_cfg->save();

    $this->configFactory()->getEditable('system.mail')
      ->set('interface.default', $enabled ? 'eln_smtp_mail' : 'php_mail')
      ->save();

    if ($enabled && $username !== '') {
      $this->configFactory()->getEditable('system.site')
        ->set('mail', $username)
        ->save();
    }

    $this->configFactory()->getEditable('private_message.settings')
      ->set('enable_notifications', $enabled && $pm_notify)
      ->set('notify_by_default', $enabled && $pm_notify)
      ->save();

    $this->operationFeedback($form_state, TRUE, $this->t('已儲存寄信設定（@state）。', [
      '@state' => $enabled ? $this->t('已啟用') : $this->t('已停用'),
    ]));
  }

  /**
   * Section 6 Submit: Send a Live Test Email via configured Gmail / SMTP.
   */
  public function submitSendTestEmail(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('您沒有寄送測試信的權限。'));
      return;
    }

    $to = trim((string) $form_state->getValue('smtp_test_to'));
    if ($to === '') {
      $this->operationFeedback($form_state, FALSE, $this->t('請先輸入測試收件者 Email。'));
      return;
    }

    $mail_cfg = $this->config('eln_ai_config.mail');
    if (!$mail_cfg->get('enabled') || empty($mail_cfg->get('username')) || empty($mail_cfg->get('password'))) {
      $this->operationFeedback($form_state, FALSE, $this->t('請先啟用寄信、填妥帳號與應用程式密碼，並儲存設定。'));
      return;
    }

    /** @var \Drupal\Core\Mail\MailManagerInterface $mail_manager */
    $mail_manager = \Drupal::service('plugin.manager.mail');
    $result = $mail_manager->mail('eln_ai_config', 'test_mail', $to, 'en', [
      'subject' => 'AiELN Gmail/SMTP Test Notification',
      'body' => "Hello!\n\nThis test email confirms that your AiELN Gmail/SMTP notification server is working properly.\n\nSent at: " . date('Y-m-d H:i:s'),
    ], NULL, TRUE);

    if (!empty($result['result'])) {
      $this->operationFeedback($form_state, TRUE, $this->t('✅ 測試信已成功寄送至 @to！請檢查收件匣。', ['@to' => $to]));
    }
    else {
      $this->operationFeedback($form_state, FALSE, $this->t('寄送失敗。請確認帳號、應用程式密碼與 SMTP 連線；詳情請查看系統紀錄。'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Individual section buttons handle their own submission.
  }

}
