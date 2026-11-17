/**
 * @file
 * Progressively collapse the secondary authoring tools without replacing fields.
 */
((Drupal, once) => {
  'use strict';

  Drupal.behaviors.elnForumForm = {
    attach(context) {
      const forms = Array.from(context.querySelectorAll('form.eln-forum-form'));
      if (context.matches?.('form.eln-forum-form')) {
        forms.push(context);
      }
      once('eln-forum-form', forms).forEach((form) => {
        // Keep format selection and help available, but out of the writing flow.
        form.querySelectorAll('.field--name-body :is(.filter-wrapper, .js-filter-wrapper)').forEach((wrapper) => {
          const options = document.createElement('details');
          options.className = 'eln-forum-format';
          const label = document.createElement('summary');
          const select = wrapper.querySelector('select');
          const updateLabel = () => {
            label.textContent = select ? Drupal.t('文字格式：@format', {
              '@format': select.options[select.selectedIndex]?.textContent || ''
            }) : Drupal.t('文字格式說明');
          };
          updateLabel();
          select?.addEventListener('change', updateLabel);
          wrapper.before(options);
          options.append(label, wrapper);
        });

        // The separate speech module adds this icon during behavior attachment.
        window.requestAnimationFrame(() => {
          const mic = form.querySelector('.field--name-title .speech-to-text-icon');
          if (mic) {
            const label = Drupal.t('語音輸入標題（需瀏覽器支援並允許麥克風）');
            mic.setAttribute('role', 'button');
            mic.setAttribute('aria-label', label);
            mic.title = label;
            mic.tabIndex = 0;
            mic.addEventListener('keydown', (event) => {
              if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                mic.click();
              }
            });
          }
        });

        const sidebar = form.querySelector('.layout-region-node-secondary');
        const advanced = sidebar || form.querySelector('[data-drupal-selector="edit-advanced"]');
        if (!advanced) {
          return;
        }

        const details = document.createElement('details');
        details.className = 'eln-forum-advanced';
        const summary = document.createElement('summary');
        summary.textContent = Drupal.t('進階設定與 AI 工具（選填）');
        const hint = document.createElement('p');
        hint.className = 'eln-forum-advanced__hint';
        hint.textContent = Drupal.t('作者、儲存狀態、修訂紀錄與 AI 文字輔助。一般發文可直接略過。');
        details.append(summary, hint);
        advanced.before(details);
        details.append(advanced);
        form.classList.add('eln-forum-enhanced');
        // Move existing DOM nodes within the same form: names, values, event
        // handlers, CKEditor instances and AJAX wrappers stay intact.
        const actions = form.querySelector('.layout-region-node-footer');
        if (actions) {
          actions.before(details);
        }

        form.addEventListener('invalid', (event) => {
          let section = event.target.closest('details');
          while (section && form.contains(section)) {
            section.open = true;
            section = section.parentElement.closest('details');
          }
        }, true);
        if (details.querySelector('.error, [aria-invalid="true"], .form-item--error')) {
          details.open = true;
        }
      });
    }
  };
})(Drupal, once);
