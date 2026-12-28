<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Service;

use Drupal\eln_ai_config\Form\ElnSystemUpdatesForm;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Process\Process;
use Drupal\Core\Url;

/**
 * Creates private backups before an attended Composer update is started.
 */
final class WebUpdateBackup {

  public const SESSION_KEY = 'eln_ai_config.web_update_backup';
  public const LOCK_KEY = 'eln_ai_config.web_update_backup_lock';

  public static function directory(): string {
    return dirname(DRUPAL_ROOT) . '/private/backups';
  }

  public static function database(string $stamp, array &$context): void {
    self::authorize($stamp);
    $path = self::directory() . '/aieln_db_' . $stamp . '_pre_update.sql';
    $previous_umask = umask(0077);
    try {
      if (!is_dir(self::directory()) && !mkdir(self::directory(), 0750, TRUE) && !is_dir(self::directory())) {
        throw new \RuntimeException((string) t('Could not create the private backup directory; the update has not started.'));
      }
      self::run([PHP_BINDIR . '/php', dirname(DRUPAL_ROOT) . '/vendor/drush/drush/drush.php', 'sql:dump', '--result-file=' . $path, '--yes', '--no-interaction']);
      if (!is_file($path) || filesize($path) < 100) {
        throw new \RuntimeException((string) t('The database backup is incomplete; the update has not started.'));
      }
      self::run(['gzip', '-1', '--', $path]);
      self::run(['gzip', '-t', '--', $path . '.gz']);
      chmod($path . '.gz', 0640);
      $context['results']['database'] = basename($path) . '.gz';
      $context['message'] = t('Database backup complete.');
    }
    finally {
      umask($previous_umask);
    }
  }

  public static function code(string $stamp, array &$context): void {
    self::authorize($stamp);
    if (empty($context['results']['database'])) {
      throw new \RuntimeException((string) t('Complete the database backup first; the update has not started.'));
    }
    $path = self::directory() . '/aieln_code_' . $stamp . '_pre_update.tar.gz';
    $previous_umask = umask(0077);
    try {
      self::run(['tar', '--exclude=./private/backups', '--exclude=./web/sites/default/files/php', '--exclude=./web/sites/default/files/css', '--exclude=./web/sites/default/files/js', '-I', 'gzip -1', '-cf', $path, '.']);
      self::run(['gzip', '-t', '--', $path]);
      if (!is_file($path) || filesize($path) < 100) {
        throw new \RuntimeException((string) t('The code backup is incomplete; the update has not started.'));
      }
      chmod($path, 0640);
      $context['results']['code'] = basename($path);
      $context['message'] = t('Code and file backup complete.');
    }
    finally {
      umask($previous_umask);
    }
  }

  public static function finish($success, $results, $operations, $elapsed): RedirectResponse {
    \Drupal::service('lock.persistent')->release(self::LOCK_KEY);
    $complete = $success && !empty($results['database']) && !empty($results['code']);
    if ($complete && ElnSystemUpdatesForm::canManageUpdates(\Drupal::currentUser())) {
      \Drupal::request()->getSession()->set(self::SESSION_KEY, [
        'uid' => (int) \Drupal::currentUser()->id(),
        'created' => \Drupal::time()->getCurrentTime(),
        'database' => $results['database'],
        'code' => $results['code'],
      ]);
      \Drupal::messenger()->addStatus(t('Database and code backups are complete. Choose the packages to update.'));
      return new RedirectResponse(Url::fromRoute('automatic_updates.update_form')->toString());
    }
    \Drupal::messenger()->addError(t('The backup did not complete, so no updates were installed. Please back up again.'));
    return new RedirectResponse(Url::fromRoute('eln_ai_config.system_updates')->toString());
  }

  public static function hasValidBackup(): bool {
    $request = \Drupal::request();
    if (!$request->hasSession()) {
      return FALSE;
    }
    $proof = $request->getSession()->get(self::SESSION_KEY);
    if (!is_array($proof) || ($proof['uid'] ?? 0) !== (int) \Drupal::currentUser()->id()
      || ($proof['created'] ?? 0) < \Drupal::time()->getCurrentTime() - 7200) {
      return FALSE;
    }
    foreach (['database', 'code'] as $key) {
      $name = $proof[$key] ?? '';
      if (!$name || basename($name) !== $name || !is_file(self::directory() . '/' . $name) || filesize(self::directory() . '/' . $name) < 100) {
        return FALSE;
      }
    }
    return TRUE;
  }

  private static function authorize(string $stamp): void {
    if (!ElnSystemUpdatesForm::canManageUpdates(\Drupal::currentUser()) || !preg_match('/^\d{8}_\d{6}_[a-f0-9]{6}$/', $stamp)) {
      throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    }
    @set_time_limit(0);
  }

  private static function run(array $command): void {
    $process = new Process($command, dirname(DRUPAL_ROOT));
    $process->setTimeout(900);
    $process->run();
    if (!$process->isSuccessful()) {
      // Do not expose database connection details from subprocess output.
      throw new \RuntimeException((string) t('The pre-update backup failed, so installation did not start. Check the private backup directory and free disk space.'));
    }
  }

}
