<?php

namespace Drupal\eln_secure_key\Security;

use Drupal\Core\Site\Settings;
use RuntimeException;

/**
 * Encrypts Key values with a master key stored outside Drupal configuration.
 */
final class KeyCipher {

  private const PREFIX = 'aieln:v1:';
  private const KEY_BYTES = SODIUM_CRYPTO_SECRETBOX_KEYBYTES;

  /**
   * Encrypts a plaintext secret using authenticated encryption.
   */
  public function encrypt(string $plaintext): string {
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, $this->masterKey());

    return self::PREFIX . base64_encode($nonce . $ciphertext);
  }

  /**
   * Decrypts and authenticates a stored secret.
   */
  public function decrypt(string $payload): string {
    if (!str_starts_with($payload, self::PREFIX)) {
      throw new RuntimeException('The stored key value is not in the encrypted AiELN format.');
    }

    $encoded = substr($payload, strlen(self::PREFIX));
    $decoded = base64_decode($encoded, TRUE);
    if ($decoded === FALSE || strlen($decoded) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
      throw new RuntimeException('The encrypted key value is malformed.');
    }

    $nonce = substr($decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $ciphertext = substr($decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, $this->masterKey());
    if ($plaintext === FALSE) {
      throw new RuntimeException('The encrypted key value failed authentication.');
    }

    return $plaintext;
  }

  /**
   * Returns the encryption key without placing it in Drupal configuration.
   */
  private function masterKey(): string {
    if (!function_exists('sodium_crypto_secretbox')) {
      throw new RuntimeException('The PHP sodium extension is required for encrypted API keys.');
    }

    $environment_key = getenv('AIELN_KEY_ENCRYPTION_KEY');
    if (is_string($environment_key) && trim($environment_key) !== '') {
      return $this->normalizeKey(trim($environment_key));
    }

    $path = getenv('AIELN_KEY_ENCRYPTION_KEY_FILE');
    if (!is_string($path) || trim($path) === '') {
      $path = Settings::get('aieln_key_encryption_key_file');
    }
    if (!is_string($path) || trim($path) === '') {
      $path = dirname(DRUPAL_ROOT) . '/private/.keys/aieln-master.key';
    }

    return $this->keyFromFile($path);
  }

  /**
   * Loads or securely creates the master-key file.
   */
  private function keyFromFile(string $path): string {
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0700, TRUE) && !is_dir($directory)) {
      throw new RuntimeException(sprintf('Unable to create the key directory "%s".', $directory));
    }
    @chmod($directory, 0700);

    if (!is_file($path)) {
      $temporary = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
      $encoded = base64_encode(random_bytes(self::KEY_BYTES)) . PHP_EOL;
      if (file_put_contents($temporary, $encoded, LOCK_EX) === FALSE) {
        throw new RuntimeException(sprintf('Unable to create the master key file "%s".', $path));
      }
      @chmod($temporary, 0600);
      if (!rename($temporary, $path)) {
        @unlink($temporary);
        throw new RuntimeException(sprintf('Unable to install the master key file "%s".', $path));
      }
    }

    @chmod($path, 0600);
    $stored = file_get_contents($path);
    if ($stored === FALSE || trim($stored) === '') {
      throw new RuntimeException(sprintf('The master key file "%s" is empty or unreadable.', $path));
    }

    return $this->normalizeKey(trim($stored));
  }

  /**
   * Accepts a 32-byte Base64 key, 64-character hex key, or strong passphrase.
   */
  private function normalizeKey(string $stored): string {
    $decoded = base64_decode($stored, TRUE);
    if ($decoded !== FALSE && strlen($decoded) === self::KEY_BYTES) {
      return $decoded;
    }

    if (ctype_xdigit($stored) && strlen($stored) === self::KEY_BYTES * 2) {
      $decoded = hex2bin($stored);
      if ($decoded !== FALSE) {
        return $decoded;
      }
    }

    if (strlen($stored) < 32) {
      throw new RuntimeException('AIELN_KEY_ENCRYPTION_KEY must contain at least 32 characters.');
    }

    return sodium_crypto_generichash($stored, '', self::KEY_BYTES);
  }

}

