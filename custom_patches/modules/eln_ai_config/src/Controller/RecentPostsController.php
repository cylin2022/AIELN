<?php

namespace Drupal\eln_ai_config\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

/**
 * Displays the latest forum posts from notebooks the current user can access.
 */
class RecentPostsController extends ControllerBase {

  /**
   * Renders the permission-scoped Recent Posts page (/recent-posts).
   */
  public function listing(): array {
    $account = $this->currentUser();
    $term_storage = $this->entityTypeManager()->getStorage('taxonomy_term');
    $node_storage = $this->entityTypeManager()->getStorage('node');

    $all_terms = $term_storage->loadByProperties(['vid' => 'forums']);
    $allowed_tids = [];
    $term_names = [];

    foreach ($all_terms as $term) {
      $can_view = function_exists('forum_access_control_user_can_view_forum_term')
        ? forum_access_control_user_can_view_forum_term($term, $account)
        : $term->access('view', $account);
      if ($can_view) {
        $tid = (int) $term->id();
        $allowed_tids[] = $tid;
        $term_names[$tid] = $term->label();
      }
    }

    $build = [
      '#cache' => [
        'contexts' => ['user', 'user.roles', 'url.query_args'],
        'tags' => ['node_list:forum', 'taxonomy_term_list:forums'],
      ],
    ];

    $build['toolbar'] = [
      '#type' => 'inline_template',
      '#template' => '
        <div class="eln-recent-toolbar" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:18px;padding:12px 16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;">
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <span style="font-weight:700;color:#0f172a;font-size:15px;">Latest Lab Notebook Activity</span>
            <span style="font-size:12.5px;color:#0f766e;background:#ccfbf1;padding:2px 10px;border-radius:999px;font-weight:600;">{{ notebook_count }} Accessible Notebooks</span>
          </div>
          <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <a href="{{ forum_url }}" style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:999px;background:#ffffff;border:1px solid #cbd5e1;color:#334155 !important;font-size:13px;font-weight:600;text-decoration:none !important;">Browse Notebooks</a>
            <a href="{{ add_url }}" style="display:inline-flex;align-items:center;gap:6px;padding:7px 16px;border-radius:999px;background:linear-gradient(135deg,#0d9488,#0284c7);color:#ffffff !important;font-size:13px;font-weight:600;text-decoration:none !important;box-shadow:0 2px 8px rgba(13,148,136,0.22);">+ New Post</a>
          </div>
        </div>
      ',
      '#context' => [
        'notebook_count' => count($allowed_tids),
        'forum_url' => Url::fromRoute('forum.index')->toString(),
        'add_url' => Url::fromRoute('node.add', ['node_type' => 'forum'])->toString(),
      ],
    ];

    if (empty($allowed_tids)) {
      $build['empty'] = [
        '#markup' => '<div style="padding:32px;text-align:center;color:#64748b;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:12px;">No notebooks are currently assigned to your account. Please contact your lab administrator.</div>',
      ];
      return $build;
    }

    $query = $node_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'forum')
      ->condition('status', 1)
      ->condition('taxonomy_forums', $allowed_tids, 'IN')
      ->sort('changed', 'DESC')
      ->pager(20);

    $nids = $query->execute();
    $nodes = !empty($nids) ? $node_storage->loadMultiple($nids) : [];
    $date_formatter = \Drupal::service('date.formatter');

    $rows = [];
    foreach ($nodes as $node) {
      if (!$node instanceof NodeInterface || !$node->access('view', $account)) {
        continue;
      }

      $tid = (int) ($node->get('taxonomy_forums')->target_id ?? 0);
      $notebook_cell = '';
      if ($tid && isset($term_names[$tid])) {
        $notebook_url = Url::fromRoute('forum.page', ['taxonomy_term' => $tid]);
        $notebook_cell = [
          'data' => [
            '#type' => 'link',
            '#title' => $term_names[$tid],
            '#url' => $notebook_url,
            '#attributes' => [
              'style' => 'display:inline-block;padding:3px 10px;border-radius:999px;background:#f0fdfa;border:1px solid #99f6e4;color:#0f766e !important;font-size:12.5px;font-weight:600;text-decoration:none !important;',
            ],
          ],
        ];
      }

      $comment_count = 0;
      if ($node->hasField('comment_forum') && !$node->get('comment_forum')->isEmpty()) {
        $comment_count = (int) ($node->get('comment_forum')->comment_count ?? 0);
      }

      $owner = $node->getOwner();
      $author_name = $owner ? $owner->getDisplayName() : '';
      $updated = $date_formatter->format($node->getChangedTime(), 'short');

      $rows[] = [
        [
          'data' => Link::fromTextAndUrl($node->getTitle(), $node->toUrl())->toRenderable(),
        ],
        $notebook_cell,
        $author_name,
        ['data' => $comment_count, 'style' => 'text-align:center;'],
        $updated,
      ];
    }

    $build['table'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Post'),
        $this->t('Notebook'),
        $this->t('Author'),
        ['data' => $this->t('Replies'), 'style' => 'text-align:center;'],
        $this->t('Last Updated'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('No recent posts found in your accessible notebooks.'),
      '#attributes' => ['class' => ['eln-recent-posts-table']],
    ];

    $build['pager'] = [
      '#type' => 'pager',
    ];

    return $build;
  }

}
