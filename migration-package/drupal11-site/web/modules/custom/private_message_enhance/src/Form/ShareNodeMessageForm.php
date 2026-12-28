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
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#attributes' => ['style' => 'color:#64748b;font-size:13.5px;margin:6px 0;'],
        '#value' => $this->t('No other lab members currently have access to this @type.', ['@type' => $label]),
      ];
      return $form;
    }

    $form['share_box']['link_preview'] = [
      '#type' => 'inline_template',
      '#template' => '
        <div class="eln-share-preview">
          <span class="eln-share-preview-badge">{{ "LINK INCLUDED"|t }}</span>
          <span class="eln-share-preview-title">{{ title }}</span>
        </div>
      ',
      '#context' => [
        'title' => $node->getTitle(),
      ],
    ];

    $form['share_box']['recipients_header'] = [
      '#type' => 'inline_template',
      '#template' => '
        <div class="eln-share-recipients-head">
          <span class="eln-share-recipients-title">{{ "Recipients (click to select)"|t }}</span>
          <div class="eln-share-recipients-tools">
            <span class="eln-share-selected-badge">{{ "@count selected"|t({"@count": 0}) }}</span>
            <button type="button" class="eln-share-tool-btn" data-share-action="all">{{ "Select all"|t }}</button>
            <button type="button" class="eln-share-tool-btn" data-share-action="clear">{{ "Clear"|t }}</button>
          </div>
        </div>
      ',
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
      '#placeholder' => $this->t('Write a short message (leave blank to send "FYI")...'),
    ];

    $form['share_box']['footer'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-share-footer']],
    ];
    $form['share_box']['footer']['hint'] = [
      '#type' => 'html_tag',
      '#tag' => 'span',
      '#attributes' => ['class' => ['eln-share-hint']],
      '#value' => $this->t('Blank note defaults to "FYI" with sender & recipient names.'),
    ];
    $form['share_box']['footer']['actions'] = [
      '#type' => 'actions',
      '#attributes' => ['class' => ['eln-share-actions']],
    ];
    $form['share_box']['footer']['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Send via Messages'),
      '#attributes' => [
        'class' => ['button', 'button--primary', 'eln-share-submit-btn'],
      ],
    ];

    $form['#attached']['library'][] = 'private_message_enhance/share_box';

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
    if (!$node instanceof NodeInterface || !$node->access('view', $this->currentUser())) {
      $this->messenger()->addError($this->t('Unable to locate the content to share.'));
      return;
    }

    $selected_uids = array_values(array_filter((array) $form_state->getValue('recipients', [])));
    $note = trim((string) $form_state->getValue('note'));
    $effective_note = $note !== '' ? $note : 'FYI';
    $sender = User::load($this->currentUser()->id());
    if (!$sender) {
      return;
    }

    $node_url = $node->toUrl('canonical', ['absolute' => TRUE])->toString();
    $safe_title = Html::escape($node->getTitle());
    $safe_url = Html::escape($node_url);
    $type_label = $node->bundle() === 'my_album' ? $this->t('Album') : $this->t('Post');
    $shared_heading = Html::escape((string) $this->t('Shared @type:', ['@type' => $type_label]));
    $sender_name = (string) $sender->getDisplayName();
    $safe_note = nl2br(Html::escape($effective_note));

    /** @var \Drupal\private_message\Service\PrivateMessageServiceInterface $pm_service */
    $pm_service = \Drupal::service('private_message.service');
    $recipients = User::loadMultiple($selected_uids);
    $sent_names = [];

    foreach ($recipients as $recipient) {
      if (
        !$recipient->isActive()
        || !$recipient->hasPermission('use private messaging system')
        || !$node->access('view', $recipient)
      ) {
        continue;
      }
      $thread = $pm_service->getThreadForMembers([$sender, $recipient]);
      if ($thread) {
        $recipient_name = (string) $recipient->getDisplayName();
        $from_to_line = Html::escape((string) $this->t('From @sender → @recipient', [
          '@sender' => $sender_name,
          '@recipient' => $recipient_name,
        ]));
        $html_body = '<p><strong>' . $shared_heading . '</strong> <a href="' . $safe_url . '">' . $safe_title . '</a></p>'
          . '<p><em>' . $from_to_line . '</em></p>'
          . '<p>' . $safe_note . '</p>';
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
        $sent_names[] = $recipient_name;
      }
    }

    if (!empty($sent_names)) {
      $this->messenger()->addStatus($this->t('Sent link and message to: @names', [
        '@names' => implode(', ', $sent_names),
      ]));
    }
  }

}
