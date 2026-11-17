<?php

use Drupal\user\Entity\User;
use Drupal\node\Entity\Node;

// Load User 0 (Anonymous)
$user = User::getAnonymousUser();
echo "Testing access for User: " . $user->getDisplayName() . " (UID: " . $user->id() . ")\n";

// Switch User
$account_switcher = \Drupal::service('account_switcher');
$account_switcher->switchTo($user);

// Test Node 1671 (EnHiC) - Public Forum
$node = Node::load(1671);
if ($node) {
    echo "Node 1671 Title: " . $node->getTitle() . "\n";
    if ($node->access('view', $user)) {
        echo "SUCCESS: Node 1671 is accessible.\n";
    } else {
        echo "FAILURE: Node 1671 is NOT accessible.\n";
    }
} else {
    echo "Node 1671 not found.\n";
}

// Test Node 2463 (AgSeq) - Private Forum (Leader only)
$node2 = Node::load(2463);
if ($node2) {
    echo "Node 2463 Title: " . $node2->getTitle() . "\n";
    if ($node2->access('view', $user)) {
        echo "SUCCESS: Node 2463 is accessible.\n";
    } else {
        echo "FAILURE: Node 2463 is NOT accessible (Expected for Anon).\n";
    }
}

$account_switcher->switchBack();
?>
