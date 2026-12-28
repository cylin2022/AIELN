<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\EventSubscriber;

use Drupal\Core\Routing\LocalRedirectResponse;
use Drupal\Core\Url;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Enforces server-side idle session auto-logout (default: 10 minutes).
 *
 * Ensures that even if a browser tab was asleep or JavaScript timers were
 * throttled, any expired idle session is immediately invalidated before
 * serving protected laboratory content.
 */
final class IdleAutoLogoutSubscriber implements EventSubscriberInterface {

  public const SESSION_KEY = 'eln_last_activity';
  public const DEFAULT_MINUTES = 10;

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // Priority 28 runs right after AuthenticationSubscriber (300) and routing (32).
    return [
      KernelEvents::REQUEST => ['onRequest', 28],
    ];
  }

  /**
   * Checks session idle duration for authenticated requests.
   */
  public function onRequest(RequestEvent $event): void {
    if (!$event->isMainRequest() || PHP_SAPI === 'cli') {
      return;
    }

    $current_user = \Drupal::currentUser();
    if ($current_user->isAnonymous()) {
      return;
    }

    $request = $event->getRequest();
    if (!$request->hasSession()) {
      return;
    }

    $route_name = (string) $request->attributes->get('_route', '');
    if (in_array($route_name, ['user.logout', 'user.logout.confirm', 'eln_ai_config.session_autologout'], TRUE)) {
      return;
    }

    $timeout_minutes = self::getTimeoutMinutes();
    if ($timeout_minutes <= 0) {
      return;
    }

    $timeout_seconds = $timeout_minutes * 60;
    $session = $request->getSession();
    $now = \Drupal::time()->getRequestTime();
    $last_active = (int) $session->get(self::SESSION_KEY, 0);

    if ($last_active > 0 && ($now - $last_active) > $timeout_seconds) {
      user_logout();

      $login_url = Url::fromRoute('user.login', [], [
        'query' => ['autologout' => '1'],
      ])->toString();

      $path = $request->getPathInfo();
      if ($request->isXmlHttpRequest() || str_starts_with($path, '/api/') || str_starts_with($path, '/ajax/')) {
        $event->setResponse(new JsonResponse([
          'error' => 'session_expired',
          'login_url' => $login_url,
        ], 401));
        return;
      }

      $response = new LocalRedirectResponse($login_url);
      $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
      $event->setResponse($response);
      return;
    }

    // Passive background polling must check session expiry above, but must NOT
    // extend the user's idle activity clock.
    if ($route_name === 'private_message_enhance.api_poll') {
      return;
    }

    $session->set(self::SESSION_KEY, $now);
  }

  /**
   * Reads configured idle timeout in minutes (defaults to 10).
   */
  public static function getTimeoutMinutes(): int {
    $raw = \Drupal::config('eln_ai_config.lab_info')->get('idle_timeout_minutes');
    if ($raw === NULL || $raw === '') {
      return self::DEFAULT_MINUTES;
    }
    return max(0, min(480, (int) $raw));
  }

}
