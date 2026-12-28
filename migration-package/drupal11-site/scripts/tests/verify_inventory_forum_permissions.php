<?php

/**
 * @file
 * Run with drush php:script scripts/tests/verify_inventory_forum_permissions.php.
 * All temporary accounts, nodes and terms are rolled back at the end.
 */

use Drupal\Core\Form\FormState;
use Drupal\Core\Session\UserSession;
use Drupal\eln_ai_config\Controller\InventoryController;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;
use Drupal\user\Entity\User;

$check = static function (bool $condition, string $message): void {
  if (!$condition) {
    throw new RuntimeException($message);
  }
};
$original = \Drupal::currentUser()->getAccount();
$transaction = \Drupal::database()->startTransaction();
try {
  $root = User::load(1);
  \Drupal::currentUser()->setAccount($root);
  $records = [];
  foreach (['property', 'supplies'] as $bundle) {
    $node = Node::create(['type' => $bundle, 'title' => 'AiELN permission test ' . $bundle, 'status' => 1, 'uid' => 1]);
    $node->save();
    $records[$bundle] = $node;
  }
  foreach (['authenticated' => [FALSE, FALSE], 'property_supplies_viewer' => [TRUE, FALSE], 'property_supplies' => [TRUE, TRUE]] as $role => [$read, $write]) {
    $account = new UserSession(['uid' => 900000 + strlen($role), 'roles' => array_values(array_unique(['authenticated', $role]))]);
    \Drupal::currentUser()->setAccount($account);
    foreach ($records as $bundle => $node) {
      $check($node->access('view', $account) === $read, "$role $bundle view");
      $check(\Drupal::entityTypeManager()->getAccessControlHandler('node')->createAccess($bundle, $account) === $write, "$role $bundle create");
      $check($node->access('update', $account) === $write, "$role $bundle update");
      $check($node->access('delete', $account) === $write, "$role $bundle delete");
      $ids = \Drupal::entityTypeManager()->getStorage('node')->getQuery()->accessCheck(TRUE)->condition('nid', $node->id())->execute();
      $check((bool) $ids === $read, "$role $bundle query isolation");
      $revisions = \Drupal::database()->select('node_revision', 'r')->fields('r', ['nid'])->condition('r.nid', $node->id());
      $revisions->addMetaData('account', $account);
      eln_ai_config_query_node_access_alter($revisions);
      $check((bool) $revisions->execute()->fetchCol() === $read, "$role $bundle revision query isolation");
      $check(\Drupal::service('access_manager')->checkNamedRoute('eln_ai_config.inventory_' . $bundle, [], $account) === $read, "$role $bundle route");
      if ($read) {
        $controller = InventoryController::create(\Drupal::getContainer());
        $build = $controller->listing($bundle);
        $check(isset($build['actions']['add']) === $write, "$role add button");
        $found = FALSE;
        foreach ($build['table']['#rows'] as $row) {
          if ($row[0]['data']['#title'] === $node->label()) {
            $found = TRUE;
            $check(isset($row[4]['data']['#links']['update']) === $write, "$role edit button");
            $check(isset($row[4]['data']['#links']['delete']) === $write, "$role delete button");
          }
        }
        $check($found, 'Inventory record missing from listing');
      }
    }
    $check(\Drupal::service('access_manager')->checkNamedRoute('eln_ai_config.inventory', [], $account) === $read, "$role menu route");
  }
  echo "PASS: reader/manager/unassigned CRUD, query isolation, routes and buttons\n";
  $anonymous = new UserSession();
  $check(!\Drupal::service('access_manager')->checkNamedRoute('eln_ai_config.inventory', [], $anonymous), 'Anonymous hub access');
  foreach ($records as $node) {
    $check(!$node->access('view', $anonymous), 'Anonymous inventory record access');
  }
  echo "PASS: anonymous inventory denied\n";

  \Drupal::currentUser()->setAccount($root);
  $target = User::create(['name' => 'aieln-permission-test-' . bin2hex(random_bytes(5)), 'status' => 1]);
  $target->save();
  $parent = Term::create(['vid' => 'forums', 'name' => 'AiELN test parent', 'field_members' => [['target_id' => 1]]]);
  $parent->save();
  $child = Term::create(['vid' => 'forums', 'name' => 'AiELN test child', 'parent' => [['target_id' => $parent->id()]]]);
  $child->save();
  $form_object = \Drupal::entityTypeManager()->getFormObject('user', 'default')->setEntity($target);
  $make_form = static function () use ($form_object): array {
    $state = (new FormState())->setFormObject($form_object);
    $form = ['actions' => ['submit' => ['#submit' => []]]];
    forum_access_control_form_user_form_alter($form, $state, 'user_form');
    return [$form, $state];
  };
  $has = static function ($term, string $field) use ($target): bool {
    \Drupal::entityTypeManager()->getStorage('taxonomy_term')->resetCache([$term->id()]);
    $fresh = Term::load($term->id());
    return in_array($target->id(), array_column($fresh->get($field)->getValue(), 'target_id'));
  };
  [$form, $state] = $make_form();
  $check(!isset($form['forum_permissions']['forum_leader']) && isset($form['forum_permissions']['forums'][$parent->id()]), 'Forum lists were not consolidated');
  $state->setValues(['forum_member' => [$parent->id() => $parent->id()], 'forum_leader' => [$parent->id() => $parent->id()]]);
  forum_access_control_user_form_submit($form, $state);
  foreach ([$parent, $child] as $term) {
    $check($has($term, 'field_members') && $has($term, 'field_project_leader'), 'Parent leader propagation failed');
  }
  [$form, $state] = $make_form();
  $state->setValues(['forum_member' => [$parent->id() => $parent->id()], 'forum_leader' => []]);
  forum_access_control_user_form_submit($form, $state);
  foreach ([$parent, $child] as $term) {
    $check($has($term, 'field_members') && !$has($term, 'field_project_leader'), 'Leader downgrade failed');
  }
  [$form, $state] = $make_form();
  $state->setValues(['forum_member' => [], 'forum_leader' => [$parent->id() => $parent->id()]]);
  forum_access_control_user_form_submit($form, $state);
  foreach ([$parent, $child] as $term) {
    $check(!$has($term, 'field_members') && !$has($term, 'field_project_leader'), 'Unselected forum retained access');
  }
  $fresh = Term::load($parent->id());
  $check(in_array(1, array_column($fresh->get('field_members')->getValue(), 'target_id')), 'Another member was removed');
  $fresh->get('field_project_leader')->appendItem(['target_id' => $target->id()]);
  $fresh->save();
  [$form, $state] = $make_form();
  $check((bool) $form['forum_permissions']['forums'][$parent->id()]['member']['#default_value'], 'Existing leader-only assignment lost');
  echo "PASS: consolidated forum UI, leader inheritance/downgrade/removal, tamper rejection, other members preserved, legacy leader-only assignment\n";
}
finally {
  \Drupal::currentUser()->setAccount($original);
  $transaction->rollBack();
  \Drupal::entityTypeManager()->getStorage('node')->resetCache();
  \Drupal::entityTypeManager()->getStorage('taxonomy_term')->resetCache();
  \Drupal::entityTypeManager()->getStorage('user')->resetCache();
}
echo "PASS: temporary records rolled back\n";
