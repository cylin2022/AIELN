(function (Drupal, once) {
  'use strict';

  /**
   * Enhance the inline node share box with live recipient count,
   * Select all / Clear quick actions, and full-pill click toggling.
   */
  Drupal.behaviors.elnShareNodeBox = {
    attach: function (context) {
      once('eln-share-box', '.eln-share-node-box', context).forEach(function (box) {
        const checkboxes = Array.from(
          box.querySelectorAll('.eln-share-recipients-grid input[type="checkbox"]')
        );
        const badge = box.querySelector('.eln-share-selected-badge');
        const selectAllBtn = box.querySelector('[data-share-action="all"]');
        const clearBtn = box.querySelector('[data-share-action="clear"]');

        function syncState() {
          let checkedCount = 0;
          checkboxes.forEach(function (cb) {
            const pill = cb.closest('.form-type-checkbox');
            if (pill) {
              pill.classList.toggle('is-selected', cb.checked);
            }
            if (cb.checked) {
              checkedCount += 1;
            }
          });
          if (badge) {
            badge.textContent = Drupal.t('@count selected', { '@count': checkedCount });
            badge.classList.toggle('has-selection', checkedCount > 0);
          }
        }

        checkboxes.forEach(function (cb) {
          cb.addEventListener('change', syncState);
          const pill = cb.closest('.form-type-checkbox');
          if (pill) {
            pill.addEventListener('click', function (e) {
              if (e.target === cb || e.target.closest('label')) {
                return;
              }
              cb.checked = !cb.checked;
              syncState();
            });
          }
        });

        if (selectAllBtn) {
          selectAllBtn.addEventListener('click', function () {
            checkboxes.forEach(function (cb) {
              cb.checked = true;
            });
            syncState();
          });
        }

        if (clearBtn) {
          clearBtn.addEventListener('click', function () {
            checkboxes.forEach(function (cb) {
              cb.checked = false;
            });
            syncState();
          });
        }

        syncState();
      });
    }
  };
})(Drupal, once);
