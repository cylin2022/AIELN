<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Form;

use Drupal\ai\AiProviderPluginManager;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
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

  public function __construct(
    private readonly AiProviderPluginManager $providerManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('ai.provider'),
      $container->get('entity_type.manager'),
      $container->get('module_handler'),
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
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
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
    $storage = $this->entityTypeManager->getStorage('ai_assistant');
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

