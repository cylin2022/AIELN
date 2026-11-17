<?php

/**
 * Test AI Search functionality
 * Usage: ddev exec php test_search.php "your search query"
 */

use Drupal\Core\DrupalKernel;
use Symfony\Component\HttpFoundation\Request;

// Bootstrap Drupal
$autoloader = require_once 'web/autoload.php';
$request = \Symfony\Component\HttpFoundation\Request::createFromGlobals();
$kernel = \Drupal\Core\DrupalKernel::createFromRequest($request, $autoloader, 'prod');
$kernel->boot();
$kernel->handle($request);
\Drupal::setContainer($kernel->getContainer());

// Get search query from command line
$query = $argv[1] ?? 'drupal';

echo "======================================\n";
echo "Testing AI Search\n";
echo "======================================\n";
echo "Query: '{$query}'\n";
echo "Index: eln_vector_tables\n\n";

try {
    // Load the index
    $index = \Drupal::entityTypeManager()
        ->getStorage('search_api_index')
        ->load('eln_vector_tables');
    
    if (!$index) {
        echo "❌ Error: Index 'eln_vector_tables' not found!\n";
        exit(1);
    }
    
    echo "✓ Index loaded\n";
    echo "  Server: " . $index->getServerId() . "\n";
    echo "  Status: " . ($index->status() ? 'Enabled' : 'Disabled') . "\n\n";
    
    // Create a query
    $search_query = $index->query();
    $search_query->keys($query);
    $search_query->range(0, 10); // Get top 10 results
    
    echo "Executing search...\n\n";
    
    // Execute the query
    $results = $search_query->execute();
    
    $result_count = $results->getResultCount();
    echo "======================================\n";
    echo "Results: {$result_count} items found\n";
    echo "======================================\n\n";
    
    if ($result_count > 0) {
        $result_items = $results->getResultItems();
        
        foreach ($result_items as $item) {
            $entity = $item->getOriginalObject()->getValue();
            
            echo "-----------------------------------\n";
            echo "Score: " . $item->getScore() . "\n";
            echo "ID: " . $item->getId() . "\n";
            echo "Type: " . $entity->getEntityTypeId() . "\n";
            
            if (method_exists($entity, 'label')) {
                echo "Title: " . $entity->label() . "\n";
            }
            
            if (method_exists($entity, 'id')) {
                echo "Entity ID: " . $entity->id() . "\n";
            }
            
            echo "\n";
        }
        
        echo "✅ Search completed successfully!\n";
    } else {
        echo "No results found for '{$query}'\n";
        echo "\nTry searching for:\n";
        echo "  - Content keywords from your site\n";
        echo "  - Common words like 'page', 'article', 'user'\n";
    }
    
} catch (\Exception $e) {
    echo "\n❌ Error: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n";
    exit(1);
}

echo "\n======================================\n";
echo "Test Complete\n";
echo "======================================\n";
