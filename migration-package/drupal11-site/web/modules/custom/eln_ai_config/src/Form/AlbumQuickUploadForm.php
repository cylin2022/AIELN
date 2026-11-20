<?php

namespace Drupal\eln_ai_config\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\Entity\File;
use Drupal\node\NodeInterface;

/**
 * Quick multi-photo upload form rendered directly on a my_album node page.
 */
class AlbumQuickUploadForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'eln_ai_config_album_quick_upload_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL): array {
    if (!$node instanceof NodeInterface || $node->bundle() !== 'my_album' || !$node->access('update', $this->currentUser())) {
      return $form;
    }

    $form['album_nid'] = [
      '#type' => 'hidden',
      '#value' => (int) $node->id(),
    ];

    $form['upload_box'] = [
      '#type' => 'details',
      '#title' => $this->t('+ Add Photos to This Album'),
      '#open' => TRUE,
      '#attributes' => [
        'style' => 'margin:16px 0 20px;border:1px solid #99f6e4;border-radius:12px;background:#f0fdfa;padding:12px 16px;',
      ],
    ];

    $form['upload_box']['photos'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Select Photos (JPG, PNG, GIF, WebP)'),
      '#multiple' => TRUE,
      '#upload_location' => 'public://album_photos/',
      '#upload_validators' => [
        'FileExtension' => ['extensions' => 'jpg jpeg png gif webp'],
      ],
      '#description' => $this->t('You can select multiple photos at once and click Upload & Add to Album.'),
    ];

    $form['upload_box']['actions'] = [
      '#type' => 'actions',
    ];

    $form['upload_box']['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Upload & Add to Album'),
      '#attributes' => [
        'class' => ['button', 'button--primary'],
        'style' => 'background:linear-gradient(135deg,#0d9488,#0284c7);color:#ffffff;border:none;border-radius:999px;padding:8px 20px;font-weight:600;cursor:pointer;',
      ],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $fids = array_filter((array) $form_state->getValue('photos', []));
    if (empty($fids)) {
      $form_state->setErrorByName('photos', $this->t('Please upload at least one photo first.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $nid = (int) $form_state->getValue('album_nid');
    $node = \Drupal::entityTypeManager()->getStorage('node')->load($nid);
    if (!$node instanceof NodeInterface || $node->bundle() !== 'my_album' || !$node->access('update', $this->currentUser())) {
      $this->messenger()->addError($this->t('You do not have permission to add photos to this album.'));
      return;
    }

    $fids = array_values(array_filter((array) $form_state->getValue('photos', [])));
    $files = File::loadMultiple($fids);
    $existing = $node->hasField('field_album_photos') ? $node->get('field_album_photos')->getValue() : [];
    $added = 0;

    foreach ($files as $file) {
      $file->setPermanent();
      $file->save();
      $existing[] = [
        'target_id' => $file->id(),
        'alt' => pathinfo($file->getFilename(), PATHINFO_FILENAME),
      ];
      $added++;
    }

    if ($added > 0 && $node->hasField('field_album_photos')) {
      $node->set('field_album_photos', $existing);
      $node->save();
      $this->messenger()->addStatus($this->t('Added @count photo(s) to this album.', ['@count' => $added]));
    }
  }

}
