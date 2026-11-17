<?php

use Drupal\search_api\Entity\Index;
use Drupal\user\Entity\User;

// Use admin user to ensure access
$user = User::load(1);
$account_switcher = \Drupal::service('account_switcher');
$account_switcher->switchTo($user);

$index_id = 'eln_vector_tables';
$index = Index::load($index_id);

if (!$index) {
  die("Index '$index_id' not found.\n");
}

$search_string = "05T-1091014：以基因體為基礎的性狀檢測基因晶片探針的設計方法與結果分析流程";
echo "Searching for: $search_string\n";

$query = $index->query();
$query->keys($search_string);
$query->range(0, 1);
// Important: Set this option to get chunks/content back as configured in RagTool/Backend
$query->setOption('search_api_ai_get_chunks_result', TRUE);

try {
  $results = $query->execute();
  echo "Results count: " . $results->getResultCount() . "\n";
  
  foreach ($results->getResultItems() as $item) {
    echo "--------------------------------------------------\n";
    echo "Item ID: " . $item->getId() . "\n";
    echo "Score: " . $item->getScore() . "\n";
    
    $content = $item->getExtraData('content');
    echo "CONTENT START:\n" . $content . "\nCONTENT END\n";
    
    // Also check if we can load the entity and see its forum
    $entity = $item->getOriginalObject()->getValue();
    if ($entity) {
        echo "Entity Loaded: " . $entity->label() . "\n";
        if ($entity->hasField('taxonomy_forums')) {
            $term = $entity->get('taxonomy_forums')->entity;
            if ($term) {
                echo "Forum Term: " . $term->getName() . " (ID: " . $term->id() . ")\n";
                try {
                    echo "Forum URL: " . $term->toUrl('canonical', ['absolute' => TRUE])->toString() . "\n";
                } catch (\Exception $e) {
                    echo "Could not generate Forum URL: " . $e->getMessage() . "\n";
                }
            } else {
                echo "No Forum Term found on entity.\n";
            }
        } else {
            echo "Entity does not have taxonomy_forums field.\n";
        }
    }
  }
} catch (\Exception $e) {
  echo "Error: " . $e->getMessage() . "\n";
  echo $e->getTraceAsString();
}

$account_switcher->switchBack();
