<?php

/**
 * @file
 * Read-only fixture check for the pre-apply permission guard; changes no package.
 */

use Drupal\automatic_updates\UpdateSandboxManager;
use Drupal\package_manager\Event\PreApplyEvent;
use Drupal\eln_ai_config\Service\WebUpdateBackup;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use PhpTuf\ComposerStager\API\Path\Factory\PathListFactoryInterface;

$original = \Drupal::currentUser()->getAccount();
\Drupal::currentUser()->setAccount(\Drupal\user\Entity\User::load(1));
\Drupal::request()->setSession(new Session(new MockArraySessionStorage()));
\Drupal::request()->getSession()->set(WebUpdateBackup::SESSION_KEY, [
  'uid' => 1,
  'created' => \Drupal::time()->getCurrentTime(),
  'database' => 'aieln_before_web_updates_20261121.sql.gz',
  'code' => 'aieln_code_before_web_updates_20261121.tar.gz',
]);
$dir = sys_get_temp_dir() . '/aieln-permission-fixture-' . bin2hex(random_bytes(5));
mkdir($dir, 0700);
try {
  $manager = new class($dir) extends UpdateSandboxManager {
    public function __construct(private readonly string $directory) {}
    public function getSandboxDirectory(): string { return $this->directory; }
  };
  $lock = json_decode(file_get_contents(dirname(DRUPAL_ROOT) . '/composer.lock'), TRUE, 512, JSON_THROW_ON_ERROR);
  file_put_contents($dir . '/composer.lock', json_encode($lock));
  $paths = \Drupal::service(PathListFactoryInterface::class)->create();
  $guard = \Drupal::service('eln_ai_config.web_update_backup_guard');
  $event = new PreApplyEvent($manager, $paths);
  $guard->validate($event);
  if ($event->getResults()) { throw new RuntimeException('Unchanged packages must not be blocked'); }
  echo "PASS: unchanged packages pass permission guard\n";
  $candidate = NULL;
  foreach ($lock['packages'] as &$package) {
    $path = \Composer\InstalledVersions::getInstallPath($package['name']);
    if ($path && is_dir($path) && !is_writable($path)) {
      $candidate = $package['name'];
      $package['version'] .= '-test-fixture';
      break;
    }
  }
  unset($package);
  if ($candidate) {
    file_put_contents($dir . '/composer.lock', json_encode($lock));
    $event = new PreApplyEvent($manager, $paths);
    $guard->validate($event);
    $messages = [];
    foreach ($event->getResults() as $result) { foreach ($result->messages as $message) { $messages[] = (string) $message; } }
    if (!str_contains(implode(' ', $messages), $candidate)) { throw new RuntimeException('Read-only updated package was not blocked'); }
    echo "PASS: a changed read-only package is blocked before commit\n";
  }
  else { echo "SKIP: no read-only installed package on this host\n"; }
}
finally {
  unlink($dir . '/composer.lock');
  rmdir($dir);
  \Drupal::currentUser()->setAccount($original);
}
