<?php

/**
 * @file
 * Drush integration check for attended updates. Retains private test backups.
 * Prepares an update only in a sandbox and discards it; never applies it live.
 */

use Drupal\Core\Session\UserSession;
use Drupal\eln_ai_config\Service\WebUpdateBackup;
use Drupal\package_manager\Event\SandboxValidationEvent;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

$check = static function (bool $ok, string $message): void {
  if (!$ok) {
    throw new RuntimeException($message);
  }
};
$original = \Drupal::currentUser()->getAccount();
\Drupal::request()->setSession(new Session(new MockArraySessionStorage()));
$manager = NULL;
$created = FALSE;
try {
  foreach (['administrator' => TRUE, 'content_editor' => FALSE, 'authenticated' => FALSE] as $role => $allowed) {
    $account = new UserSession(['uid' => 960000 + strlen($role), 'roles' => ['authenticated', $role]]);
    foreach (['eln_ai_config.system_updates', 'automatic_updates.update_form', 'automatic_updates.module_update', 'automatic_updates.theme_update'] as $route) {
      $check(\Drupal::service('access_manager')->checkNamedRoute($route, [], $account) === $allowed, "$role $route access");
    }
  }
  echo "PASS: system administrator routes; editor/member denied\n";
  $check(\Drupal::config('automatic_updates.settings')->get('unattended.level') === 'disable', 'Unattended updates must remain disabled');
  \Drupal::currentUser()->setAccount(\Drupal\user\Entity\User::load(1));
  $manager = \Drupal::service('Drupal\\automatic_updates\\ExtensionUpdateSandboxManager');
  $check($manager->isAvailable(), 'Another update is in progress; do not interfere');
  $guard = \Drupal::service('eln_ai_config.web_update_backup_guard');
  $event = new class($manager) extends SandboxValidationEvent {};
  $guard->validate($event);
  $check(count($event->getResults()) === 1, 'Missing backup must block an update');
  echo "PASS: missing backup blocks updates\n";

  $stamp = (new DateTimeImmutable('now', new DateTimeZone('Asia/Taipei')))->format('Ymd_His') . '_' . bin2hex(random_bytes(3));
  $context = [];
  WebUpdateBackup::database($stamp, $context);
  echo "PASS: database backup created and verified\n";
  WebUpdateBackup::code($stamp, $context);
  echo "PASS: code/files backup created and verified\n";
  $response = WebUpdateBackup::finish(TRUE, $context['results'], [], '');
  $check(str_contains($response->getTargetUrl(), '/admin/reports/updates/update'), 'Successful backup must lead to package selection');
  $check(WebUpdateBackup::hasValidBackup(), 'Completed backup not recognized');
  $event = new class($manager) extends SandboxValidationEvent {};
  $guard->validate($event);
  $check(!$event->getResults(), 'Completed backup should permit staging');
  echo "PASS: backup proof permits update preparation\n";

  $root = dirname(DRUPAL_ROOT);
  $before = hash_file('sha256', $root . '/composer.lock');
  \Drupal::moduleHandler()->loadInclude('update', 'inc', 'update.compare');
  $projects = update_calculate_project_data(update_get_available(FALSE));
  $selected = [];
  foreach (['flag', 'migrate_plus', 'migrate_tools', 'entity_browser'] as $project) {
    $version = $projects[$project]['recommended'] ?? NULL;
    if ($version && isset((new \Drupal\package_manager\ProjectInfo($project))->getInstallableReleases()[$version])) {
      $selected = [$project => $version];
      break;
    }
  }
  if (!$selected) {
    echo "SKIP: no supported extension update available for sandbox verification\n";
    return;
  }
  $manager->begin($selected);
  $created = TRUE;
  echo "PASS: native sandbox created\n";
  $manager->stage();
  $check(is_file($manager->getSandboxDirectory() . '/composer.lock'), 'Missing staged lock file');
  $check($before === hash_file('sha256', $root . '/composer.lock'), 'Active project changed during staging');
  echo "PASS: native Composer update prepared in sandbox; active lock file unchanged\n";
}
finally {
  if ($created && !$manager->isAvailable()) {
    $manager->destroy();
    echo "PASS: sandbox discarded without applying updates\n";
  }
  \Drupal::currentUser()->setAccount($original);
}
