<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\EventSubscriber;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\eln_ai_config\Service\WebUpdateBackup;
use Drupal\package_manager\Event\PreCreateEvent;
use Drupal\package_manager\Event\PreApplyEvent;
use Drupal\package_manager\Event\SandboxValidationEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Prevents native update forms from bypassing the backup-before-update flow.
 */
final class WebUpdateBackupGuard implements EventSubscriberInterface {

  public static function getSubscribedEvents(): array {
    return [PreCreateEvent::class => 'validate', PreApplyEvent::class => 'validate'];
  }

  public function validate(SandboxValidationEvent $event): void {
    $manager = $event->sandboxManager;
    if (!$manager instanceof \Drupal\automatic_updates\UpdateSandboxManager
      && !$manager instanceof \Drupal\automatic_updates\ExtensionUpdateSandboxManager) {
      return;
    }
    if (!WebUpdateBackup::hasValidBackup()) {
      $event->addError([new TranslatableMarkup('Before installing, run “Back up and choose updates” on the System updates page. Backups older than two hours must be redone.')]);
      return;
    }
    if ($event instanceof PreApplyEvent) {
      $this->validateWritablePackages($event);
    }
  }


  /**
   * Stop before committing if an updated package still has read-only folders.
   * This preserves existing ownership instead of making the entire site writable.
   */
  private function validateWritablePackages(PreApplyEvent $event): void {
    $root = dirname(DRUPAL_ROOT);
    $active = json_decode(file_get_contents($root . '/composer.lock'), TRUE, 512, JSON_THROW_ON_ERROR);
    $staged = json_decode(file_get_contents($event->sandboxManager->getSandboxDirectory() . '/composer.lock'), TRUE, 512, JSON_THROW_ON_ERROR);
    $versions = [];
    foreach (array_merge($staged['packages'] ?? [], $staged['packages-dev'] ?? []) as $package) {
      $versions[$package['name']] = [$package['version'], $package['source']['reference'] ?? NULL, $package['dist']['reference'] ?? NULL];
    }
    foreach (array_merge($active['packages'] ?? [], $active['packages-dev'] ?? []) as $package) {
      $name = $package['name'];
      $current = [$package['version'], $package['source']['reference'] ?? NULL, $package['dist']['reference'] ?? NULL];
      if (($versions[$name] ?? NULL) === $current) {
        continue;
      }
      $path = \Composer\InstalledVersions::getInstallPath($name);
      if (!$path || !is_dir($path)) {
        continue;
      }
      $read_only = !is_writable($path) ? $path : NULL;
      if (!$read_only) {
        $directories = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($directories as $directory) {
          if ($directory->isDir() && !$directory->isLink() && !is_writable($directory->getPathname())) {
            $read_only = $directory->getPathname();
            break;
          }
        }
      }
      if ($read_only) {
        $event->addError([new TranslatableMarkup('The directory @path of package @package is read-only, so the update was not applied. Ask the system maintainer to fix its permissions and try again.', ['@package' => $name, '@path' => $read_only])]);
      }
    }
  }

}
