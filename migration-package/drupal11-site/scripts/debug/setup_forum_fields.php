<?php

use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field\Entity\FieldConfig;

$fields = [
  'field_project_leader' => [
    'label' => 'Project Leader',
    'cardinality' => 1,
  ],
  'field_members' => [
    'label' => 'Members',
    'cardinality' => -1, // Unlimited
  ],
];

foreach ($fields as $field_name => $info) {
  // Create Field Storage
  if (!FieldStorageConfig::loadByName('taxonomy_term', $field_name)) {
    FieldStorageConfig::create([
      'field_name' => $field_name,
      'entity_type' => 'taxonomy_term',
      'type' => 'entity_reference',
      'settings' => [
        'target_type' => 'user',
      ],
      'cardinality' => $info['cardinality'],
    ])->save();
    echo "Created storage for $field_name\n";
  }

  // Create Field Instance for 'forums' vocabulary
  if (!FieldConfig::loadByName('taxonomy_term', 'forums', $field_name)) {
    FieldConfig::create([
      'field_name' => $field_name,
      'entity_type' => 'taxonomy_term',
      'bundle' => 'forums',
      'label' => $info['label'],
      'settings' => [
        'handler' => 'default:user',
      ],
    ])->save();
    echo "Created field instance $field_name on forums\n";
    
    // Assign to form display
    $form_display = \Drupal::service('entity_display.repository')->getFormDisplay('taxonomy_term', 'forums');
    $form_display->setComponent($field_name, [
      'type' => 'entity_reference_autocomplete',
    ])->save();
  }
}
