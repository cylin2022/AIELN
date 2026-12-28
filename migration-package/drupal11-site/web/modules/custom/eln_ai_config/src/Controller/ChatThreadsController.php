<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Controller\ControllerBase;
use Drupal\ai_assistant_api\Entity\AiAssistant;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Per-user multi-conversation history manager for Stella / 小星 / きらり.
 *
 * Allows authenticated users to list saved chat threads, start a new chat
 * without erasing previous threads, switch back to any historical thread,
 * and delete individual threads.
 */
class ChatThreadsController extends ControllerBase {

  private const ASSISTANT_ID = 'agent';
  private const MEMORY_COLLECTION = 'tempstore.private.ai_chat_memory';
  private const CSRF_VALUE = 'eln_chat_threads';

  /**
   * Lists all non-expired chat threads owned by the current user.
   */
  public function listThreads(): JsonResponse {
    $uid = (int) $this->currentUser()->id();
    $assistant = $this->loadAssistant();
    if (!$assistant) {
      return new JsonResponse(['error' => 'Assistant not configured.'], 404);
    }

    /** @var \Drupal\ai_assistant_api\AiAssistantApiRunner $runner */
    $runner = \Drupal::service('ai_assistant_api.runner');
    $runner->setAssistant($assistant);
    $current_tid = (string) ($runner->getCurrentThreadsKey() ?: $runner->getThreadsKey());

    $threads = $this->fetchUserThreads($uid, $current_tid);

    return new JsonResponse([
      'status' => 'ok',
      'current_thread_id' => $current_tid,
      'csrf_token' => \Drupal::csrfToken()->get(self::CSRF_VALUE),
      'threads' => $threads,
    ]);
  }

  /**
   * Starts a brand-new conversation thread while preserving previous threads.
   */
  public function newThread(Request $request): JsonResponse {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid CSRF token.'], 403);
    }

    $assistant = $this->loadAssistant();
    if (!$assistant) {
      return new JsonResponse(['error' => 'Assistant not configured.'], 404);
    }

    /** @var \Drupal\ai_assistant_api\AiAssistantApiRunner $runner */
    $runner = \Drupal::service('ai_assistant_api.runner');
    $runner->setAssistant($assistant);

    $new_tid = bin2hex(random_bytes(16));
    $runner->setCurrentThreadsKey($new_tid);
    $runner->setThreadsKey($new_tid);

    return new JsonResponse([
      'status' => 'ok',
      'thread_id' => $new_tid,
      'messages' => [],
    ]);
  }

  /**
   * Switches the active thread to an existing user-owned thread and returns HTML messages.
   */
  public function switchThread(Request $request): JsonResponse {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid CSRF token.'], 403);
    }

    $payload = Json::decode($request->getContent() ?: '{}') ?: [];
    $tid = isset($payload['thread_id']) ? trim((string) $payload['thread_id']) : '';
    if (!$this->isValidThreadId($tid)) {
      return new JsonResponse(['error' => 'Invalid thread ID.'], 400);
    }

    $assistant = $this->loadAssistant();
    if (!$assistant) {
      return new JsonResponse(['error' => 'Assistant not configured.'], 404);
    }

    /** @var \Drupal\ai_assistant_api\AiAssistantApiRunner $runner */
    $runner = \Drupal::service('ai_assistant_api.runner');
    $runner->setAssistant($assistant);

    $chat_memory = $assistant->getChatMemory();
    if ($chat_memory && !$chat_memory->hasThread($tid) && $tid !== (string) $runner->getCurrentThreadsKey()) {
      return new JsonResponse(['error' => 'Conversation not found.'], 404);
    }

    $runner->setCurrentThreadsKey($tid);
    $runner->setThreadsKey($tid);

    return new JsonResponse([
      'status' => 'ok',
      'thread_id' => $tid,
      'messages' => $this->renderThreadMessages($runner, $tid),
    ]);
  }

  /**
   * Deletes a single user-owned conversation thread.
   */
  public function deleteThread(Request $request): JsonResponse {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid CSRF token.'], 403);
    }

    $payload = Json::decode($request->getContent() ?: '{}') ?: [];
    $tid = isset($payload['thread_id']) ? trim((string) $payload['thread_id']) : '';
    if (!$this->isValidThreadId($tid)) {
      return new JsonResponse(['error' => 'Invalid thread ID.'], 400);
    }

    $assistant = $this->loadAssistant();
    if (!$assistant) {
      return new JsonResponse(['error' => 'Assistant not configured.'], 404);
    }

    /** @var \Drupal\ai_assistant_api\AiAssistantApiRunner $runner */
    $runner = \Drupal::service('ai_assistant_api.runner');
    $runner->setAssistant($assistant);
    $current_tid = (string) ($runner->getCurrentThreadsKey() ?: '');

    $chat_memory = $assistant->getChatMemory();
    if ($chat_memory) {
      $chat_memory->deleteThread($tid);
    }
    try {
      $runner->getTempStore()->delete($tid);
    }
    catch (\Throwable $e) {
      // Ignore missing tempstore metadata entry.
    }

    $switched = FALSE;
    $active_tid = $current_tid;
    $messages = [];

    if ($tid === $current_tid || $active_tid === '') {
      $switched = TRUE;
      $uid = (int) $this->currentUser()->id();
      $remaining = $this->fetchUserThreads($uid, '');
      if (!empty($remaining)) {
        $active_tid = $remaining[0]['thread_id'];
        $runner->setCurrentThreadsKey($active_tid);
        $runner->setThreadsKey($active_tid);
        $messages = $this->renderThreadMessages($runner, $active_tid);
      }
      else {
        $active_tid = bin2hex(random_bytes(16));
        $runner->setCurrentThreadsKey($active_tid);
        $runner->setThreadsKey($active_tid);
        $messages = [];
      }
    }

    return new JsonResponse([
      'status' => 'ok',
      'deleted_thread_id' => $tid,
      'active_thread_id' => $active_tid,
      'switched' => $switched,
      'messages' => $messages,
    ]);
  }

  /**
   * Fetches and summarizes all saved threads belonging strictly to $uid.
   */
  private function fetchUserThreads(int $uid, string $current_tid): array {
    $db = \Drupal::database();
    $prefix = $uid . ':';
    $rows = $db->select('key_value_expire', 'kv')
      ->fields('kv', ['name', 'value', 'expire'])
      ->condition('collection', self::MEMORY_COLLECTION)
      ->condition('name', $db->escapeLike($prefix) . '%', 'LIKE')
      ->condition('expire', \Drupal::time()->getRequestTime(), '>')
      ->execute()
      ->fetchAll();

    $threads = [];
    $found_current = FALSE;

    foreach ($rows as $row) {
      $tid = substr((string) $row->name, strlen($prefix));
      if (!$this->isValidThreadId($tid)) {
        continue;
      }
      $obj = @unserialize((string) $row->value, ['allowed_classes' => [\stdClass::class]]);
      if (!is_object($obj) || (int) ($obj->owner ?? 0) !== $uid || !is_array($obj->data ?? NULL)) {
        continue;
      }
      $data = $obj->data;
      $msgs = is_array($data['messages'] ?? NULL) ? $data['messages'] : [];
      if (empty($msgs) && $tid !== $current_tid) {
        continue;
      }

      $updated = (int) ($data['updated'] ?? $data['created'] ?? 0);
      $title = $this->deriveThreadTitle($msgs);
      if ($tid === $current_tid) {
        $found_current = TRUE;
      }

      $threads[] = [
        'thread_id' => $tid,
        'title' => $title,
        'message_count' => count($msgs),
        'updated' => $updated,
        'updated_label' => $updated > 0
          ? \Drupal::service('date.formatter')->format($updated, 'custom', 'm/d H:i')
          : '',
        'active' => ($tid === $current_tid),
      ];
    }

    usort($threads, static fn(array $a, array $b): int => ($b['updated'] <=> $a['updated']));

    if ($current_tid !== '' && !$found_current && $this->isValidThreadId($current_tid)) {
      array_unshift($threads, [
        'thread_id' => $current_tid,
        'title' => (string) $this->t('New conversation'),
        'message_count' => 0,
        'updated' => \Drupal::time()->getRequestTime(),
        'updated_label' => (string) $this->t('Current'),
        'active' => TRUE,
      ]);
    }

    return array_slice($threads, 0, 40);
  }

  /**
   * Derives a concise human-readable title from the first user prompt.
   */
  private function deriveThreadTitle(array $msgs): string {
    foreach ($msgs as $m) {
      if (!is_array($m) || ($m['role'] ?? '') !== 'user') {
        continue;
      }
      $text = trim((string) ($m['text'] ?? $m['message'] ?? ''));
      if ($text === '' || $text === 'dummy_loading' || $text === 'Retry with General Knowledge') {
        continue;
      }
      $first_line = trim((string) preg_split('/\r?\n/', $text, 2)[0]);
      $first_line = preg_replace('/\s+/', ' ', $first_line) ?? $first_line;
      if (mb_strlen($first_line) > 42) {
        return mb_substr($first_line, 0, 42) . '…';
      }
      return $first_line !== '' ? $first_line : (string) $this->t('New conversation');
    }
    return (string) $this->t('New conversation');
  }

  /**
   * Renders stored thread messages into DeepChat HTML format with buttons.
   */
  private function renderThreadMessages($runner, string $tid): array {
    $runner->setThreadsKey($tid);
    $raw_messages = $runner->getMessageHistory();
    if (empty($raw_messages)) {
      return [];
    }

    $converter = NULL;
    if (class_exists('League\CommonMark\GithubFlavoredMarkdownConverter')) {
      $converter = new \League\CommonMark\GithubFlavoredMarkdownConverter();
    }
    elseif (class_exists('League\CommonMark\CommonMarkConverter')) {
      $converter = new \League\CommonMark\CommonMarkConverter();
    }

    $buttons_html = '';
    if (\Drupal::hasService('ai_chatbot.buttons')) {
      $module_path = \Drupal::service('extension.list.module')->getPath('ai_chatbot');
      $buttons = [
        [
          'svg' => $module_path . '/assets/copy-icon.svg',
          'class' => ['copy'],
          'alt' => $this->t('Copy message'),
          'title' => $this->t('Copy message'),
          'weight' => 0,
        ],
        [
          'svg' => $module_path . '/assets/insert-icon.svg',
          'class' => ['insert-to-editor'],
          'alt' => $this->t('Insert into ELN Editor'),
          'title' => $this->t('Insert into ELN Editor'),
          'weight' => 1,
        ],
      ];
      $buttons_html = \Drupal::service('ai_chatbot.buttons')->getRenderedButtons($buttons, self::ASSISTANT_ID, $tid, TRUE);
    }

    $out = [];
    foreach ($raw_messages as $message) {
      $role = (string) ($message['role'] ?? 'user');
      $msg_text = (string) ($message['message'] ?? '');
      if ($role === 'assistant' || $role === 'ai') {
        $msg_text = preg_replace('/`+\s*(\[[^\]\r\n]+\]\([^\)\s]+\))\s*`+/u', '$1', $msg_text) ?? $msg_text;
        $msg_text = preg_replace('/`+(\[[^\]\r\n]+\])`+\s*\(([^\)\s]+)\)/u', '$1($2)', $msg_text) ?? $msg_text;
        $msg_text = preg_replace('/(\[[^\]\r\n]+\])\s*`+\(([^\)\s]+)\)`+/u', '$1($2)', $msg_text) ?? $msg_text;
        $msg_text = preg_replace('/`+(\/(?:(?:ja|zh-hant|en)\/)?(?:node|taxonomy\/term|forum)\/\d+)`+/u', '[$1]($1)', $msg_text) ?? $msg_text;
        if (class_exists(\Drupal\ai_chatbot\Utility\TraditionalChineseNormalizer::class)) {
          $msg_text = \Drupal\ai_chatbot\Utility\TraditionalChineseNormalizer::normalizeIfZhHant($msg_text);
        }
      }
      $html = $converter ? $converter->convert($msg_text)->__toString() : htmlspecialchars($msg_text, ENT_QUOTES, 'UTF-8');
      if ($role === 'assistant' || $role === 'ai') {
        $html .= $buttons_html;
      }
      $out[] = [
        'role' => ($role === 'assistant') ? 'ai' : $role,
        'html' => $html,
      ];
    }
    return $out;
  }

  /**
   * Validates CSRF token from header.
   */
  private function validateCsrf(Request $request): bool {
    $token = (string) $request->headers->get('X-CSRF-Token', '');
    return $token !== '' && \Drupal::csrfToken()->validate($token, self::CSRF_VALUE);
  }

  /**
   * Validates thread ID format against strict allow-list.
   */
  private function isValidThreadId(string $tid): bool {
    return (bool) preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $tid);
  }

  /**
   * Loads the default AiELN assistant entity.
   */
  private function loadAssistant(): ?AiAssistant {
    $entity = $this->entityTypeManager()->getStorage('ai_assistant')->load(self::ASSISTANT_ID);
    return $entity instanceof AiAssistant ? $entity : NULL;
  }

}
