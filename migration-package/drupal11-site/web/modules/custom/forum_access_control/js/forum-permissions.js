((Drupal, once) => {
  'use strict';
  Drupal.behaviors.elnForumPermissions = {
    attach(context) {
      once('eln-forum-permissions', '.eln-forum-permissions', context).forEach((panel) => {
        const rows = Array.from(panel.querySelectorAll('[data-forum-row]'));
        rows.forEach((row) => {
          const member = row.querySelector('[data-forum-member]');
          const leader = row.querySelector('[data-forum-leader]');
          const sync = () => {
            if (!member.checked) {
              leader.checked = false;
            }
            leader.disabled = !member.checked;
          };
          member.addEventListener('change', sync);
          sync();
        });
        panel.querySelector('[data-forum-filter]').addEventListener('input', (event) => {
          const query = event.target.value.trim().toLocaleLowerCase();
          rows.forEach((row) => { row.hidden = !row.textContent.toLocaleLowerCase().includes(query); });
        });
      });
    },
  };
})(Drupal, once);
