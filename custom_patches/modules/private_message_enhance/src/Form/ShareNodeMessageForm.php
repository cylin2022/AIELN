<?php

namespace Drupal\private_message_enhance\Form;

use Drupal\Component\Utility\Html;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\node\NodeInterface;
use Drupal\private_message\Entity\PrivateMessage;
use Drupal\user\Entity\User;

/**
 * Inline form at the bottom of Forum posts & Albums to share the link + note
 * directly to selected lab users via Private Messages.
 */
class ShareNodeMessageForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'private_message_enhance_share_node_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL): array {
    if (!$node instanceof NodeInterface) {
      return $form;
    }

    $current_user = $this->currentUser();
    if ($current_user->isAnonymous() || !$current_user->hasPermission('use private messaging system')) {
      return $form;
    }

    $users = \Drupal::entityTypeManager()->getStorage('user')->loadByProperties(['status' => 1]);
    $options = [];
    foreach ($users as $user) {
      $uid = (int) $user->id();
      $name = (string) $user->getAccountName();
      if ($uid <= 0 || $uid === (int) $current_user->id()) {
        continue;
      }
      if (preg_match('/^test_(term_)?user_/i', $name)) {
        continue;
      }
      if (!$user->hasPermission('use private messaging system')) {
        continue;
      }
      // Only allow sharing with lab members who have access to view this post/album.
      if (!$node->access('view', $user)) {
        continue;
      }
      $options[$uid] = $user->getDisplayName();
    }
    asort($options, SORT_NATURAL | SORT_FLAG_CASE);

    $form['#attributes']['class'][] = 'eln-share-node-form';
    $form['node_id'] = [
      '#type' => 'hidden',
      '#value' => (int) $node->id(),
    ];

    $label = $node->bundle() === 'my_album' ? $this->t('Album') : $this->t('Post');

    $form['share_box'] = [
      '#type' => 'details',
      '#title' => $this->t('Share this @type (@count members)', [
        '@type' => $label,
        '@count' => count($options),
      ]),
      '#open' => FALSE,
      '#attributes' => [
        'class' => ['eln-share-node-box'],
      ],
    ];

    if (empty($options)) {
      $form['share_box']['no_recipients'] = [
        '#markup' => '<p style="color:#64748b;font-size:13.5px;margin:6px 0;">No other lab members currently have access to this ' . strtolower((string) $label) . '.</p>',
      ];
      return $form;
    }

    $form['share_box']['link_preview'] = [
      '#type' => 'inline_template',
      '#template' => '
        <div class="eln-share-preview">
          <span class="eln-share-preview-badge">LINK INCLUDED</span>
          <span class="eln-share-preview-title">{{ title }}</span>
        </div>
      ',
      '#context' => [
        'title' => $node->getTitle(),
      ],
    ];

    $form['share_box']['recipients'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Recipients (click to select)'),
      '#options' => $options,
      '#prefix' => '<div class="eln-share-recipients-grid">',
      '#suffix' => '</div>',
    ];

    $form['share_box']['note'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Note (Optional)'),
      '#rows' => 2,
      '#placeholder' => $this->t('Write a short message to include with this link...'),
    ];

    $form['share_box']['actions'] = [
      '#type' => 'actions',
      '#attributes' => ['class' => ['eln-share-actions']],
    ];
    $form['share_box']['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Send via Messages'),
      '#attributes' => [
        'class' => ['button', 'button--primary', 'eln-share-submit-btn'],
      ],
    ];

    $form['#attached']['html_head'][] = [
      [
        '#type' => 'html_tag',
        '#tag' => 'style',
        '#value' => '
          .eln-share-node-box {
            margin-top: 22px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 14px !important;
            background: #ffffff !important;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04) !important;
            overflow: hidden;
          }
          .eln-share-node-box > summary {
            padding: 12px 18px !important;
            background: #f8fafc !important;
            border-bottom: 1px solid #e2e8f0;
            font-weight: 700 !important;
            color: #0f172a !important;
            cursor: pointer;
            font-size: 14.5px !important;
            list-style-position: inside;
          }
          .eln-share-node-box:not([open]) > summary {
            border-bottom: none;
          }
          .eln-share-node-box > .details-wrapper {
            padding: 16px 18px !important;
          }
          .eln-share-preview {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 12px;
            margin-bottom: 14px;
            border-radius: 8px;
            background: #f0fdfa;
            border: 1px solid #99f6e4;
            font-size: 13px;
            color: #0f172a;
          }
          .eln-share-preview-badge {
            flex: 0 0 auto;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.04em;
            color: #0f766e;
            background: #ccfbf1;
            padding: 2px 8px;
            border-radius: 999px;
          }
          .eln-share-preview-title {
            font-weight: 600;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
          }
          .eln-share-recipients-grid fieldset {
            border: none !important;
            background: transparent !important;
            padding: 0 !important;
            margin: 0 0 14px !important;
          }
          .eln-share-recipients-grid fieldset > legend {
            font-size: 13px !important;
            font-weight: 700 !important;
            color: #334155 !important;
            padding: 0 !important;
            margin-bottom: 8px !important;
          }
          .eln-share-recipients-grid .form-checkboxes {
            display: flex !important;
            flex-wrap: wrap !important;
            gap: 8px !important;
            margin: 0 !important;
          }
          .eln-share-recipients-grid .form-type-checkbox {
            margin: 0 !important;
            padding: 7px 14px !important;
            border: 1.5px solid #cbd5e1 !important;
            border-radius: 999px !important;
            background: #f8fafc !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px !important;
            cursor: pointer;
            transition: all 0.15s ease;
          }
          .eln-share-recipients-grid .form-type-checkbox:hover {
            border-color: #14b8a6 !important;
            background: #f0fdfa !important;
          }
          .eln-share-recipients-grid .form-type-checkbox:has(input:checked) {
            border-color: #0d9488 !important;
            background: #ccfbf1 !important;
            box-shadow: 0 0 0 2px rgba(13, 148, 136, 0.15);
          }
          .eln-share-recipients-grid .form-type-checkbox input[type="checkbox"] {
            flex: 0 0 15px !important;
            width: 15px !important;
            height: 15px !important;
            margin: 0 !important;
            accent-color: #0d9488;
            cursor: pointer;
          }
          .eln-share-recipients-grid .form-type-checkbox label {
            margin: 0 !important;
            font-size: 13.5px !important;
            font-weight: 600 !important;
            color: #0f172a !important;
            white-space: nowrap !important;
            cursor: pointer;
          }
          .eln-share-node-box .form-type-textarea label {
            font-size: 13px !important;
            font-weight: 700 !important;
            color: #334155 !important;
            margin-bottom: 6px !important;
            display: block;
          }
          .eln-share-node-box textarea {
            border: 1.5px solid #cbd5e1 !important;
            border-radius: 10px !important;
            padding: 10px 12px !important;
            font-size: 14px !important;
            background: #f8fafc !important;
          }
          .eln-share-node-box textarea:focus {
            background: #ffffff !important;
            border-color: #14b8a6 !important;
            outline: none !important;
          }
          .eln-share-actions {
            display: flex !important;
            justify-content: flex-end !important;
            margin-top: 12px !important;
          }
          .eln-share-submit-btn {
            background: linear-gradient(135deg, #0d9488, #0284c7) !important;
            color: #ffffff !important;
            border: none !important;
            border-radius: 999px !important;
            padding: 9px 22px !important;
            font-size: 14px !important;
            font-weight: 600 !important;
            cursor: pointer !important;
            box-shadow: 0 3px 10px rgba(13, 148, 136, 0.25) !important;
          }
          .eln-share-submit-btn:hover {
            filter: brightness(1.06);
          }
        ',
      ],
      'eln_share_node_css',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $selected = array_filter((array) $form_state->getValue('recipients', []));
    if (empty($selected)) {
      $form_state->setErrorByName('recipients', $this->t('Please select at least one user to send this link to.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $nid = (int) $form_state->getValue('node_id');
    $node = \Drupal::entityTypeManager()->getStorage('node')->load($nid);
    if (!$node instanceof NodeInterface) {
      $this->messenger()->addError($this->t('Unable to locate the content to share.'));
      return;
    }

    $selected_uids = array_values(array_filter((array) $form_state->getValue('recipients', [])));
    $note = trim((string) $form_state->getValue('note'));
    $sender = User::load($this->currentUser()->id());
    if (!$sender) {
      return;
    }

    $node_url = $node->toUrl('canonical', ['absolute' => TRUE])->toString();
    $safe_title = Html::escape($node->getTitle());
    $safe_url = Html::escape($node_url);
    $type_label = $node->bundle() === 'my_album' ? 'Album' : 'Post';

    $html_body = '<p><strong>Shared ' . $type_label . ':</strong> <a href="' . $safe_url . '">' . $safe_title . '</a></p>';
    if ($note !== '') {
      $html_body .= '<p>' . nl2br(Html::escape($note)) . '</p>';
    }

    /** @var \Drupal\private_message\Service\PrivateMessageServiceInterface $pm_service */
    $pm_service = \Drupal::service('private_message.service');
    $recipients = User::loadMultiple($selected_uids);
    $sent_names = [];

    foreach ($recipients as $recipient) {
      if (!$recipient->isActive() || !$recipient->hasPermission('use private messaging system')) {
        continue;
      }
      $thread = $pm_service->getThreadForMembers([$sender, $recipient]);
      if ($thread) {
        $pm = PrivateMessage::create([
          'owner' => $sender->id(),
          'message' => [
            'value' => $html_body,
            'format' => 'basic_html',
          ],
        ]);
        $pm->save();
        $thread->addMessage($pm);
        $thread->save();
        $sent_names[] = $recipient->getDisplayName();
      }
    }

    if (!empty($sent_names)) {
      $this->messenger()->addStatus($this->t('Sent link and message to: @names', [
        '@names' => implode(', ', $sent_names),
      ]));
    }
  }

}
