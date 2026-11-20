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

  Drupal.behaviors.elnSandboxPresetHelper = {
    attach(context) {
      once('eln-sandbox-preset', 'select[name="sandbox_remote_preset"]', context).forEach((select) => {
        const presets = {
          gemini: {
            endpoint: 'https://generativelanguage.googleapis.com/v1beta/openai',
            model: 'gemini-1.5-pro'
          },
          openai: {
            endpoint: 'https://api.openai.com/v1',
            model: 'gpt-4o'
          },
          groq: {
            endpoint: 'https://api.groq.com/openai/v1',
            model: 'llama-3.3-70b-versatile'
          },
          deepseek: {
            endpoint: 'https://api.deepseek.com/v1',
            model: 'deepseek-chat'
          }
        };

        select.addEventListener('change', () => {
          const val = select.value;
          if (presets[val]) {
            const endpointInput = document.querySelector('input[name="sandbox_remote_endpoint"]');
            const modelInput = document.querySelector('input[name="sandbox_remote_model"]');
            if (endpointInput) endpointInput.value = presets[val].endpoint;
            if (modelInput) modelInput.value = presets[val].model;
          }
        });
      });
    },
  };
})(Drupal, once);
