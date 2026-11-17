<?php

use Drupal\user\Entity\User;
use Drupal\search_api\Entity\Index;

// Load User 0
$user = User::getAnonymousUser();
echo "Testing Search for EnHiC as User: " . $user->getDisplayName() . " (UID: " . $user->id() . ")\n";

// Switch User
$account_switcher = \Drupal::service('account_switcher');
$account_switcher->switchTo($user);

// Load Index
$index = Index::load('eln_vector_tables');

$query = $index->query();
$query->keys("EnHiC: learning fine-resolution Hi-C contact maps");
$query->range(0, 5);

// Execute
try {
    $results = $query->execute();
    echo "Search Results Count: " . $results->getResultCount() . "\n";

    foreach ($results->getResultItems() as $item) {
        echo " - Found Item: " . $item->getId() . " (Score: " . $item->getScore() . ")\n";
        $entity = $item->getOriginalObject()->getValue();
        echo "   Title: " . $entity->getTitle() . "\n";
    }
} catch (\Exception $e) {
    echo "Search Exception: " . $e->getMessage() . "\n";
}

$account_switcher->switchBack();
?>
