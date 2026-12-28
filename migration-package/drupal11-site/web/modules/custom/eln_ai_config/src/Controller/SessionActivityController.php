<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\eln_ai_config\EventSubscriber\IdleAutoLogoutSubscriber;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Handles CSRF-protected session keepalive pings and automatic idle logout.
 */
final class SessionActivityController extends ControllerBase {

  public const CSRF_VALUE = 'eln_session_idle';

  /**
   * Refreshes server-side activity timestamp when user actively interacts.
   */
  public function ping(Request $request): JsonResponse {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid CSRF token.'], 403);
    }

    $now = \Drupal::time()->getRequestTime();
    if ($request->hasSession()) {
      $request->getSession()->set(IdleAutoLogoutSubscriber::SESSION_KEY, $now);
    }

    $response = new JsonResponse([
      'status' => 'ok',
      'timeout_seconds' => IdleAutoLogoutSubscriber::getTimeoutMinutes() * 60,
    ]);
    $response->headers->set('Cache-Control', 'no-store');
    return $response;
  }

  /**
   * Destroys the server-side Drupal session when idle countdown reaches zero.
   */
  public function autoLogout(Request $request): JsonResponse {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid CSRF token.'], 403);
    }

    if ($this->currentUser()->isAuthenticated()) {
      user_logout();
    }

    $login_url = Url::fromRoute('user.login', [], [
      'query' => ['autologout' => '1'],
    ])->toString();

    $response = new JsonResponse([
      'status' => 'logged_out',
      'redirect' => $login_url,
    ]);
    $response->headers->set('Cache-Control', 'no-store');
    return $response;
  }

  /**
   * Validates X-CSRF-Token header.
   */
  private function validateCsrf(Request $request): bool {
    $token = (string) $request->headers->get('X-CSRF-Token', '');
    return $token !== '' && \Drupal::csrfToken()->validate($token, self::CSRF_VALUE);
  }

}
