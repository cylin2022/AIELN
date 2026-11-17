<?php

namespace Drupal\eln_secure_key\Plugin\KeyInput;

use Drupal\Core\Form\FormStateInterface;
use Drupal\key\Plugin\KeyInputBase;

/**
 * Accepts replacement keys without ever rendering an existing value.
 *
 * @KeyInput(
 *   id = "secure_password",
 *   label = @Translation("Secure password field"),
 *   description = @Translation("A password field that never returns the saved key to the browser.")
 * )
 */
final class SecurePasswordKeyInput extends KeyInputBase {

  public function defaultConfiguration(): array {
    return [
      'base64_encoded' => FALSE,
    ];
  }

  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $key_value_data = $form_state->get('key_value');
    $has_existing_value = !empty($key_value_data['processed_original']);

    $form['key_value'] = [
      '#type' => 'password',
      '#title' => $this->t('Key value'),
      '#required' => !$has_existing_value && $form_state->getFormObject()->getEntity()->getKeyProvider()->getPluginDefinition()['key_value']['required'],
      '#maxlength' => 4096,
      '#attributes' => ['autocomplete' => 'new-password'],
      '#description' => $has_existing_value
        ? $this->t('A key is stored securely. Leave this field blank to keep it, or enter a replacement.')
        : $this->t('The value will be encrypted before it is stored.'),
    ];

    return $form;
  }

  public function processSubmittedKeyValue(FormStateInterface $form_state): array {
    $settings = $form_state->getValues();
    $key_value_data = $form_state->get('key_value');
    $submitted = isset($settings['key_value']) && is_scalar($settings['key_value'])
      ? (string) $settings['key_value']
      : '';

    // An empty password field means "keep the existing value". Return the
    // obscured marker so KeyFormBase does not schedule a replacement.
    if ($submitted === '' && !empty($key_value_data['processed_original'])) {
      $processed = [
        'submitted' => $key_value_data['obscured'],
        'processed_submitted' => $key_value_data['processed_original'],
      ];
    }
    else {
      $processed = [
        'submitted' => $submitted,
        'processed_submitted' => !empty($settings['base64_encoded'])
          ? base64_decode($submitted)
          : $submitted,
      ];
    }

    unset($settings['key_value']);
    $form_state->setValues($settings);
    return $processed;
  }

}

