<?php

namespace Drupal\eln_secure_key\Plugin\KeyProvider;

use Drupal\Core\Form\FormStateInterface;
use Drupal\eln_secure_key\Security\KeyCipher;
use Drupal\key\Exception\KeyValueNotRetrievedException;
use Drupal\key\Exception\KeyValueNotSetException;
use Drupal\key\KeyInterface;
use Drupal\key\Plugin\KeyPluginFormInterface;
use Drupal\key\Plugin\KeyProviderBase;
use Drupal\key\Plugin\KeyProviderSettableValueInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Stores an authenticated ciphertext while keeping its master key external.
 *
 * @KeyProvider(
 *   id = "aieln_encrypted",
 *   label = @Translation("AiELN encrypted storage"),
 *   description = @Translation("Encrypts the value with libsodium. The master key is stored outside Drupal configuration."),
 *   tags = {"encrypted", "secure"},
 *   key_value = {
 *     "accepted" = TRUE,
 *     "required" = FALSE
 *   }
 * )
 */
final class EncryptedKeyProvider extends KeyProviderBase implements KeyPluginFormInterface, KeyProviderSettableValueInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly KeyCipher $cipher,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('eln_secure_key.cipher'),
    );
  }

  public function defaultConfiguration(): array {
    return ['ciphertext' => ''];
  }

  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form['protection'] = [
      '#type' => 'item',
      '#title' => $this->t('Storage protection'),
      '#markup' => $this->t('Encrypted at rest. The master key is stored separately and the original value is never displayed.'),
    ];
    return $form;
  }

  public function validateConfigurationForm(array &$form, FormStateInterface $form_state): void {
    try {
      $probe = $this->cipher->encrypt('configuration-test');
      $this->cipher->decrypt($probe);
    }
    catch (Throwable $exception) {
      $form_state->setErrorByName('key_provider', $this->t('Encrypted key storage is unavailable: @message', [
        '@message' => $exception->getMessage(),
      ]));
    }
  }

  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    // Never accept ciphertext from the browser. Preserve the server-side value.
    $this->setConfiguration([
      'ciphertext' => $this->configuration['ciphertext'] ?? '',
    ]);
  }

  public function getKeyValue(KeyInterface $key): string {
    $ciphertext = $this->configuration['ciphertext'] ?? '';
    if ($ciphertext === '') {
      return '';
    }

    try {
      return $this->cipher->decrypt($ciphertext);
    }
    catch (Throwable $exception) {
      throw new KeyValueNotRetrievedException(sprintf(
        'Unable to decrypt key "%s": %s',
        $key->id(),
        $exception->getMessage(),
      ), 0, $exception);
    }
  }

  public function setKeyValue(KeyInterface $key, $key_value): bool {
    if (!is_string($key_value)) {
      throw new KeyValueNotSetException('Encrypted key values must be strings.');
    }

    try {
      $this->configuration['ciphertext'] = $this->cipher->encrypt($key_value);
      return TRUE;
    }
    catch (Throwable $exception) {
      throw new KeyValueNotSetException(sprintf(
        'Unable to encrypt key "%s": %s',
        $key->id(),
        $exception->getMessage(),
      ), 0, $exception);
    }
  }

  public function deleteKeyValue(KeyInterface $key): bool {
    $this->configuration['ciphertext'] = '';
    return TRUE;
  }

}

