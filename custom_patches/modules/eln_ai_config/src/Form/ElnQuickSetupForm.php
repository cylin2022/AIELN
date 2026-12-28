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
      'lab' => ['🏛️', $this->t('Lab info'), (string) ($site_config->get('name') ?: 'AiELN'), 'ok'],
      'llm' => ['🤖', $this->t('AI models'), $model_short, 'ok'],
      'users' => ['👥', $this->t('Members & permissions'), $this->formatPlural($user_count, '1 member', '@count members'), 'ok'],
      'content' => ['📝', $this->t('Notebooks & content'), $this->t('@records · @notebooks', ['@records' => $this->formatPlural($node_count, '1 record', '@count records'), '@notebooks' => $this->formatPlural(count($notebook_options), '1 notebook', '@count notebooks')]), 'ok'],
      'backup' => ['💾', $this->t('Backup & restore'), $last_backup ? $this->t('Last backup @d', ['@d' => $last_backup]) : $this->t('No backup yet'), $last_backup ? 'ok' : 'warn'],
      'mail' => ['📧', $this->t('Email notifications'), $mail_enabled ? $this->t('Enabled') : $this->t('Not enabled'), $mail_enabled ? 'ok' : 'off'],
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
      $tiles_html .= '<a href="' . htmlspecialchars($updates_url) . '" class="eln-qs-tile"><span class="eln-qs-tile-icon" aria-hidden="true">🔄</span><span class="eln-qs-tile-text"><strong>' . $this->t('System updates') . '</strong><small>' . $this->t('Check versions and updates') . '</small></span></a>';
    }

    $form['hero'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-hero']],
      'header' => [
        '#markup' => '
          <div class="eln-qs-hero-inner">
            <div>
              <h1 class="eln-qs-title">' . $this->t('Quick Setup & Management Center') . '</h1>
            </div>
            <div class="eln-qs-hero-actions">
              <a href="/forum" class="eln-qs-btn eln-qs-btn--ghost">📓 ' . $this->t('Lab notebooks') . '</a>
              <a href="/node/add/forum" class="eln-qs-btn eln-qs-btn--primary">➕ ' . $this->t('New lab record') . '</a>
            </div>
          </div>
          <nav class="eln-qs-tiles" aria-label="Quick Setup Sections">' . $tiles_html . '</nav>
        ',
      ],
    ];

    // =========================================================================
    // SECTION 1: Lab Basic Information
    // =========================================================================
    $form['section_lab'] = $this->sectionCard('lab', '🏛️', $this->t('Lab info'), $this->t('Lab details shown on the home page and given to the AI assistant as background.'), $is_open('lab'));

    $form['section_lab']['basic'] = $this->panel('🪪', $this->t('Basic details'), 'eln-qs-grid-2');
    $form['section_lab']['basic']['lab_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Lab name'),
      '#default_value' => $site_config->get('name') ?: 'AiELN',
      '#required' => TRUE,
    ];
    $form['section_lab']['basic']['lab_slogan'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Tagline'),
      '#default_value' => $site_config->get('slogan') ?: 'AI-First Electronic Lab Notebook',
    ];
    $form['section_lab']['basic']['lab_institution'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Institution / department'),
      '#default_value' => $lab_config->get('institution') ?: 'Research Laboratory',
      '#placeholder' => 'Academia Sinica',
    ];
    $form['section_lab']['basic']['lab_pi'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Principal investigator (PI)'),
      '#default_value' => $lab_config->get('pi_name') ?: '',
      '#placeholder' => 'Prof. C.Y. Lin',
    ];

    $form['section_lab']['contact'] = $this->panel('📮', $this->t('Contact'), 'eln-qs-grid-2');
    $form['section_lab']['contact']['lab_mail'] = [
      '#type' => 'email',
      '#title' => $this->t('Contact email'),
      '#default_value' => $site_config->get('mail') ?: 'admin@example.com',
    ];
    $form['section_lab']['contact']['lab_website'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Website'),
      '#default_value' => $lab_config->get('website') ?: '',
      '#placeholder' => 'https://',
    ];

    $form['section_lab']['brief'] = $this->panel('📄', $this->t('Lab introduction'));
    $form['section_lab']['brief']['lab_brief'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Research focus and introduction'),
      '#title_display' => 'invisible',
      '#rows' => 4,
      '#default_value' => $lab_config->get('brief') ?: (string) $this->t('Our lab uses AiELN, an AI-first electronic lab notebook that combines large language models (LLMs) with retrieval-augmented search to manage experimental data, project notebooks and literature in one place.'),
    ];
    $form['section_lab']['brief']['show_brief_on_forum'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show the introduction banner on the notebook home page'),
      '#default_value' => $lab_config->get('show_brief_on_forum') ?? FALSE,
      '#wrapper_attributes' => ['class' => ['eln-qs-switch']],
    ];

    $idle_timeout_default = \Drupal\eln_ai_config\EventSubscriber\IdleAutoLogoutSubscriber::getTimeoutMinutes();
    $form['section_lab']['security'] = $this->panel('🔒', $this->t('Session security'));
    $form['section_lab']['security']['idle_timeout_minutes'] = [
      '#type' => 'select',
      '#title' => $this->t('Idle auto-logout timeout'),
      '#description' => $this->t('Automatically logs out inactive accounts after the chosen idle period (with a 60-second countdown prompt).'),
      '#options' => [
        5 => $this->t('@n minutes', ['@n' => 5]),
        10 => $this->t('@n minutes (recommended)', ['@n' => 10]),
        15 => $this->t('@n minutes', ['@n' => 15]),
        30 => $this->t('@n minutes', ['@n' => 30]),
        60 => $this->t('@n minutes', ['@n' => 60]),
        120 => $this->t('@n minutes', ['@n' => 120]),
        0 => $this->t('Disabled'),
      ],
      '#default_value' => $idle_timeout_default,
    ];

    $form['section_lab']['actions'] = [
      '#type' => 'actions',
      'save_lab' => [
        '#type' => 'submit',
        '#value' => '💾 ' . $this->t('Save'),
        '#submit' => ['::submitLabInfo'],
        '#limit_validation_errors' => [['lab_name'], ['lab_slogan'], ['lab_institution'], ['lab_pi'], ['lab_mail'], ['lab_website'], ['lab_brief'], ['show_brief_on_forum'], ['idle_timeout_minutes']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
    ];

    // =========================================================================
    // SECTION 2: Hybrid AI routing
    // =========================================================================
    $available_models = [
      'llama3_1_8b' => (string) $this->t('@model (fast, recommended)', ['@model' => 'llama3.1:8b']),
      'llama3_1_70b' => (string) $this->t('@model (deep reasoning)', ['@model' => 'llama3.1:70b']),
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

    $form['section_llm'] = $this->sectionCard('llm', '🤖', $this->t('AI models'), $this->t('Configure chat search and data analysis separately.'), $is_open('llm'));

    // ---- Route A ----
    $form['section_llm']['route_a'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-route-panel', 'eln-qs-route-panel--a'], 'id' => 'eln-qs-route-a'],
      'head' => [
        '#markup' => '<div class="eln-qs-route-head"><span class="eln-qs-route-tag">A</span><div><h3>' . $this->t('Chat and notebook search') . '</h3><p>' . $this->t('Choose the models used for questions and notebook search.') . '</p></div></div>',
      ],
    ];
    $form['section_llm']['route_a']['grid'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-3']],
    ];
    $form['section_llm']['route_a']['grid']['llm_provider'] = [
      '#type' => 'select',
      '#title' => '☁️ ' . $this->t('Provider'),
      '#options' => [
        'ollama' => (string) $this->t('@provider (local / LAN)', ['@provider' => 'Ollama']),
        'openai' => 'OpenAI / vLLM',
        'litellm' => 'LiteLLM Proxy',
        'gemini' => 'Google Gemini',
        'anthropic' => 'Anthropic Claude',
      ],
      '#default_value' => $current_provider ?: 'ollama',
    ];
    $form['section_llm']['route_a']['grid']['llm_model'] = [
      '#type' => 'select',
      '#title' => '🧠 ' . $this->t('Chat model'),
      '#options' => $available_models,
      '#default_value' => isset($available_models[$current_model]) ? $current_model : array_key_first($available_models),
    ];
    $form['section_llm']['route_a']['grid']['embedding_model'] = [
      '#type' => 'select',
      '#title' => '🔎 ' . $this->t('Search embedding model'),
      '#options' => [
        'nomic-embed-text:latest' => (string) $this->t('@model (default)', ['@model' => 'nomic-embed-text']),
        'bge-m3:latest' => (string) $this->t('@model (multilingual)', ['@model' => 'bge-m3']),
      ],
      '#default_value' => $current_embed ?: 'nomic-embed-text:latest',
    ];
    $form['section_llm']['route_a']['grid']['ollama_host'] = [
      '#type' => 'textfield',
      '#title' => '🖥️ ' . $this->t('Ollama host'),
      '#default_value' => $ollama_host,
      '#placeholder' => 'http://192.168.81.6',
    ];
    $form['section_llm']['route_a']['grid']['ollama_port'] = [
      '#type' => 'number',
      '#title' => '🔌 ' . $this->t('Port'),
      '#default_value' => $ollama_port,
      '#min' => 1,
      '#max' => 65535,
    ];
    $form['section_llm']['route_a']['grid']['llm_temperature'] = [
      '#type' => 'number',
      '#title' => '🌡️ ' . $this->t('Creativity (temperature)'),
      '#step' => 0.1,
      '#min' => 0,
      '#max' => 2,
      '#default_value' => $assistant ? ($assistant->get('llm_configuration')['temperature'] ?? 0.7) : 0.7,
      '#description' => $this->t('0 = stable and precise; higher values vary more'),
    ];

    $agent_cfg = $this->configFactory()->get('ai_agents.ai_agent.agent');
    $form['section_llm']['route_a']['advanced'] = [
      '#type' => 'details',
      '#title' => '⚙️ ' . $this->t('Advanced: AI assistant system prompt'),
      '#open' => FALSE,
      '#attributes' => ['class' => ['eln-qs-advanced']],
      'system_prompt' => [
        '#type' => 'textarea',
        '#title' => $this->t('System prompt'),
        '#title_display' => 'invisible',
        '#rows' => 3,
        '#default_value' => $agent_cfg->get('system_prompt') ?: 'You are the AiELN intelligent laboratory assistant. Help researchers with experimental records, scientific questions, data analysis, and lab notebook search.',
      ],
    ];

    foreach (['embedding_model', 'ollama_host', 'ollama_port', 'llm_temperature'] as $field) {
      $form['section_llm']['route_a']['advanced'][$field] = $form['section_llm']['route_a']['grid'][$field];
      unset($form['section_llm']['route_a']['grid'][$field]);
    }
    $form['section_llm']['route_a']['advanced']['#title'] = $this->t('Advanced: host, search and prompt');

    $form['section_llm']['route_a']['actions'] = [
      '#type' => 'actions',
      'save_llm' => [
        '#type' => 'submit',
        '#value' => '💾 ' . $this->t('Save chat settings'),
        '#submit' => ['::submitLlmSettings'],
        '#limit_validation_errors' => [['llm_provider'], ['llm_model'], ['ollama_host'], ['ollama_port'], ['embedding_model'], ['llm_temperature'], ['system_prompt']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
      'test_llm' => [
        '#name' => 'test_llm',
        '#type' => 'submit',
        '#value' => '🔌 ' . $this->t('Test connection'),
        '#submit' => ['::submitTestLlmConnection'],
        '#limit_validation_errors' => [['llm_provider'], ['llm_model'], ['ollama_host'], ['ollama_port']],
        '#attributes' => ['class' => ['eln-qs-btn-secondary'], 'title' => $this->t('Send one sentence to the model to check that it replies')],
        '#ajax' => [
          'callback' => '::ajaxLlmTestResult',
          'wrapper' => 'eln-qs-llm-test-result',
          'progress' => ['type' => 'throbber', 'message' => $this->t('Testing… the first connection can take over 30 seconds')],
        ],
      ],
    ];
    $form['section_llm']['route_a']['actions']['save_llm']['#attributes']['title'] = $this->t('Save provider, model and host settings');
    $form['section_llm']['route_a']['actions']['test_result'] = $this->resultWrapper('eln-qs-llm-test-result', $form_state->get('llm_test_result'));

    // ---- Route B ----
    $form['section_llm']['route_b'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-route-panel', 'eln-qs-route-panel--b'], 'id' => 'eln-qs-route-b'],
      'head' => [
        '#markup' => '<div class="eln-qs-route-head"><span class="eln-qs-route-tag">B</span><div><h3>' . $this->t('Data analysis (CSV)') . '</h3><p>' . $this->t('A model writes the code; the analysis runs in a local sandbox.') . '</p></div></div>',
      ],
    ];

    $form['section_llm']['route_b']['sandbox_codegen_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Which model writes the analysis code?'),
      '#options' => [
        'remote' => '<span class="eln-qs-opt-icon">🌐</span><strong>' . $this->t('Cloud model') . '</strong><small>' . $this->t('Better statistics and plots (recommended)') . '</small>',
        'local' => '<span class="eln-qs-opt-icon">🔒</span><strong>' . $this->t('Local model') . '</strong><small>' . $this->t('Never connects out; suited to confidential projects') . '</small>',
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
      '#title' => '☁️ ' . $this->t('Cloud service'),
      '#options' => [
        'gemini' => 'Google Gemini',
        'openai' => 'OpenAI',
        'groq' => 'Groq',
        'deepseek' => 'DeepSeek',
        'custom' => $this->t('Custom (OpenAI-compatible)'),
      ],
      '#default_value' => $remote_preset,
      '#description' => $this->t('Fills in the endpoint and model automatically'),
    ];
    $form['section_llm']['route_b']['remote']['sandbox_remote_model'] = [
      '#type' => 'textfield',
      '#title' => '🧠 ' . $this->t('Model name'),
      '#default_value' => $remote_model,
      '#placeholder' => 'gemini-1.5-pro',
    ];
    $form['section_llm']['route_b']['remote']['sandbox_remote_endpoint'] = [
      '#type' => 'textfield',
      '#title' => '🔗 ' . $this->t('API endpoint'),
      '#default_value' => $remote_endpoint,
      '#placeholder' => 'https://api.openai.com/v1',
    ];
    $form['section_llm']['route_b']['remote']['sandbox_remote_api_key'] = [
      '#type' => 'password',
      '#title' => '🔑 ' . $this->t('API key'),
      '#default_value' => $remote_api_key,
      '#description' => ($remote_api_key !== '') ? $this->t('✅ Saved; leave blank to keep it') : $this->t('Paste a Gemini / OpenAI / Groq API key'),
    ];

    $form['section_llm']['route_b']['details'] = [
      '#type' => 'details',
      '#title' => $this->t('What is sent and how the sandbox works'),
      '#open' => FALSE,
      '#attributes' => ['class' => ['eln-qs-advanced']],
      'privacy' => ['#markup' => '<p>' . $this->t('In cloud mode only column names and types are sent; raw data stay on this machine. Code runs in a container with no network, and the local model is used if the cloud connection fails.') . '</p>'],
    ];
    $form['section_llm']['route_b']['details']['sandbox_info'] = [
      '#markup' => '<p class="eln-qs-note">🐳 ' . $this->t('Sandbox service:') . '<code>' . htmlspecialchars((string) ($sandbox_config->get('endpoint') ?: 'http://172.17.0.1:8787')) . '</code>' . $this->t(' (managed automatically)') . '</p>',
    ];

    $form['section_llm']['route_b']['route_b_actions'] = [
      '#type' => 'actions',
      'save_sandbox_hybrid' => [
        '#type' => 'submit',
        '#value' => '💾 ' . $this->t('Save analysis settings'),
        '#submit' => ['::submitSandboxHybridSettings'],
        '#limit_validation_errors' => [['sandbox_codegen_mode'], ['sandbox_remote_preset'], ['sandbox_remote_endpoint'], ['sandbox_remote_api_key'], ['sandbox_remote_model']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit'], 'title' => $this->t('Save how analysis code is generated and the cloud settings')],
      ],
      'test_remote_llm' => [
        '#name' => 'test_remote_llm',
        '#type' => 'submit',
        '#value' => '⚡ ' . $this->t('Test cloud connection'),
        '#submit' => ['::submitTestRemoteConnection'],
        '#limit_validation_errors' => [['sandbox_remote_endpoint'], ['sandbox_remote_api_key'], ['sandbox_remote_model']],
        '#attributes' => ['class' => ['eln-qs-btn-secondary'], 'title' => $this->t('Call the cloud model with the endpoint and key entered')],
        '#states' => $remote_visible,
        '#ajax' => [
          'callback' => '::ajaxRemoteTestResult',
          'wrapper' => 'eln-qs-remote-test-result',
          'progress' => ['type' => 'throbber', 'message' => $this->t('Testing…')],
        ],
      ],
    ];
    $form['section_llm']['route_b']['route_b_actions']['remote_test_result_box'] = $this->resultWrapper('eln-qs-remote-test-result', $form_state->get('remote_test_result'));

    // =========================================================================
    // SECTION 3: Users & privileges
    // =========================================================================
    $form['section_users'] = $this->sectionCard('users', '👥', $this->t('Members & permissions'), $this->t('Add member accounts, assign roles and give notebook access.'), $is_open('users'), [
      ['/admin/people', '📋 ' . $this->t('All members')],
      ['/admin/people/permissions', '🔐 ' . $this->t('Permissions')],
    ]);

    $form['section_users']['create_box'] = $this->panel('➕', $this->t('Add member'));
    $form['section_users']['create_box']['grid'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-3']],
    ];
    $form['section_users']['create_box']['grid']['new_username'] = [
      '#type' => 'textfield',
      '#title' => '👤 ' . $this->t('Username'),
      '#placeholder' => 'researcher01',
    ];
    $form['section_users']['create_box']['grid']['new_user_mail'] = [
      '#type' => 'email',
      '#title' => '✉️ ' . $this->t('Email'),
      '#placeholder' => 'researcher@lab.org',
    ];
    $form['section_users']['create_box']['grid']['new_user_pass'] = [
      '#type' => 'password',
      '#title' => '🔑 ' . $this->t('Initial password'),
    ];
    $form['section_users']['create_box']['grid']['new_user_fullname'] = [
      '#type' => 'textfield',
      '#title' => '🪪 ' . $this->t('Full name'),
      '#placeholder' => $this->t('Ming Wang'),
    ];
    $form['section_users']['create_box']['grid']['new_user_affiliation'] = [
      '#type' => 'textfield',
      '#title' => '🎓 ' . $this->t('Title / group'),
      '#placeholder' => $this->t('Postdoctoral researcher'),
    ];

    $role_cards = [
      'lab_member' => ['🔬', $this->t('Lab Member'), $this->t('Write notes, use the AI assistant, upload data')],
      'project_leader' => ['⭐', $this->t('Project Leader'), $this->t('Manage notebook members and posts')],
      'content_editor' => ['📝', $this->t('Content editor'), $this->t('Publish announcements, events and albums')],
      'property_supplies_viewer' => ['🔎', $this->t('Assets & supplies: view only'), $this->t('Can only search and view records')],
      'property_supplies' => ['📦', $this->t('Assets & supplies: manage'), $this->t('Search, add, edit and delete')],
      'administrator' => ['🛡️', $this->t('Administrator'), $this->t('All settings, accounts and backups')],
    ];
    $role_options = [];
    foreach ($role_cards as $rid => [$icon, $name, $desc]) {
      $role_options[$rid] = '<span class="eln-qs-opt-icon">' . $icon . '</span><strong>' . $name . '</strong><small>' . $desc . '</small>';
    }
    $form['section_users']['create_box']['new_user_roles'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Roles (select any)'),
      '#options' => $role_options,
      '#default_value' => ['lab_member'],
      '#attributes' => ['class' => ['eln-qs-option-cards', 'eln-qs-option-cards--5']],
    ];

    if (!empty($notebook_options)) {
      $form['section_users']['create_box']['assign_notebooks'] = [
        '#type' => 'select',
        '#title' => '📓 ' . $this->t('Notebook access (optional)'),
        '#options' => $notebook_options,
        '#multiple' => TRUE,
        '#size' => 5,
        '#description' => $this->t('Hold Ctrl / ⌘ to select several'),
      ];
    }

    $form['section_users']['create_box']['actions'] = [
      '#type' => 'actions',
      'create_user' => [
        '#type' => 'submit',
        '#value' => '👤 ' . $this->t('Create member'),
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
      $actions_html = sprintf('<a href="/user/%d/edit" class="eln-qs-table-action" title="%s">✏️</a>', $uid_int, $this->t('Edit'));
      if ($uid_int > 1 && $uid_int !== (int) $this->currentUser()->id() && $u->access('delete', $this->currentUser())) {
        $actions_html .= sprintf(' <a href="/user/%d/cancel?destination=/admin/eln-quick-setup%%3Fsection%%3Dusers" class="eln-qs-table-action eln-qs-table-action--danger" title="%s">🗑️</a>', $uid_int, $this->t('Delete / cancel account'));
      }
      $user_rows[] = [
        ['data' => ['#markup' => '<strong>' . htmlspecialchars($u->getAccountName()) . '</strong><br><small class="eln-qs-muted">' . htmlspecialchars((string) $fullname) . '</small>']],
        $u->getEmail() ?: '—',
        ['data' => ['#markup' => implode(' ', array_map(fn($r) => '<span class="eln-qs-role-chip">' . htmlspecialchars($role_labels[$r] ?? $r) . '</span>', $roles ?: ['authenticated']))]],
        ['data' => ['#markup' => $u->isActive() ? '<span class="eln-qs-chip eln-qs-chip--safe">● ' . $this->t('Active') . '</span>' : '<span class="eln-qs-chip">○ ' . $this->t('Blocked') . '</span>']],
        ['data' => ['#markup' => $actions_html]],
      ];
    }

    $form['section_users']['list'] = $this->panel('📋', $this->t('Recently added members'));
    $form['section_users']['list']['recent_users'] = [
      '#type' => 'table',
      '#header' => [$this->t('Member'), 'Email', $this->t('Roles'), $this->t('Status'), ''],
      '#rows' => $user_rows,
      '#empty' => $this->t('No members yet'),
      '#attributes' => ['class' => ['eln-qs-table']],
    ];

    // =========================================================================
    // SECTION 4: Notebooks & content
    // =========================================================================
    $form['section_content'] = $this->sectionCard('content', '📝', $this->t('Notebooks & content'), $this->t('Create notebooks, write lab records, or manage existing content.'), $is_open('content'));

    $action_cards = [
      ['/node/add/forum', '🧪', $this->t('New lab record'), $this->t('Record steps, data and charts')],
      ['/forum', '📓', $this->t('Browse notebooks'), $this->t('See all research projects')],
      ['/admin/content', '🗂️', $this->t('Manage all content'), $this->t('Filter, publish, edit, delete')],
      ['/admin/structure/forum', '🏗️', $this->t('Notebook structure'), $this->t('Adjust levels and order')],
    ];
    $cards_html = '';
    foreach ($action_cards as [$href, $icon, $title, $desc]) {
      $cards_html .= sprintf('<a href="%s" class="eln-qs-action-card eln-qs-cardbtn"><span class="eln-qs-action-icon">%s</span><div><strong>%s</strong><small>%s</small></div></a>', $href, $icon, $title, $desc);
    }
    $form['section_content']['quick_links'] = [
      '#markup' => '<div class="eln-qs-action-cards">' . $cards_html . '</div>',
    ];

    $form['section_content']['new_notebook_box'] = $this->panel('📁', $this->t('New notebook'));
    $form['section_content']['new_notebook_box']['grid'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-3']],
      'notebook_name' => [
        '#type' => 'textfield',
        '#title' => $this->t('Name'),
        '#placeholder' => $this->t('CRISPR gene-editing project'),
      ],
      'notebook_desc' => [
        '#type' => 'textfield',
        '#title' => $this->t('Description'),
        '#placeholder' => $this->t('Guide RNA design and transfection efficiency'),
      ],
      'notebook_parent' => [
        '#type' => 'select',
        '#title' => $this->t('Parent category'),
        '#options' => [0 => $this->t('— Top level —')] + $notebook_options,
        '#default_value' => 0,
      ],
    ];
    $form['section_content']['new_notebook_box']['actions'] = [
      '#type' => 'actions',
      'create_notebook' => [
        '#type' => 'submit',
        '#value' => '➕ ' . $this->t('Create notebook'),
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
        ['data' => ['#markup' => $node->isPublished() ? '<span class="eln-qs-chip eln-qs-chip--safe">' . $this->t('Published') . '</span>' : '<span class="eln-qs-chip eln-qs-chip--warn">' . $this->t('Draft') . '</span>']],
        ['data' => ['#markup' => sprintf('<a href="/node/%1$d/edit" class="eln-qs-table-action" title="%2$s">✏️</a> <a href="/node/%1$d/delete" class="eln-qs-table-action eln-qs-table-action--danger" title="%3$s">🗑️</a>', (int) $node->id(), $this->t('Edit'), $this->t('Delete'))]],
      ];
    }

    $form['section_content']['list'] = $this->panel('🕒', $this->t('Recently updated'));
    $form['section_content']['list']['recent_nodes'] = [
      '#type' => 'table',
      '#header' => [$this->t('Title'), $this->t('Author'), $this->t('Updated'), $this->t('Status'), ''],
      '#rows' => $node_rows,
      '#empty' => $this->t('No lab records yet'),
      '#attributes' => ['class' => ['eln-qs-table']],
    ];

    // =========================================================================
    // SECTION 5: Backup / restore / transfer
    // =========================================================================
    $form['section_backup'] = $this->sectionCard('backup', '💾', $this->t('Backup & restore'), $this->t('Back up the database regularly; restore it or move to a new server when needed.'), $is_open('backup'));

    $form['section_backup']['row'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-2', 'eln-qs-grid--top']],
    ];

    $form['section_backup']['row']['backup_box'] = $this->panel('📦', $this->t('Create backup'));
    $form['section_backup']['row']['backup_box']['backup_tag'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Note (optional)'),
      '#placeholder' => 'milestone_20261118',
      '#maxlength' => 40,
    ];
    $form['section_backup']['row']['backup_box']['actions'] = [
      '#type' => 'actions',
      'create_db_backup' => [
        '#type' => 'submit',
        '#value' => '🗄️ ' . $this->t('Back up database'),
        '#submit' => ['::submitCreateDatabaseBackup'],
        '#limit_validation_errors' => [['backup_tag']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
      'create_config_backup' => [
        '#type' => 'submit',
        '#value' => '⚙️ ' . $this->t('Export system configuration'),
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
        ['data' => ['#markup' => sprintf('<a href="%s" class="eln-qs-table-action" title="%s">⬇️</a>', $dl_url, $this->t('Download'))]],
      ];
    }

    $form['section_backup']['row']['restore_box'] = $this->panel('🔄', $this->t('Restore database'));
    $form['section_backup']['row']['restore_box']['#attributes']['class'][] = 'eln-qs-panel--danger';
    if (!empty($backup_options)) {
      $form['section_backup']['row']['restore_box']['restore_filename'] = [
        '#type' => 'select',
        '#title' => $this->t('Choose a backup file'),
        '#options' => $backup_options,
      ];
      $form['section_backup']['row']['restore_box']['confirm_restore'] = [
        '#type' => 'checkbox',
        '#title' => '⚠️ ' . $this->t('I understand the current data will be overwritten'),
      ];
      $form['section_backup']['row']['restore_box']['actions'] = [
        '#type' => 'actions',
        'restore_db' => [
          '#type' => 'submit',
          '#value' => '🔄 ' . $this->t('Start restore'),
          '#submit' => ['::submitRestoreDatabaseBackup'],
          '#limit_validation_errors' => [['restore_filename'], ['confirm_restore']],
          '#attributes' => ['class' => ['eln-qs-btn-danger']],
          '#states' => ['disabled' => [':input[name="confirm_restore"]' => ['checked' => FALSE]]],
        ],
      ];
    }
    else {
      $form['section_backup']['row']['restore_box']['empty'] = [
        '#markup' => '<p class="eln-qs-empty">📭 ' . $this->t('No database backup is available yet.') . '</p>',
      ];
    }

    $form['section_backup']['files'] = $this->panel('🗃️', $this->t('Backup files'));
    $form['section_backup']['files']['backups_table'] = [
      '#type' => 'table',
      '#header' => [$this->t('File'), $this->t('Size'), $this->t('Created'), ''],
      '#rows' => $backup_rows,
      '#empty' => $this->t('No backups yet; click “Back up database” first.'),
      '#attributes' => ['class' => ['eln-qs-table']],
    ];

    $form['section_backup']['transfer_guide'] = [
      '#type' => 'details',
      '#title' => '🚚 ' . $this->t('Move to a new server (command reference)'),
      '#open' => FALSE,
      '#attributes' => ['class' => ['eln-qs-advanced']],
      'guide' => [
        '#markup' => '
          <div class="eln-qs-steps eln-qs-steps--2">
            <div class="eln-qs-step"><span class="eln-qs-step-num">1</span><div><strong>' . $this->t('Old server: export') . '</strong>
<pre><code>docker exec eln-system mysqldump -u root drupal | gzip > aieln_db_backup.sql.gz
docker commit eln-system eln-all-in-one:transfer
docker save eln-all-in-one:transfer | gzip > aieln_container_image.tar.gz</code></pre></div></div>
            <div class="eln-qs-step"><span class="eln-qs-step-num">2</span><div><strong>' . $this->t('New server: load and start') . '</strong>
<pre><code>gunzip -c aieln_container_image.tar.gz | docker load
docker compose -f llm-service/docker-compose.yml up -d</code></pre></div></div>
          </div>',
      ],
    ];

    // =========================================================================
    // SECTION 6: Email notifications
    // =========================================================================
    $form['section_mail'] = $this->sectionCard('mail', '📧', $this->t('Email notifications'), $this->t('Send post shares, private messages and password resets through Gmail.'), $is_open('mail'));

    $form['section_mail']['gmail_guide'] = [
      '#weight' => 110,
      '#type' => 'details',
      '#title' => $this->t('How do I get a Gmail app password?'),
      '#open' => FALSE,
      '#attributes' => ['class' => ['eln-qs-advanced']],
      'steps' => [
        '#markup' => '
          <div class="eln-qs-steps">
            <div class="eln-qs-step"><span class="eln-qs-step-num">1</span><div><strong>' . $this->t('Turn on 2-Step Verification') . '</strong><small>' . $this->t('Google Account → Security') . '</small></div></div>
            <div class="eln-qs-step"><span class="eln-qs-step-num">2</span><div><strong>' . $this->t('Create an app password') . '</strong><small>' . $this->t('Name it AiELN to get a 16-character password') . '</small></div></div>
            <div class="eln-qs-step"><span class="eln-qs-step-num">3</span><div><strong>' . $this->t('Enter it below and test') . '</strong><small>' . $this->t('Save, then click “Send test email”') . '</small></div></div>
          </div>',
      ],
    ];

    $form['section_mail']['switches'] = $this->panel('🎚️', $this->t('Switches'), 'eln-qs-grid-2');
    $form['section_mail']['switches']['smtp_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable sending email'),
      '#default_value' => $mail_enabled,
      '#wrapper_attributes' => ['class' => ['eln-qs-switch']],
    ];
    $form['section_mail']['switches']['pm_email_notify'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Email on private messages / post shares'),
      '#default_value' => (bool) ($pm_cfg->get('enable_notifications') ?? FALSE),
      '#wrapper_attributes' => ['class' => ['eln-qs-switch']],
    ];

    $form['section_mail']['row'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-grid-2', 'eln-qs-grid--top']],
    ];
    $form['section_mail']['row']['account'] = $this->panel('👤', $this->t('Sender account'));
    $form['section_mail']['row']['account']['smtp_username'] = [
      '#type' => 'email',
      '#title' => $this->t('Gmail account'),
      '#default_value' => $mail_cfg->get('username') ?: '',
      '#placeholder' => 'yourlab.aieln@gmail.com',
    ];
    $form['section_mail']['row']['account']['smtp_password'] = [
      '#type' => 'password',
      '#title' => $this->t('App password'),
      '#description' => $has_saved_pass ? $this->t('✅ Saved; leave blank to keep it') : $this->t('16 characters, no spaces'),
    ];
    $form['section_mail']['row']['account']['smtp_from_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Sender name'),
      '#default_value' => $mail_cfg->get('from_name') ?: 'AiELN Lab Notification',
    ];

    $form['section_mail']['row']['server'] = [
      '#type' => 'details',
      '#title' => $this->t('Advanced SMTP settings'),
      '#open' => FALSE,
      '#attributes' => ['class' => ['eln-qs-advanced']],
    ];
    $form['section_mail']['row']['server']['smtp_host'] = [
      '#type' => 'textfield',
      '#title' => $this->t('SMTP host'),
      '#default_value' => $mail_cfg->get('host') ?: 'smtp.gmail.com',
      '#placeholder' => 'smtp.gmail.com',
    ];
    $form['section_mail']['row']['server']['smtp_port'] = [
      '#type' => 'number',
      '#title' => $this->t('Port'),
      '#default_value' => (int) ($mail_cfg->get('port') ?: 587),
    ];
    $form['section_mail']['row']['server']['smtp_encryption'] = [
      '#type' => 'select',
      '#title' => $this->t('Encryption'),
      '#options' => [
        'tls' => (string) $this->t('TLS (587, recommended for Gmail)'),
        'ssl' => 'SSL（465）',
      ],
      '#default_value' => $mail_cfg->get('encryption') ?: 'tls',
    ];

    $form['section_mail']['save_actions'] = [
      '#type' => 'actions',
      '#weight' => 100,
      'save_mail' => [
        '#type' => 'submit',
        '#value' => '💾 ' . $this->t('Save'),
        '#submit' => ['::submitSaveMailSettings'],
        '#limit_validation_errors' => [['smtp_enabled'], ['pm_email_notify'], ['smtp_host'], ['smtp_port'], ['smtp_encryption'], ['smtp_from_name'], ['smtp_username'], ['smtp_password']],
        '#attributes' => ['class' => ['button--primary', 'eln-qs-submit']],
      ],
    ];

    $form['section_mail']['test_box'] = $this->panel('✉️', $this->t('Test the saved email settings'), 'eln-qs-inline-form');
    $form['section_mail']['test_box']['smtp_test_to'] = [
      '#type' => 'email',
      '#title' => $this->t('Recipient'),
      '#default_value' => $this->currentUser()->getEmail() ?: '',
      '#placeholder' => 'your.email@example.com',
    ];
    $form['section_mail']['test_box']['actions'] = [
      '#type' => 'actions',
      'send_test_mail' => [
        '#type' => 'submit',
        '#value' => '✉️ ' . $this->t('Send test email'),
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
      $this->operationFeedback($form_state, FALSE, $this->t('You do not have permission to change the site\'s basic information.'));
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
      ->set('idle_timeout_minutes', max(0, min(480, (int) $form_state->getValue('idle_timeout_minutes'))))
      ->save();

    $this->operationFeedback($form_state, TRUE, $this->t('Lab information saved.'));
  }

  /**
   * Section 2 Submit: Save LLM Provider & Model Selection.
   */
  public function submitLlmSettings(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer ai providers') && !$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('You do not have permission to change AI model settings.'));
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

    $this->operationFeedback($form_state, TRUE, $this->t('Chat settings saved: @provider / @model.', [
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
        new \Drupal\ai\OperationType\Chat\ChatMessage('user', 'Reply with exactly this sentence and nothing else: AiELN LLM connection OK.'),
      ]);
      $output = $provider->chat($input, $model_id, ['eln_quick_setup_test']);
      $reply = trim($output->getNormalized()->getText());
      $ms = round((microtime(TRUE) - $t0) * 1000);
      $msg = (string) $this->t('✅ LLM connection test succeeded (@provider / @model, @ms ms). Model reply: “@reply”', [
        '@provider' => $provider_id,
        '@model' => $model_id,
        '@ms' => $ms,
        '@reply' => $reply,
      ]);
      $form_state->set('llm_test_result', ['ok' => TRUE, 'message' => $msg]);
      $form_state->setRebuild(TRUE);
    }
    catch (\Throwable $e) {
      $msg = (string) $this->t('❌ LLM connection test failed: @err', [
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
      $this->operationFeedback($form_state, FALSE, $this->t('You do not have permission to change AI model settings.'));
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

    $mode_label = ($mode === 'remote') ? $this->t('Cloud model (remote)') : $this->t('Local model (offline)');
    $this->operationFeedback($form_state, TRUE, $this->t('Analysis settings saved: @mode / @model.', [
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
      $msg = (string) $this->t('❌ Enter the remote API base URL first.');
      $form_state->set('remote_test_result', ['ok' => FALSE, 'message' => $msg]);
      $form_state->setRebuild(TRUE);
      return;
    }

    if ($api_key === '') {
      $msg = (string) $this->t('❌ Enter the remote API key first.');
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
            ['role' => 'user', 'content' => 'Reply with exactly this sentence and nothing else: AiELN remote model connection OK.'],
          ],
          'max_tokens' => 60,
          'temperature' => 0.1,
        ],
        'timeout' => 15,
      ]);
      $data = json_decode((string) $response->getBody(), TRUE);
      $reply = trim((string) ($data['choices'][0]['message']['content'] ?? 'OK'));
      $ms = round((microtime(TRUE) - $t0) * 1000);
      $msg = (string) $this->t('✅ Remote model connection succeeded (@model, @ms ms). Model reply: “@reply”', [
        '@model' => $model,
        '@ms' => $ms,
        '@reply' => $reply,
      ]);
      $form_state->set('remote_test_result', ['ok' => TRUE, 'message' => $msg]);
      $form_state->setRebuild(TRUE);
    }
    catch (\Throwable $e) {
      $msg = (string) $this->t('❌ Remote model connection test failed: @err', [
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
      $this->operationFeedback($form_state, FALSE, $this->t('You do not have permission to create users.'));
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
      $this->operationFeedback($form_state, FALSE, $this->t('Enter a username, an email address and an initial password.'));
      return;
    }

    $existing = $this->entityTypeManager()->getStorage('user')->loadByProperties(['name' => $username]);
    if (!empty($existing)) {
      $this->operationFeedback($form_state, FALSE, $this->t('The username “@name” already exists; choose another.', ['@name' => $username]));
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

    $this->operationFeedback($form_state, TRUE, $this->t('Member “@name” created. Roles: @roles @nb', [
      '@name' => $username,
      '@uid' => $user->id(),
      '@roles' => !empty($roles) ? implode(', ', array_keys($roles)) : 'authenticated',
      '@nb' => !empty($assigned_names) ? (string) $this->t('; added to notebooks: @list', ['@list' => implode(', ', $assigned_names)]) : '',
    ]));
  }

  /**
   * Section 4 Submit: Quick Create Notebook (Forum Category).
   */
  public function submitCreateNotebook(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer taxonomy') && !$this->currentUser()->hasPermission('administer forums') && !$this->currentUser()->hasPermission('administer nodes')) {
      $this->operationFeedback($form_state, FALSE, $this->t('You do not have permission to create notebooks.'));
      return;
    }

    $name = trim((string) $form_state->getValue('notebook_name'));
    $desc = trim((string) $form_state->getValue('notebook_desc'));
    $parent = (int) ($form_state->getValue('notebook_parent') ?: 0);

    if ($name === '') {
      $this->operationFeedback($form_state, FALSE, $this->t('Enter a name for the new notebook.'));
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

    $this->operationFeedback($form_state, TRUE, $this->t('Notebook “@name” created.', [
      '@name' => $name,
      '@tid' => $term->id(),
    ]));
  }

  /**
   * Section 5 Submit: Create Full Database Backup (.sql.gz).
   */
  public function submitCreateDatabaseBackup(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('You do not have permission to run system backups.'));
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
      $this->operationFeedback($form_state, TRUE, $this->t('Backup complete: @file (@size MB) <a href="@url">Download backup</a>', [
        '@file' => $filename,
        '@size' => $size_mb,
        '@url' => $dl_url,
      ]));
    }
    else {
      $this->operationFeedback($form_state, FALSE, $this->t('Backup failed: @out', ['@out' => implode("\n", $output)]));
    }
  }

  /**
   * Section 5 Submit: Export Active Drupal Configuration (.tar.gz).
   */
  public function submitCreateConfigBackup(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('You do not have permission to export system configuration.'));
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
      $this->operationFeedback($form_state, TRUE, $this->t('Configuration exported: @file <a href="@url">Download configuration</a>', [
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
      $this->operationFeedback($form_state, FALSE, $this->t('You do not have permission to restore the system.'));
      return;
    }

    if (!$form_state->getValue('confirm_restore')) {
      $this->operationFeedback($form_state, FALSE, $this->t('Tick “I understand this backup will overwrite the current database” first.'));
      return;
    }

    $filename = basename((string) $form_state->getValue('restore_filename'));
    $filepath = dirname(DRUPAL_ROOT) . '/private/backups/' . $filename;
    if (!is_file($filepath)) {
      $this->operationFeedback($form_state, FALSE, $this->t('The selected backup file was not found.'));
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
      $this->operationFeedback($form_state, TRUE, $this->t('✅ Database restored from “@file” and caches rebuilt.', ['@file' => $filename]));
    }
    else {
      $this->operationFeedback($form_state, FALSE, $this->t('Restore failed: @out', ['@out' => implode("\n", $output)]));
    }
  }

  /**
   * Section 6 Submit: Save Gmail / SMTP Mail Server Settings.
   */
  public function submitSaveMailSettings(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('You do not have permission to change the email server settings.'));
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

    $this->operationFeedback($form_state, TRUE, $this->t('Email settings saved (@state).', [
      '@state' => $enabled ? $this->t('Enabled') : $this->t('Disabled'),
    ]));
  }

  /**
   * Section 6 Submit: Send a Live Test Email via configured Gmail / SMTP.
   */
  public function submitSendTestEmail(array &$form, FormStateInterface $form_state): void {
    if (!$this->currentUser()->hasPermission('administer site configuration')) {
      $this->operationFeedback($form_state, FALSE, $this->t('You do not have permission to send test emails.'));
      return;
    }

    $to = trim((string) $form_state->getValue('smtp_test_to'));
    if ($to === '') {
      $this->operationFeedback($form_state, FALSE, $this->t('Enter a test recipient email first.'));
      return;
    }

    $mail_cfg = $this->config('eln_ai_config.mail');
    if (!$mail_cfg->get('enabled') || empty($mail_cfg->get('username')) || empty($mail_cfg->get('password'))) {
      $this->operationFeedback($form_state, FALSE, $this->t('Enable sending, fill in the account and app password, and save the settings first.'));
      return;
    }

    /** @var \Drupal\Core\Mail\MailManagerInterface $mail_manager */
    $mail_manager = \Drupal::service('plugin.manager.mail');
    $result = $mail_manager->mail('eln_ai_config', 'test_mail', $to, 'en', [
      'subject' => 'AiELN Gmail/SMTP Test Notification',
      'body' => "Hello!\n\nThis test email confirms that your AiELN Gmail/SMTP notification server is working properly.\n\nSent at: " . date('Y-m-d H:i:s'),
    ], NULL, TRUE);

    if (!empty($result['result'])) {
      $this->operationFeedback($form_state, TRUE, $this->t('✅ Test email sent to @to. Check the inbox.', ['@to' => $to]));
    }
    else {
      $this->operationFeedback($form_state, FALSE, $this->t('Sending failed. Check the account, app password and SMTP connection; see the system log for details.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Individual section buttons handle their own submission.
  }

}
