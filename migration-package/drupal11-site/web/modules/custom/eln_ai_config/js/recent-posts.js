(function (Drupal, once) {
  'use strict';
  Drupal.behaviors.elnRecentPostsFilter = {
    attach: function (context) {
      once('eln-recent-posts-filter', '.eln-posts-filter', context).forEach(function (form) {
        form.querySelectorAll('select').forEach(function (select) {
          select.addEventListener('change', function () {
            if (select.name === 'sort') {
              form.elements.direction.value = ['updated', 'replies'].includes(select.value) ? 'desc' : 'asc';
            }
            form.requestSubmit();
          });
        });
        form.classList.add('is-enhanced');
      });
    }
  };
})(Drupal, once);
