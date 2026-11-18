((Drupal, once) => {
  'use strict';

  Drupal.behaviors.elnPresetAvatarPicker = {
    attach(context) {
      once('eln-preset-avatar-picker', '.eln-preset-avatar-grid', context).forEach((grid) => {
        const hiddenInput = document.getElementById('eln-selected-preset-avatar');
        const statusEl = document.getElementById('eln-preset-avatar-status');
        if (!hiddenInput) return;

        const selectItem = (item) => {
          const file = item.getAttribute('data-preset-file');
          const label = item.getAttribute('data-preset-label') || '';
          grid.querySelectorAll('.eln-preset-avatar-item').forEach((el) => el.classList.remove('is-selected'));
          item.classList.add('is-selected');
          hiddenInput.value = file;
          if (statusEl) {
            statusEl.textContent = '✓ Selected: ' + label + ' (Click Save below to apply)';
          }
          const previewImg = document.querySelector('#edit-user-picture-wrapper .image-preview img');
          const chosenImg = item.querySelector('img');
          if (previewImg && chosenImg) {
            previewImg.src = chosenImg.src;
            previewImg.removeAttribute('srcset');
          }
        };

        grid.querySelectorAll('.eln-preset-avatar-item').forEach((item) => {
          item.addEventListener('click', () => selectItem(item));
          item.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
              e.preventDefault();
              selectItem(item);
            }
          });
        });
      });
    },
  };
})(Drupal, once);
