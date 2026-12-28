<?php

/**
 * @file
 * Verify global sorting, filtering, pagination, and restricted notebook access.
 * All temporary entities and statistics are rolled back; no comments are sent.
 */

use Drupal\eln_ai_config\Controller\RecentPostsController;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;
use Drupal\user\Entity\User;

$check = static function (bool $ok, string $message): void {
  if (!$ok) { throw new RuntimeException($message); }
};
$original = \Drupal::currentUser()->getAccount();
$original_query = \Drupal::request()->query->all();
$transaction = \Drupal::database()->startTransaction();
try {
  \Drupal::currentUser()->setAccount(User::load(1));
  $stamp = bin2hex(random_bytes(5));
  $reader = User::create(['name' => 'rank-reader-' . $stamp, 'status' => 1]);
  $reader->save();
  $author = User::create(['name' => 'rank-author-' . $stamp, 'status' => 1]);
  $author->save();
  $a = Term::create(['vid' => 'forums', 'name' => 'Rank A ' . $stamp, 'field_members' => [['target_id' => $reader->id()]]]);
  $a->save();
  $z = Term::create(['vid' => 'forums', 'name' => 'Rank Z ' . $stamp, 'field_members' => [['target_id' => $reader->id()]]]);
  $z->save();
  $private = Term::create(['vid' => 'forums', 'name' => 'Rank PRIVATE ' . $stamp]);
  $private->save();
  $all = [];
  for ($i = 0; $i < 26; $i++) {
    $node = Node::create([
      'type' => 'forum', 'title' => sprintf('Rank fixture %02d', $i), 'status' => 1,
      'uid' => $i % 2 ? $author->id() : $reader->id(),
      'taxonomy_forums' => [['target_id' => ($i < 24 ? $a : ($i === 24 ? $z : $private))->id()]],
      'changed' => 1700000000 + $i * 60,
    ]);
    $node->save();
    \Drupal::database()->update('comment_entity_statistics')->fields(['comment_count' => $i])
      ->condition('entity_id', $node->id())->condition('entity_type', 'node')->condition('field_name', 'comment_forum')->execute();
    $all[$i] = (int) $node->id();
  }
  \Drupal::entityTypeManager()->getStorage('node')->resetCache();
  \Drupal::currentUser()->setAccount($reader);
  $controller = RecentPostsController::create(\Drupal::getContainer());
  $list = static function (array $params = []) use ($controller): array {
    \Drupal::request()->query->replace($params);
    return $controller->listing();
  };
  $ids = static function (array $build): array {
    return array_map(static fn(array $row): int => (int) $row[0]['data']['#url']->getRouteParameters()['node'], $build['table']['#rows'] ?? []);
  };
  $build = $list(['sort' => 'replies', 'direction' => 'desc']);
  $check($ids($build) === array_reverse(array_slice($all, 5, 20)), 'Global replies descending failed');
  $check(!isset($build['toolbar']['#context']['notebooks'][$private->id()]), 'Private notebook leaked into choices');
  $check(count($build['toolbar']['#context']['notebooks']) === 2, 'Unexpected accessible notebook count');
  $check($build['toolbar']['#context']['can_add'] === \Drupal::entityTypeManager()->getAccessControlHandler('node')->createAccess('forum', $reader), 'New-post action must match entity create access');
  $check($build['table']['#header'][3]['aria-sort'] === 'descending', 'Missing active sort state');
  $page = $list(['sort' => 'replies', 'direction' => 'desc', 'page' => 1]);
  $check($ids($page) === array_reverse(array_slice($all, 0, 5)), 'Global sorting did not persist on second page');
  $filter = $list(['notebook' => $a->id(), 'sort' => 'post', 'direction' => 'asc']);
  $check($ids($filter) === array_slice($all, 0, 20), 'Title sorting/filtering failed');
  $header_url = $filter['table']['#header'][0]['data']['#url']->getOption('query');
  $check((int) $header_url['notebook'] === (int) $a->id() && $header_url['direction'] === 'desc' && !isset($header_url['page']), 'Sort link must retain notebook and reset page');
  $check($ids($list(['notebook' => $z->id()])) === [$all[24]], 'Notebook filter failed');
  $check(!isset($list(['notebook' => $private->id()])['table']), 'Forged private notebook filter leaked posts');
  $check($ids($list(['sort' => 'notebook', 'direction' => 'desc']))[0] === $all[24], 'Notebook name sorting failed');
  foreach (['asc', 'desc'] as $direction) {
    $build = $list(['sort' => 'author', 'direction' => $direction]);
    $names = array_map(static fn(array $row): string => $row[2]['data']['#plain_text'], $build['table']['#rows']);
    $sorted = $names;
    $direction === 'asc' ? sort($sorted) : rsort($sorted);
    $check($names === $sorted, 'Author sorting failed');
  }
  $check($ids($list(['sort' => 'updated', 'direction' => 'desc']))[0] === $all[24], 'Updated sorting failed');
  $check($ids($list(['sort' => 'invalid SQL', 'direction' => 'invalid']))[0] === $all[24], 'Invalid sort must fall back safely');
  $build = $list(['sort' => 'replies', 'direction' => 'desc']);
  $html = (string) \Drupal::service('renderer')->renderRoot($build);
  $check(substr_count($html, 'aria-sort=') === 5 && str_contains($html, '<svg'), 'Sortable icon headers did not render');
  $check(!str_contains($html, 'Rank PRIVATE'), 'Private notebook leaked into rendered page');
  $check(str_contains($html, 'sort=replies') && str_contains($html, 'direction=desc') && str_contains($html, 'page=1'), 'Pager did not retain sort parameters');
  echo "PASS: all five sorts, global replies across pages, accessible notebook filter, forged filter denial, reader actions, icon headers, and pager URLs\n";
}
finally {
  \Drupal::request()->query->replace($original_query);
  \Drupal::currentUser()->setAccount($original);
  $transaction->rollBack();
  foreach (['node', 'taxonomy_term', 'user'] as $type) { \Drupal::entityTypeManager()->getStorage($type)->resetCache(); }
}
echo "PASS: temporary fixtures rolled back\n";
