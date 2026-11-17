<?php

use Drupal\node\Entity\Node;

// Bootstrap Drupal.
$autoloader = require_once '/var/www/html/web/autoload.php';
$request = \Symfony\Component\HttpFoundation\Request::createFromGlobals();
$kernel = \Drupal\Core\DrupalKernel::createFromRequest($request, $autoloader, 'prod');
$kernel->boot();
$kernel->handle($request);

\Drupal::setContainer($kernel->getContainer());

echo "Deleting imported forum nodes...\n";

$nids = \Drupal::entityQuery('node')
  ->accessCheck(FALSE)
  ->condition('type', 'forum')
  ->execute();

if (empty($nids)) {
  echo "No forum nodes found to delete.\n";
  exit;
}

$storage = \Drupal::entityTypeManager()->getStorage('node');
$chunks = array_chunk($nids, 50);

foreach ($chunks as $chunk) {
  $nodes = $storage->loadMultiple($chunk);
  $storage->delete($nodes);
  echo "Deleted " . count($chunk) . " nodes...\n";
}

echo "Deletion complete.\n";
