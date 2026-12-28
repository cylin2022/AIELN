<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Ui;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Url;
use Drupal\image\Entity\ImageStyle;
use Drupal\node\NodeInterface;
use Drupal\views\Plugin\views\query\Sql;
use Drupal\views\ViewExecutable;

/**
 * Album cards backed by the existing permission-scoped Views queries.
 */
final class AlbumBrowser {

  public static function applies(ViewExecutable $view): bool {
    return in_array($view->id(), ['all_albums', 'my_photo_galleries'], TRUE)
      && $view->display_handler->getPluginId() === 'page';
  }

  public static function prepare(ViewExecutable $view): void {
    if (!self::applies($view)) {
      return;
    }
    $view->display_handler->setOption('style', ['type' => 'eln_album_cards', 'options' => []]);
    // Page metadata can initialize the old table before views_pre_view runs.
    if (isset($view->style_plugin) && $view->style_plugin->getPluginId() !== 'eln_album_cards') {
      unset($view->style_plugin);
    }
    if ($view->id() === 'my_photo_galleries') {
      // The old filter used the revision author and that author's lab role.
      // Personal albums depend on the actual owner, independently of lab role.
      $filters = $view->display_handler->getOption('filters');
      unset($filters['uid_current'], $filters['roles_target_id']);
      unset($view->filter['uid_current'], $view->filter['roles_target_id']);
      $view->display_handler->setOption('filters', $filters);
    }
  }

  public static function alterQuery(ViewExecutable $view, Sql $query): void {
    if (!self::applies($view)) {
      return;
    }
    $alias = $query->ensureTable('node_field_data');
    // A separate AND group preserves the existing public/owner privacy OR group.
    if ($view->id() === 'my_photo_galleries') {
      $query->addWhere(991, $alias . '.uid', (int) \Drupal::currentUser()->id());
      if (\Drupal::currentUser()->isAnonymous()) {
        $query->addWhere(991, $alias . '.nid', -1);
      }
    }
    $q = self::search();
    if ($q !== '') {
      $query->addWhere(991, $alias . '.title', '%' . \Drupal::database()->escapeLike($q) . '%', 'LIKE');
    }
    $query->orderby = [];
    $order = self::order();
    $query->addOrderBy('node_field_data', $order === 'updated' ? 'changed' : 'title', $order === 'title' ? 'ASC' : 'DESC');
    $query->addOrderBy('node_field_data', 'nid', 'DESC');
  }

  public static function search(): string {
    return mb_substr(trim((string) \Drupal::request()->query->get('q', '')), 0, 200);
  }

  public static function order(): string {
    $value = (string) \Drupal::request()->query->get('album_order', 'updated');
    return in_array($value, ['updated', 'title', 'title_desc'], TRUE) ? $value : 'updated';
  }

  public static function build(ViewExecutable $view): array {
    $account = \Drupal::currentUser();
    $mine = $view->id() === 'my_photo_galleries';
    $q = self::search();
    $order = self::order();
    $params = ['album_order' => $order];
    if ($q !== '') {
      $params['q'] = $q;
    }
    $cache = new CacheableMetadata();
    $cache->addCacheContexts(['user', 'user.permissions', 'url.query_args', 'route']);
    $cache->addCacheTags(['node_list:my_album', 'user_list', 'file_list']);
    $style = ImageStyle::load('large') ?? ImageStyle::load('medium');
    if ($style) {
      $cache->addCacheableDependency($style);
    }
    $albums = [];
    $seen = [];
    foreach ($view->result as $row) {
      $node = $row->_entity ?? NULL;
      if (!$node instanceof NodeInterface || $node->bundle() !== 'my_album' || isset($seen[$node->id()])) {
        continue;
      }
      $cache->addCacheableDependency($node);
      $access = $node->access('view', $account, TRUE);
      $cache->addCacheableDependency($access);
      if (!$access->isAllowed()) {
        continue;
      }
      $seen[$node->id()] = TRUE;
      $cover = [];
      $photos = $node->hasField('field_album_photos') ? $node->get('field_album_photos') : NULL;
      if ($photos) {
        foreach ($photos as $photo) {
          $file = $photo->entity;
          if (!$file || !is_file($file->getFileUri())) {
            continue;
          }
          $cache->addCacheableDependency($file);
          $cover = $style ? [
            '#theme' => 'image_style', '#style_name' => $style->id(),
            '#uri' => $file->getFileUri(), '#alt' => '',
            '#attributes' => ['loading' => 'lazy', 'decoding' => 'async'],
          ] : [
            '#theme' => 'image', '#uri' => $file->getFileUri(), '#alt' => '',
            '#attributes' => ['loading' => 'lazy', 'decoding' => 'async'],
          ];
          break;
        }
      }
      $privacy = $node->hasField('field_album_privacy') ? (string) $node->get('field_album_privacy')->value : '';
      [$privacy_label, $privacy_icon] = match ($privacy) {
        'Everyone' => [t('Everyone'), 'globe'],
        'Lab Member' => [t('Lab members'), 'users'],
        'Only me' => [t('Only me'), 'lock'],
        default => [t('Not set'), 'lock'],
      };
      $owner = $node->getOwner();
      if ($owner) {
        $cache->addCacheableDependency($owner);
      }
      $albums[] = [
        'title' => $node->label(), 'url' => $node->toUrl()->toString(),
        'cover' => $cover, 'count' => $photos ? $photos->count() : 0,
        'author' => $owner?->getDisplayName() ?? '',
        'updated' => \Drupal::service('date.formatter')->format($node->getChangedTime(), 'custom', 'Y/m/d H:i'),
        'datetime' => gmdate('c', $node->getChangedTime()),
        'privacy' => $privacy_label, 'privacy_icon' => $privacy_icon,
        'edit_url' => $node->access('update', $account) ? $node->toUrl('edit-form')->toString() : '',
        'delete_url' => $node->access('delete', $account) ? $node->toUrl('delete-form')->toString() : '',
      ];
    }
    $route = 'view.' . $view->id() . '.' . $view->current_display;
    $build = [
      '#theme' => 'eln_album_browser', '#albums' => $albums,
      '#q' => $q, '#order' => $order, '#mine' => $mine,
      '#all_url' => Url::fromRoute('view.all_albums.page_1', [], ['query' => $params])->toString(),
      '#mine_url' => Url::fromRoute('view.my_photo_galleries.page_1', [], ['query' => $params])->toString(),
      '#list_url' => Url::fromRoute($route)->toString(),
      '#clear_url' => Url::fromRoute($route, [], ['query' => ['album_order' => $order]])->toString(),
      '#add_url' => Url::fromRoute('node.add', ['node_type' => 'my_album'])->toString(),
      '#can_add' => $account->isAuthenticated() && \Drupal::entityTypeManager()->getAccessControlHandler('node')->createAccess('my_album', $account),
      '#logged_in' => $account->isAuthenticated(),
      '#attached' => ['library' => ['eln_ai_config/albums']],
    ];
    $cache->applyTo($build);
    return $build;
  }

}
