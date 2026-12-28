<?php

namespace Drupal\eln_ai_config\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\user\Entity\User;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Stores a signed-in user's interface language from the language switcher.
 *
 * Interface language is negotiated URL prefix first, then the user's
 * preference. English has no prefix, so a plain URL link to English would
 * fall through to a zh-hant preference; saving the choice avoids that.
 */
class LanguagePreferenceController extends ControllerBase {

  public function set(string $langcode, Request $request): RedirectResponse {
    $language = $this->languageManager()->getLanguage($langcode);
    if (!$language) {
      throw new NotFoundHttpException();
    }
    $account = User::load($this->currentUser()->id());
    if ($account && $account->getPreferredLangcode(FALSE) !== $langcode) {
      $account->set('preferred_langcode', $langcode)->save();
    }
    $destination = (string) $request->query->get('to', '/');
    try {
      // Only local paths; strip any language prefix the old page carried.
      $url = Url::fromUserInput('/' . ltrim($this->stripPrefix($destination), '/'));
    }
    catch (\InvalidArgumentException) {
      $url = Url::fromRoute('<front>');
    }
    $url->setOption('language', $language);
    return new RedirectResponse($url->toString());
  }

  private function stripPrefix(string $path): string {
    if (str_starts_with($path, '//') || preg_match('#^[a-z][a-z0-9+.-]*:#i', $path)) {
      return '/';
    }
    $prefixes = array_filter((array) $this->config('language.negotiation')->get('url.prefixes'));
    $base = rtrim($this->getBasePath(), '/');
    if ($base !== '' && str_starts_with($path, $base . '/')) {
      $path = substr($path, strlen($base));
    }
    foreach ($prefixes as $prefix) {
      if ($path === "/$prefix" || str_starts_with($path, "/$prefix/") || str_starts_with($path, "/$prefix?")) {
        return substr($path, strlen($prefix) + 1) ?: '/';
      }
    }
    return $path;
  }

  private function getBasePath(): string {
    return \Drupal::request()->getBasePath();
  }

}
