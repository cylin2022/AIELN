/**
 * @file
 * Keep wide content scrollable without changing native table semantics.
 */
((Drupal, drupalSettings, once) => {
  'use strict';

  // Decorative SVGs share the same grid and stroke; link text supplies names.
  const navIcons = {
    forum: '<path d="M21 11a8 8 0 0 1-8 8H7l-4 3V11a8 8 0 1 1 18 0Z"/><path d="M8 9h8M8 13h5"/>',
    calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 11h18M7 15h2m3 0h2m3 0h1M7 18h2m3 0h2"/>',
    messages: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
    album: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8" cy="8" r="1.5"/><path d="m21 15-5-5L5 21"/>',
    help: '<circle cx="12" cy="12" r="9"/><path d="M9.5 8.5a2.5 2.5 0 1 1 4.3 1.8c-1.2.8-1.8 1.3-1.8 2.7M12 17h.01"/>',
    research: '<path d="M8 3h8M10 3v6l-6 10a1.3 1.3 0 0 0 1.2 2h13.6a1.3 1.3 0 0 0 1.2-2L14 9V3M7 15h10"/>',
    members: '<circle cx="9" cy="8" r="3"/><path d="M3 21v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6m2 4a5 5 0 0 1 3 4v2"/>',
    contact: '<path d="M21 16.5v3a2 2 0 0 1-2.2 2A20 20 0 0 1 2.5 5.2 2 2 0 0 1 4.5 3h3l2 5-2 2a16 16 0 0 0 6.5 6.5l2-2 5 2Z"/>',
    logout: '<path d="M10 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5M14 8l4 4-4 4M8 12h13"/>',
    bookmark: '<path d="M6 3h12v19l-6-4-6 4V3Z"/>',
    home: '<path d="m3 10 9-7 9 7v11h-6v-7H9v7H3V10Z"/>',
    link: '<path d="m10 13 4-4M8 15l-2 2a3 3 0 0 1-4-4l5-5a3 3 0 0 1 4 0m2 8a3 3 0 0 0 4 0l5-5a3 3 0 0 0-4-4l-2 2"/>'
  };

  function navigationIcon(path) {
    if (/forum/.test(path)) return 'forum';
    if (/calendar/.test(path)) return 'calendar';
    if (/messages/.test(path)) return 'messages';
    if (/album/.test(path)) return 'album';
    if (/help/.test(path)) return 'help';
    if (/research/.test(path)) return 'research';
    if (/members/.test(path)) return 'members';
    if (/contact/.test(path)) return 'contact';
    if (/logout/.test(path)) return 'logout';
    if (/bookmark/.test(path)) return 'bookmark';
    return path === '/' ? 'home' : 'link';
  }

  Drupal.behaviors.elnNavigationIcons = {
    attach(context) {
      once('eln-navigation-icon', '#primary-menu .nav__menu-item > a', context).forEach((link) => {
        const label = link.querySelector('.menu__url-title');
        // Keep the original link if its label cannot be identified.
        if (!label) return;
        const name = label.textContent.trim().replace(/^\|\s*/, '');
        const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.classList.add('eln-nav-icon');
        icon.setAttribute('viewBox', '0 0 24 24');
        icon.setAttribute('fill', 'none');
        icon.setAttribute('stroke', 'currentColor');
        icon.setAttribute('stroke-width', '1.8');
        icon.setAttribute('stroke-linecap', 'round');
        icon.setAttribute('stroke-linejoin', 'round');
        icon.setAttribute('aria-hidden', 'true');
        icon.setAttribute('focusable', 'false');
        // Only fixed, local markup is inserted; labels and URLs are never HTML.
        icon.innerHTML = navIcons[navigationIcon(new URL(link.href).pathname)];
        const tooltip = document.createElement('span');
        tooltip.className = 'eln-nav-tooltip';
        tooltip.textContent = name;
        tooltip.setAttribute('aria-hidden', 'true');
        link.classList.add('eln-nav-link');
        link.setAttribute('aria-label', name);
        // The visible tooltip replaces the native title to avoid double popups.
        link.removeAttribute('title');
        link.prepend(icon);
        link.append(tooltip);
      });
    }
  };

  Drupal.behaviors.soloSubTheme = {
    attach(context) {
      once('eln-responsive-table', '#sidebar-box-main table', context).forEach((table) => {
        // FullCalendar, CKEditor and forum card layouts manage their own tables.
        if (table.closest('.fc, .ck, .forum-topics-section, .eln-table-scroll, .tabledrag, .sticky-header') || table.matches('.sticky-header')) {
          return;
        }
        const wrapper = document.createElement('div');
        wrapper.className = 'eln-table-scroll';
        wrapper.tabIndex = 0;
        wrapper.setAttribute('role', 'region');
        const caption = table.querySelector('caption');
        wrapper.setAttribute('aria-label', caption?.textContent.trim() || Drupal.t('Scrollable table'));
        table.before(wrapper);
        wrapper.append(table);
      });
    }
  };
})(Drupal, drupalSettings, once);
