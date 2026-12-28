<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Session\AccountInterface;

/**
 * Shared access rules for inventory navigation, listings and records.
 */
final class InventoryAccess {

  public static function canView(AccountInterface $account, string $bundle): bool {
    return $account->isAuthenticated() && $account->hasPermission("view $bundle content");
  }

  public static function overview(AccountInterface $account): AccessResult {
    return AccessResult::allowedIf(self::canView($account, 'property') || self::canView($account, 'supplies'))
      ->addCacheContexts(['user.permissions', 'user.roles:authenticated']);
  }

  public static function listing(AccountInterface $account, string $inventory_type): AccessResult {
    return AccessResult::allowedIf(self::canView($account, $inventory_type))
      ->addCacheContexts(['user.permissions', 'user.roles:authenticated']);
  }

}
