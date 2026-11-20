<?php

namespace Drupal\ai_vdb_provider_mysql\Plugin\VdbProvider;

use Drupal\ai_search\EmbeddingStrategyInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai\Attribute\AiVdbProvider;
use Drupal\ai\Base\AiVdbProviderClientBase;
use Drupal\ai\Enum\VdbSimilarityMetrics;
use Drupal\ai_vdb_provider_mysql\VectorTableFactory;
use Drupal\key\KeyRepositoryInterface;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Query\QueryInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Plugin implementation of the Mysql VDB provider.
 */
#[AiVdbProvider(
  id: 'mysql',
  label: new TranslatableMarkup('Mysql VDB Provider'),
)]
class MysqlProvider extends AiVdbProviderClientBase implements ContainerFactoryPluginInterface {

  use StringTranslationTrait;

  /**
   * Constructs an override for the AiVdbClientBase class to add Mysql VDB.
   *
   * @param string $pluginId
   *   Plugin ID.
   * @param mixed $pluginDefinition
   *   Plugin definition.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\key\KeyRepositoryInterface $keyRepository
   *   The key repository.
   * @param \Symfony\Component\EventDispatcher\EventDispatcherInterface $eventDispatcher
   *   The event dispatcher.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   The entity field manager.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger.
   * @param \Drupal\ai_vdb_provider_mysql\VectorTableFactory $vectorTableFactory
   *   The Mysql Vector Table factory.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   */
  public function __construct(
    protected string $pluginId,
    protected mixed $pluginDefinition,
    protected ConfigFactoryInterface $configFactory,
    protected KeyRepositoryInterface $keyRepository,
    protected EventDispatcherInterface $eventDispatcher,
    protected EntityFieldManagerInterface $entityFieldManager,
    protected MessengerInterface $messenger,
    protected VectorTableFactory $vectorTableFactory,
    protected Request $request,
    protected AccountProxyInterface $currentUser,
  ) {
    parent::__construct(
      $this->pluginId,
      $this->pluginDefinition,
      $this->configFactory,
      $this->keyRepository,
      $this->eventDispatcher,
      $this->entityFieldManager,
      $this->messenger,
    );
  }

  /**
   * Load from dependency injection container.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): AiVdbProviderClientBase|static {
    return new static(
      $plugin_id,
      $plugin_definition,
      $container->get('config.factory'),
      $container->get('key.repository'),
      $container->get('event_dispatcher'),
      $container->get('entity_field.manager'),
      $container->get('messenger'),
      $container->get('mysql_vector.vector_table_factory'),
      $container->get('request_stack')->getCurrentRequest(),
      $container->get('current_user'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getConfig(): ImmutableConfig {
    return $this->configFactory->get('ai_vdb_provider_mysql.settings');
  }

  /**
   * {@inheritdoc}
   */
  public function buildSettingsForm(
    array $form,
    FormStateInterface $form_state,
    array $configuration,
  ): array {
    $form['collection'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Collection Name'),
      '#required' => TRUE,
      '#default_value' => $configuration['database_settings']['collection'] ?? 'eln_vector_table',
      '#description' => $this->t('The name of the vector collection to use. This will be used as a prefix for the MySQL tables (e.g., "eln_vector_table" creates "eln_vector_table_vectors").'),
    ];

    $form['database_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Database Name'),
      '#required' => TRUE,
      '#default_value' => $configuration['database_settings']['database_name'] ?? 'mysql_vector_database',
      '#description' => $this->t('The Search API Server ID (not the MySQL database name). Check /admin/config/search/search-api to find your server ID.'),
    ];

    $metric_distance = [
      VdbSimilarityMetrics::CosineSimilarity->value => $this->t('Cosine Similarity'),
    ];

    $form['metric'] = [
      '#type' => 'select',
      '#title' => $this->t('Similarity Metric'),
      '#options' => $metric_distance,
      '#required' => TRUE,
      '#default_value' => $configuration['database_settings']['metric'] ?? VdbSimilarityMetrics::CosineSimilarity->value,
      '#description' => $this->t('This mysql vdb implementation uses quantization + hamming distance first, and cosine similarity second.'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitSettingsForm(array &$form, FormStateInterface $form_state): void {
    // Creating collections is handled by the backend server: addIndex().
  }

  /**
   * Get Vector Table client.
   *
   * This is needed for creating collections.
   *
   * @return \Drupal\ai_vdb_provider_mysql\VectorTableFactory
   *   The Mysql vector table.
   */
  public function getClient(): VectorTableFactory {
    return $this->vectorTableFactory;
  }

  /**
   * {@inheritdoc}
   */
  public function ping(): bool {
    // We might do a real ping to the database here or something?
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function isSetup(): bool {
    // We basically only have to check here whether Drupal uses a mysql
    // database that supports JSON fields.
    // Check if the database is MySQL.
    $database = \Drupal::database();
    $connection_options = $database->getConnectionOptions();

    if ($connection_options['driver'] !== 'mysql') {
      // Not a MySQL database.
      return FALSE;
    }

    // Check if the MySQL version supports JSON fields.
    // JSON support was added in MySQL 5.7.
    $version = $database->query('SELECT VERSION()')->fetchField();

    if (version_compare($version, '5.7.0', '<')) {
      // MySQL version does not support JSON fields.
      return FALSE;
    }

    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function validateSettingsForm(array &$form, FormStateInterface $form_state): void {
    // We remove all validations for collections since collections are
    // handled per index in our implementation.
    $database_settings = $form_state->getValue('database_settings');
    // Ensure that the user has been offered to configure the metrics, needed
    // if JS is disabled.
    if (!isset($database_settings['metric'])) {
      $form_state->setRebuild();
    }
  }

  /**
   * {@inheritdoc}
   */
  public function viewIndexSettings(array $database_settings): array {
    $results = [];
    $results['ping'] = [
      'label' => $this->t('Ping'),
      'info' => $this->t('Pong!'),
      'status' => $this->ping() ? 'success' : 'error',
    ];

    return $results;
  }

  /**
   * {@inheritdoc}
   */
  public function getCollections(?string $database = 'default'): array {
    // Return empty array if database is not set (during initial setup).
    if (empty($database)) {
      return [];
    }
    
    // As database param we use the backend server id,
    // since all indexes there are the collections.
    $backend = \Drupal::entityTypeManager()
      ->getStorage('search_api_server')
      ->loadByProperties([
        'id' => $database
      ]);
    if (!$backend) {
      return [];
    }
    $backend = reset($backend);
    $query = \Drupal::entityTypeManager()
      ->getStorage('search_api_index')
      ->getQuery();
    $query->condition('server', $backend->id());
    $ids = $query->execute();

    if (!$ids) {
      return [];
    }
    return \Drupal::entityTypeManager()
      ->getStorage('search_api_index')
      ->loadMultiple($ids);
  }

  /**
   * {@inheritdoc}
   */
  public function createCollection(
    string $collection_name,
    int $dimension,
    VdbSimilarityMetrics $metric_type = VdbSimilarityMetrics::CosineSimilarity,
    string $database = 'default',
  ): void {
    $vectorTable = $this->getClient()->getVectorTable($collection_name, $dimension);
    $vectorTable->initialize();
    $state = \Drupal::state()->get('mysql_vector_tables');
    $collections = [];
    if ($state) {
      $collections = unserialize($state);
    }
    $newCollections = array_unique([...$collections, $collection_name]);
    \Drupal::state()->set('mysql_vector_tables', serialize($newCollections));
  }

  /**
   * {@inheritdoc}
   */
  public function deleteAllIndexItems(array $configuration, IndexInterface $index, $datasource_id = NULL): void {
    // Get the backend.
    $backend = \Drupal::entityTypeManager()->getStorage('search_api_server')
      ->loadByProperties([
        'id' => $index->getServerId()
      ]);
    if (!$backend) {
      return;
    }
    $backend = reset($backend);

    $dimensions = $backend->getBackendConfig()['embeddings_engine_configuration']['dimensions'];
    $table_name = $this->getClient()->getVectorTable($index->id(), $dimensions)->getVectorTableName();
    
    // Check if the table exists before trying to truncate it
    $connection = \Drupal::database();
    $table_exists = $connection->schema()->tableExists($table_name);
    
    if ($table_exists) {
      $connection->truncate($table_name)->execute();
    }
    
    $connection->delete('ai_vdb_provider_mysql')
      ->condition('collection', $index->id())
      ->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function dropCollection(
    string $collection_name,
    string $database = 'default',
  ): void {
    // Get the default database connection.
    $database = \Drupal::database();

    // @todo we use the VectorTable class which needs dimensions to initialize.
    //   And we need it to initialize to find the correct table name.
    //   We can greatly simplify this by adapting the VectorTable class to our
    //   needs, and prevent an index and backend server lookup.

    // The index id is the same as our collection_name.
    $index = \Drupal::entityTypeManager()->getStorage('search_api_index')
      ->loadByProperties([
        'id' => $collection_name,
      ]);
    if (!$index) {
      return;
    }
    $index = reset($index);

    // Get the backend.
    $backend = \Drupal::entityTypeManager()->getStorage('search_api_server')
      ->loadByProperties([
        'id' => $index->getServerId()
      ]);
    if (!$backend) {
      return;
    }
    $backend = reset($backend);

    $dimensions = $backend->getBackendConfig()['embeddings_engine_configuration']['dimensions'];
    $table_name = $this->getClient()->getVectorTable($collection_name, $dimensions)->getVectorTableName();

    // Check if the table exists before attempting to drop it.
    if ($database->schema()->tableExists($table_name)) {
      // Drop the table.
      $database->schema()->dropTable($table_name);
      \Drupal::logger('ai_vdb_provider_mysql')->notice('Table @table_name has been dropped.', ['@table_name' => $table_name]);
      $database->delete('ai_vdb_provider_mysql')
        ->condition('collection', $collection_name)
        ->execute();
    }
    else {
      \Drupal::logger('ai_vdb_provider_mysql')->warning('Table @table_name does not exist.', ['@table_name' => $table_name]);
    }
  }

  /**
   * {@inheritdoc}
   *
   * @throws \Exception
   */
  public function insertIntoCollection(
    string $collection_name,
    array $data,
    string $database = 'default',
  ): void {
    try {
      $id = $this->getClient()
        ->getVectorTable($collection_name, $this->getBackendConfig($collection_name)['embeddings_engine_configuration']['dimensions'])
        ->upsert($data['vector']);
      $database = \Drupal::database();
      $database->insert('ai_vdb_provider_mysql')
        ->fields([
          'entity' => $data['drupal_entity_id'],
          'vdb_id' => $id,
          'collection' => $collection_name,
        ])
        ->execute();
    }
    catch (\Exception $e) {
      \Drupal::logger('ai_vdb_provider_mysql')->error($e->getMessage());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function deleteIndexItems(array $configuration, IndexInterface $index, array $item_ids): void {
    $vdb_ids = $this->getVdbIds($index->id(), $item_ids);
    $this->deleteFromCollection($index->id(), $vdb_ids);
    $connection = \Drupal::database();
    $connection->delete('ai_vdb_provider_mysql')
      ->condition('entity', $item_ids, 'IN')
      ->condition('collection', $index->id())
      ->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function indexItems(
    array $configuration,
    IndexInterface $index,
    array $items,
    EmbeddingStrategyInterface $embedding_strategy,
  ): array {
    $successfulItemIds = [];
    $itemBase = [
      'metadata' => [
        'server_id' => $index->getServerId(),
        'index_id' => $index->id(),
      ],
    ];

    // Check if we need to delete some items first.
    $this->deleteIndexItems($configuration, $index, array_values(array_map(function ($item) {
      return $item->getId();
    }, $items)));

    /** @var \Drupal\search_api\Item\ItemInterface $item */
    foreach ($items as $item) {
      $embeddings = $embedding_strategy->getEmbedding(
        $configuration['embeddings_engine'],
        $configuration['chat_model'],
        $configuration['embedding_strategy_configuration'],
        $item->getFields(),
        $item,
        $index,
      );
      foreach ($embeddings as $embedding) {
        // Ensure consistent embedding structure as per
        // EmbeddingStrategyInterface.
        $this->validateRetrievedEmbedding($embedding);

        // Merge the base array structure with the individual chunk array
        // structure and add additional details.
        $embedding = array_merge_recursive($embedding, $itemBase);
        $data['drupal_long_id'] = $embedding['id'];
        $data['drupal_entity_id'] = $item->getId();
        $data['vector'] = $embedding['values'];
        foreach ($embedding['metadata'] as $key => $value) {
          $data[$key] = $value;
        }
        $this->insertIntoCollection(
          collection_name: $index->id(),
          data: $data,
        );
      }

      $successfulItemIds[] = $item->getId();
    }

    return $successfulItemIds;
  }

  /**
   * {@inheritdoc}
   */
  public function deleteFromCollection(
    string $collection_name,
    array $ids,
    string $database = 'default',
  ): void {
    try {
      foreach ($ids as $id) {
        $this->getClient()
          ->getVectorTable($collection_name, $this->getBackendConfig($collection_name)['embeddings_engine_configuration']['dimensions'])
          ->delete($id);
        $connection = \Drupal::database();
        $connection->delete('ai_vdb_provider_mysql')
          ->condition('vdb_id', $id)
          ->condition('collection', $collection_name)
          ->execute();
      }
    }
    catch (\Exception $e) {
      \Drupal::logger('ai_vdb_provider_mysql')->error($e->getMessage());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function prepareFilters(QueryInterface $query): string {
    // Not supported at this time.
    return '';
  }

  /**
   * {@inheritdoc}
   */
  public function querySearch(
    string $collection_name,
    array $output_fields,
    mixed $filters = 'id not in [0]',
    int $limit = 10,
    int $offset = 0,
    string $database = 'default',
  ): array {
    // Not supported at this time.
    return [];
  }

  /**
   * {@inheritdoc}
   */
  public function vectorSearch(
    string $collection_name,
    array $vector_input,
    array $output_fields,
    QueryInterface $query,
    string $filters = '',
    int $limit = 10,
    int $offset = 0,
    string $database = 'default',
  ): array {
    // The actual vector search:
    $backend_config = $this->getBackendConfig($collection_name);
    $dimensions = $backend_config['embeddings_engine_configuration']['dimensions'] ?? 1536;

    // OPTIMIZATION: Bypass mysql-vector's search() method.
    // The library uses a Hamming distance filter which is inaccurate (due to BIT_COUNT truncation)
    // and a slow SQL-based Cosine Similarity function.
    // Instead, we fetch all vectors and compute similarity in PHP.
    // This takes ~2.5s for 22k vectors vs >60s for the SQL approach.
    
    $vector_table = $this->getClient()->getVectorTable($collection_name, $dimensions);
    $table_name = $vector_table->getVectorTableName();
    
    // Normalize the input vector
    $magnitude = 0;
    foreach ($vector_input as $val) {
        $magnitude += $val * $val;
    }
    $magnitude = sqrt($magnitude);
    $normalized_input = [];
    if ($magnitude > 0) {
        foreach ($vector_input as $k => $v) {
            $normalized_input[$k] = $v / $magnitude;
        }
    } else {
        $normalized_input = $vector_input;
    }

    // Fetch all vectors (limit to 50k to prevent memory exhaustion)
    $connection = \Drupal::database();
    
    // --- ACCESS CONTROL FILTER ---
    // Get allowed forum TIDs for the current user.
    /*
    $allowed_tids = $this->getAllowedForumIds();
    \Drupal::logger('ai_vdb_provider_mysql')->info('Vector Search User: @uid. Allowed TIDs count: @count', [
        '@uid' => \Drupal::currentUser()->id(),
        '@count' => is_array($allowed_tids) ? count($allowed_tids) : 'ALL (Admin)',
    ]);
    
    // If allowed_tids is null, it means the user is admin or has full access.
    // If allowed_tids is empty array, it means the user has NO access to any forum.
    
    $query_string = "SELECT v.id, v.normalized_vector 
                     FROM {{$table_name}} v";
    
    $args = [];
    
    if ($allowed_tids !== NULL) {
        if (empty($allowed_tids)) {
            // User has no access to any forum. Return empty result immediately.
            return [];
        }
        
        // Join with mapping table and taxonomy index to filter by forum.
        // Note: We assume the entity is a node and belongs to a forum term.
        $query_string .= " JOIN {ai_vdb_provider_mysql} m ON v.id = m.vdb_id
                           JOIN {taxonomy_index} ti ON ti.nid = CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(m.entity, '/', 2), '/', -1) AS UNSIGNED)
                           WHERE ti.tid IN (:allowed_tids[])";
        $args[':allowed_tids[]'] = $allowed_tids;
    }
    */
    $current_user = \Drupal::currentUser();

    // Pre-compute allowed vdb_ids for the current user's permission scope BEFORE scoring vectors.
    // NULL means unrestricted (Admin); array (possibly empty) is the exact allowed vdb_id map.
    $allowed_vdb_ids = $this->getAllowedVdbIds($collection_name, $current_user);
    if (is_array($allowed_vdb_ids) && empty($allowed_vdb_ids)) {
      return [];
    }

    // Stream vectors in primary-key batches of 1000 to keep PDO buffered memory < 15MB.
    $candidates = [];
    $last_id = 0;
    $batch_size = 1000;
    while (TRUE) {
      $batch_query = "SELECT v.id, v.normalized_vector FROM {{$table_name}} v WHERE v.id > :last_id ORDER BY v.id ASC LIMIT {$batch_size}";
      $stmt = $connection->query($batch_query, [':last_id' => $last_id]);
      $has_rows = FALSE;
      while ($row = $stmt->fetchAssoc()) {
        $has_rows = TRUE;
        $vdb_id = (int) $row['id'];
        $last_id = $vdb_id;

        // Strictly skip any vector outside this user's authorized permission scope.
        if (is_array($allowed_vdb_ids) && !isset($allowed_vdb_ids[$vdb_id])) {
          continue;
        }

        $vec = json_decode($row['normalized_vector'], TRUE);
        if (!is_array($vec)) {
          continue;
        }

        // Dot product of normalized vectors = Cosine Similarity
        $dot = 0.0;
        foreach ($normalized_input as $i => $val) {
          $dot += $val * ($vec[$i] ?? 0.0);
        }

        if ($dot >= 0.15) {
          $candidates[] = [
            'id' => $vdb_id,
            'similarity' => $dot,
          ];
        }
      }
      unset($stmt);
      if (!$has_rows) {
        break;
      }
    }

    // Sort by similarity DESC and cap to top 40 authorized candidates so entity loading never exhausts memory.
    usort($candidates, function($a, $b) {
        return $b['similarity'] <=> $a['similarity'];
    });
    $candidates = array_slice($candidates, 0, 40);
    
    // Retrieve top results that the current user has access to.
    $results = [];

    // Iterate through candidates until we find $limit accessible entities
    foreach ($candidates as $row) {
        if (count($results) >= $limit) {
            break;
        }

        $drupal_entity_id = $connection->select('ai_vdb_provider_mysql', 'mvm')
          ->fields('mvm', ['entity'])
          ->condition('mvm.vdb_id', $row['id'])
          ->condition('mvm.collection', $collection_name)
          ->execute()->fetchField();

        if (!$drupal_entity_id) {
          $this->deleteFromCollection($collection_name, [$row['id']]);
          continue;
        }

        [$entity_type, $id_lang] = explode('/', str_replace('entity:', '', $drupal_entity_id));
        [$id, $lang] = explode(':', $id_lang);
        /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
        $entity = \Drupal::entityTypeManager()->getStorage($entity_type)->load($id);
        if (!$entity) {
          continue;
        }

        // ACCESS CONTROL: Strictly verify view access for current user before including in context.
        if (!$entity->access('view', $current_user)) {
          continue;
        }
        // For comments, also strictly verify the parent commented node is accessible.
        if ($entity_type === 'comment' && method_exists($entity, 'getCommentedEntity')) {
          $parent_entity = $entity->getCommentedEntity();
          if (!$parent_entity || !$parent_entity->access('view', $current_user)) {
            continue;
          }
        }

        if ($entity->hasTranslation($lang)) {
          $entity = $entity->getTranslation($lang);
        }
        
        // Build content dynamically from all indexed fields
        $content_parts = [];

        // Add Entity ID and URL at the top for better LLM context
        $content_parts[] = "Entity ID: " . $entity->id();
        $content_parts[] = "Entity Type: " . $entity->getEntityTypeId();
        $content_parts[] = "Title: " . $entity->label();
        if ($entity->hasLinkTemplate('canonical')) {
          try {
            $url = $entity->toUrl('canonical', ['absolute' => FALSE])->toString();
            $content_parts[] = "URL: " . $url;
          }
          catch (\Exception $e) {
            // Skip if URL generation fails
          }
        }
        
        // Get the index configuration to know which fields to include
        $index = \Drupal::entityTypeManager()->getStorage('search_api_index')->load($collection_name);
        if ($index) {
          $fields = $index->getFields();
          
          foreach ($fields as $field_id => $field) {
            $property_path = $field->getPropertyPath();
            
            // Skip internal fields
            if (in_array($field_id, ['search_api_datasource', 'search_api_language', 'node_grants'])) {
              continue;
            }
            
            // Skip noisy fields
            if (in_array($property_path, [
                'uuid', 'vid', 'langcode', 'default_langcode', 
                'revision_timestamp', 'revision_uid', 'revision_log', 'revision_translation_affected',
                'content_translation_source', 'content_translation_outdated', 'content_translation_uid', 'content_translation_created',
                'comment', 'uid', 'created', 'changed', 'promote', 'sticky', 'status'
            ])) {
                continue;
            }
            
            try {
              if (!$entity->hasField($property_path)) {
                continue;
              }
              
              $field_value = $entity->get($property_path);
              if ($field_value->isEmpty()) {
                continue;
              }
              
              $label = $field->getLabel();
              $type = $field->getType();
              
              // Format based on field type
              switch ($type) {
                case 'text':
                case 'string':
                  $value = $field_value->value ?? '';
                  $value = strip_tags($value);
                  if (strlen($value) > 10000) {
                    $value = substr($value, 0, 10000) . '...';
                  }
                  if ($value !== '') {
                    $content_parts[] = "$label: $value";
                  }
                  break;
                  
                case 'integer':
                  // Check if it's a reference field
                  if (isset($field_value->target_id)) {
                    $target_id = $field_value->target_id;
                    // Try to load referenced entity
                    if (strpos($property_path, 'uid') !== false || strpos($property_path, 'revision_uid') !== false) {
                      $ref_entity = \Drupal::entityTypeManager()->getStorage('user')->load($target_id);
                      if ($ref_entity) {
                        $content_parts[] = "$label: " . $ref_entity->getDisplayName();
                      }
                    }
                    elseif (strpos($property_path, 'taxonomy') !== false || strpos($property_path, 'forum') !== false || strpos($property_path, 'keyword') !== false) {
                      $ref_entity = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->load($target_id);
                      if ($ref_entity) {
                        $content_parts[] = "$label: " . $ref_entity->getName();
                        try {
                          if ($ref_entity->hasLinkTemplate('canonical')) {
                            $content_parts[] = "$label URL: " . $ref_entity->toUrl('canonical', ['absolute' => TRUE])->toString();
                          }
                        }
                        catch (\Exception $e) {}
                      }
                    }
                    else {
                      $content_parts[] = "$label: $target_id";
                    }
                  }
                  else {
                    $content_parts[] = "$label: " . $field_value->value;
                  }
                  break;
                  
                case 'date':
                  $timestamp = $field_value->value;
                  if (is_numeric($timestamp)) {
                    $content_parts[] = "$label: " . date('Y-m-d H:i:s', (int)$timestamp);
                  }
                  else {
                    $content_parts[] = "$label: $timestamp";
                  }
                  break;
                  
                case 'boolean':
                  $bool_value = $field_value->value ? 'Yes' : 'No';
                  $content_parts[] = "$label: $bool_value";
                  break;
                  
                default:
                  // Generic fallback
                  if (isset($field_value->value)) {
                    $content_parts[] = "$label: " . $field_value->value;
                  }
              }
            }
            catch (\Exception $e) {
              // Skip fields that cause errors
              continue;
            }
          }
        }
        
        // Always add URL
        /*
        if ($entity->hasLinkTemplate('canonical')) {
          try {
            $url = $entity->toUrl('canonical', ['absolute' => FALSE])->toString();
            $content_parts[] = "URL: " . $url;
          }
          catch (\Exception $e) {
            // Skip if URL generation fails
          }
        }
        */
        
        $content = implode("\n", $content_parts);
        
        $results[] = [
          'id' => $row['id'],
          'drupal_entity_id' => $drupal_entity_id,
          'drupal_long_id' => $drupal_entity_id . ':' . $row['id'],
          'content' => $content,
          'distance' => $row['similarity'],
        ];
    }
    return $results;
  }

  /**
   * {@inheritdoc}
   */
  public function getVdbIds(
    string $collection_name,
    array $drupalIds,
    string $database = 'default',
  ): array {
    $connection = \Drupal::database();

    $query = $connection->select('ai_vdb_provider_mysql', 'mvm')
      ->fields('mvm', ['vdb_id'])
      ->condition('mvm.entity', $drupalIds, 'IN')
      ->condition('mvm.collection', $collection_name);
    $result = $query->execute()->fetchCol();

    return $result ?: [];
  }

  /**
   * {@inheritdoc}
   */
  public function addIndex(IndexInterface $index): void {
    $this->createCollection(
      $index->id(),
      $this->getBackendConfig($index->id())['embeddings_engine_configuration']['dimensions'],
    );
  }

  /**
   * {@inheritdoc}
   */
  public function removeIndex(IndexInterface $index): void {
    $this->dropCollection(
      $index->id(),
      $this->getBackendConfig($index->id())['embeddings_engine_configuration']['dimensions'],
    );
  }

  /**
   * Helper to get allowed forum IDs for the current user.
   *
   * @return array|null
   *   Array of allowed TIDs, or NULL if user has full access (admin).
   */
  protected function getAllowedForumIds(): ?array {
    $account = \Drupal::currentUser();

    // Anonymous visitors cannot view any forum notebooks.
    if ($account->isAnonymous()) {
      return [];
    }

    // Admin bypass.
    if ($account->hasPermission('administer nodes') || $account->hasPermission('administer taxonomy') || $account->id() == 1) {
      return NULL;
    }

    $terms = \Drupal::entityTypeManager()
      ->getStorage('taxonomy_term')
      ->loadByProperties(['vid' => 'forums']);

    $allowed_tids = [];
    foreach ($terms as $term) {
      if ($term->access('view', $account)) {
        $allowed_tids[] = (int) $term->id();
      }
    }

    return $allowed_tids;
  }

  /**
   * Builds a map of allowed vdb_ids for $account so vectorSearch only scores
   * vectors within the user's permission scope.
   *
   * @return array<int, bool>|null
   *   Map of allowed vdb_id => TRUE, or NULL if unrestricted (admin).
   */
  protected function getAllowedVdbIds(string $collection_name, $account): ?array {
    if ($account->id() == 1 || $account->hasPermission('administer nodes') || $account->hasPermission('administer taxonomy')) {
      return NULL;
    }

    // Anonymous users have no access to internal lab forum records via RAG.
    if ($account->isAnonymous()) {
      return [];
    }

    $allowed_tids = $this->getAllowedForumIds();
    if ($allowed_tids === NULL) {
      return NULL;
    }

    $connection = \Drupal::database();
    $allowed_nids = [];

    // 1. Forum nodes belonging to the user's allowed forum notebooks.
    if (!empty($allowed_tids)) {
      $forum_nids = $connection->select('node__taxonomy_forums', 'tf')
        ->fields('tf', ['entity_id'])
        ->condition('tf.taxonomy_forums_target_id', $allowed_tids, 'IN')
        ->execute()
        ->fetchCol();
      foreach ($forum_nids as $nid) {
        $allowed_nids[(int) $nid] = TRUE;
      }
    }

    // 2. Non-forum published public nodes (e.g. page, news, event_calendar).
    $public_nids = $connection->select('node_field_data', 'n')
      ->fields('n', ['nid'])
      ->condition('n.type', 'forum', '<>')
      ->condition('n.status', 1)
      ->execute()
      ->fetchCol();
    foreach ($public_nids as $nid) {
      $allowed_nids[(int) $nid] = TRUE;
    }

    $allowed_tids_map = array_fill_keys($allowed_tids, TRUE);
    $uid = (int) $account->id();

    // 3. Map allowed entities to vdb_ids in {ai_vdb_provider_mysql}.
    $stmt = $connection->select('ai_vdb_provider_mysql', 'mvm')
      ->fields('mvm', ['vdb_id', 'entity'])
      ->condition('mvm.collection', $collection_name)
      ->execute();

    $allowed_vdb_ids = [];
    while ($row = $stmt->fetchAssoc()) {
      $entity_str = (string) $row['entity'];
      $vdb_id = (int) $row['vdb_id'];

      if (str_starts_with($entity_str, 'entity:node/')) {
        $nid = (int) explode(':', substr($entity_str, 12))[0];
        if (isset($allowed_nids[$nid])) {
          $allowed_vdb_ids[$vdb_id] = TRUE;
        }
      }
      elseif (str_starts_with($entity_str, 'entity:taxonomy_term/')) {
        $tid = (int) explode(':', substr($entity_str, 21))[0];
        if (isset($allowed_tids_map[$tid])) {
          $allowed_vdb_ids[$vdb_id] = TRUE;
        }
      }
      elseif (str_starts_with($entity_str, 'entity:user/')) {
        $target_uid = (int) explode(':', substr($entity_str, 12))[0];
        if ($target_uid === $uid) {
          $allowed_vdb_ids[$vdb_id] = TRUE;
        }
      }
    }

    return $allowed_vdb_ids;
  }

  /**
   * Helper to get the backend config for an index.
   *
   * @param string $id
   *   The id of index.
   */
  private function getBackendConfig(string $id): array {
    // Get the index.
    $index = \Drupal::entityTypeManager()->getStorage('search_api_index')
      ->loadByProperties([
        'id' => $id,
      ]);
    if (!$index) {
      return [];
    }
    $index = reset($index);
    // Get the backend.
    $backend = \Drupal::entityTypeManager()->getStorage('search_api_server')
      ->loadByProperties([
        'id' => $index->getServerId()
      ]);
    if (empty($backend)) {
      return [];
    }
    $backend = reset($backend);
    return $backend->getBackendConfig() ?? [];
  }

}
