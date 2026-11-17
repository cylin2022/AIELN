<?php

namespace Drupal\ckeditor_speech\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configuration form for CKEditor Speech to Text settings.
 */
class CkeditorSpeechSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['ckeditor_speech.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'ckeditor_speech_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('ckeditor_speech.settings');

    $form['stt_backend'] = [
      '#type' => 'radios',
      '#title' => $this->t('Speech-to-Text Backend'),
      '#description' => $this->t('Choose which backend to use for speech recognition.'),
      '#options' => [
        'local_whisper' => $this->t('Local Whisper Server (Streaming) - Requires running whisper_server.py'),
        'browser_whisper' => $this->t('Browser Whisper (Transformers.js) - Runs entirely in browser, no server needed'),
        'web_speech_api' => $this->t('Web Speech API (Browser Native) - Uses browser built-in speech recognition'),
      ],
      '#default_value' => $config->get('stt_backend') ?? 'local_whisper',
    ];

    $form['local_whisper'] = [
      '#type' => 'details',
      '#title' => $this->t('Local Whisper Server Settings'),
      '#open' => TRUE,
      '#states' => [
        'visible' => [
          ':input[name="stt_backend"]' => ['value' => 'local_whisper'],
        ],
      ],
    ];

    $form['local_whisper']['whisper_server_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Whisper Server URL'),
      '#description' => $this->t('The URL of your local Whisper server (e.g., http://localhost:5000).'),
      '#default_value' => $config->get('whisper_server_url') ?? 'http://localhost:5000',
    ];

    $form['local_whisper']['streaming_enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Streaming Transcription'),
      '#description' => $this->t('Use WebSocket for real-time streaming transcription. Falls back to batch mode if unchecked.'),
      '#default_value' => $config->get('streaming_enabled') ?? TRUE,
    ];

    $form['local_whisper']['streaming_chunk_duration'] = [
      '#type' => 'number',
      '#title' => $this->t('Streaming Chunk Duration (seconds)'),
      '#description' => $this->t('Minimum audio duration before sending for transcription. Lower = more responsive, higher = more accurate.'),
      '#default_value' => $config->get('streaming_chunk_duration') ?? 1.5,
      '#min' => 0.5,
      '#max' => 5,
      '#step' => 0.5,
    ];

    $form['browser_whisper'] = [
      '#type' => 'details',
      '#title' => $this->t('Browser Whisper Settings'),
      '#open' => TRUE,
      '#states' => [
        'visible' => [
          ':input[name="stt_backend"]' => ['value' => 'browser_whisper'],
        ],
      ],
    ];

    $form['browser_whisper']['whisper_model'] = [
      '#type' => 'select',
      '#title' => $this->t('Whisper Model'),
      '#description' => $this->t('Smaller models are faster but less accurate. Models are downloaded on first use.'),
      '#options' => [
        'Xenova/whisper-tiny' => $this->t('Tiny (~40MB) - Fastest, lower accuracy'),
        'Xenova/whisper-base' => $this->t('Base (~75MB) - Good balance'),
        'Xenova/whisper-small' => $this->t('Small (~240MB) - Better accuracy'),
      ],
      '#default_value' => $config->get('whisper_model') ?? 'Xenova/whisper-tiny',
    ];

    $form['language_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Language Settings'),
      '#open' => TRUE,
    ];

    $form['language_settings']['default_language'] = [
      '#type' => 'select',
      '#title' => $this->t('Default Language'),
      '#options' => [
        'zh' => $this->t('繁體中文 (Traditional Chinese)'),
        'en' => $this->t('English'),
        'ja' => $this->t('日本語 (Japanese)'),
        'ko' => $this->t('한국어 (Korean)'),
        'auto' => $this->t('Auto-detect'),
      ],
      '#default_value' => $config->get('default_language') ?? 'zh',
    ];

    $form['language_settings']['convert_to_traditional'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Convert Simplified Chinese to Traditional'),
      '#description' => $this->t('Automatically convert Simplified Chinese output to Traditional Chinese.'),
      '#default_value' => $config->get('convert_to_traditional') ?? TRUE,
    ];

    $form['ui_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('UI Settings'),
      '#open' => FALSE,
    ];

    $form['ui_settings']['show_backend_selector'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show Backend Selector in Editor'),
      '#description' => $this->t('Allow users to switch between STT backends directly in the editor.'),
      '#default_value' => $config->get('show_backend_selector') ?? FALSE,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('ckeditor_speech.settings')
      ->set('stt_backend', $form_state->getValue('stt_backend'))
      ->set('whisper_server_url', $form_state->getValue('whisper_server_url'))
      ->set('streaming_enabled', $form_state->getValue('streaming_enabled'))
      ->set('streaming_chunk_duration', $form_state->getValue('streaming_chunk_duration'))
      ->set('whisper_model', $form_state->getValue('whisper_model'))
      ->set('default_language', $form_state->getValue('default_language'))
      ->set('convert_to_traditional', $form_state->getValue('convert_to_traditional'))
      ->set('show_backend_selector', $form_state->getValue('show_backend_selector'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
