#!/usr/bin/env php
<?php

use Drupal\node\Entity\Node;
use Drupal\taxonomy\Entity\Term;

// Bootstrap Drupal.
$autoloader = require_once '/var/www/html/web/autoload.php';
$request = \Symfony\Component\HttpFoundation\Request::createFromGlobals();
$kernel = \Drupal\Core\DrupalKernel::createFromRequest($request, $autoloader, 'prod');
$kernel->boot();
$kernel->handle($request);

\Drupal::setContainer($kernel->getContainer());

$csv_file = '/var/www/html/node_sample.csv';
$handle = fopen($csv_file, 'r');

if (!$handle) {
  die("Cannot open CSV file\n");
}

// Skip header row
$header = fgetcsv($handle);
echo "Importing forum posts...\n";

$count = 0;
// $limit = 100; // Import first 100 for testing

function sanitize_utf8($string) {
  if (!mb_check_encoding($string, 'UTF-8')) {
    return mb_convert_encoding($string, 'UTF-8', 'UTF-8');
  }
  // Remove invalid UTF-8 characters
  return iconv('UTF-8', 'UTF-8//IGNORE', $string);
}

while (($row = fgetcsv($handle))) {
  if (count($row) < 10) {
    continue;
  }
  // Sanitize all fields
  $row = array_map('sanitize_utf8', $row);

  list($nid, $vid, $type, $tid, $forum_name, $title, $body, $uid, $created, $changed) = $row;
  
  if (empty($forum_name)) {
    echo "Skipping row with empty forum name (NID: $nid)\n";
    continue;
  }

  // Find or create taxonomy term
  $term_id = null;
  $terms = \Drupal::entityTypeManager()
    ->getStorage('taxonomy_term')
    ->loadByProperties([
      'name' => $forum_name,
      'vid' => 'forums',
    ]);
  
  if (!empty($terms)) {
    $term = reset($terms);
    $term_id = $term->id();
  } else {
    // Create new term
    $term = Term::create([
      'name' => $forum_name,
      'vid' => 'forums',
    ]);
    $term->save();
    $term_id = $term->id();
  }
  
  // Create node
  try {
    $node = Node::create([
      'type' => 'forum',
      'title' => $title,
      'body' => [
        'value' => $body,
        'format' => 'full_html',
      ],
      'taxonomy_forums' => $term_id,
      'uid' => 1, // Default to admin
      'status' => 1,
      'created' => $created,
      'changed' => $changed,
    ]);
    $node->save();
    $count++;
    
    if ($count % 500 == 0) {
      echo "Imported $count nodes...\n";
    }
  } catch (\Exception $e) {
    echo "Error importing node: " . $e->getMessage() . "\n";
  }
}

fclose($handle);
echo "Import complete! Imported $count nodes.\n";
echo "Now you need to reindex Search API: ddev drush search-api:index\n";
