<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Keeps 小星's Ollama models (chat, embeddings, translator) loaded while the site is in use.
 *
 * The Ollama host unloads idle models (5 min by default) and loading the
 * 小星 chat model or the query translator takes 10-20 s. After the response
 * has been sent to a signed-in user (kernel.terminate, so nobody waits), at
 * most once per interval this asks Ollama to load each model and keep it for
 * keep_alive. Models therefore stay warm during use and are released after a
 * quiet period, leaving GPU memory to other services on the shared host.
 *
 * Settings (config eln_ai_config.rag, all optional):
 *   warmup: FALSE disables this.
 *   warmup_interval: seconds between checks, default 300.
 *   translation_keep_alive: default 2h (also used by query translation).
 *   translation_model / query_translation: see MysqlProvider.
 */
final class OllamaWarmup implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [KernelEvents::TERMINATE => ['onTerminate', -100]];
  }

  /**
   * Refreshes keep_alive for the chat and translation models.
   */
  public function onTerminate(TerminateEvent $event): void {
    try {
      if (\Drupal::currentUser()->isAnonymous() || !$event->isMainRequest()) {
        return;
      }
      $settings = \Drupal::config('eln_ai_config.rag');
      if ($settings->get('warmup') === FALSE) {
        return;
      }
      $state = \Drupal::state();
      $now = \Drupal::time()->getRequestTime();
      $interval = (int) ($settings->get('warmup_interval') ?: 300);
      if ($now - (int) $state->get('eln_ai_config.ollama_warmup_last', 0) < $interval) {
        return;
      }
      // Claim the slot first so concurrent requests don't all warm up.
      $state->set('eln_ai_config.ollama_warmup_last', $now);

      $models = [];
      $embedding_model = NULL;
      $assistant = \Drupal::entityTypeManager()->getStorage('ai_assistant')->load('agent');
      if ($assistant && (string) $assistant->get('llm_provider') === 'ollama') {
        // The assistant stores the provider's machine name (gpt_oss_eln_20b);
        // map it back to the Ollama model name.
        $machine = (string) $assistant->get('llm_model');
        $known = \Drupal::state()->get('ai_provider_ollama.models') ?? [];
        $models[] = $known[$machine] ?? $machine;
      }
      // Embedding model used by 小星's notebook search (e.g. bge-m3).
      $server = \Drupal::entityTypeManager()->getStorage('search_api_server')->load('mysql_vector_database');
      $engine = $server ? (string) ($server->getBackendConfig()['embeddings_engine'] ?? '') : '';
      if (str_starts_with($engine, 'ollama__')) {
        $embedding_model = substr($engine, strlen('ollama__'));
        $models[] = $embedding_model;
      }
      if ($settings->get('query_translation') !== FALSE) {
        $models[] = (string) ($settings->get('translation_model') ?: 'gemma3-eln-mt:27b');
      }
      $models = array_unique(array_filter($models));
      if (!$models) {
        return;
      }

      $ollama = \Drupal::config('ai_provider_ollama.settings');
      $base = rtrim((string) ($ollama->get('host_name') ?: 'http://127.0.0.1'), '/') . ':' . (int) ($ollama->get('port') ?: 11434);
      $keep_alive = (string) ($settings->get('translation_keep_alive') ?: '2h');
      $client = \Drupal::httpClient();
      foreach ($models as $model) {
        try {
          // A request without a prompt/input only loads the model and resets
          // its keep_alive timer. Embedding models reject /api/generate.
          $is_embedding = ($model === $embedding_model);
          $client->post($base . ($is_embedding ? '/api/embed' : '/api/generate'), [
            'json' => ['model' => $model, 'keep_alive' => $keep_alive] + ($is_embedding ? ['input' => ''] : []),
            'timeout' => 120,
            'connect_timeout' => 3,
          ]);
        }
        catch (\Throwable $e) {
          \Drupal::logger('eln_ai_config')->notice('Ollama warm-up of @model failed: @msg', ['@model' => $model, '@msg' => $e->getMessage()]);
        }
      }
    }
    catch (\Throwable $e) {
      \Drupal::logger('eln_ai_config')->notice('Ollama warm-up skipped: @msg', ['@msg' => $e->getMessage()]);
    }
  }

}
