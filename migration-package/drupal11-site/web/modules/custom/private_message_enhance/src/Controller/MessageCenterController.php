<?php

declare(strict_types=1);

namespace Drupal\private_message_enhance\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\private_message\Entity\PrivateMessageThreadInterface;

/**
 * Renders the unified modular Message Center:
 * - Widget 1: Site Announcements (all lab members, admin-managed).
 * - Widget 2 & 3: Interactive Thread List, Member Waterball Strip, and Chat Pane.
 */
class MessageCenterController extends ControllerBase {

  /**
   * Prevents duplicate announcements cards when threads render.
   */
  public static bool $announcementsRendered = FALSE;

  /**
   * Renders the Message Center page, optionally preselecting a thread ID.
   */
  public function page(?int $initial_thread_id = NULL): array {
    \Drupal::service('private_message.service')->updateLastCheckTime();
    self::$announcementsRendered = TRUE;

    $account = $this->currentUser();
    $csrf = \Drupal::csrfToken()->get(MessageApiController::CSRF_VALUE);

    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-message-center']],
      '#attached' => [
        'library' => [
          'private_message_enhance/form',
          'private_message_enhance/message_center',
        ],
        'drupalSettings' => [
          'elnMessages' => [
            'csrfToken' => $csrf,
            'currentUid' => (int) $account->id(),
            'currentName' => (string) $account->getDisplayName(),
            'initialThreadId' => $initial_thread_id ?: 0,
            'urls' => [
              'bootstrap' => Url::fromRoute('private_message_enhance.api_bootstrap')->toString(),
              'threadBase' => Url::fromUserInput('/api/eln/messages/thread/')->toString(),
              'send' => Url::fromRoute('private_message_enhance.api_send')->toString(),
              'deleteMessageBase' => Url::fromUserInput('/api/eln/messages/message/')->toString(),
              'deleteThreadBase' => Url::fromUserInput('/api/eln/messages/thread/')->toString(),
              'waterballSend' => Url::fromRoute('private_message_enhance.api_waterball_send')->toString(),
              'poll' => Url::fromRoute('private_message_enhance.api_poll')->toString(),
            ],
          ],
        ],
      ],
    ];

    $build['announcements'] = _private_message_enhance_build_announcements_card();

    $build['app'] = [
      '#type' => 'inline_template',
      '#template' => '
        <section id="eln-mc-app" class="eln-mc-app" data-initial-thread="{{ initial_tid }}" aria-label="{{ app_label }}">
          <div class="eln-mc-loading">{{ loading_label }}</div>
        </section>
      ',
      '#context' => [
        'initial_tid' => $initial_thread_id ?: 0,
        'app_label' => $this->t('Personal Messages'),
        'loading_label' => $this->t('Loading conversations...'),
      ],
    ];

    return $build;
  }

  /**
   * Renders /private-messages/{private_message_thread} using the unified workspace.
   */
  public function threadPage(PrivateMessageThreadInterface $private_message_thread): array {
    return $this->page((int) $private_message_thread->id());
  }

}
