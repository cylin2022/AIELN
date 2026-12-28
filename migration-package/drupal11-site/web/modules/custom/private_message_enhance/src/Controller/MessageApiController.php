<?php

declare(strict_types=1);

namespace Drupal\private_message_enhance\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Session\AccountInterface;
use Drupal\private_message\Entity\PrivateMessage;
use Drupal\private_message\Entity\PrivateMessageInterface;
use Drupal\private_message\Entity\PrivateMessageThreadInterface;
use Drupal\user\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * REST JSON API for modular Message Center and instant Waterball alerts.
 */
class MessageApiController extends ControllerBase {

  public const CSRF_VALUE = 'eln_private_messages';
  private const ONLINE_WINDOW_SECONDS = 300;
  private const WATERBALL_WINDOW_SECONDS = 86400;

  /**
   * Shared schema definition for eln_waterball.
   */
  public static function waterballSchema(): array {
    return [
      'description' => 'Stores transient instant waterball messages between lab members.',
      'fields' => [
        'id' => [
          'type' => 'serial',
          'unsigned' => TRUE,
          'not null' => TRUE,
        ],
        'sender_uid' => [
          'type' => 'int',
          'unsigned' => TRUE,
          'not null' => TRUE,
          'default' => 0,
        ],
        'recipient_uid' => [
          'type' => 'int',
          'unsigned' => TRUE,
          'not null' => TRUE,
          'default' => 0,
        ],
        'body' => [
          'type' => 'varchar',
          'length' => 500,
          'not null' => TRUE,
          'default' => '',
        ],
        'created' => [
          'type' => 'int',
          'unsigned' => TRUE,
          'not null' => TRUE,
          'default' => 0,
        ],
        'dismissed' => [
          'type' => 'int',
          'size' => 'tiny',
          'not null' => TRUE,
          'default' => 0,
        ],
      ],
      'primary key' => ['id'],
      'indexes' => [
        'recipient_dismissed' => ['recipient_uid', 'dismissed', 'created'],
        'sender_uid' => ['sender_uid'],
      ],
    ];
  }

  /**
   * Ensures the eln_waterball table exists before querying it.
   */
  public static function ensureWaterballTable(): void {
    $schema = \Drupal::database()->schema();
    if (!$schema->tableExists('eln_waterball')) {
      $schema->createTable('eln_waterball', self::waterballSchema());
    }
  }

  /**
   * GET /api/eln/messages/bootstrap.
   */
  public function bootstrap(Request $request): JsonResponse {
    self::ensureWaterballTable();
    $account = $this->currentUser();
    $uid = (int) $account->id();
    $requested_tid = (int) $request->query->get('thread_id', 0);

    $members = $this->loadLabMembers($uid);
    $threads_data = $this->loadUserThreadSummaries($account, $uid);

    $active_tid = 0;
    if ($requested_tid > 0) {
      foreach ($threads_data['threads'] as $t) {
        if ($t['id'] === $requested_tid) {
          $active_tid = $requested_tid;
          break;
        }
      }
    }
    if ($active_tid === 0 && !empty($threads_data['threads'])) {
      $active_tid = $threads_data['threads'][0]['id'];
    }

    $active_thread = NULL;
    $active_messages = [];
    if ($active_tid > 0) {
      $thread = $this->loadThreadIfMember($active_tid, $uid);
      if ($thread) {
        $this->markThreadAccessed($thread, $account);
        $active_messages = $this->serializeThreadMessages($thread, $account);
        foreach ($threads_data['threads'] as &$summary) {
          if ($summary['id'] === $active_tid) {
            $threads_data['total_unread'] = max(0, $threads_data['total_unread'] - $summary['unread']);
            $summary['unread'] = 0;
            $active_thread = $summary;
          }
        }
        unset($summary);
      }
    }

    return new JsonResponse([
      'status' => 'ok',
      'current_user' => [
        'uid' => $uid,
        'name' => (string) $account->getDisplayName(),
      ],
      'members' => $members,
      'threads' => $threads_data['threads'],
      'total_unread' => $threads_data['total_unread'],
      'active_thread_id' => $active_tid,
      'active_thread' => $active_thread,
      'messages' => $active_messages,
    ]);
  }

  /**
   * GET /api/eln/messages/thread/{thread_id}.
   */
  public function getThread(int $thread_id): JsonResponse {
    $account = $this->currentUser();
    $uid = (int) $account->id();
    $thread = $this->loadThreadIfMember($thread_id, $uid);
    if (!$thread) {
      return new JsonResponse(['error' => 'Conversation not found.'], 404);
    }

    $this->markThreadAccessed($thread, $account);
    $summary = $this->buildThreadSummary($thread, $account, $uid);
    if ($summary !== NULL) {
      $summary['unread'] = 0;
    }

    return new JsonResponse([
      'status' => 'ok',
      'thread' => $summary,
      'messages' => $this->serializeThreadMessages($thread, $account),
    ]);
  }

  /**
   * POST /api/eln/messages/send.
   */
  public function sendMessage(Request $request): JsonResponse {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid CSRF token.'], 403);
    }

    $payload = Json::decode($request->getContent() ?: '{}') ?: [];
    $body = trim((string) ($payload['body'] ?? ''));
    if ($body === '') {
      return new JsonResponse(['error' => (string) $this->t('Message text cannot be empty.')], 400);
    }
    if (mb_strlen($body, 'UTF-8') > 4000) {
      $body = mb_substr($body, 0, 4000, 'UTF-8');
    }

    $account = $this->currentUser();
    $uid = (int) $account->id();
    $sender = User::load($uid);
    if (!$sender) {
      return new JsonResponse(['error' => 'Sender not found.'], 403);
    }

    $thread = NULL;
    $thread_id = isset($payload['thread_id']) ? (int) $payload['thread_id'] : 0;
    if ($thread_id > 0) {
      $thread = $this->loadThreadIfMember($thread_id, $uid);
      if (!$thread) {
        return new JsonResponse(['error' => 'Conversation not found.'], 404);
      }
    }
    else {
      $raw_uids = is_array($payload['recipient_uids'] ?? NULL) ? $payload['recipient_uids'] : [];
      $recipient_uids = array_values(array_unique(array_filter(array_map('intval', $raw_uids), static fn(int $id) => $id > 0 && $id !== $uid)));
      if (empty($recipient_uids)) {
        return new JsonResponse(['error' => (string) $this->t('Please select at least one recipient.')], 400);
      }
      $members = [$sender];
      foreach (User::loadMultiple($recipient_uids) as $u) {
        if ($u->isActive() && $u->hasPermission('use private messaging system')) {
          $members[] = $u;
        }
      }
      if (count($members) < 2) {
        return new JsonResponse(['error' => (string) $this->t('No eligible recipients found.')], 400);
      }
      /** @var \Drupal\private_message\Service\PrivateMessageServiceInterface $pm_service */
      $pm_service = \Drupal::service('private_message.service');
      $thread = $pm_service->getThreadForMembers($members);
    }

    if (!$thread) {
      return new JsonResponse(['error' => 'Unable to open conversation.'], 500);
    }

    $html_body = '<p>' . nl2br(Html::escape($body)) . '</p>';
    $pm = PrivateMessage::create([
      'owner' => $uid,
      'message' => [
        'value' => $html_body,
        'format' => 'basic_html',
      ],
    ]);
    $pm->save();
    $thread->addMessage($pm);
    $thread->save();
    $this->markThreadAccessed($thread, $account);

    $threads_data = $this->loadUserThreadSummaries($account, $uid);
    return new JsonResponse([
      'status' => 'ok',
      'thread_id' => (int) $thread->id(),
      'threads' => $threads_data['threads'],
      'total_unread' => $threads_data['total_unread'],
      'messages' => $this->serializeThreadMessages($thread, $account),
    ]);
  }

  /**
   * POST /api/eln/messages/message/{message_id}/delete.
   */
  public function deleteMessage(int $message_id, Request $request): JsonResponse {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid CSRF token.'], 403);
    }

    $account = $this->currentUser();
    $uid = (int) $account->id();
    $pm = $this->entityTypeManager()->getStorage('private_message')->load($message_id);
    if (!$pm instanceof PrivateMessageInterface) {
      return new JsonResponse(['error' => 'Message not found.'], 404);
    }

    $is_admin = $uid === 1 || $account->hasPermission('administer private messages') || $account->hasPermission('administer nodes');
    if ((int) $pm->getOwnerId() !== $uid && !$is_admin) {
      return new JsonResponse(['error' => 'You can only delete your own messages.'], 403);
    }

    $thread_storage = $this->entityTypeManager()->getStorage('private_message_thread');
    $tids = $thread_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('private_messages', $message_id)
      ->execute();

    $updated_tid = 0;
    foreach ($thread_storage->loadMultiple($tids) as $thread) {
      if (!$thread instanceof PrivateMessageThreadInterface) {
        continue;
      }
      if ((int) $updated_tid === 0 && $thread->isMember($uid)) {
        $updated_tid = (int) $thread->id();
      }
      $list = $thread->get('private_messages');
      foreach ($list as $delta => $item) {
        if ((int) $item->target_id === $message_id) {
          $list->removeItem($delta);
        }
      }
      $thread->save();
    }

    $pm->delete();

    $threads_data = $this->loadUserThreadSummaries($account, $uid);
    $messages = [];
    if ($updated_tid > 0) {
      $thread = $this->loadThreadIfMember($updated_tid, $uid);
      if ($thread) {
        $messages = $this->serializeThreadMessages($thread, $account);
      }
    }

    return new JsonResponse([
      'status' => 'ok',
      'deleted_message_id' => $message_id,
      'thread_id' => $updated_tid,
      'threads' => $threads_data['threads'],
      'total_unread' => $threads_data['total_unread'],
      'messages' => $messages,
    ]);
  }

  /**
   * POST /api/eln/messages/thread/{thread_id}/delete.
   */
  public function deleteThread(int $thread_id, Request $request): JsonResponse {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid CSRF token.'], 403);
    }

    $account = $this->currentUser();
    $uid = (int) $account->id();
    $thread = $this->loadThreadIfMember($thread_id, $uid);
    if (!$thread) {
      return new JsonResponse(['error' => 'Conversation not found.'], 404);
    }

    $user = User::load($uid);
    if (!$user) {
      return new JsonResponse(['error' => 'User not found.'], 403);
    }

    // Do not call $thread->save() afterward because clearAccountHistory() deletes
    // the thread entity automatically once all participants have cleared it.
    $thread->clearAccountHistory($user);

    $threads_data = $this->loadUserThreadSummaries($account, $uid);
    return new JsonResponse([
      'status' => 'ok',
      'deleted_thread_id' => $thread_id,
      'threads' => $threads_data['threads'],
      'total_unread' => $threads_data['total_unread'],
    ]);
  }

  /**
   * POST /api/eln/messages/waterball/send.
   */
  public function sendWaterball(Request $request): JsonResponse {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid CSRF token.'], 403);
    }
    self::ensureWaterballTable();

    $payload = Json::decode($request->getContent() ?: '{}') ?: [];
    $recipient_uid = isset($payload['recipient_uid']) ? (int) $payload['recipient_uid'] : 0;
    $body = trim((string) ($payload['body'] ?? ''));

    $account = $this->currentUser();
    $uid = (int) $account->id();
    if ($recipient_uid <= 0 || $recipient_uid === $uid) {
      return new JsonResponse(['error' => (string) $this->t('Please select a valid recipient.')], 400);
    }
    if ($body === '') {
      return new JsonResponse(['error' => (string) $this->t('Waterball message cannot be empty.')], 400);
    }
    if (mb_strlen($body, 'UTF-8') > 300) {
      $body = mb_substr($body, 0, 300, 'UTF-8');
    }

    $sender = User::load($uid);
    $recipient = User::load($recipient_uid);
    if (!$sender || !$recipient || !$recipient->isActive() || !$recipient->hasPermission('use private messaging system')) {
      return new JsonResponse(['error' => (string) $this->t('Recipient is unavailable.')], 404);
    }

    $now = \Drupal::time()->getRequestTime();
    $wb_id = (int) \Drupal::database()->insert('eln_waterball')
      ->fields([
        'sender_uid' => $uid,
        'recipient_uid' => $recipient_uid,
        'body' => $body,
        'created' => $now,
        'dismissed' => 0,
      ])
      ->execute();

    // Mirror into their 1-on-1 private message thread so the log is kept.
    try {
      /** @var \Drupal\private_message\Service\PrivateMessageServiceInterface $pm_service */
      $pm_service = \Drupal::service('private_message.service');
      $thread = $pm_service->getThreadForMembers([$sender, $recipient]);
      if ($thread) {
        $pm = PrivateMessage::create([
          'owner' => $uid,
          'message' => [
            'value' => '<p>💧 ' . nl2br(Html::escape($body)) . '</p>',
            'format' => 'basic_html',
          ],
        ]);
        $pm->save();
        $thread->addMessage($pm);
        $thread->save();
        $this->markThreadAccessed($thread, $account);
      }
    }
    catch (\Throwable $e) {
      // Waterball delivery succeeded even if thread mirror fails.
    }

    return new JsonResponse([
      'status' => 'ok',
      'waterball' => [
        'id' => $wb_id,
        'sender_uid' => $uid,
        'sender_name' => (string) $sender->getDisplayName(),
        'recipient_uid' => $recipient_uid,
        'recipient_name' => (string) $recipient->getDisplayName(),
        'body' => $body,
        'created' => $now,
        'time_label' => \Drupal::service('date.formatter')->format($now, 'custom', 'H:i'),
      ],
    ]);
  }

  /**
   * POST /api/eln/messages/waterball/{id}/dismiss.
   */
  public function dismissWaterball(int $id, Request $request): JsonResponse {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid CSRF token.'], 403);
    }
    self::ensureWaterballTable();

    $uid = (int) $this->currentUser()->id();
    \Drupal::database()->update('eln_waterball')
      ->fields(['dismissed' => 1])
      ->condition('id', $id)
      ->condition('recipient_uid', $uid)
      ->execute();

    return new JsonResponse(['status' => 'ok', 'id' => $id]);
  }

  /**
   * GET /api/eln/messages/poll.
   */
  public function poll(Request $request): JsonResponse {
    self::ensureWaterballTable();
    $account = $this->currentUser();
    $uid = (int) $account->id();
    $now = \Drupal::time()->getRequestTime();
    $cutoff = $now - self::WATERBALL_WINDOW_SECONDS;

    // Fetch undismissed incoming waterballs from the last 24 hours.
    $rows = \Drupal::database()->select('eln_waterball', 'w')
      ->fields('w', ['id', 'sender_uid', 'body', 'created'])
      ->condition('recipient_uid', $uid)
      ->condition('dismissed', 0)
      ->condition('created', $cutoff, '>=')
      ->orderBy('created', 'ASC')
      ->orderBy('id', 'ASC')
      ->range(0, 10)
      ->execute()
      ->fetchAll();

    $sender_uids = array_values(array_unique(array_map(static fn($r) => (int) $r->sender_uid, $rows)));
    $senders = !empty($sender_uids) ? User::loadMultiple($sender_uids) : [];
    $date_formatter = \Drupal::service('date.formatter');

    $waterballs = [];
    foreach ($rows as $row) {
      $sid = (int) $row->sender_uid;
      $sender = $senders[$sid] ?? NULL;
      $waterballs[] = [
        'id' => (int) $row->id,
        'sender_uid' => $sid,
        'sender_name' => $sender ? (string) $sender->getDisplayName() : ('User #' . $sid),
        'body' => (string) $row->body,
        'created' => (int) $row->created,
        'time_label' => $date_formatter->format((int) $row->created, 'custom', 'H:i'),
      ];
    }

    $threads_data = $this->loadUserThreadSummaries($account, $uid);
    $online_uids = [];
    foreach ($this->loadLabMembers($uid) as $m) {
      if ($m['online']) {
        $online_uids[] = $m['uid'];
      }
    }

    $payload = [
      'status' => 'ok',
      'total_unread' => $threads_data['total_unread'],
      'threads' => $threads_data['threads'],
      'waterballs' => $waterballs,
      'online_uids' => $online_uids,
    ];

    $active_tid = (int) $request->query->get('thread_id', 0);
    if ($active_tid > 0) {
      $thread = $this->loadThreadIfMember($active_tid, $uid);
      if ($thread) {
        $payload['active_messages'] = $this->serializeThreadMessages($thread, $account);
      }
    }

    return new JsonResponse($payload);
  }

  /**
   * Parses stored message HTML into safe inline tokens for DOM rendering.
   */
  public static function parseSafeSegments(string $html): array {
    $html = trim($html);
    if ($html === '') {
      return [];
    }

    $dom = new \DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(TRUE);
    $dom->loadHTML('<?xml encoding="utf-8" ?><div id="pm-root">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    $root = $dom->getElementById('pm-root');
    if (!$root) {
      return [['t' => 'text', 'v' => strip_tags($html)]];
    }

    $segments = [];
    $walk = static function (\DOMNode $node, array &$out, bool $in_strong = FALSE, bool $in_em = FALSE) use (&$walk): void {
      $children = iterator_to_array($node->childNodes);
      $count = count($children);
      foreach ($children as $idx => $child) {
        if ($child instanceof \DOMText) {
          $text = $child->nodeValue;
          if ($text === NULL || $text === '') {
            continue;
          }
          if ($in_strong) {
            $out[] = ['t' => 'strong', 'v' => $text];
          }
          elseif ($in_em) {
            $out[] = ['t' => 'em', 'v' => $text];
          }
          else {
            $out[] = ['t' => 'text', 'v' => $text];
          }
          continue;
        }
        if (!$child instanceof \DOMElement) {
          continue;
        }
        $tag = strtolower($child->tagName);
        if ($tag === 'br') {
          $out[] = ['t' => 'br'];
        }
        elseif ($tag === 'a') {
          $href = trim((string) $child->getAttribute('href'));
          $label = $child->textContent !== '' ? $child->textContent : $href;
          if (preg_match('#^(?:/(?!/)[^\s]*|https?://[^\s]+)$#i', $href)) {
            $out[] = ['t' => 'link', 'href' => $href, 'v' => $label];
          }
          else {
            $out[] = ['t' => 'text', 'v' => $label];
          }
        }
        elseif ($tag === 'strong' || $tag === 'b') {
          $walk($child, $out, TRUE, $in_em);
        }
        elseif ($tag === 'em' || $tag === 'i') {
          $walk($child, $out, $in_strong, TRUE);
        }
        elseif (in_array($tag, ['p', 'div', 'li', 'blockquote', 'h2', 'h3', 'h4', 'h5', 'h6'], TRUE)) {
          $before = count($out);
          $walk($child, $out, $in_strong, $in_em);
          if (count($out) > $before && $idx < $count - 1) {
            $last = end($out);
            if (!$last || $last['t'] !== 'br') {
              $out[] = ['t' => 'br'];
            }
          }
        }
        else {
          $walk($child, $out, $in_strong, $in_em);
        }
      }
    };

    $walk($root, $segments);
    while (!empty($segments) && end($segments)['t'] === 'br') {
      array_pop($segments);
    }

    return $segments;
  }

  /**
   * Loads active lab members (excluding self and synthetic test accounts).
   */
  private function loadLabMembers(int $exclude_uid): array {
    $now = \Drupal::time()->getRequestTime();
    $users = $this->entityTypeManager()->getStorage('user')->loadByProperties(['status' => 1]);
    $list = [];
    foreach ($users as $user) {
      $id = (int) $user->id();
      $acct = (string) $user->getAccountName();
      if ($id <= 0 || $id === $exclude_uid) {
        continue;
      }
      if (preg_match('/^test_(term_)?user_/i', $acct)) {
        continue;
      }
      if (!$user->hasPermission('use private messaging system')) {
        continue;
      }
      $last_access = (int) $user->getLastAccessedTime();
      $list[] = [
        'uid' => $id,
        'name' => (string) $user->getDisplayName(),
        'online' => ($last_access > 0 && ($now - $last_access) <= self::ONLINE_WINDOW_SECONDS),
        'last_access' => $last_access,
      ];
    }

    usort($list, static function (array $a, array $b): int {
      if ($a['online'] !== $b['online']) {
        return $a['online'] ? -1 : 1;
      }
      return strnatcasecmp($a['name'], $b['name']);
    });

    return $list;
  }

  /**
   * Loads visible conversations and unread counts for the current user.
   */
  private function loadUserThreadSummaries(AccountInterface $account, int $uid): array {
    $tids = $this->entityTypeManager()->getStorage('private_message_thread')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('members', $uid)
      ->sort('updated', 'DESC')
      ->range(0, 60)
      ->execute();

    $threads = [];
    $total_unread = 0;
    if (!empty($tids)) {
      $entities = $this->entityTypeManager()->getStorage('private_message_thread')->loadMultiple($tids);
      foreach ($entities as $thread) {
        if (!$thread instanceof PrivateMessageThreadInterface) {
          continue;
        }
        $summary = $this->buildThreadSummary($thread, $account, $uid);
        if ($summary === NULL) {
          continue;
        }
        $total_unread += $summary['unread'];
        $threads[] = $summary;
      }
    }

    return [
      'threads' => $threads,
      'total_unread' => $total_unread,
    ];
  }

  /**
   * Summarizes a single thread for the sidebar, or NULL if cleared by user.
   */
  private function buildThreadSummary(PrivateMessageThreadInterface $thread, AccountInterface $account, int $uid): ?array {
    $visible_messages = $thread->filterUserDeletedMessages($account);
    if (empty($visible_messages)) {
      return NULL;
    }

    $now = \Drupal::time()->getRequestTime();
    $others = [];
    $any_online = FALSE;
    $primary_other_uid = 0;

    foreach ($thread->getMembers() as $m) {
      if (!$m || (int) $m->id() === $uid) {
        continue;
      }
      $mid = (int) $m->id();
      if ($primary_other_uid === 0) {
        $primary_other_uid = $mid;
      }
      $online = ((int) $m->getLastAccessedTime() > 0 && ($now - (int) $m->getLastAccessedTime()) <= self::ONLINE_WINDOW_SECONDS);
      if ($online) {
        $any_online = TRUE;
      }
      $others[] = [
        'uid' => $mid,
        'name' => (string) $m->getDisplayName(),
        'active' => (bool) $m->isActive(),
        'online' => $online,
      ];
    }

    $title = !empty($others)
      ? implode(', ', array_column($others, 'name'))
      : (string) $this->t('Saved note (@me)', ['@me' => $account->getDisplayName()]);

    $last_access = (int) ($thread->getLastAccessTimestamp($account) ?: 0);
    $unread = 0;
    foreach ($visible_messages as $msg) {
      if ((int) $msg->getCreatedTime() > $last_access && (int) $msg->getOwnerId() !== $uid) {
        $unread++;
      }
    }

    $latest = end($visible_messages);
    $raw_text = $latest ? trim(html_entity_decode(strip_tags((string) $latest->get('message')->value), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
    $preview = $raw_text !== '' ? mb_strimwidth((string) preg_replace('/\s+/u', ' ', $raw_text), 0, 56, '…', 'UTF-8') : '';
    $updated = $latest ? (int) $latest->getCreatedTime() : (int) $thread->getUpdatedTime();

    return [
      'id' => (int) $thread->id(),
      'title' => $title,
      'members' => $others,
      'primary_other_uid' => $primary_other_uid,
      'any_online' => $any_online,
      'count' => count($visible_messages),
      'unread' => $unread,
      'preview' => $preview,
      'updated' => $updated,
      'time_label' => \Drupal::service('date.formatter')->format($updated, 'custom', 'm/d H:i'),
    ];
  }

  /**
   * Serializes messages visible to the user inside a thread.
   */
  private function serializeThreadMessages(PrivateMessageThreadInterface $thread, AccountInterface $account): array {
    $uid = (int) $account->id();
    $is_admin = $uid === 1 || $account->hasPermission('administer private messages') || $account->hasPermission('administer nodes');
    $date_formatter = \Drupal::service('date.formatter');

    $out = [];
    foreach ($thread->filterUserDeletedMessages($account) as $pm) {
      if (!$pm instanceof PrivateMessageInterface) {
        continue;
      }
      $owner_uid = (int) $pm->getOwnerId();
      $owner = $pm->getOwner();
      $created = (int) $pm->getCreatedTime();
      $out[] = [
        'id' => (int) $pm->id(),
        'owner_uid' => $owner_uid,
        'owner_name' => $owner ? (string) $owner->getDisplayName() : ('User #' . $owner_uid),
        'is_self' => ($owner_uid === $uid),
        'can_delete' => ($owner_uid === $uid || $is_admin),
        'created' => $created,
        'time_label' => $date_formatter->format($created, 'custom', 'Y/m/d H:i'),
        'segments' => self::parseSafeSegments((string) $pm->get('message')->value),
      ];
    }

    return $out;
  }

  /**
   * Loads a thread only if the given user is a member.
   */
  private function loadThreadIfMember(int $thread_id, int $uid): ?PrivateMessageThreadInterface {
    if ($thread_id <= 0) {
      return NULL;
    }
    $thread = $this->entityTypeManager()->getStorage('private_message_thread')->load($thread_id);
    if ($thread instanceof PrivateMessageThreadInterface && $thread->isMember($uid)) {
      return $thread;
    }
    return NULL;
  }

  /**
   * Ensures a pm_thread_history row exists before updating last access timestamp.
   */
  private function markThreadAccessed(PrivateMessageThreadInterface $thread, AccountInterface $account): void {
    if ($thread->getLastAccessTimestamp($account) === FALSE) {
      $thread->addHistoryRecord($account);
    }
    $thread->updateLastAccessTime($account);
  }

  /**
   * Validates CSRF token on POST requests.
   */
  private function validateCsrf(Request $request): bool {
    $token = (string) $request->headers->get('X-CSRF-Token', '');
    return $token !== '' && \Drupal::csrfToken()->validate($token, self::CSRF_VALUE);
  }

}
