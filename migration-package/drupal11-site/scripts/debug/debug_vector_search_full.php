<?php

use Drupal\user\Entity\User;
use Drupal\search_api\Entity\Index;

// Load User 11
$user = User::load(11);
echo "Testing Vector Search for User: " . $user->getDisplayName() . " (UID: " . $user->id() . ")\n";

// Switch User
$account_switcher = \Drupal::service('account_switcher');
$account_switcher->switchTo($user);

// Load Index
$index = Index::load('eln_vector_tables');
if (!$index) {
    die("Index not found.\n");
}

// Get Provider
$provider = $index->getServerInstance()->getBackend();
// We need to access the MysqlProvider directly or trigger a search via Search API.
// Triggering via Search API is better as it uses the full pipeline.

$query = $index->query();
$query->keys("AgSeq: first-of-its-kind academic genotyping pipeline");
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
