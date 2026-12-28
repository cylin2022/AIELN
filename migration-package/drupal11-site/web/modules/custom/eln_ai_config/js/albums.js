(function (Drupal, once) {
  'use strict';
  Drupal.behaviors.elnAlbumOrdering = {
    attach: function (context) {
      once('eln-album-order', '.eln-albums-filter', context).forEach(function (form) {
        form.querySelector('[name="album_order"]').addEventListener('change', function () {
          form.requestSubmit();
        });
      });
    }
  };
})(Drupal, once);
