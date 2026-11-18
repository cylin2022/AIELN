<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Form;

use Drupal\ai\AiProviderPluginManager;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\key\KeyRepositoryInterface;
use Drupal\ai_provider_litellm\LiteLLM\LiteLlmAiClient;
use GuzzleHttp\ClientInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures the provider and model actually used by the AiELN assistant.
 */
final class AiModelSettingsForm extends FormBase {

  /**
   * Chat operation types that must stay synchronized.
   */
  private const CHAT_OPERATIONS = [
    'chat',
    'chat_with_complex_json',
    'chat_with_image_vision',
    'chat_with_structured_response',
    'chat_with_tools',
  ];

  /**
   * AI provider plugin manager.
   */
  protected ?AiProviderPluginManager $providerManager = NULL;

  /**
   * Entity type manager.
   */
  protected ?EntityTypeManagerInterface $entityTypeManager = NULL;

  /**
   * Module handler.
   */
  protected ?ModuleHandlerInterface $moduleHandler = NULL;

  /**
   * Key repository.
   */
  protected ?KeyRepositoryInterface $keyRepository = NULL;

  /**
   * HTTP client.
   */
  protected ?ClientInterface $httpClient = NULL;

  public function __construct(
    ?AiProviderPluginManager $providerManager = NULL,
    ?EntityTypeManagerInterface $entityTypeManager = NULL,
    ?ModuleHandlerInterface $moduleHandler = NULL,
    ?KeyRepositoryInterface $keyRepository = NULL,
    ?ClientInterface $httpClient = NULL,
  ) {
    $this->providerManager = $providerManager ?? (\Drupal::hasService('ai.provider') ? \Drupal::service('ai.provider') : NULL);
    $this->entityTypeManager = $entityTypeManager ?? (\Drupal::hasService('entity_type.manager') ? \Drupal::entityTypeManager() : NULL);
    $this->moduleHandler = $moduleHandler ?? (\Drupal::hasService('module_handler') ? \Drupal::moduleHandler() : NULL);
    $this->keyRepository = $keyRepository ?? (\Drupal::hasService('key.repository') ? \Drupal::service('key.repository') : NULL);
    $this->httpClient = $httpClient ?? (\Drupal::hasService('http_client') ? \Drupal::httpClient() : NULL);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ai.provider'),
      $container->get('entity_type.manager'),
      $container->get('module_handler'),
      $container->get('key.repository'),
      $container->get('http_client'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'eln_ai_model_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attached']['library'][] = 'eln_ai_config/settings';

    $assistant = $this->loadAssistant();
    $saved_provider = $assistant ? (string) $assistant->get('llm_provider') : '';
    $saved_model = $assistant ? (string) $assistant->get('llm_model') : '';
    $provider_id = (string) ($form_state->getValue('provider_id') ?: $saved_provider);

    $providers = $this->providerOptions();
    if (!$provider_id || !isset($providers[$provider_id])) {
      $provider_id = isset($providers['openai']) ? 'openai' : (string) array_key_first($providers);
    }

    [$models, $model_error] = $this->modelOptions($provider_id);
    $selected_model = (string) ($form_state->getValue('model_id') ?: $saved_model);
    if (!$selected_model || !isset($models[$selected_model])) {
      $selected_model = $this->preferredModel($provider_id, $models);
    }

    $usable = $this->providerIsUsable($provider_id);
    $provider_label = $providers[$provider_id] ?? $this->t('Not configured');
    $status_text = $usable && !$model_error
      ? $this->t('Ready')
      : $this->t('Needs attention');
    $status_class = $usable && !$model_error ? 'ok' : 'warning';

    $form['summary'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-ai-settings__summary']],
      'assistant' => $this->summaryCard($this->t('Active assistant'), $assistant ? $assistant->label() . ' (' . $assistant->id() . ')' : $this->t('Not found')),
      'provider' => $this->summaryCard($this->t('Provider'), $provider_label),
      'model' => $this->summaryCard($this->t('Model'), $selected_model ?: $this->t('Not selected')),
      'status' => $this->summaryCard($this->t('Connection'), $status_text, 'eln-ai-settings__status--' . $status_class),
    ];

    $form['security'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-ai-settings__security-note']],
      'text' => [
        '#markup' => '<strong>' . $this->t('API keys stay server-side.') . '</strong> ' .
          $this->t('This screen never displays or stores a key in the browser. Authentication is managed by the encrypted Key storage.'),
      ],
    ];

    $ollama_config = $this->config('ai_provider_ollama.settings');
    $local_host = (string) ($form_state->getValue('local_host') ?: $ollama_config->get('host_name') ?: 'http://llm-service');
    $local_port = (int) ($form_state->getValue('local_port') ?: $ollama_config->get('port') ?: 11434);
    $remote_config = $this->config('ai_provider_litellm.settings');

    $form['connections'] = [
      '#type' => 'details',
      '#title' => $this->t('LLM service connections'),
      '#open' => TRUE,
      '#description' => $this->t('AiELN consumes model APIs but does not own the model runtime. Configure the separately managed local service or an authenticated remote OpenAI-compatible endpoint here.'),
    ];
    $form['connections']['local'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Local LLM service (Ollama)'),
      '#attributes' => ['class' => ['eln-ai-settings__connection']],
    ];
    $form['connections']['local']['local_host'] = [
      '#type' => 'url',
      '#title' => $this->t('Service host'),
      '#default_value' => $local_host,
      '#required' => TRUE,
      '#description' => $this->t('For the separate AiELN LLM Docker service use http://llm-service. Do not add the port or a trailing slash.'),
    ];
    $form['connections']['local']['local_port'] = [
      '#type' => 'number',
      '#title' => $this->t('Service port'),
      '#default_value' => $local_port,
      '#required' => TRUE,
      '#min' => 1,
      '#max' => 65535,
    ];
    $form['connections']['local']['local_actions'] = ['#type' => 'actions'];
    $form['connections']['local']['local_actions']['save_local_connection'] = [
      '#type' => 'submit',
      '#name' => 'save_local_connection',
      '#value' => $this->t('Save local endpoint'),
      '#submit' => ['::saveLocalConnection'],
      '#limit_validation_errors' => [['local_host'], ['local_port']],
    ];
    $form['connections']['local']['local_actions']['test_local_connection'] = [
      '#type' => 'submit',
      '#name' => 'test_local_connection',
      '#value' => $this->t('Test local service'),
      '#submit' => ['::testLocalConnection'],
      '#limit_validation_errors' => [['local_host'], ['local_port']],
    ];

    $form['connections']['remote'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Remote OpenAI-compatible service'),
      '#attributes' => ['class' => ['eln-ai-settings__connection']],
    ];
    $form['connections']['remote']['remote_host'] = [
      '#type' => 'url',
      '#title' => $this->t('Base URL'),
      '#default_value' => (string) ($form_state->getValue('remote_host') ?: $remote_config->get('host') ?: ''),
      '#required' => TRUE,
      '#placeholder' => 'https://llm.example.org/v1',
      '#description' => $this->t('LiteLLM, vLLM, OpenRouter, or another compatible endpoint. Do not include a trailing slash.'),
    ];
    $form['connections']['remote']['remote_api_key'] = [
      '#type' => 'key_select',
      '#title' => $this->t('Encrypted API key'),
      '#default_value' => (string) ($form_state->getValue('remote_api_key') ?: $remote_config->get('api_key') ?: ''),
      '#required' => TRUE,
      '#description' => $this->t('Select a key stored by Drupal Key. The secret value is never rendered on this page.'),
    ];
    $form['connections']['remote']['remote_moderation'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use the endpoint’s OpenAI-compatible moderation API'),
      '#default_value' => (bool) $remote_config->get('moderation'),
      '#description' => $this->t('Enable only when this endpoint implements the moderation API. Otherwise enforce moderation at the gateway or with Drupal guardrails.'),
    ];
    $form['connections']['remote']['remote_actions'] = ['#type' => 'actions'];
    $form['connections']['remote']['remote_actions']['save_remote_connection'] = [
      '#type' => 'submit',
      '#name' => 'save_remote_connection',
      '#value' => $this->t('Save remote endpoint'),
      '#submit' => ['::saveRemoteConnection'],
      '#limit_validation_errors' => [['remote_host'], ['remote_api_key'], ['remote_moderation']],
    ];
    $form['connections']['remote']['remote_actions']['test_remote_connection'] = [
      '#type' => 'submit',
      '#name' => 'test_remote_connection',
      '#value' => $this->t('Test remote service'),
      '#submit' => ['::testRemoteConnection'],
      '#limit_validation_errors' => [['remote_host'], ['remote_api_key']],
    ];

    $form['model_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Assistant model'),
      '#open' => TRUE,
      '#prefix' => '<div id="eln-ai-model-wrapper">',
      '#suffix' => '</div>',
    ];
    $form['model_settings']['provider_id'] = [
      '#type' => 'select',
      '#title' => $this->t('AI provider'),
      '#options' => $providers,
      '#default_value' => $provider_id,
      '#required' => TRUE,
      '#ajax' => [
        'callback' => '::refreshModelSettings',
        'wrapper' => 'eln-ai-model-wrapper',
        'event' => 'change',
      ],
      '#description' => $this->t('Changing the provider reloads its valid models and discards any incompatible previous selection.'),
    ];
    $form['model_settings']['model_id'] = [
      '#type' => 'select',
      '#title' => $this->t('Model'),
      '#options' => $models,
      '#default_value' => $selected_model,
      '#required' => TRUE,
      '#empty_option' => $models ? NULL : $this->t('- No models available -'),
      '#description' => $model_error ?: $this->modelDescription($provider_id, $selected_model),
    ];
    $form['model_settings']['provider_status'] = [
      '#type' => 'item',
      '#title' => $this->t('Configuration status'),
      '#markup' => $usable
        ? '<span class="eln-ai-settings__status--ok">● ' . $this->t('Provider authentication is configured.') . '</span>'
        : '<span class="eln-ai-settings__status--warning">● ' . $this->t('Provider authentication or endpoint is not ready. Configure it under AI Platform Providers.') . '</span>',
    ];

    if ($provider_id === 'openai' && $this->moduleHandler->moduleExists('ai_provider_openai')) {
      $form['model_settings']['moderation'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Run OpenAI moderation before text requests'),
        '#default_value' => (bool) $this->config('ai_provider_openai.settings')->get('moderation'),
        '#description' => $this->t('Recommended. This performs a separate safety check before sending each text request, so it can add a small amount of latency and API usage.'),
      ];
    }

    $form['model_settings']['test_connection'] = [
      '#type' => 'submit',
      '#name' => 'test_model_configuration',
      '#value' => $this->t('Test configuration'),
      '#submit' => ['::testConfiguration'],
      '#limit_validation_errors' => [
        ['model_settings', 'provider_id'],
        ['model_settings', 'model_id'],
      ],
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#name' => 'save_active_model',
      '#value' => $this->t('Save active model'),
      '#button_type' => 'primary',
      '#disabled' => !$models,
    ];

    return $form;
  }

  /**
   * AJAX callback for provider changes.
   */
  public function refreshModelSettings(array &$form, FormStateInterface $form_state): array {
    return $form['model_settings'];
  }

  /**
   * Tests provider readiness and model discovery without exposing credentials.
   */
  public function testConfiguration(array &$form, FormStateInterface $form_state): void {
    $provider_id = (string) $form_state->getValue('provider_id');
    $model_id = (string) $form_state->getValue('model_id');
    [$models, $error] = $this->modelOptions($provider_id);

    if ($this->providerIsUsable($provider_id) && isset($models[$model_id])) {
      $this->messenger()->addStatus($this->t('Configuration test passed: @provider can use @model.', [
        '@provider' => $this->providerLabel($provider_id),
        '@model' => $model_id,
      ]));
    }
    else {
      $this->messenger()->addError($error ?: $this->t('The selected provider or model is not ready. No API key value was read or displayed by this test.'));
    }
    $form_state->setRebuild();
  }

  /**
   * Saves the endpoint of the separately managed Ollama service.
   */
  public function saveLocalConnection(array &$form, FormStateInterface $form_state): void {
    $host = rtrim((string) $form_state->getValue('local_host'), '/');
    $port = (int) $form_state->getValue('local_port');
    $this->configFactory()->getEditable('ai_provider_ollama.settings')
      ->set('host_name', $host)
      ->set('port', $port)
      ->save();
    $this->messenger()->addStatus($this->t('Local LLM endpoint saved as @endpoint.', [
      '@endpoint' => $host . ':' . $port,
    ]));
    $form_state->setRebuild();
  }

  /**
   * Tests an Ollama endpoint without changing the active model.
   */
  public function testLocalConnection(array &$form, FormStateInterface $form_state): void {
    $endpoint = rtrim((string) $form_state->getValue('local_host'), '/') . ':' . (int) $form_state->getValue('local_port');
    try {
      $response = $this->httpClient->request('GET', $endpoint . '/api/tags', ['timeout' => 5]);
      $payload = json_decode((string) $response->getBody(), TRUE);
      $count = is_array($payload['models'] ?? NULL) ? count($payload['models']) : 0;
      if ($count === 0) {
        $this->messenger()->addWarning($this->t('The local LLM service is reachable, but it has no installed models. Pull a model in the llm-service Docker project first.'));
      }
      else {
        $this->messenger()->addStatus($this->formatPlural(
          $count,
          'Local LLM service is reachable and exposes 1 model.',
          'Local LLM service is reachable and exposes @count models.',
        ));
      }
    }
    catch (\Throwable $exception) {
      $this->getLogger('eln_ai_config')->warning('Local LLM connection test failed: @type', ['@type' => get_debug_type($exception)]);
      $this->messenger()->addError($this->t('Could not reach the local LLM service. Confirm that its Docker project is running and AiELN is attached to the aieln-llm network.'));
    }
    $form_state->setRebuild();
  }

  /**
   * Saves an authenticated remote OpenAI-compatible endpoint.
   */
  public function saveRemoteConnection(array &$form, FormStateInterface $form_state): void {
    $host = rtrim((string) $form_state->getValue('remote_host'), '/');
    $this->configFactory()->getEditable('ai_provider_litellm.settings')
      ->set('host', $host)
      ->set('api_key', (string) $form_state->getValue('remote_api_key'))
      ->set('moderation', (bool) $form_state->getValue('remote_moderation'))
      ->save();
    $this->messenger()->addStatus($this->t('Remote OpenAI-compatible endpoint saved. The selected key remains encrypted server-side.'));
    $form_state->setRebuild();
  }

  /**
   * Tests a remote endpoint using its selected encrypted key.
   */
  public function testRemoteConnection(array &$form, FormStateInterface $form_state): void {
    try {
      $client = new LiteLlmAiClient(
        $this->httpClient,
        $this->keyRepository,
        rtrim((string) $form_state->getValue('remote_host'), '/'),
        (string) $form_state->getValue('remote_api_key'),
      );
      $count = count($client->models());
      if ($count === 0) {
        $this->messenger()->addWarning($this->t('The remote LLM service is reachable, but it returned no models. Check the gateway model permissions and API compatibility.'));
      }
      else {
        $this->messenger()->addStatus($this->formatPlural(
          $count,
          'Remote LLM service is reachable and exposes 1 model.',
          'Remote LLM service is reachable and exposes @count models.',
        ));
      }
    }
    catch (\Throwable $exception) {
      $this->getLogger('eln_ai_config')->warning('Remote LLM connection test failed: @type', ['@type' => get_debug_type($exception)]);
      $this->messenger()->addError($this->t('Could not authenticate with the remote LLM service or retrieve its model list. The API key was not displayed or logged.'));
    }
    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $trigger = (string) ($form_state->getTriggeringElement()['#name'] ?? '');
    if (in_array($trigger, ['save_local_connection', 'test_local_connection'], TRUE)) {
      $host = rtrim((string) $form_state->getValue('local_host'), '/');
      $port = (int) $form_state->getValue('local_port');
      if (!filter_var($host, FILTER_VALIDATE_URL) || !in_array(parse_url($host, PHP_URL_SCHEME), ['http', 'https'], TRUE)) {
        $form_state->setErrorByName('local_host', $this->t('Enter a valid HTTP or HTTPS service URL.'));
      }
      if (parse_url($host, PHP_URL_PORT) !== NULL) {
        $form_state->setErrorByName('local_host', $this->t('Enter the Ollama port in the separate port field.'));
      }
      $path = (string) (parse_url($host, PHP_URL_PATH) ?? '');
      if (!in_array($path, ['', '/'], TRUE) || parse_url($host, PHP_URL_QUERY) !== NULL || parse_url($host, PHP_URL_FRAGMENT) !== NULL) {
        $form_state->setErrorByName('local_host', $this->t('The local service host must not contain a path, query, or fragment.'));
      }
      if ($port < 1 || $port > 65535) {
        $form_state->setErrorByName('local_port', $this->t('Enter a port from 1 through 65535.'));
      }
      return;
    }

    if (in_array($trigger, ['save_remote_connection', 'test_remote_connection'], TRUE)) {
      $host = (string) $form_state->getValue('remote_host');
      $key_id = (string) $form_state->getValue('remote_api_key');
      if (!filter_var($host, FILTER_VALIDATE_URL) || !in_array(parse_url($host, PHP_URL_SCHEME), ['http', 'https'], TRUE)) {
        $form_state->setErrorByName('remote_host', $this->t('Enter a valid HTTP or HTTPS base URL.'));
      }
      elseif (str_ends_with($host, '/')) {
        $form_state->setErrorByName('remote_host', $this->t('The remote base URL must not end with a slash.'));
      }
      if (!$key_id || !$this->keyRepository->getKey($key_id)) {
        $form_state->setErrorByName('remote_api_key', $this->t('Select a valid encrypted API key.'));
      }
      return;
    }

    $provider_id = (string) $form_state->getValue('provider_id');
    $model_id = (string) $form_state->getValue('model_id');
    [$models, $error] = $this->modelOptions($provider_id);

    if (!$this->providerIsUsable($provider_id)) {
      $form_state->setErrorByName('provider_id', $this->t('The selected provider is not configured for chat.'));
    }
    elseif (!isset($models[$model_id])) {
      $form_state->setErrorByName('model_id', $error ?: $this->t('Select a model currently available from this provider.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $provider_id = (string) $form_state->getValue('provider_id');
    $model_id = (string) $form_state->getValue('model_id');

    $config = $this->configFactory()->getEditable('ai.settings');
    foreach (self::CHAT_OPERATIONS as $operation) {
      $config->set('default_providers.' . $operation, [
        'provider_id' => $provider_id,
        'model_id' => $model_id,
      ]);
    }
    $config->save();

    $assistant = $this->loadAssistant();
    if ($assistant) {
      $assistant->set('llm_provider', $provider_id);
      $assistant->set('llm_model', $model_id);
      $assistant->save();
    }

    if ($provider_id === 'openai' && $this->moduleHandler->moduleExists('ai_provider_openai')) {
      $this->configFactory()->getEditable('ai_provider_openai.settings')
        ->set('moderation', (bool) $form_state->getValue('moderation'))
        ->save();
    }

    $this->messenger()->addStatus($this->t('AiELN now uses @provider · @model. Global chat defaults and the active assistant are synchronized.', [
      '@provider' => $this->providerLabel($provider_id),
      '@model' => $model_id,
    ]));
  }

  /**
   * Returns configured chat providers as select options.
   */
  private function providerOptions(): array {
    $options = [];
    foreach ($this->providerManager->getProvidersForOperationType('chat', FALSE) as $id => $definition) {
      $label = (string) ($definition['label'] ?? ucfirst((string) $id));
      $label = match ((string) $id) {
        'ollama' => (string) $this->t('Local LLM — Ollama'),
        'litellm' => (string) $this->t('Remote LLM — OpenAI-compatible / LiteLLM'),
        'openai' => (string) $this->t('Cloud — OpenAI'),
        default => $label,
      };
      if (!$this->providerIsUsable((string) $id)) {
        $label .= ' — ' . $this->t('not configured');
      }
      $options[(string) $id] = $label;
    }
    natcasesort($options);
    return $options;
  }

  /**
   * Returns models for one provider and a safe user-facing error.
   */
  private function modelOptions(string $provider_id): array {
    if (!$provider_id) {
      return [[], (string) $this->t('Select a provider first.')];
    }
    try {
      $models = $this->providerManager->createInstance($provider_id)->getConfiguredModels('chat');
      $options = [];
      foreach ($models as $id => $label) {
        $options[(string) $id] = is_scalar($label) ? (string) $label : (string) $id;
      }
      return [$options, ''];
    }
    catch (\Throwable $exception) {
      $this->getLogger('eln_ai_config')->warning('Model discovery failed for provider @provider: @type', [
        '@provider' => $provider_id,
        '@type' => get_debug_type($exception),
      ]);
      return [[], (string) $this->t('Models could not be loaded. Check this provider’s encrypted credentials and endpoint.')];
    }
  }

  /**
   * Picks a safe default when the previous provider model is incompatible.
   */
  private function preferredModel(string $provider_id, array $models): string {
    $preferred = $provider_id === 'openai'
      ? ['gpt-4.1-mini', 'gpt-4o-mini', 'gpt-4.1', 'gpt-4o']
      : ['gpt-oss:20b', 'llama3.2:latest', 'llama3.1:8b'];
    foreach ($preferred as $model_id) {
      if (isset($models[$model_id])) {
        return $model_id;
      }
    }
    return (string) (array_key_first($models) ?? '');
  }

  /**
   * Explains operational trade-offs of the current selection.
   */
  private function modelDescription(string $provider_id, string $model_id): string {
    if ($provider_id === 'openai') {
      return (string) $this->t('@model is a hosted model. gpt-4.1-mini is the recommended balance of speed, cost, and tool support for AiELN.', ['@model' => $model_id]);
    }
    return (string) $this->t('Local or self-hosted models avoid hosted inference but may respond slowly when the server is busy or the model is large.');
  }

  /**
   * Checks provider setup without revealing its credentials.
   */
  private function providerIsUsable(string $provider_id): bool {
    if (!$provider_id) {
      return FALSE;
    }
    try {
      return $this->providerManager->createInstance($provider_id)->isUsable('chat');
    }
    catch (\Throwable $exception) {
      return FALSE;
    }
  }

  /**
   * Loads the assistant used by the deployed chatbot.
   */
  private function loadAssistant(): ?object {
    $entity_type_manager = $this->entityTypeManager ?? \Drupal::entityTypeManager();
    $storage = $entity_type_manager->getStorage('ai_assistant');
    return $storage->load('agent') ?: (array_values($storage->loadMultiple())[0] ?? NULL);
  }

  /**
   * Returns a provider label.
   */
  private function providerLabel(string $provider_id): string {
    $definition = $this->providerManager->getDefinition($provider_id, FALSE);
    return (string) ($definition['label'] ?? ucfirst($provider_id));
  }

  /**
   * Builds one compact summary card.
   */
  private function summaryCard($label, $value, string $value_class = ''): array {
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-ai-settings__card']],
      'label' => [
        '#markup' => '<span class="eln-ai-settings__label">' . Html::escape((string) $label) . '</span>',
      ],
      'value' => [
        '#markup' => '<span class="eln-ai-settings__value ' . Html::escape($value_class) . '">' . Html::escape((string) $value) . '</span>',
      ],
    ];
  }

}

