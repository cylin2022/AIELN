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
            <a href="#section-llm" class="eln-qs-nav-pill" data-qs-tab="llm">🤖 2. ' . $this->t('AI 模型設定 (LLM & Model)') . '</a>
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

    $form['section_llm'] = [
      '#type' => 'details',
      '#title' => '🤖 2. ' . $this->t('LLM Provider & Model Selection（AI 供應商與模型快速設定）'),
      '#open' => ($active_section === 'llm' || $active_section === 'all'),
      '#attributes' => ['id' => 'section-llm', 'class' => ['eln-qs-card']],
    ];

    $form['section_llm']['status_bar'] = [
      '#markup' => sprintf(
        '<div class="eln-qs-status-banner">
          <span>🟢 <strong>%s：</strong> <code>%s</code></span>
          <span>🧠 <strong>%s：</strong> <code>%s</code></span>
          <span>🌐 <strong>Ollama Endpoint：</strong> <code>%s:%d</code></span>
          <span>🔍 <strong>RAG Embedding：</strong> <code>%s</code></span>
          <a href="%s" class="eln-qs-inline-link">⚙️ %s →</a>
        </div>',
        $this->t('目前供應商'),
        htmlspecialchars($current_provider),
        $this->t('目前對話模型'),
        htmlspecialchars($current_model),
        htmlspecialchars($ollama_host),
        $ollama_port,
        htmlspecialchars($current_embed),
        Url::fromRoute('eln_ai_config.settings')->toString(),
        $this->t('進階 AI 金鑰與多雲供應商設定')
      ),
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
        '#value' => '💾 ' . $this->t('儲存並套用 LLM 模型設定'),
        '#submit' => ['::submitLlmSettings'],
        '#limit_validation_errors' => [['llm_provider'], ['llm_model'], ['ollama_host'], ['ollama_port'], ['embedding_model'], ['llm_temperature'], ['system_prompt']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
      'test_llm' => [
        '#type' => 'submit',
        '#value' => '🔌 ' . $this->t('立即測試 LLM 對話連線'),
        '#submit' => ['::submitTestLlmConnection'],
        '#limit_validation_errors' => [['llm_provider'], ['llm_model'], ['ollama_host'], ['ollama_port']],
        '#attributes' => ['class' => ['eln-qs-btn-secondary']],
      ],
    ];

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
      $this->messenger()->addStatus($this->t('✅ LLM 連線測試成功！(@provider / @model，延遲 @ms ms) 模型回覆：「@reply」', [
        '@provider' => $provider_id,
        '@model' => $model_id,
        '@ms' => $ms,
        '@reply' => $reply,
      ]));
    }
    catch (\Throwable $e) {
      $this->messenger()->addError($this->t('❌ LLM 連線測試失敗：@err', [
        '@err' => $e->getMessage(),
      ]));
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
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Individual section buttons handle their own submission.
  }

}
