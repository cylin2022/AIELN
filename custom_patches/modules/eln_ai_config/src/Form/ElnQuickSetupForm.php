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
    $form['#attributes']['class'][] = 'eln-quick-setup-control-center';

    $active_section = \Drupal::request()->query->get('section', 'lab');

    // Top Quick Navigation Pills across the 5 sections.
    $form['hero'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-hero']],
      'header' => [
        '#markup' => '
          <div class="eln-qs-hero-inner">
            <div>
              <span class="eln-qs-eyebrow">⚡ AiELN Quick Setup &amp; Control Center</span>
              <h1 class="eln-qs-title">' . $this->t('系統快速設定與管理中心') . '</h1>
              <p class="eln-qs-subtitle">' . $this->t('集中管理實驗室基本資訊、AI 模型連線、研究人員權限、實驗筆記本內容與全系統備份還原。') . '</p>
            </div>
            <div class="eln-qs-hero-actions">
              <a href="/forum" class="eln-qs-btn eln-qs-btn--ghost">📓 ' . $this->t('返回實驗筆記本 (Forum)') . '</a>
              <a href="/node/add/forum" class="eln-qs-btn eln-qs-btn--primary">➕ ' . $this->t('新增實驗紀錄') . '</a>
            </div>
          </div>
          <nav class="eln-qs-nav" aria-label="Quick Setup Sections">
            <a href="#section-lab" class="eln-qs-nav-pill" data-qs-tab="lab">🏛️ 1. ' . $this->t('實驗室基本資訊 (Lab Info)') . '</a>
            <a href="#section-llm" class="eln-qs-nav-pill" data-qs-tab="llm">🤖 2. ' . $this->t('AI 混合分流設定 (Hybrid Models)') . '</a>
            <a href="#section-users" class="eln-qs-nav-pill" data-qs-tab="users">👥 3. ' . $this->t('建立成員與權限 (Users & Privilege)') . '</a>
            <a href="#section-content" class="eln-qs-nav-pill" data-qs-tab="content">📝 4. ' . $this->t('內容建立與管理 (Content & Notebooks)') . '</a>
            <a href="#section-backup" class="eln-qs-nav-pill" data-qs-tab="backup">💾 5. ' . $this->t('全系統備份/還原/遷移 (Backup & Transfer)') . '</a>
          </nav>
        ',
      ],
    ];

    // =========================================================================
    // SECTION 1: Lab Basic Information with Brief
    // =========================================================================
    $site_config = $this->configFactory()->get('system.site');
    $lab_config = $this->configFactory()->get('eln_ai_config.lab_info');

    $form['section_lab'] = [
      '#type' => 'details',
      '#title' => '🏛️ 1. ' . $this->t('Lab Basic Information with Brief（實驗室基本資訊與簡介）'),
      '#open' => ($active_section === 'lab' || $active_section === 'all'),
      '#attributes' => ['id' => 'section-lab', 'class' => ['eln-qs-card']],
    ];

    $form['section_lab']['grid'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-2']],
    ];

    $form['section_lab']['grid']['lab_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('實驗室 / 系統名稱 (Lab / Site Name)'),
      '#default_value' => $site_config->get('name') ?: 'AiELN',
      '#required' => TRUE,
    ];

    $form['section_lab']['grid']['lab_slogan'] = [
      '#type' => 'textfield',
      '#title' => $this->t('實驗室標語 / 副標題 (Subtitle / Tagline)'),
      '#default_value' => $site_config->get('slogan') ?: 'AI-First Electronic Lab Notebook',
    ];

    $form['section_lab']['grid']['lab_institution'] = [
      '#type' => 'textfield',
      '#title' => $this->t('所屬機構 / 系所單位 (Institution / Department)'),
      '#default_value' => $lab_config->get('institution') ?: 'Research Laboratory',
      '#placeholder' => 'e.g., Academia Sinica / National University',
    ];

    $form['section_lab']['grid']['lab_pi'] = [
      '#type' => 'textfield',
      '#title' => $this->t('實驗室主持人 / 負責人 (Principal Investigator)'),
      '#default_value' => $lab_config->get('pi_name') ?: '',
      '#placeholder' => 'e.g., Prof. C.Y. Lin',
    ];

    $form['section_lab']['grid']['lab_mail'] = [
      '#type' => 'email',
      '#title' => $this->t('實驗室聯絡信箱 (Contact Email)'),
      '#default_value' => $site_config->get('mail') ?: 'admin@example.com',
    ];

    $form['section_lab']['grid']['lab_website'] = [
      '#type' => 'textfield',
      '#title' => $this->t('實驗室外部網站或資源連結 (Lab URL / Resource Link)'),
      '#default_value' => $lab_config->get('website') ?: '',
      '#placeholder' => 'https://',
    ];

    $form['section_lab']['lab_brief'] = [
      '#type' => 'textarea',
      '#title' => $this->t('實驗室簡介與研究方向 (Lab Brief & Research Overview)'),
      '#rows' => 4,
      '#default_value' => $lab_config->get('brief') ?: '本實驗室採用 AiELN 智慧電子實驗紀錄系統，結合大型語言模型 (LLM) 與 RAG 向量檢索技術，集中管理實驗數據、專題筆記本與研究文獻。',
      '#description' => $this->t('此簡介將顯示於實驗筆記本 (Forum) 總覽頁頂端資訊卡，以及提供 AI 助手作為實驗室背景脈絡。'),
    ];

    $form['section_lab']['show_brief_on_forum'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('於筆記本總覽頁 (Forum) 頂部顯示實驗室簡介橫幅'),
      '#default_value' => $lab_config->get('show_brief_on_forum') ?? TRUE,
    ];

    $form['section_lab']['actions'] = [
      '#type' => 'actions',
      'save_lab' => [
        '#type' => 'submit',
        '#value' => '💾 ' . $this->t('儲存實驗室基本資訊'),
        '#submit' => ['::submitLabInfo'],
        '#limit_validation_errors' => [['lab_name'], ['lab_slogan'], ['lab_institution'], ['lab_pi'], ['lab_mail'], ['lab_website'], ['lab_brief'], ['show_brief_on_forum']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
    ];

    // =========================================================================
    // SECTION 2: LLM Provider & Model Selection
    // =========================================================================
    $assistant = $this->entityTypeManager()->getStorage('ai_assistant')->load('agent');
    $ollama_config = $this->configFactory()->get('ai_provider_ollama.settings');
    $ai_settings = $this->configFactory()->get('ai.settings');

    $current_provider = $assistant ? (string) $assistant->get('llm_provider') : 'ollama';
    $current_model = $assistant ? (string) $assistant->get('llm_model') : 'llama3_1_8b';
    $ollama_host = (string) ($ollama_config->get('host_name') ?: 'http://192.168.81.6');
    $ollama_port = (int) ($ollama_config->get('port') ?: 11434);
    $current_embed = (string) ($ai_settings->get('default_providers.embeddings.model_id') ?: 'nomic-embed-text:latest');

    // Fetch live models from Ollama if reachable.
    $available_models = [
      'llama3_1_8b' => 'llama3.1:8b (高速通用對話 / 推薦)',
      'llama3_1_70b' => 'llama3.1:70b (深度推理與長篇分析)',
      'gpt_oss_20b' => 'gpt-oss:20b (科學實驗分析 20B)',
      'gpt_oss_120b' => 'gpt-oss:120b (旗艦研究模型 120B)',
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

    $sandbox_config = $this->configFactory()->get('eln_ai_config.sandbox');
    $codegen_mode = (string) ($sandbox_config->get('codegen_mode') ?: 'local');
    $remote_preset = (string) ($sandbox_config->get('remote_preset') ?: 'gemini');
    $remote_endpoint = (string) ($sandbox_config->get('remote_endpoint') ?: 'https://generativelanguage.googleapis.com/v1beta/openai');
    $remote_api_key = (string) ($sandbox_config->get('remote_api_key') ?: '');
    $remote_model = (string) ($sandbox_config->get('remote_model') ?: 'gemini-1.5-pro');

    $form['section_llm'] = [
      '#type' => 'details',
      '#title' => '🤖 2. ' . $this->t('Hybrid AI Architecture & Traffic Routing（AI 模型分流與混合架構設定）'),
      '#open' => ($active_section === 'llm' || $active_section === 'all'),
      '#attributes' => ['id' => 'section-llm', 'class' => ['eln-qs-card']],
    ];

    $sandbox_badge = ($codegen_mode === 'remote')
      ? '<span style="color:#0284c7;font-weight:700;">🌐 遠端雲端模型 (' . htmlspecialchars($remote_preset) . ' / ' . htmlspecialchars($remote_model) . ')</span> → 🐳 地端 Docker 沙盒隔離執行'
      : '<span style="color:#0f766e;font-weight:700;">🔒 地端離線模型 (Ollama)</span> → 🐳 地端 Docker 沙盒隔離執行';

    $form['section_llm']['status_bar'] = [
      '#markup' => sprintf(
        '<div class="eln-qs-status-banner" style="display:flex;flex-direction:column;gap:8px;padding:14px 18px;">
          <div>
            🔒 <strong>分流 A（日常助理與筆記本 RAG 檢索）：</strong>
            <span>地端模型 <code>%s / %s</code> (Embedding: <code>%s</code>)</span>
            <span style="display:inline-block;margin-left:8px;padding:2px 8px;border-radius:12px;background:#e0f2fe;color:#0369a1;font-size:12px;font-weight:600;">100%% 內網保密</span>
          </div>
          <div>
            📊 <strong>分流 B（科學數據與 CSV 沙盒分析）：</strong>
            <span>%s</span>
          </div>
        </div>',
        htmlspecialchars($current_provider),
        htmlspecialchars($current_model),
        htmlspecialchars($current_embed),
        $sandbox_badge
      ),
    ];

    // -------------------------------------------------------------------------
    // Route A: General Chatbot & RAG (Local)
    // -------------------------------------------------------------------------
    $form['section_llm']['route_a_header'] = [
      '#markup' => '
        <h3 style="margin:22px 0 6px;font-size:16px;color:#0f172a;display:flex;align-items:center;gap:8px;">
          <span>🔒 分流 A：日常對話、筆記本檢索與 RAG 向量搜尋（地端安全保密）</span>
        </h3>
        <p style="font-size:13px;color:#64748b;margin:0 0 14px;">此路徑負責小星日常問答、實驗筆記本檢索與 RAG 語意搜尋。預設維持使用地端或區域 Ollama 模型，敏感實驗資料 100% 留在內網。</p>',
    ];

    $form['section_llm']['grid'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-2']],
    ];

    $form['section_llm']['grid']['llm_provider'] = [
      '#type' => 'select',
      '#title' => $this->t('LLM 供應商 (Provider)'),
      '#options' => [
        'ollama' => 'Ollama (Local / LAN GPU Server)',
        'openai' => 'OpenAI API (Cloud / vLLM Compatible)',
        'litellm' => 'LiteLLM Proxy Gateway',
        'gemini' => 'Google Gemini API',
        'anthropic' => 'Anthropic Claude API',
      ],
      '#default_value' => $current_provider ?: 'ollama',
    ];

    $form['section_llm']['grid']['llm_model'] = [
      '#type' => 'select',
      '#title' => $this->t('AI 助手主模型 (Active Chat / Agent Model)'),
      '#options' => $available_models,
      '#default_value' => isset($available_models[$current_model]) ? $current_model : array_key_first($available_models),
    ];

    $form['section_llm']['grid']['ollama_host'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Ollama / Local LLM 主機位址 (Host URL)'),
      '#default_value' => $ollama_host,
      '#description' => $this->t('例如：http://192.168.81.6 或 http://127.0.0.1'),
    ];

    $form['section_llm']['grid']['ollama_port'] = [
      '#type' => 'number',
      '#title' => $this->t('連接埠 (Port)'),
      '#default_value' => $ollama_port,
      '#min' => 1,
      '#max' => 65535,
    ];

    $form['section_llm']['grid']['embedding_model'] = [
      '#type' => 'select',
      '#title' => $this->t('RAG 向量檢索模型 (Embeddings Model)'),
      '#options' => [
        'nomic-embed-text:latest' => 'nomic-embed-text:latest (768 dims - 預設索引相容)',
        'bge-m3:latest' => 'bge-m3:latest (多語系高精度)',
      ],
      '#default_value' => $current_embed ?: 'nomic-embed-text:latest',
    ];

    $form['section_llm']['grid']['llm_temperature'] = [
      '#type' => 'number',
      '#title' => $this->t('模型生成溫度 (Temperature)'),
      '#step' => 0.1,
      '#min' => 0,
      '#max' => 2,
      '#default_value' => $assistant ? ($assistant->get('llm_configuration')['temperature'] ?? 0.7) : 0.7,
    ];

    $agent_cfg = $this->configFactory()->get('ai_agents.ai_agent.agent');
    $form['section_llm']['system_prompt'] = [
      '#type' => 'textarea',
      '#title' => $this->t('AI 實驗室助手系統提示詞 (System Prompt)'),
      '#rows' => 3,
      '#default_value' => $agent_cfg->get('system_prompt') ?: 'You are the AiELN intelligent laboratory assistant. Help researchers with experimental records, scientific questions, data analysis, and lab notebook search.',
    ];

    $form['section_llm']['actions'] = [
      '#type' => 'actions',
      'save_llm' => [
        '#type' => 'submit',
        '#value' => '💾 ' . $this->t('儲存分流 A (對話與檢索) 設定'),
        '#submit' => ['::submitLlmSettings'],
        '#limit_validation_errors' => [['llm_provider'], ['llm_model'], ['ollama_host'], ['ollama_port'], ['embedding_model'], ['llm_temperature'], ['system_prompt']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
      'test_llm' => [
        '#type' => 'submit',
        '#value' => '🔌 ' . $this->t('立即測試地端 LLM 對話連線'),
        '#submit' => ['::submitTestLlmConnection'],
        '#limit_validation_errors' => [['llm_provider'], ['llm_model'], ['ollama_host'], ['ollama_port']],
        '#attributes' => ['class' => ['eln-qs-btn-secondary']],
      ],
    ];

    $llm_test_result = $form_state->get('llm_test_result');
    if (is_array($llm_test_result)) {
      $form['section_llm']['#open'] = TRUE;
      $is_ok = !empty($llm_test_result['ok']);
      $bg = $is_ok ? '#f0fdfa' : '#fef2f2';
      $bd = $is_ok ? '#14b8a6' : '#ef4444';
      $tx = $is_ok ? '#0f766e' : '#b91c1c';
      $form['section_llm']['test_result'] = [
        '#type' => 'inline_template',
        '#template' => '
          <div style="margin:12px 0 20px;padding:12px 16px;border-radius:10px;background:{{ bg }};border:1.5px solid {{ bd }};color:{{ tx }};font-size:14px;font-weight:600;line-height:1.5;">
            {{ message }}
          </div>
        ',
        '#context' => [
          'bg' => $bg,
          'bd' => $bd,
          'tx' => $tx,
          'message' => $llm_test_result['message'],
        ],
      ];
    }

    // -------------------------------------------------------------------------
    // Route B: Science Data & CSV Sandbox Codegen (Hybrid Routing)
    // -------------------------------------------------------------------------
    $form['section_llm']['route_b_header'] = [
      '#markup' => '
        <div style="margin-top:28px;padding-top:20px;border-top:1.5px dashed #cbd5e1;"></div>
        <div style="background:#f0fdf4;border:1.5px solid #16a34a;border-radius:12px;padding:16px 20px;margin-bottom:18px;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
            <span style="font-size:22px;">🛡️</span>
            <h4 style="margin:0;font-size:16px;color:#15803d;font-weight:700;">實驗室核心安全準則：重要實驗數據 100% 絕不外流 (Zero Raw-Data Egress)</h4>
          </div>
          <p style="margin:0 0 10px;font-size:13.5px;line-height:1.6;color:#14532d;">
            AiELN 混合架構落實嚴格的「資料不出境」防護，兼具頂級 AI 推理能力與最高實驗室機密性：
          </p>
          <ul style="margin:0;padding-left:22px;font-size:13px;line-height:1.75;color:#166534;">
            <li><strong>🔒 零數據外流保證（0 Bytes Raw Data Egress）：</strong> 即便啟用遠端雲端模型，系統<strong>完全不傳送任何 CSV 原始數值與資料列</strong>，僅傳遞去識別化欄位定義（如 <code>dosage: numeric</code>, <code>group: categorical</code>），真實實驗數據 0 bytes 外流。</li>
            <li><strong>🐳 物理斷網沙盒隔離執行（--network=none）：</strong> 模型生成的 Python 腳本<strong>一律傳回地端 Docker 微容器內執行</strong>。沙盒在 Linux 核心層級完全拔除網路介面，讀取本機數據計算並產出圖表後，容器與暫存空間立即銷毀。</li>
            <li><strong>🔒 特級機密全地端模式：</strong> 若為特級機密或完全禁止對外的隔離內網，可將下方模式切換為「🔒 地端離線模型」，所有運算與代碼生成 100% 留在內網伺服器。</li>
            <li><strong>🔄 自動斷線回退 (Failover)：</strong> 若遠端 API 金鑰額度用罄或連線逾時，系統自動安全切換至地端 Ollama 執行，確保實驗作業不中斷。</li>
          </ul>
        </div>
        <h3 style="margin:0 0 12px;font-size:16px;color:#0f172a;display:flex;align-items:center;gap:8px;">
          <span>📊 分流 B：科學數據與 CSV 沙盒分析（混合分流設定）</span>
        </h3>',
    ];

    $form['section_llm']['grid_b'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-2']],
    ];

    $form['section_llm']['grid_b']['sandbox_codegen_mode'] = [
      '#type' => 'select',
      '#title' => $this->t('沙盒代碼生成模式 (Sandbox Codegen Mode)'),
      '#options' => [
        'remote' => '🌐 遠端雲端大模型 (Remote Cloud Model - 推薦，精準統計檢定與 Plotly)',
        'local' => '🔒 地端離線模型 (Local Offline Ollama - 純內網無外網環境)',
      ],
      '#default_value' => $codegen_mode,
      '#description' => $this->t('切換為「遠端」時，僅傳送去識別化欄位結構以生成 Python 腳本，實際運算與圖表產出一律在地端隔離沙盒進行。'),
    ];

    $form['section_llm']['grid_b']['sandbox_remote_preset'] = [
      '#type' => 'select',
      '#title' => $this->t('雲端服務快速預設 (Cloud Provider Preset)'),
      '#options' => [
        'gemini' => 'Google Gemini (推薦: gemini-1.5-pro / gemini-2.0-flash)',
        'openai' => 'OpenAI (GPT-4o / GPT-4o-mini)',
        'groq' => 'Groq (超高速推論: Llama 3.3 70B)',
        'deepseek' => 'DeepSeek (DeepSeek-V3 / deepseek-chat)',
        'custom' => '自訂 OpenAI 相容服務 (vLLM / LiteLLM / 院所自建 GPU Gateway)',
      ],
      '#default_value' => $remote_preset,
      '#description' => $this->t('選擇服務後將自動填入建議的端點與模型名稱。'),
    ];

    $form['section_llm']['grid_b']['sandbox_remote_endpoint'] = [
      '#type' => 'textfield',
      '#title' => $this->t('遠端 API 基礎端點 (Remote Base URL)'),
      '#default_value' => $remote_endpoint,
      '#description' => $this->t('相容 OpenAI /chat/completions 格式之 Base URL。例如：<code>https://generativelanguage.googleapis.com/v1beta/openai</code> 或 <code>https://api.openai.com/v1</code>'),
    ];

    $form['section_llm']['grid_b']['sandbox_remote_api_key'] = [
      '#type' => 'password',
      '#title' => $this->t('遠端 API 金鑰 (Remote API Key / Bearer Token)'),
      '#default_value' => $remote_api_key,
      '#description' => ($remote_api_key !== '') ? $this->t('● 已儲存有效 API 金鑰（如無需變更請留空）。') : $this->t('請貼上 Google AI Studio、OpenAI 或 Groq 發行之 API Key。'),
    ];

    $form['section_llm']['grid_b']['sandbox_remote_model'] = [
      '#type' => 'textfield',
      '#title' => $this->t('遠端模型名稱 (Remote Model ID)'),
      '#default_value' => $remote_model,
      '#description' => $this->t('例如：gemini-1.5-pro、gpt-4o、llama-3.3-70b-versatile、deepseek-chat'),
    ];

    $form['section_llm']['grid_b']['sandbox_local_endpoint'] = [
      '#type' => 'textfield',
      '#title' => $this->t('地端 Docker 沙盒執行端點 (Local Sandbox Daemon URL)'),
      '#default_value' => $sandbox_config->get('endpoint') ?: 'http://172.17.0.1:8787',
      '#disabled' => TRUE,
      '#description' => $this->t('地端 MicroVM 沙盒常駐服務位址（由系統自動管理，具備 --network=none 斷網隔離保證）。'),
    ];

    $form['section_llm']['route_b_actions'] = [
      '#type' => 'actions',
      'save_sandbox_hybrid' => [
        '#type' => 'submit',
        '#value' => '💾 ' . $this->t('儲存分流 B (沙盒混合分流) 設定'),
        '#submit' => ['::submitSandboxHybridSettings'],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
      'test_remote_llm' => [
        '#type' => 'submit',
        '#value' => '⚡ ' . $this->t('立即測試遠端模型連線 (Test Remote Codegen API)'),
        '#submit' => ['::submitTestRemoteConnection'],
        '#attributes' => ['class' => ['eln-qs-btn-secondary']],
      ],
    ];

    $remote_test_result = $form_state->get('remote_test_result');
    if (is_array($remote_test_result)) {
      $form['section_llm']['#open'] = TRUE;
      $is_ok = !empty($remote_test_result['ok']);
      $bg = $is_ok ? '#f0fdfa' : '#fef2f2';
      $bd = $is_ok ? '#14b8a6' : '#ef4444';
      $tx = $is_ok ? '#0f766e' : '#b91c1c';
      $form['section_llm']['remote_test_result_box'] = [
        '#type' => 'inline_template',
        '#template' => '
          <div style="margin-top:14px;padding:12px 16px;border-radius:10px;background:{{ bg }};border:1.5px solid {{ bd }};color:{{ tx }};font-size:14px;font-weight:600;line-height:1.5;">
            {{ message }}
          </div>
        ',
        '#context' => [
          'bg' => $bg,
          'bd' => $bd,
          'tx' => $tx,
          'message' => $remote_test_result['message'],
        ],
      ];
    }

    // =========================================================================
    // SECTION 3: Create User with Proper Privilege
    // =========================================================================
    $form['section_users'] = [
      '#type' => 'details',
      '#title' => '👥 3. ' . $this->t('Create User with Proper Privilege（快速建立成員與權限設定）'),
      '#open' => ($active_section === 'users' || $active_section === 'all'),
      '#attributes' => ['id' => 'section-users', 'class' => ['eln-qs-card']],
    ];

    $form['section_users']['create_box'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-subbox']],
      'heading' => [
        '#markup' => '<h3 class="eln-qs-subheading">➕ ' . $this->t('快速新增實驗室成員帳號') . '</h3>',
      ],
    ];

    $form['section_users']['create_box']['grid'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-3']],
    ];

    $form['section_users']['create_box']['grid']['new_username'] = [
      '#type' => 'textfield',
      '#title' => $this->t('登入帳號 (Username)'),
      '#placeholder' => 'e.g., researcher01',
    ];

    $form['section_users']['create_box']['grid']['new_user_mail'] = [
      '#type' => 'email',
      '#title' => $this->t('電子郵件 (Email)'),
      '#placeholder' => 'researcher@lab.org',
    ];

    $form['section_users']['create_box']['grid']['new_user_pass'] = [
      '#type' => 'password',
      '#title' => $this->t('初始登入密碼 (Password)'),
      '#description' => $this->t('設定後成員可立即使用此密碼登入。'),
    ];

    $form['section_users']['create_box']['grid']['new_user_fullname'] = [
      '#type' => 'textfield',
      '#title' => $this->t('真實姓名 / 顯示名稱 (Full Name)'),
      '#placeholder' => 'e.g., 王小明 (Ming Wang)',
    ];

    $form['section_users']['create_box']['grid']['new_user_affiliation'] = [
      '#type' => 'textfield',
      '#title' => $this->t('所屬組別 / 職稱 (Affiliation / Title)'),
      '#placeholder' => 'e.g., 博士後研究員 / 碩士生',
    ];

    $role_options = [
      'lab_member' => $this->t('🔬 實驗室成員 (Lab Member) — 可讀寫授權筆記本、發問 AI 助手、上傳實驗數據'),
      'project_leader' => $this->t('⭐ 計畫主持人 (Project Leader) — 可管理專題筆記本權限、審閱與管理成員貼文'),
      'content_editor' => $this->t('📝 內容編輯 (Content Editor) — 可發布首頁公告、日曆活動與相簿'),
      'property_supplies' => $this->t('📦 資產與耗材管理 (Property & Supplies) — 可管理實驗室儀器與耗材紀錄'),
      'administrator' => $this->t('🛡️ 系統管理員 (Administrator) — 完整系統設定、使用者管理與備份還原權限'),
    ];

    $form['section_users']['create_box']['new_user_roles'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('指派角色與權限 (Assign Privileges)'),
      '#options' => $role_options,
      '#default_value' => ['lab_member'],
    ];

    // Load top-level or active forum notebooks so the admin can immediately grant access.
    $forum_terms = $this->entityTypeManager()->getStorage('taxonomy_term')->loadTree('forums', 0, 2, FALSE);
    $notebook_options = [];
    foreach ($forum_terms as $term) {
      $prefix = str_repeat('— ', (int) $term->depth);
      $notebook_options[$term->tid] = $prefix . $term->name;
    }

    if (!empty($notebook_options)) {
      $form['section_users']['create_box']['assign_notebooks'] = [
        '#type' => 'select',
        '#title' => $this->t('同時加入專題筆記本成員名單 (Optional: Grant Notebook Access)'),
        '#options' => $notebook_options,
        '#multiple' => TRUE,
        '#size' => 5,
        '#description' => $this->t('按住 Ctrl / Cmd 可多選要開放給此成員存取的實驗筆記本。'),
      ];
    }

    $form['section_users']['create_box']['actions'] = [
      '#type' => 'actions',
      'create_user' => [
        '#type' => 'submit',
        '#value' => '👤 ' . $this->t('立即建立使用者並授予權限'),
        '#submit' => ['::submitCreateUser'],
        '#limit_validation_errors' => [['new_username'], ['new_user_mail'], ['new_user_pass'], ['new_user_fullname'], ['new_user_affiliation'], ['new_user_roles'], ['assign_notebooks']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
      'manage_all_users' => [
        '#type' => 'link',
        '#title' => '👥 ' . $this->t('前往完整使用者清單 (/admin/people)'),
        '#url' => Url::fromUserInput('/admin/people'),
        '#attributes' => ['class' => ['eln-qs-btn', 'eln-qs-btn--ghost']],
      ],
      'manage_permissions' => [
        '#type' => 'link',
        '#title' => '🔐 ' . $this->t('角色權限矩陣設定 (/admin/people/permissions)'),
        '#url' => Url::fromUserInput('/admin/people/permissions'),
        '#attributes' => ['class' => ['eln-qs-btn', 'eln-qs-btn--ghost']],
      ],
    ];

    // Recent Users Table.
    $uids = $this->entityTypeManager()->getStorage('user')->getQuery()
      ->accessCheck(FALSE)
      ->condition('uid', 0, '>')
      ->sort('created', 'DESC')
      ->range(0, 10)
      ->execute();
    $users = $this->entityTypeManager()->getStorage('user')->loadMultiple($uids);

    $user_rows = [];
    foreach ($users as $u) {
      $roles = array_diff($u->getRoles(), ['authenticated']);
      $fullname = ($u->hasField('field_account_name') && !$u->get('field_account_name')->isEmpty())
        ? $u->get('field_account_name')->value
        : '—';
      $user_rows[] = [
        $u->id(),
        $u->getAccountName(),
        $fullname,
        $u->getEmail() ?: '—',
        !empty($roles) ? implode(', ', $roles) : 'authenticated',
        $u->isActive() ? '🟢 啟用' : '⚪ 停用',
        [
          'data' => [
            '#markup' => sprintf(
              '<a href="/user/%d/edit" class="eln-qs-table-action">✏️ %s</a>',
              (int) $u->id(),
              $this->t('編輯權限')
            ),
          ],
        ],
      ];
    }

    $form['section_users']['recent_users'] = [
      '#type' => 'table',
      '#caption' => $this->t('最近建立 / 活躍的實驗室成員（顯示最新 10 筆）'),
      '#header' => [
        'UID',
        $this->t('帳號'),
        $this->t('姓名'),
        $this->t('Email'),
        $this->t('角色權限 (Roles)'),
        $this->t('狀態'),
        $this->t('操作'),
      ],
      '#rows' => $user_rows,
      '#empty' => $this->t('尚無使用者資料。'),
    ];

    // =========================================================================
    // SECTION 4: Content Create / Manage
    // =========================================================================
    $form['section_content'] = [
      '#type' => 'details',
      '#title' => '📝 4. ' . $this->t('Content Create / Manage（實驗筆記本與內容快速建立與管理）'),
      '#open' => ($active_section === 'content' || $active_section === 'all'),
      '#attributes' => ['id' => 'section-content', 'class' => ['eln-qs-card']],
    ];

    $form['section_content']['quick_links'] = [
      '#markup' => '
        <div class="eln-qs-action-cards">
          <a href="/node/add/forum" class="eln-qs-action-card">
            <span class="eln-qs-action-icon">🧪</span>
            <div>
              <strong>' . $this->t('新增實驗紀錄 (Lab Note)') . '</strong>
              <small>' . $this->t('撰寫實驗步驟、數據、圖表並歸檔至筆記本') . '</small>
            </div>
          </a>
          <a href="/forum" class="eln-qs-action-card">
            <span class="eln-qs-action-icon">📓</span>
            <div>
              <strong>' . $this->t('瀏覽實驗筆記本 (Notebook Hub)') . '</strong>
              <small>' . $this->t('Gemini Notebook 風格卡片檢視所有研究專題') . '</small>
            </div>
          </a>
          <a href="/admin/content" class="eln-qs-action-card">
            <span class="eln-qs-action-icon">🗂️</span>
            <div>
              <strong>' . $this->t('全部內容管理 (/admin/content)') . '</strong>
              <small>' . $this->t('批次篩選、發布、編輯或刪除全站文章與實驗紀錄') . '</small>
            </div>
          </a>
          <a href="/admin/structure/forum" class="eln-qs-action-card">
            <span class="eln-qs-action-icon">🏗️</span>
            <div>
              <strong>' . $this->t('筆記本分類架構管理') . '</strong>
              <small>' . $this->t('調整筆記本層級、排序與專題成員授權') . '</small>
            </div>
          </a>
        </div>
      ',
    ];

    // Inline Quick Create Notebook (Forum Term)
    $form['section_content']['new_notebook_box'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-subbox']],
      'heading' => [
        '#markup' => '<h3 class="eln-qs-subheading">📁 ' . $this->t('快速新增實驗筆記本 (Create New Notebook / Forum Category)') . '</h3>',
      ],
      'grid' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['eln-qs-grid-3']],
        'notebook_name' => [
          '#type' => 'textfield',
          '#title' => $this->t('新筆記本名稱 (Notebook Title)'),
          '#placeholder' => 'e.g., CRISPR 基因編輯實驗專案',
        ],
        'notebook_desc' => [
          '#type' => 'textfield',
          '#title' => $this->t('筆記本簡介 (Short Description)'),
          '#placeholder' => 'e.g., 記錄導向 RNA 設計與轉染效率分析',
        ],
        'notebook_parent' => [
          '#type' => 'select',
          '#title' => $this->t('上層分類 (Parent Category)'),
          '#options' => [0 => $this->t('— 頂層筆記本 (Root) —')] + $notebook_options,
          '#default_value' => 0,
        ],
      ],
      'actions' => [
        '#type' => 'actions',
        'create_notebook' => [
          '#type' => 'submit',
          '#value' => '➕ ' . $this->t('建立新筆記本分類'),
          '#submit' => ['::submitCreateNotebook'],
          '#limit_validation_errors' => [['notebook_name'], ['notebook_desc'], ['notebook_parent']],
          '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
        ],
      ],
    ];

    // Recent Nodes Table.
    $nids = $this->entityTypeManager()->getStorage('node')->getQuery()
      ->accessCheck(FALSE)
      ->sort('changed', 'DESC')
      ->range(0, 10)
      ->execute();
    $nodes = $this->entityTypeManager()->getStorage('node')->loadMultiple($nids);

    $node_rows = [];
    foreach ($nodes as $node) {
      $notebook_label = '—';
      if ($node->hasField('taxonomy_forums') && !$node->get('taxonomy_forums')->isEmpty() && $node->get('taxonomy_forums')->entity) {
        $notebook_label = $node->get('taxonomy_forums')->entity->label();
      }
      $node_rows[] = [
        $node->id(),
        [
          'data' => [
            '#markup' => sprintf(
              '<a href="%s"><strong>%s</strong></a>',
              $node->toUrl()->toString(),
              htmlspecialchars((string) $node->label())
            ),
          ],
        ],
        $notebook_label,
        $node->getOwner() ? $node->getOwner()->getDisplayName() : '—',
        \Drupal::service('date.formatter')->format($node->getChangedTime(), 'short'),
        $node->isPublished() ? '🟢 已發布' : '🟡 草稿',
        [
          'data' => [
            '#markup' => sprintf(
              '<a href="/node/%d/edit" class="eln-qs-table-action">✏️ %s</a> &nbsp; <a href="/node/%d/delete" class="eln-qs-table-action eln-qs-table-action--danger">🗑️ %s</a>',
              (int) $node->id(),
              $this->t('編輯'),
              (int) $node->id(),
              $this->t('刪除')
            ),
          ],
        ],
      ];
    }

    $form['section_content']['recent_nodes'] = [
      '#type' => 'table',
      '#caption' => $this->t('最近更新的實驗紀錄與內容（最新 10 筆）'),
      '#header' => [
        'NID',
        $this->t('標題'),
        $this->t('所屬筆記本'),
        $this->t('作者'),
        $this->t('最後更新'),
        $this->t('狀態'),
        $this->t('快速操作'),
      ],
      '#rows' => $node_rows,
      '#empty' => $this->t('目前尚無實驗紀錄。'),
    ];

    // =========================================================================
    // SECTION 5: Whole System Backup / Restore / Transfer
    // =========================================================================
    $form['section_backup'] = [
      '#type' => 'details',
      '#title' => '💾 5. ' . $this->t('Whole System Backup / Restore / Transfer（全系統備份、還原與異機遷移）'),
      '#open' => ($active_section === 'backup' || $active_section === 'all'),
      '#attributes' => ['id' => 'section-backup', 'class' => ['eln-qs-card']],
    ];

    $form['section_backup']['backup_box'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-subbox']],
      'heading' => [
        '#markup' => '<h3 class="eln-qs-subheading">📦 ' . $this->t('一鍵建立全系統快照備份 (Database & Active Configuration)') . '</h3>',
      ],
      'backup_tag' => [
        '#type' => 'textfield',
        '#title' => $this->t('備份標籤備註 (Optional Label)'),
        '#placeholder' => 'e.g., milestone_20261118',
        '#maxlength' => 40,
      ],
      'actions' => [
        '#type' => 'actions',
        'create_db_backup' => [
          '#type' => 'submit',
          '#value' => '🗄️ ' . $this->t('立即建立完整資料庫備份 (.sql.gz)'),
          '#submit' => ['::submitCreateDatabaseBackup'],
          '#limit_validation_errors' => [['backup_tag']],
          '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
        ],
        'create_config_backup' => [
          '#type' => 'submit',
          '#value' => '⚙️ ' . $this->t('匯出全站系統設定檔 (.tar.gz)'),
          '#submit' => ['::submitCreateConfigBackup'],
          '#limit_validation_errors' => [['backup_tag']],
          '#attributes' => ['class' => ['eln-qs-btn-secondary']],
        ],
      ],
    ];

    // List available backups in /var/www/html/private/backups
    $backup_dir = dirname(DRUPAL_ROOT) . '/private/backups';
    $backup_rows = [];
    $backup_options = [];
    if (is_dir($backup_dir)) {
      $files = glob($backup_dir . '/*.{sql,sql.gz,tar.gz}', GLOB_BRACE) ?: [];
      usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));
      foreach ($files as $file) {
        $fname = basename($file);
        $size_mb = number_format(filesize($file) / 1048576, 2) . ' MB';
        $mtime = date('Y-m-d H:i:s', (int) filemtime($file));
        $dl_url = Url::fromRoute('eln_ai_config.backup_download', ['filename' => $fname])->toString();
        if (str_ends_with($fname, '.sql') || str_ends_with($fname, '.sql.gz')) {
          $backup_options[$fname] = $fname . ' (' . $size_mb . ', ' . $mtime . ')';
        }
        $backup_rows[] = [
          $fname,
          $size_mb,
          $mtime,
          [
            'data' => [
              '#markup' => sprintf(
                '<a href="%s" class="eln-qs-table-action">⬇️ %s</a>',
                $dl_url,
                $this->t('下載備份檔')
              ),
            ],
          ],
        ];
      }
    }

    $form['section_backup']['backups_table'] = [
      '#type' => 'table',
      '#caption' => $this->t('伺服器現有備份檔案清單（儲存於 private/backups）'),
      '#header' => [
        $this->t('檔案名稱'),
        $this->t('檔案大小'),
        $this->t('建立時間'),
        $this->t('下載 / 遷移'),
      ],
      '#rows' => $backup_rows,
      '#empty' => $this->t('目前尚無快照備份，請點擊上方「立即建立完整資料庫備份」產生第一份系統備份。'),
    ];

    // Restore from existing snapshot
    if (!empty($backup_options)) {
      $form['section_backup']['restore_box'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['eln-qs-subbox']],
        'heading' => [
          '#markup' => '<h3 class="eln-qs-subheading">🔄 ' . $this->t('從備份快照還原系統資料庫 (Restore System State)') . '</h3>',
        ],
        'restore_filename' => [
          '#type' => 'select',
          '#title' => $this->t('選擇要還原的資料庫備份檔'),
          '#options' => $backup_options,
        ],
        'confirm_restore' => [
          '#type' => 'checkbox',
          '#title' => $this->t('我了解還原將會以此備份覆寫目前的資料庫內容'),
        ],
        'actions' => [
          '#type' => 'actions',
          'restore_db' => [
            '#type' => 'submit',
            '#value' => '🔄 ' . $this->t('執行資料庫還原'),
            '#submit' => ['::submitRestoreDatabaseBackup'],
            '#limit_validation_errors' => [['restore_filename'], ['confirm_restore']],
            '#attributes' => ['class' => ['eln-qs-btn-secondary']],
          ],
        ],
      ];
    }

    // Whole System Transfer / Migration Reference
    $form['section_backup']['transfer_guide'] = [
      '#type' => 'details',
      '#title' => '🚚 ' . $this->t('全系統異機遷移指南 (Whole System Transfer & Migration Commands)'),
      '#open' => FALSE,
      'guide' => [
        '#markup' => '
          <div class="eln-qs-transfer-guide">
            <p>' . $this->t('若需將整套 AiELN 系統（含容器環境、資料庫、實驗附檔與 AI 設定）遷移至新伺服器，可直接使用上方下載的備份檔或執行以下標準指令：') . '</p>
            <pre><code># 1. 匯出容器映像檔與資料庫備份
docker exec eln-system mysqldump -u root drupal | gzip > aieln_db_backup.sql.gz
docker commit eln-system eln-all-in-one:transfer
docker save eln-all-in-one:transfer | gzip > aieln_container_image.tar.gz

# 2. 在新伺服器載入並啟動服務
gunzip -c aieln_container_image.tar.gz | docker load
docker compose -f llm-service/docker-compose.yml up -d</code></pre>
          </div>
        ',
      ],
    ];

    // =========================================================================
    // SECTION 6: Email / Gmail SMTP Notification Server
    // =========================================================================
    $mail_cfg = $this->config('eln_ai_config.mail');
    $pm_cfg = $this->config('private_message.settings');
    $has_saved_pass = !empty($mail_cfg->get('password'));

    $form['section_mail'] = [
      '#type' => 'details',
      '#title' => '📧 6. ' . $this->t('Email / Gmail SMTP Notification Server（寄信與通知伺服器設定）'),
      '#open' => ($active_section === 'mail' || $active_section === 'all'),
      '#attributes' => ['id' => 'section-mail', 'class' => ['eln-qs-card']],
    ];

    $form['section_mail']['gmail_guide'] = [
      '#markup' => '
        <div class="eln-qs-subbox" style="background:#f0fdfa;border:1px solid #99f6e4;margin-bottom:16px;">
          <p style="margin:0 0 6px;font-weight:700;color:#0f766e;">📌 ' . $this->t('建議為本實驗室 ELN 申請一個專用 Gmail 帳號來寄送通知（貼文分享、站內訊息、密碼重設）') . '</p>
          <ol style="margin:0;padding-left:20px;font-size:13.5px;color:#334155;line-height:1.6;">
            <li>' . $this->t('登入該專用 Gmail 的 Google 帳戶 → <strong>安全性 (Security)</strong> → 開啟 <strong>兩步驟驗證 (2-Step Verification)</strong>。') . '</li>
            <li>' . $this->t('進入 <strong>應用程式密碼 (App passwords)</strong>，輸入名稱如 <code>AiELN</code>，取得一組 16 碼密碼（不含空格）。') . '</li>
            <li>' . $this->t('將 Gmail 帳號與 16 碼應用程式密碼填入下方欄位（預設已套用 Gmail <code>smtp.gmail.com:587</code> STARTTLS），儲存後點「寄送測試信」即可驗證。') . '</li>
          </ol>
        </div>
      ',
    ];

    $form['section_mail']['smtp_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('啟用 Gmail / SMTP 寄信伺服器 (Enable SMTP Mailer)'),
      '#default_value' => (bool) ($mail_cfg->get('enabled') ?? FALSE),
    ];

    $form['section_mail']['pm_email_notify'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('開啟「站內訊息 / 貼文分享」同步寄送 Email 通知 (Enable Private Message Email Notifications)'),
      '#default_value' => (bool) ($pm_cfg->get('enable_notifications') ?? FALSE),
    ];

    $form['section_mail']['grid'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-2']],
    ];

    $form['section_mail']['grid']['smtp_host'] = [
      '#type' => 'textfield',
      '#title' => $this->t('SMTP 伺服器位址 (SMTP Host)'),
      '#default_value' => $mail_cfg->get('host') ?: 'smtp.gmail.com',
      '#placeholder' => 'smtp.gmail.com',
    ];

    $form['section_mail']['grid']['smtp_port'] = [
      '#type' => 'number',
      '#title' => $this->t('SMTP 連接埠 (Port)'),
      '#default_value' => (int) ($mail_cfg->get('port') ?: 587),
    ];

    $form['section_mail']['grid']['smtp_encryption'] = [
      '#type' => 'select',
      '#title' => $this->t('加密協定 (Encryption)'),
      '#options' => [
        'tls' => 'TLS / STARTTLS (Port 587 — Gmail 推薦)',
        'ssl' => 'SSL (Port 465)',
      ],
      '#default_value' => $mail_cfg->get('encryption') ?: 'tls',
    ];

    $form['section_mail']['grid']['smtp_from_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('寄件者顯示名稱 (From Name)'),
      '#default_value' => $mail_cfg->get('from_name') ?: 'AiELN Lab Notification',
    ];

    $form['section_mail']['grid']['smtp_username'] = [
      '#type' => 'email',
      '#title' => $this->t('專用 Gmail / SMTP 帳號 (Sender Email)'),
      '#default_value' => $mail_cfg->get('username') ?: '',
      '#placeholder' => 'yourlab.aieln@gmail.com',
    ];

    $form['section_mail']['grid']['smtp_password'] = [
      '#type' => 'password',
      '#title' => $this->t('Google 應用程式密碼 / SMTP 密碼 (App Password)'),
      '#description' => $has_saved_pass
        ? $this->t('✅ 目前已儲存密碼；若不變更密碼請保持空白即可。')
        : $this->t('請輸入 16 碼 Google 應用程式密碼（不含空格）。'),
    ];

    $form['section_mail']['test_box'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-subbox']],
      'smtp_test_to' => [
        '#type' => 'email',
        '#title' => $this->t('測試收件者信箱 (Test Recipient Email)'),
        '#default_value' => $this->currentUser()->getEmail() ?: '',
        '#placeholder' => 'your.email@example.com',
      ],
      'actions' => [
        '#type' => 'actions',
        'save_mail' => [
          '#type' => 'submit',
          '#value' => '💾 ' . $this->t('儲存寄信伺服器設定'),
          '#submit' => ['::submitSaveMailSettings'],
          '#limit_validation_errors' => [['smtp_enabled'], ['pm_email_notify'], ['smtp_host'], ['smtp_port'], ['smtp_encryption'], ['smtp_from_name'], ['smtp_username'], ['smtp_password']],
          '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
        ],
        'send_test_mail' => [
          '#type' => 'submit',
          '#value' => '✉️ ' . $this->t('寄送測試信驗證'),
          '#submit' => ['::submitSendTestEmail'],
          '#limit_validation_errors' => [['smtp_test_to']],
          '#attributes' => ['class' => ['eln-qs-btn-secondary']],
        ],
      ],
    ];

    return $form;
  }

  /**
   * Section 1 Submit: Save Lab Basic Information & Brief.
   */
  public function submitLabInfo(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->messenger()->addError($this->t('您沒有修改系統基本資訊的權限。'));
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

    $this->messenger()->addStatus($this->t('已成功更新實驗室基本資訊與簡介！'));
  }

  /**
   * Section 2 Submit: Save LLM Provider & Model Selection.
   */
  public function submitLlmSettings(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer ai providers') && !$this->currentUser()->hasPermission('administer site configuration')) {
      $this->messenger()->addError($this->t('您沒有變更 AI 模型設定的權限。'));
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

    $this->messenger()->addStatus($this->t('已成功儲存 AI 供應商 (@provider) 與模型 (@model) 設定！', [
      '@provider' => $provider,
      '@model' => $model,
    ]));
  }

  /**
   * Section 2 Test: Live LLM connection test.
   */
  public function submitTestLlmConnection(array &$form, FormStateInterface $form_state): void {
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
      $this->messenger()->addStatus($msg);
    }
    catch (\Throwable $e) {
      $msg = (string) $this->t('❌ LLM 連線測試失敗：@err', [
        '@err' => $e->getMessage(),
      ]);
      $form_state->set('llm_test_result', ['ok' => FALSE, 'message' => $msg]);
      $form_state->setRebuild(TRUE);
      $this->messenger()->addError($msg);
    }
  }

  /**
   * Section 2 Submit: Save Route B Sandbox Hybrid Settings.
   */
  public function submitSandboxHybridSettings(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer ai providers') && !$this->currentUser()->hasPermission('administer site configuration')) {
      $this->messenger()->addError($this->t('您沒有變更 AI 模型設定的權限。'));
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
    $this->messenger()->addStatus($this->t('已成功儲存科學沙盒混合架構分流設定！目前沙盒代碼生成模式：@mode (@model)', [
      '@mode' => $mode_label,
      '@model' => ($mode === 'remote') ? $model : 'Ollama',
    ]));
  }

  /**
   * Section 2 Test: Test remote LLM connection for Route B.
   */
  public function submitTestRemoteConnection(array &$form, FormStateInterface $form_state): void {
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
      $this->messenger()->addError($msg);
      return;
    }

    if ($api_key === '') {
      $msg = (string) $this->t('❌ 請先填寫遠端 API 金鑰 (Remote API Key)。');
      $form_state->set('remote_test_result', ['ok' => FALSE, 'message' => $msg]);
      $form_state->setRebuild(TRUE);
      $this->messenger()->addError($msg);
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
      $this->messenger()->addStatus($msg);
    }
    catch (\Throwable $e) {
      $msg = (string) $this->t('❌ 遠端模型連線測試失敗：@err', [
        '@err' => $e->getMessage(),
      ]);
      $form_state->set('remote_test_result', ['ok' => FALSE, 'message' => $msg]);
      $form_state->setRebuild(TRUE);
      $this->messenger()->addError($msg);
    }
  }

  /**
   * Section 3 Submit: Create User with Proper Privilege.
   */
  public function submitCreateUser(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer users')) {
      $this->messenger()->addError($this->t('您沒有建立使用者的權限。'));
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
      $this->messenger()->addError($this->t('請填寫完整的「登入帳號」、「電子郵件」與「初始登入密碼」。'));
      return;
    }

    $existing = $this->entityTypeManager()->getStorage('user')->loadByProperties(['name' => $username]);
    if (!empty($existing)) {
      $this->messenger()->addError($this->t('帳號名稱「@name」已存在，請使用其他名稱。', ['@name' => $username]));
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

    $this->messenger()->addStatus($this->t('✅ 已成功建立使用者「@name」(UID: @uid)，指派角色：@roles @nb', [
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
      $this->messenger()->addError($this->t('您沒有建立筆記本分類的權限。'));
      return;
    }

    $name = trim((string) $form_state->getValue('notebook_name'));
    $desc = trim((string) $form_state->getValue('notebook_desc'));
    $parent = (int) ($form_state->getValue('notebook_parent') ?: 0);

    if ($name === '') {
      $this->messenger()->addError($this->t('請輸入新筆記本名稱。'));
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

    $this->messenger()->addStatus($this->t('✅ 已成功建立實驗筆記本「@name」(TID: @tid)！', [
      '@name' => $name,
      '@tid' => $term->id(),
    ]));
  }

  /**
   * Section 5 Submit: Create Full Database Backup (.sql.gz).
   */
  public function submitCreateDatabaseBackup(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->messenger()->addError($this->t('您沒有執行系統備份的權限。'));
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
      $this->messenger()->addStatus($this->t('✅ 已成功建立全系統資料庫備份：@file (@size MB) — <a href="@url">點此立即下載</a>', [
        '@file' => $filename,
        '@size' => $size_mb,
        '@url' => $dl_url,
      ]));
    }
    else {
      $this->messenger()->addError($this->t('備份建立失敗：@out', ['@out' => implode("\n", $output)]));
    }
  }

  /**
   * Section 5 Submit: Export Active Drupal Configuration (.tar.gz).
   */
  public function submitCreateConfigBackup(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->messenger()->addError($this->t('您沒有匯出系統設定的權限。'));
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
      $this->messenger()->addStatus($this->t('✅ 已成功匯出全站系統設定壓縮包：@file — <a href="@url">點此下載</a>', [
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
      $this->messenger()->addError($this->t('您沒有執行系統還原的權限。'));
      return;
    }

    if (!$form_state->getValue('confirm_restore')) {
      $this->messenger()->addError($this->t('請先勾選「我了解還原將會以此備份覆寫目前的資料庫內容」確認框。'));
      return;
    }

    $filename = basename((string) $form_state->getValue('restore_filename'));
    $filepath = dirname(DRUPAL_ROOT) . '/private/backups/' . $filename;
    if (!is_file($filepath)) {
      $this->messenger()->addError($this->t('找不到指定的備份檔案。'));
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
      $this->messenger()->addStatus($this->t('✅ 已成功從備份檔「@file」還原系統資料庫並重整快取！', ['@file' => $filename]));
    }
    else {
      $this->messenger()->addError($this->t('還原失敗：@out', ['@out' => implode("\n", $output)]));
    }
  }

  /**
   * Section 6 Submit: Save Gmail / SMTP Mail Server Settings.
   */
  public function submitSaveMailSettings(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->messenger()->addError($this->t('您沒有修改寄信伺服器設定的權限。'));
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

    $this->messenger()->addStatus($this->t('✅ 已儲存 Gmail / SMTP 寄信伺服器設定（狀態：@state）。', [
      '@state' => $enabled ? $this->t('已啟用') : $this->t('已停用'),
    ]));
  }

  /**
   * Section 6 Submit: Send a Live Test Email via configured Gmail / SMTP.
   */
  public function submitSendTestEmail(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      return;
    }

    $to = trim((string) $form_state->getValue('smtp_test_to'));
    if ($to === '') {
      $this->messenger()->addError($this->t('請先輸入測試收件者 Email。'));
      return;
    }

    $mail_cfg = $this->config('eln_ai_config.mail');
    if (!$mail_cfg->get('enabled') || empty($mail_cfg->get('username')) || empty($mail_cfg->get('password'))) {
      $this->messenger()->addError($this->t('請先勾選「啟用 Gmail / SMTP 寄信伺服器」、填入 Gmail 帳號與應用程式密碼並點擊「儲存寄信伺服器設定」。'));
      return;
    }

    /** @var \Drupal\Core\Mail\MailManagerInterface $mail_manager */
    $mail_manager = \Drupal::service('plugin.manager.mail');
    $result = $mail_manager->mail('eln_ai_config', 'test_mail', $to, 'en', [
      'subject' => 'AiELN Gmail/SMTP Test Notification',
      'body' => "Hello!\n\nThis test email confirms that your AiELN Gmail/SMTP notification server is working properly.\n\nSent at: " . date('Y-m-d H:i:s'),
    ], NULL, TRUE);

    if (!empty($result['result'])) {
      $this->messenger()->addStatus($this->t('✅ 測試信已成功寄送至 @to！請檢查收件匣。', ['@to' => $to]));
    }
    else {
      $this->messenger()->addError($this->t('❌ 測試信寄送失敗。請確認 Gmail 帳號、16 碼應用程式密碼（非一般登入密碼）與伺服器網路連線（Port 587/465）。詳細錯誤可至 /admin/reports/dblog 檢視。'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Individual section buttons handle their own submission.
  }

}
