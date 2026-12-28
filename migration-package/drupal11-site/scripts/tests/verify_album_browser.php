<?php

/**
 * @file
 * Verify album privacy, ownership, global search/sort/paging and card controls.
 * Temporary albums/users are rolled back; existing photos are not changed.
 */

use Drupal\node\Entity\Node;
use Drupal\user\Entity\User;
use Drupal\views\Views;

$check = static function (bool $ok, string $message): void {
  if (!$ok) { throw new RuntimeException($message); }
};
$original = \Drupal::currentUser()->getAccount();
$original_query = \Drupal::request()->query->all();
$transaction = \Drupal::database()->startTransaction();
try {
  \Drupal::currentUser()->setAccount(User::load(1));
  $stamp = 'album-ui-' . bin2hex(random_bytes(5));
  $owner = User::create(['name' => $stamp . '-owner', 'status' => 1]); $owner->save();
  $other = User::create(['name' => $stamp . '-other', 'status' => 1, 'roles' => ['lab_member']]); $other->save();
  $albums = [];
  $create = static function (string $name, $author, string $privacy, int $changed, bool $published = TRUE) use ($stamp) {
    $node = Node::create(['type' => 'my_album', 'title' => $stamp . ' ' . $name, 'uid' => $author->id(), 'status' => $published ? 1 : 0, 'field_album_privacy' => $privacy, 'changed' => $changed]);
    $node->save(); return $node;
  };
  for ($i = 0; $i < 31; $i++) { $albums[] = $create(sprintf('Album %02d', $i), $owner, 'Everyone', 1700000000 + $i); }
  $own_private = $create('Own private', $owner, 'Only me', 1700000100);
  $other_private = $create('Private forbidden', $other, 'Only me', 1700000200);
  $other_lab = $create('Lab restricted', $other, 'Lab Member', 1700000300);
  $other_public = $create('Public other', $other, 'Everyone', 1700000400);
  $unpublished = $create('Draft hidden', $owner, 'Everyone', 1700000500, FALSE);
  $run = static function (string $id, array $params = [], $account = NULL) use ($owner, $stamp): array {
    \Drupal::currentUser()->setAccount($account ?? $owner);
    \Drupal::request()->query->replace($params + ['q' => $stamp]);
    $view = Views::getView($id);
    $view->setDisplay('page_1');
    $view->setCurrentPage((int) ($params['page'] ?? 0));
    $build = $view->executeDisplay('page_1');
    $html = (string) \Drupal::service('renderer')->renderRoot($build);
    return [$view, $html];
  };
  [$view, $html] = $run('all_albums', ['album_order' => 'updated']);
  $ids = array_map(static fn($row) => (int) $row->_entity->id(), $view->result);
  $check($view->style_plugin->getPluginId() === 'eln_album_cards', 'Album card style not selected');
  $check(count($ids) === 30 && $ids[0] === (int) $other_public->id(), 'Updated sort must apply before pagination');
  $check(!in_array((int) $other_private->id(), $ids) && !in_array((int) $other_lab->id(), $ids) && !in_array((int) $unpublished->id(), $ids), 'Restricted albums leaked');
  $check(!str_contains($html, '<table') && substr_count($html, 'class="eln-album-card"') === 30, 'Old table or duplicate card output');
  $check(str_contains($html, 'album_order=updated') && str_contains($html, 'page=1'), 'Pager must retain search/sort');
  [$next] = $run('all_albums', ['album_order' => 'updated', 'page' => 1]);
  $next_ids = array_map(static fn($row) => (int) $row->_entity->id(), $next->result);
  $check(count($next_ids) === 3 && !array_intersect($ids, $next_ids), 'Second page missing or overlapping');
  $check(in_array((int) $own_private->id(), array_merge($ids, $next_ids)), 'Owner private album missing');
  [$mine, $mine_html] = $run('my_photo_galleries', ['album_order' => 'title']);
  foreach ($mine->result as $row) { $check((int) $row->_entity->getOwnerId() === (int) $owner->id(), 'My albums must use actual owner'); }
  $check(count($mine->result) === 25 && !str_contains($mine_html, 'Private forbidden'), 'Personal album scope or pager failed');
  $labels = array_map(static fn($row) => $row->_entity->label(), $mine->result);
  $sorted = $labels; sort($sorted); $check($labels === $sorted, 'Title sort failed');
  [, $empty] = $run('all_albums', ['q' => $stamp . ' no match']);
  $check(str_contains($empty, '找不到符合的相簿') && str_contains($empty, 'eln-albums-toolbar'), 'Empty result must retain toolbar');
  [, $escaped] = $run('all_albums', ['q' => '"><script>alert(1)</script>']);
  $check(!str_contains($escaped, '<script>alert(1)</script>'), 'Search text not escaped');
  [$anonymous, $anonymous_html] = $run('all_albums', [], new \Drupal\Core\Session\UserSession());
  foreach ($anonymous->result as $row) { $check($row->_entity->get('field_album_privacy')->value === 'Everyone', 'Anonymous private album leak'); }
  $check(!str_contains($anonymous_html, 'class="eln-albums-add"') && !str_contains($anonymous_html, 'class="eln-album-actions">\n<a'), 'Anonymous create action leaked');
  [$own, $own_html] = $run('my_photo_galleries', ['q' => $stamp . ' Own private']);
  $check(count($own->result) === 1 && str_contains($own_html, '僅自己') && str_contains($own_html, '尚無照片'), 'Own private/empty-cover metadata missing');
  $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">' . $own_html);
  $xpath = new DOMXPath($dom);
  $check((bool) $xpath->query('//a[starts-with(@aria-label,"編輯相簿：")]')->length === $own_private->access('update', $owner), 'Edit action does not match entity access');
  $check((bool) $xpath->query('//a[starts-with(@aria-label,"刪除相簿：")]')->length === $own_private->access('delete', $owner), 'Delete action does not match entity access');
  echo "PASS: original privacy scope, personal ownership without lab role, global search/sort/paging, escaped input, empty state and permission-based actions\n";
}
finally {
  \Drupal::request()->query->replace($original_query);
  \Drupal::currentUser()->setAccount($original);
  $transaction->rollBack();
  foreach (['node', 'user'] as $type) { \Drupal::entityTypeManager()->getStorage($type)->resetCache(); }
}
echo "PASS: all temporary entities rolled back\n";
