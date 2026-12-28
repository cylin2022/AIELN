<?php

namespace Drupal\bookmark\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for bookmark operations.
 */
class BookmarkController extends ControllerBase {

  /**
   * The database connection.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $database;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs a BookmarkController object.
   */
  public function __construct(Connection $database, EntityTypeManagerInterface $entity_type_manager) {
    $this->database = $database;
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('database'),
      $container->get('entity_type.manager')
    );
  }

  /**
   * Validates CSRF token for bookmark mutations.
   */
  protected function validateCsrf(?Request $request = NULL): bool {
    if (!$request) {
      $request = \Drupal::request();
    }
    $token = $request->headers->get('X-CSRF-Token') ?: $request->request->get('csrf_token');
    return !empty($token) && \Drupal::csrfToken()->validate($token, 'bookmark_api');
  }

  /**
   * Toggles a bookmark for the current user (uses Flag module).
   */
  public function toggle(Request $request) {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid or missing CSRF token'], 403);
    }

    $uid = $this->currentUser()->id();
    $entity_type = $request->request->get('entity_type', 'node');
    $entity_id = (int) $request->request->get('entity_id');

    if (!$entity_id) {
      return new JsonResponse(['error' => 'Missing entity_id'], 400);
    }

    try {
      $flag_service = \Drupal::service('flag');
      $flag = $flag_service->getFlagById('bookmark');
      
      if (!$flag) {
        return new JsonResponse(['error' => 'Bookmark flag not found'], 500);
      }

      $entity = $this->entityTypeManager->getStorage($entity_type)->load($entity_id);
      if (!$entity) {
        return new JsonResponse(['error' => 'Entity not found'], 404);
      }

      $account = $this->entityTypeManager->getStorage('user')->load($uid);
      $flagging = $flag_service->getFlagging($flag, $entity, $account);

      if ($flagging) {
        // Remove flag/bookmark
        $flag_service->unflag($flag, $entity, $account);
        // Also remove from folder mapping
        $this->database->delete('bookmark_folder_mapping')
          ->condition('uid', $uid)
          ->condition('entity_type', $entity_type)
          ->condition('entity_id', $entity_id)
          ->execute();
        return new JsonResponse(['status' => 'removed', 'message' => $this->t('Bookmark removed.')]);
      }
      else {
        // Add flag/bookmark
        $flag_service->flag($flag, $entity, $account);
        return new JsonResponse(['status' => 'added', 'message' => $this->t('Bookmark added.')]);
      }
    }
    catch (\Exception $e) {
      return new JsonResponse(['error' => $e->getMessage()], 500);
    }
  }

  /**
   * Removes a bookmark by flagging ID.
   */
  public function remove($id) {
    if (!$this->validateCsrf()) {
      return new JsonResponse(['error' => 'Invalid or missing CSRF token'], 403);
    }

    $uid = $this->currentUser()->id();
    $id = (int) $id;

    try {
      // Load the flagging entity
      $flagging = $this->entityTypeManager->getStorage('flagging')->load($id);
      
      if ($flagging && $flagging->getOwnerId() == $uid) {
        $entity_type = $flagging->getFlaggableType();
        $entity_id = $flagging->getFlaggableId();
        
        // Delete the flagging
        $flagging->delete();
        
        // Also remove from folder mapping
        $this->database->delete('bookmark_folder_mapping')
          ->condition('uid', $uid)
          ->condition('entity_type', $entity_type)
          ->condition('entity_id', $entity_id)
          ->execute();
      }
    }
    catch (\Exception $e) {
      return new JsonResponse(['error' => $e->getMessage()], 500);
    }

    return new JsonResponse(['status' => 'removed', 'message' => $this->t('Bookmark removed.')]);
  }

  /**
   * Moves a bookmark to a folder.
   */
  public function move($id, $folder_id) {
    if (!$this->validateCsrf()) {
      return new JsonResponse(['error' => 'Invalid or missing CSRF token'], 403);
    }

    $uid = $this->currentUser()->id();
    $id = (int) $id;
    $folder_id = (int) $folder_id;

    // Get the flagging to find entity info
    $flagging = $this->entityTypeManager->getStorage('flagging')->load($id);
    if (!$flagging || $flagging->getOwnerId() != $uid) {
      return new JsonResponse(['error' => 'Bookmark not found'], 404);
    }

    $entity_type = $flagging->getFlaggableType();
    $entity_id = $flagging->getFlaggableId();

    // Update or insert folder mapping
    $this->database->merge('bookmark_folder_mapping')
      ->keys([
        'uid' => $uid,
        'entity_type' => $entity_type,
        'entity_id' => $entity_id,
      ])
      ->fields([
        'folder_id' => $folder_id,
      ])
      ->execute();

    return new JsonResponse(['status' => 'moved', 'message' => $this->t('Bookmark moved.')]);
  }

  /**
   * Creates a new folder.
   */
  public function createFolder(Request $request) {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid or missing CSRF token'], 403);
    }

    $uid = $this->currentUser()->id();
    $name = trim($request->request->get('name', ''));

    if (empty($name)) {
      return new JsonResponse(['error' => 'Folder name is required'], 400);
    }

    // Get max weight.
    $query = $this->database->select('bookmark_folder', 'f')
      ->condition('uid', $uid);
    $query->addExpression('MAX(weight)', 'max_weight');
    $max_weight = $query->execute()->fetchField();

    $folder_id = $this->database->insert('bookmark_folder')
      ->fields([
        'uid' => $uid,
        'name' => $name,
        'weight' => ($max_weight ?? 0) + 1,
        'created' => \Drupal::time()->getRequestTime(),
      ])
      ->execute();

    return new JsonResponse([
      'status' => 'created',
      'folder' => ['id' => $folder_id, 'name' => $name],
      'message' => $this->t('Folder created.'),
    ]);
  }

  /**
   * Renames a folder.
   */
  public function renameFolder($id, Request $request) {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid or missing CSRF token'], 403);
    }

    $uid = $this->currentUser()->id();
    $id = (int) $id;
    $name = trim($request->request->get('name', ''));

    if (empty($name)) {
      return new JsonResponse(['error' => 'Folder name is required'], 400);
    }

    $this->database->update('bookmark_folder')
      ->fields(['name' => $name])
      ->condition('id', $id)
      ->condition('uid', $uid)
      ->execute();

    return new JsonResponse(['status' => 'renamed', 'message' => $this->t('Folder renamed.')]);
  }

  /**
   * Deletes a folder.
   */
  public function deleteFolder($id) {
    if (!$this->validateCsrf()) {
      return new JsonResponse(['error' => 'Invalid or missing CSRF token'], 403);
    }

    $uid = $this->currentUser()->id();
    $id = (int) $id;

    // Move bookmarks in this folder to uncategorized.
    $this->database->update('bookmark_folder_mapping')
      ->fields(['folder_id' => 0])
      ->condition('folder_id', $id)
      ->condition('uid', $uid)
      ->execute();

    // Delete the folder.
    $this->database->delete('bookmark_folder')
      ->condition('id', $id)
      ->condition('uid', $uid)
      ->execute();

    return new JsonResponse(['status' => 'deleted', 'message' => $this->t('Folder deleted.')]);
  }

  /**
   * Lists all bookmarks for the current user using Flag module data.
   */
  public function listBookmarks() {
    $uid = $this->currentUser()->id();

    // Get folders.
    $folders = $this->database->select('bookmark_folder', 'f')
      ->fields('f')
      ->condition('uid', $uid)
      ->orderBy('weight', 'ASC')
      ->execute()
      ->fetchAllAssoc('id');

    // Get folder mappings for this user
    $folder_mappings = [];
    $mapping_result = $this->database->select('bookmark_folder_mapping', 'm')
      ->fields('m')
      ->condition('uid', $uid)
      ->execute();
    foreach ($mapping_result as $row) {
      $key = $row->entity_type . ':' . $row->entity_id;
      $folder_mappings[$key] = $row->folder_id;
    }

    // Get bookmarks from Flag module
    $flaggings = $this->entityTypeManager->getStorage('flagging')->loadByProperties([
      'flag_id' => 'bookmark',
      'uid' => $uid,
    ]);

    // Organize bookmarks by folder.
    $organized = [
      0 => ['id' => 0, 'name' => (string) $this->t('Uncategorized'), 'bookmarks' => []],
    ];
    foreach ($folders as $folder) {
      $organized[$folder->id] = [
        'id' => $folder->id,
        'name' => $folder->name,
        'bookmarks' => [],
      ];
    }

    foreach ($flaggings as $flagging) {
      $entity_type = $flagging->getFlaggableType();
      $entity_id = $flagging->getFlaggableId();
      $key = $entity_type . ':' . $entity_id;
      
      // Load the entity to get title
      $entity = $this->entityTypeManager->getStorage($entity_type)->load($entity_id);
      if (!$entity || !$entity->access('view')) {
        continue;
      }

      $folder_id = $folder_mappings[$key] ?? 0;
      if (!isset($organized[$folder_id])) {
        $folder_id = 0;
      }

      // Get entity URL and title
      $title = method_exists($entity, 'getTitle') ? $entity->getTitle() : (method_exists($entity, 'label') ? $entity->label() : 'Untitled');
      $path = $entity->toUrl()->toString();

      $organized[$folder_id]['bookmarks'][] = [
        'id' => $flagging->id(),
        'entity_type' => $entity_type,
        'entity_id' => $entity_id,
        'title' => $title,
        'path' => $path,
        'folder_id' => $folder_id,
        'created' => $flagging->get('created')->value,
      ];
    }

    // Sort bookmarks by created date descending
    foreach ($organized as &$folder) {
      usort($folder['bookmarks'], function($a, $b) {
        return $b['created'] - $a['created'];
      });
    }

    return [
      '#theme' => 'bookmark_page',
      '#folders' => $organized,
      '#attached' => [
        'library' => ['bookmark/bookmark'],
      ],
    ];
  }

  /**
   * Lists all folders for the current user (JSON).
   */
  public function listFolders() {
    $uid = $this->currentUser()->id();

    $folders = $this->database->select('bookmark_folder', 'f')
      ->fields('f', ['id', 'name', 'weight'])
      ->condition('uid', $uid)
      ->orderBy('weight', 'ASC')
      ->execute()
      ->fetchAll();

    return new JsonResponse([
      'folders' => array_map(function($f) {
        return ['id' => $f->id, 'name' => $f->name];
      }, $folders),
    ]);
  }

  /**
   * Adds a bookmark to a specific folder.
   */
  public function addToFolder(Request $request) {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid or missing CSRF token'], 403);
    }

    $uid = $this->currentUser()->id();
    $entity_type = $request->request->get('entity_type', 'node');
    $entity_id = (int) $request->request->get('entity_id');
    $folder_id = (int) $request->request->get('folder_id', 0);

    if (!$entity_id) {
      return new JsonResponse(['error' => 'Missing entity_id'], 400);
    }

    try {
      $flag_service = \Drupal::service('flag');
      $flag = $flag_service->getFlagById('bookmark');
      
      if (!$flag) {
        return new JsonResponse(['error' => 'Bookmark flag not found'], 500);
      }

      $entity = $this->entityTypeManager->getStorage($entity_type)->load($entity_id);
      if (!$entity) {
        return new JsonResponse(['error' => 'Entity not found'], 404);
      }

      $account = $this->entityTypeManager->getStorage('user')->load($uid);
      
      // Check if already flagged
      $flagging = $flag_service->getFlagging($flag, $entity, $account);
      if (!$flagging) {
        // Add the flag
        $flag_service->flag($flag, $entity, $account);
      }

      // Get folder name
      $folder_name = (string) $this->t('Uncategorized');
      if ($folder_id > 0) {
        $folder = $this->database->select('bookmark_folder', 'f')
          ->fields('f', ['name'])
          ->condition('id', $folder_id)
          ->condition('uid', $uid)
          ->execute()
          ->fetchField();
        if ($folder) {
          $folder_name = $folder;
        }
      }

      // Update folder mapping
      $this->database->merge('bookmark_folder_mapping')
        ->keys([
          'uid' => $uid,
          'entity_type' => $entity_type,
          'entity_id' => $entity_id,
        ])
        ->fields([
          'folder_id' => $folder_id,
        ])
        ->execute();

      return new JsonResponse([
        'status' => 'added',
        'folder_id' => $folder_id,
        'folder_name' => $folder_name,
        'message' => $this->t('Bookmark added to @folder.', ['@folder' => $folder_name]),
      ]);
    }
    catch (\Exception $e) {
      return new JsonResponse(['error' => $e->getMessage()], 500);
    }
  }

  /**
   * Removes a bookmark by entity type and ID.
   */
  public function removeByEntity(Request $request) {
    if (!$this->validateCsrf($request)) {
      return new JsonResponse(['error' => 'Invalid or missing CSRF token'], 403);
    }

    $uid = $this->currentUser()->id();
    $entity_type = $request->request->get('entity_type', 'node');
    $entity_id = (int) $request->request->get('entity_id');

    if (!$entity_id) {
      return new JsonResponse(['error' => 'Missing entity_id'], 400);
    }

    try {
      $flag_service = \Drupal::service('flag');
      $flag = $flag_service->getFlagById('bookmark');
      
      if (!$flag) {
        return new JsonResponse(['error' => 'Bookmark flag not found'], 500);
      }

      $entity = $this->entityTypeManager->getStorage($entity_type)->load($entity_id);
      if (!$entity) {
        return new JsonResponse(['error' => 'Entity not found'], 404);
      }

      $account = $this->entityTypeManager->getStorage('user')->load($uid);
      $flagging = $flag_service->getFlagging($flag, $entity, $account);

      if ($flagging) {
        $flag_service->unflag($flag, $entity, $account);
      }

      // Also remove from folder mapping
      $this->database->delete('bookmark_folder_mapping')
        ->condition('uid', $uid)
        ->condition('entity_type', $entity_type)
        ->condition('entity_id', $entity_id)
        ->execute();

      return new JsonResponse([
        'status' => 'removed',
        'message' => $this->t('Bookmark removed.'),
      ]);
    }
    catch (\Exception $e) {
      return new JsonResponse(['error' => $e->getMessage()], 500);
    }
  }

}
