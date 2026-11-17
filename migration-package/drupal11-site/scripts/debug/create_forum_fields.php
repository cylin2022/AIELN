<?php

use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field\Entity\FieldConfig;

// 1. Create field_project_leader
if (!FieldStorageConfig::loadByName('taxonomy_term', 'field_project_leader')) {
    FieldStorageConfig::create([
        'field_name' => 'field_project_leader',
        'entity_type' => 'taxonomy_term',
        'type' => 'entity_reference',
        'settings' => [
            'target_type' => 'user',
        ],
        'cardinality' => 1,
    ])->save();
    echo "Created field_project_leader storage.\n";
}

if (!FieldConfig::loadByName('taxonomy_term', 'forums', 'field_project_leader')) {
    FieldConfig::create([
        'field_name' => 'field_project_leader',
        'entity_type' => 'taxonomy_term',
        'bundle' => 'forums',
        'label' => 'Project Leader',
        'settings' => [
            'handler' => 'default:user',
        ],
    ])->save();
    echo "Attached field_project_leader to forums.\n";
}

// 2. Create field_members
if (!FieldStorageConfig::loadByName('taxonomy_term', 'field_members')) {
    FieldStorageConfig::create([
        'field_name' => 'field_members',
        'entity_type' => 'taxonomy_term',
        'type' => 'entity_reference',
        'settings' => [
            'target_type' => 'user',
        ],
        'cardinality' => -1, // Unlimited
    ])->save();
    echo "Created field_members storage.\n";
}

if (!FieldConfig::loadByName('taxonomy_term', 'forums', 'field_members')) {
    FieldConfig::create([
        'field_name' => 'field_members',
        'entity_type' => 'taxonomy_term',
        'bundle' => 'forums',
        'label' => 'Members',
        'settings' => [
            'handler' => 'default:user',
        ],
    ])->save();
    echo "Attached field_members to forums.\n";
}

// 3. Update Form Display to show these fields
$form_display = \Drupal::entityTypeManager()
    ->getStorage('entity_form_display')
    ->load('taxonomy_term.forums.default');

if ($form_display) {
    $form_display->setComponent('field_project_leader', [
        'type' => 'entity_reference_autocomplete',
        'weight' => 1,
    ])->save();
    
    $form_display->setComponent('field_members', [
        'type' => 'entity_reference_autocomplete',
        'weight' => 2,
    ])->save();
    echo "Updated form display.\n";
}

echo "Fields created successfully.\n";
