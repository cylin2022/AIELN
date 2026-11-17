<?php

namespace Drupal\card_view\Plugin\views\row;

use Drupal\Core\Form\FormStateInterface;
use Drupal\views\Plugin\views\row\RowPluginBase;
use Drupal\node\Entity\Node;

/**
 * Card Row plugin for content cards.
 *
 * @ViewsRow(
 *   id = "card_row",
 *   title = @Translation("Content Card"),
 *   help = @Translation("Displays each row as a content card."),
 *   theme = "views_view_card_row",
 *   display_types = {"normal"}
 * )
 */
class CardRow extends RowPluginBase {

  /**
   * {@inheritdoc}
   */
  protected function defineOptions() {
    $options = parent::defineOptions();
    $options['show_image'] = ['default' => TRUE];
    $options['show_summary'] = ['default' => TRUE];
    $options['show_author'] = ['default' => TRUE];
    $options['show_comments'] = ['default' => TRUE];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {
    parent::buildOptionsForm($form, $form_state);

    $form['show_image'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show image'),
      '#default_value' => $this->options['show_image'],
    ];
    
    $form['show_summary'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show summary'),
      '#default_value' => $this->options['show_summary'],
    ];
    
    $form['show_author'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show author'),
      '#default_value' => $this->options['show_author'],
    ];
    
    $form['show_comments'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show comment count'),
      '#default_value' => $this->options['show_comments'],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function render($row) {
    $nid = $row->nid ?? NULL;
    
    if (!$nid) {
      return [];
    }
    
    $node = Node::load($nid);
    if (!$node) {
      return [];
    }
    
    $variables = [
      'nid' => $nid,
      'title' => $node->getTitle(),
      'url' => $node->toUrl()->toString(),
      'type' => $node->bundle(),
      'date' => \Drupal::service('date.formatter')->format($node->getCreatedTime(), 'short'),
      'author' => $this->options['show_author'] ? $node->getOwner()->getDisplayName() : '',
      'image' => '',
      'summary' => '',
      'comment_count' => 0,
    ];
    
    // Get image.
    if ($this->options['show_image']) {
      foreach (['field_image', 'field_thumbnail', 'field_cover', 'field_media_image'] as $field_name) {
        if ($node->hasField($field_name) && !$node->get($field_name)->isEmpty()) {
          $image = $node->get($field_name)->entity;
          if ($image) {
            if ($image->getEntityTypeId() === 'file') {
              $variables['image'] = \Drupal::service('file_url_generator')->generateAbsoluteString($image->getFileUri());
            }
          }
          break;
        }
      }
    }
    
    // Get summary.
    if ($this->options['show_summary'] && $node->hasField('body') && !$node->get('body')->isEmpty()) {
      $body = $node->get('body')->first();
      $variables['summary'] = $body->summary ?: substr(strip_tags($body->value), 0, 150);
    }
    
    // Get comment count.
    if ($this->options['show_comments']) {
      $comment_field = $node->hasField('comment_forum') ? 'comment_forum' : 'comment';
      if ($node->hasField($comment_field)) {
        $variables['comment_count'] = $node->get($comment_field)->comment_count ?? 0;
      }
    }
    
    return [
      '#theme' => 'views_view_card_row',
      '#nid' => $variables['nid'],
      '#title' => $variables['title'],
      '#url' => $variables['url'],
      '#type' => $variables['type'],
      '#date' => $variables['date'],
      '#author' => $variables['author'],
      '#image' => $variables['image'],
      '#summary' => $variables['summary'],
      '#comment_count' => $variables['comment_count'],
    ];
  }

}
