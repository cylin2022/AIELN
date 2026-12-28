/**
 * @file
 * Turns the Quick Setup section cards into tabs driven by the header tiles.
 *
 * - The active tab comes from ?section=, then the URL hash, then whichever
 *   section the server rendered open (e.g. after a connection test).
 * - Switching tabs updates the URL and the form action, so a submit returns
 *   to the same tab.
 */
((Drupal, once) => {
  'use strict';

  Drupal.behaviors.elnQuickSetupTabs = {
    attach(context) {
      once('eln-qs-tabs', 'form.eln-quick-setup-control-center', context).forEach((form) => {
        const cards = Array.from(form.querySelectorAll('.eln-qs-card[data-qs-section]'));
        const tiles = Array.from(form.querySelectorAll('[data-qs-tab]'));
        if (!cards.length) {
          return;
        }
        const keys = cards.map((c) => c.dataset.qsSection);

        const activate = (key, updateUrl) => {
          if (!keys.includes(key)) {
            key = keys[0];
          }
          cards.forEach((card) => {
            const on = card.dataset.qsSection === key;
            card.classList.toggle('is-active', on);
            if (on) {
              card.open = true;
            }
          });
          tiles.forEach((tile) => {
            const on = tile.dataset.qsTab === key;
            tile.classList.toggle('is-active', on);
            tile.setAttribute('aria-current', on ? 'page' : 'false');
          });
          if (updateUrl) {
            const url = new URL(window.location.href);
            url.searchParams.set('section', key);
            url.hash = '';
            window.history.replaceState(null, '', url.toString());
          }
          // Keep the tab after a submit.
          try {
            const action = new URL(form.getAttribute('action') || window.location.href, window.location.href);
            action.searchParams.set('section', key);
            form.setAttribute('action', action.pathname + action.search);
          }
          catch (e) {
            // Leave the action untouched.
          }
        };

        const params = new URLSearchParams(window.location.search);
        const fromHash = (window.location.hash || '').replace('#section-', '');
        const serverOpen = cards.find((c) => c.open);
        const feedbackCard = form.querySelector('[data-qs-feedback]')?.closest('[data-qs-section]');
        const invalidCard = form.querySelector('.form-item--error, input.error, select.error')?.closest('[data-qs-section]');
        let initial = invalidCard?.dataset.qsSection || feedbackCard?.dataset.qsSection || params.get('section');
        if (initial === 'all' || !keys.includes(initial)) {
          initial = keys.includes(fromHash) ? fromHash : (serverOpen ? serverOpen.dataset.qsSection : keys[0]);
        }

        form.classList.add('eln-qs-js');
        activate(initial, false);

        tiles.forEach((tile) => {
          tile.addEventListener('click', (e) => {
            e.preventDefault();
            activate(tile.dataset.qsTab, true);
            const heading = form.querySelector('.eln-qs-card.is-active h2');
            if (heading) {
              heading.setAttribute('tabindex', '-1');
              heading.focus({ preventScroll: true });
            }
          });
        });

        // Links elsewhere on the page (e.g. the theme's quick menu) that
        // point at a section hash.
        window.addEventListener('hashchange', () => {
          const key = (window.location.hash || '').replace('#section-', '');
          if (keys.includes(key)) {
            activate(key, true);
          }
        });
      });
    },
  };

  // Runs for both a rebuilt form and an AJAX result fragment.
  Drupal.behaviors.elnQuickSetupFeedback = {
    attach(context) {
      const slots = context.matches?.('.eln-qs-result-slot')
        ? [context]
        : Array.from(context.querySelectorAll?.('.eln-qs-result-slot') || []);
      once('eln-qs-feedback', slots.filter((slot) => slot.querySelector('.eln-qs-result'))).forEach((slot) => {
        for (let parent = slot.parentElement; parent; parent = parent.parentElement) {
          if (parent.tagName === 'DETAILS') {
            parent.open = true;
          }
        }
        slot.focus({ preventScroll: true });
        slot.scrollIntoView({ block: 'nearest' });
      });
    },
  };
})(Drupal, once);
