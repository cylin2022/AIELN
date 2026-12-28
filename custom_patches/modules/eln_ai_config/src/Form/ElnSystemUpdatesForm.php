<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Form;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Batch\BatchBuilder;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\eln_ai_config\Service\WebUpdateBackup;
use Drupal\update\UpdateManagerInterface;

/**
 * Administrator-only update checks using Drupal's release data and batch API.
 */
final class ElnSystemUpdatesForm extends FormBase {

  /**
   * The content_editor role is a Drupal super-role on this site. Explicitly
   * identify system administrators rather than inheriting its permissions.
   */
  public static function canManageUpdates(AccountInterface $account): bool {
    return (int) $account->id() === 1 || in_array('administrator', $account->getRoles(), TRUE);
  }

  public static function access(AccountInterface $account): AccessResult {
    return AccessResult::allowedIf(self::canManageUpdates($account))->cachePerUser();
  }

  public function getFormId(): string {
    return 'eln_system_updates_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attached']['library'][] = 'eln_ai_config/quick_setup';
    $form['#attributes']['class'][] = 'eln-quick-setup-control-center';
    // Never share release information or completion feedback across accounts.
    $form['#cache']['max-age'] = 0;
    $enabled = \Drupal::moduleHandler()->moduleExists('update');
    $form['status'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-panel']],
      'version' => ['#markup' => '<h2>' . $this->t('Drupal @version', ['@version' => \Drupal::VERSION]) . '</h2>'],
      'note' => ['#markup' => '<p>' . $this->t('Checks for new versions of core, modules and themes; checking does not install anything.') . '</p>'],
    ];
    $installer_enabled = \Drupal::moduleHandler()->moduleExists('automatic_updates');
    $last = $enabled ? (int) \Drupal::state()->get('update.last_check', 0) : 0;
    $form['status']['checked'] = [
      '#markup' => '<p class="eln-qs-muted">' . ($last
        ? $this->t('Last checked: @time', ['@time' => \Drupal::service('date.formatter')->format($last, 'short')])
        : $this->t('Not checked yet')) . '</p>',
    ];
    $form['status']['actions'] = [
      '#type' => 'actions',
      'check' => [
        '#type' => 'submit',
        '#name' => 'check_system_updates',
        '#value' => $this->t('Check for updates'),
        '#disabled' => !$enabled,
        '#attributes' => ['class' => ['eln-qs-submit']],
      ],
      'install' => [
        '#type' => 'submit',
        '#name' => 'backup_and_install_updates',
        '#value' => $this->t('Back up and choose updates'),
        '#submit' => ['::submitBackupAndUpdate'],
        '#limit_validation_errors' => [],
        '#access' => $installer_enabled,
        '#attributes' => ['class' => ['eln-qs-btn-secondary']],
      ],
      'report' => [
        '#type' => 'link',
        '#title' => $this->t('Full update report'),
        '#url' => $enabled ? Url::fromRoute('update.status') : Url::fromRoute('system.modules_list'),
        '#access' => $enabled && $this->currentUser()->hasPermission('administer site configuration'),
        '#attributes' => ['class' => ['eln-qs-btn', 'eln-qs-btn--soft']],
      ],
      'backup' => [
        '#type' => 'link',
        '#title' => $this->t('Pre-update backups'),
        '#url' => Url::fromRoute('eln_ai_config.quick_setup', [], ['query' => ['section' => 'backup']]),
        '#access' => !$installer_enabled && $this->currentUser()->hasPermission('administer site configuration'),
        '#attributes' => ['class' => ['eln-qs-btn', 'eln-qs-btn--soft']],
      ],
    ];
    $feedback = \Drupal::request()->getSession()->remove('eln_ai_config.update_feedback');
    if (is_array($feedback)) {
      $form['status']['actions']['feedback'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['eln-qs-result-slot'], 'tabindex' => '-1', 'aria-live' => 'polite'],
        'message' => [
          '#type' => 'inline_template',
          '#template' => '<div class="eln-qs-result eln-qs-result--{{ state }}" role="status">{{ message }}</div>',
          '#context' => ['state' => $feedback['ok'] ? 'ok' : 'error', 'message' => $feedback['message']],
        ],
      ];
    }
    if (!$enabled) {
      $form['disabled'] = ['#markup' => '<p>' . $this->t('The Drupal Update module is not enabled. Ask an administrator to enable it, then check again.') . '</p>'];
      return $form;
    }

    // Read cached release data only. Network requests run in the submit batch.
    \Drupal::moduleHandler()->loadInclude('update', 'inc', 'update.compare');
    $available = \Drupal::keyValueExpirable('update_available_releases')->getAll();
    $projects = $available ? update_calculate_project_data($available) : [];
    $labels = [
      UpdateManagerInterface::NOT_SECURE => $this->t('Security update'),
      UpdateManagerInterface::REVOKED => $this->t('Release revoked'),
      UpdateManagerInterface::NOT_SUPPORTED => $this->t('No longer supported'),
      UpdateManagerInterface::NOT_CURRENT => $this->t('Update available'),
      UpdateManagerInterface::CURRENT => $this->t('Up to date'),
    ];
    $rows = [];
    $unknown = 0;
    foreach ($projects as $project) {
      $status = $project['status'] ?? 0;
      if ($status === UpdateManagerInterface::CURRENT) {
        continue;
      }
      if (!isset($labels[$status])) {
        $unknown++;
      }
      $rows[] = [
        $project['info']['name'] ?? $project['name'],
        $project['existing_version'] ?? $this->t('Unknown'),
        $project['recommended'] ?? '—',
        $labels[$status] ?? $this->t('Could not be confirmed; please check again'),
      ];
    }
    $form['results'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-qs-panel']],
      'heading' => ['#markup' => '<h2>' . $this->t('Items that need attention') . '</h2>'],
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Item'), $this->t('Installed version'), $this->t('Recommended version'), $this->t('Status')],
        '#rows' => $rows,
        '#empty' => $available && $projects ? $this->t('Every item with version data is up to date.') : $this->t('No update data yet. Click “Check for updates”.'),
        '#attributes' => ['class' => ['eln-qs-table', 'eln-qs-update-table']],
      ],
    ];
    if ($unknown) {
      $form['results']['incomplete'] = ['#markup' => '<p>' . $this->t('The version of @count item(s) could not be confirmed; this does not mean the system is up to date.', ['@count' => $unknown]) . '</p>'];
    }
    $form['install'] = [
      '#type' => 'details',
      '#title' => $this->t('Installation and backups'),
      '#attributes' => ['class' => ['eln-qs-advanced']],
      'help' => ['#markup' => '<p>' . ($installer_enabled ? $this->t('Web installation is enabled. Click “Back up and choose updates”, then pick core, modules or themes; the system prepares and checks a staged copy, and an administrator confirms the installation. Afterwards, apply the database updates as prompted.') : $this->t('Web installation is not enabled. Make a backup and ask an administrator to set up the update tool.')) . '</p>'],
      'backups' => [
        '#type' => 'link',
        '#title' => $this->t('View and download backups'),
        '#url' => Url::fromRoute('eln_ai_config.quick_setup', [], ['query' => ['section' => 'backup']]),
        '#suffix' => '<br>',
      ],
      'docs' => [
        '#type' => 'link',
        '#title' => $this->t('Official Drupal update guide'),
        '#url' => Url::fromUri('https://www.drupal.org/docs/updating-drupal/updating-drupal-core-via-composer'),
      ],
    ];
    return $form;
  }

  public function submitBackupAndUpdate(array &$form, FormStateInterface $form_state): void {
    if (!self::canManageUpdates($this->currentUser()) || !\Drupal::moduleHandler()->moduleExists('automatic_updates')) {
      throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    }
    if (!\Drupal::service('lock.persistent')->acquire(WebUpdateBackup::LOCK_KEY, 1800)) {
      $this->messenger()->addError($this->t('A pre-update backup is already running. Please try again later.'));
      $form_state->setRebuild();
      return;
    }
    \Drupal::request()->getSession()->remove(WebUpdateBackup::SESSION_KEY);
    $stamp = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Taipei')))->format('Ymd_His') . '_' . bin2hex(random_bytes(3));
    $batch = (new BatchBuilder())
      ->setTitle($this->t('Creating pre-update backup'))
      ->addOperation([WebUpdateBackup::class, 'database'], [$stamp])
      ->addOperation([WebUpdateBackup::class, 'code'], [$stamp])
      ->setProgressMessage($this->t('Backing up the database and code; you can choose updates when it finishes…'))
      ->setFinishCallback([WebUpdateBackup::class, 'finish']);
    batch_set($batch->toArray());
    $form_state->setRedirect('automatic_updates.update_form');
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Recheck permission on POST as well as through route access.
    if (!self::canManageUpdates($this->currentUser()) || !\Drupal::moduleHandler()->moduleExists('update')) {
      throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
    }
    $manager = \Drupal::service('update.manager');
    $manager->refreshUpdateData();
    $batch = (new BatchBuilder())
      ->setTitle($this->t('Checking for system updates'))
      ->addOperation([$manager, 'fetchDataBatch'], [])
      ->setProgressMessage($this->t('Fetching version information; results will appear when done…'))
      ->setErrorMessage($this->t('The check could not be completed. Please try again later.'))
      ->setFinishCallback([self::class, 'finishCheck']);
    batch_set($batch->toArray());
    $form_state->setRedirect('eln_ai_config.system_updates');
  }

  public static function finishCheck($success, $results, $operations, $elapsed): void {
    $updated = (int) ($results['updated'] ?? 0);
    $failures = (int) ($results['failures'] ?? 0);
    $ok = $success && $updated > 0 && $failures === 0;
    $message = $ok
      ? t('Check complete: version information retrieved for @count item(s). See the results below.', ['@count' => $updated])
      : t('The check did not fully complete (@count item(s) retrieved, @failed failed). Check again or see the full report.', ['@count' => $updated, '@failed' => $failures]);
    \Drupal::request()->getSession()->set('eln_ai_config.update_feedback', ['ok' => $ok, 'message' => (string) $message]);
  }

}
