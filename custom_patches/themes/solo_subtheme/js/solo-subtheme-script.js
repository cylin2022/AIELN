/**
 * @file
 * Keep wide content scrollable, provide Gemini Notebook interactive filtering,
 * fix admin toolbar dropdown interaction, prevent modal overlay lockups,
 * and render the admin-only Quick Setup dropdown menu in the site header.
 */
((Drupal, drupalSettings, once) => {
  'use strict';

  const navIcons = {
    recent: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/><path d="M5 3 2 6m20 0-3-3"/>',
    forum: '<path d="M21 11a8 8 0 0 1-8 8H7l-4 3V11a8 8 0 1 1 18 0Z"/><path d="M8 9h8M8 13h5"/>',
    calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 11h18M7 15h2m3 0h2m3 0h1M7 18h2m3 0h2"/>',
    messages: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
    album: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8" cy="8" r="1.5"/><path d="m21 15-5-5L5 21"/>',
    help: '<circle cx="12" cy="12" r="9"/><path d="M9.5 8.5a2.5 2.5 0 1 1 4.3 1.8c-1.2.8-1.8 1.3-1.8 2.7M12 17h.01"/>',
    news: '<path d="M4 5h13a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5Z"/><path d="M19 9h1a1 1 0 0 1 1 1v9a2 2 0 0 1-2 2"/><path d="M8 9h7M8 13h7M8 17h4"/>',
    research: '<path d="M8 3h8M10 3v6l-6 10a1.3 1.3 0 0 0 1.2 2h13.6a1.3 1.3 0 0 0 1.2-2L14 9V3M7 15h10"/>',
    members: '<circle cx="9" cy="8" r="3"/><path d="M3 21v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6m2 4a5 5 0 0 1 3 4v2"/>',
    contact: '<path d="M21 16.5v3a2 2 0 0 1-2.2 2A20 20 0 0 1 2.5 5.2 2 2 0 0 1 4.5 3h3l2 5-2 2a16 16 0 0 0 6.5 6.5l2-2 5 2Z"/>',
    logout: '<path d="M10 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5M14 8l4 4-4 4M8 12h13"/>',
    bookmark: '<path d="M6 3h12v19l-6-4-6 4V3Z"/>',
    home: '<path d="m3 10 9-7 9 7v11h-6v-7H9v7H3V10Z"/>',
    link: '<path d="m10 13 4-4M8 15l-2 2a3 3 0 0 1-4-4l5-5a3 3 0 0 1 4 0m2 8a3 3 0 0 0 4 0l5-5a3 3 0 0 0-4-4l-2 2"/>'
  };

  function navigationIcon(path) {
    if (/recent-posts/.test(path)) return 'recent';
    if (/forum/.test(path)) return 'forum';
    if (/calendar/.test(path)) return 'calendar';
    if (/messages/.test(path)) return 'messages';
    if (/album/.test(path)) return 'album';
    if (/help/.test(path)) return 'help';
    if (/news/.test(path)) return 'news';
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
        if (!label) return;
        const name = label.textContent.trim().replace(/^\|\s*/, '');
        label.textContent = name;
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
        icon.innerHTML = navIcons[navigationIcon(new URL(link.href).pathname)];
        const tooltip = document.createElement('span');
        tooltip.className = 'eln-nav-tooltip';
        tooltip.textContent = name;
        tooltip.setAttribute('aria-hidden', 'true');
        link.classList.add('eln-nav-link');
        link.setAttribute('aria-label', name);
        link.removeAttribute('title');
        link.prepend(icon);
        link.append(tooltip);
      });

      // Also strip any stray leading "|" pipe from account menu items.
      once('eln-account-clean', '#block-solo-subtheme-account-menu .menu__url-title', context).forEach((el) => {
        el.textContent = el.textContent.trim().replace(/^\|\s*/, '');
      });
    }
  };

  /**
   * Fix Admin Toolbar User Dropdown and prevent modal overlay lockups.
   */
  Drupal.behaviors.elnAdminDropdownAndModalFix = {
    attach(context) {
      once('eln-user-tray-fix', '.gin-secondary-toolbar .toolbar-tab', context).forEach((tab) => {
        const trigger = tab.querySelector('.toolbar-item');
        const tray = tab.querySelector('.toolbar-tray');
        if (!trigger || !tray) return;

        let closeTimer = null;
        tab.addEventListener('mouseenter', () => {
          if (closeTimer) clearTimeout(closeTimer);
          tab.classList.add('is-open');
        });
        tab.addEventListener('mouseleave', () => {
          closeTimer = setTimeout(() => {
            tab.classList.remove('is-open');
          }, 350);
        });
        trigger.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          tab.classList.toggle('is-open');
        });
      });

      once('eln-modal-backdrop-dismiss', 'body', context).forEach(() => {
        document.addEventListener('click', (e) => {
          if (e.target && e.target.classList && e.target.classList.contains('ui-widget-overlay')) {
            document.querySelectorAll('.ui-dialog .ui-dialog-titlebar-close').forEach((btn) => btn.click());
            document.querySelectorAll('.ui-dialog, .ui-widget-overlay').forEach((el) => el.remove());
          }
        });
      });
    }
  };

  /**
   * Admin-Only Quick Setup Menu (⚙️ Quick Setup) in the top header bar.
   * Deduplicated: only contains the 5 system management sections in English.
   */
  Drupal.behaviors.elnGlobalQuickSettings = {
    attach(context) {
      once('eln-quick-settings-menu', '#header-inner', context).forEach((headerInner) => {
        const elnUser = (drupalSettings && drupalSettings.elnUser) ? drupalSettings.elnUser : null;

        // If user has a custom uploaded avatar, display it on the header User Profile button.
        if (elnUser && elnUser.avatarUrl) {
          const profileLink = headerInner.querySelector('#block-solo-subtheme-account-menu a[href$="/user"]');
          if (profileLink && !profileLink.querySelector('.eln-user-avatar-chip')) {
            const img = document.createElement('img');
            img.src = elnUser.avatarUrl;
            img.alt = elnUser.name || 'Avatar';
            img.className = 'eln-user-avatar-chip';
            img.style.cssText = 'width:20px;height:20px;border-radius:50%;object-fit:cover;flex-shrink:0;';
            profileLink.classList.add('has-custom-avatar');
            profileLink.prepend(img);
          }
        }

        // Strictly visible ONLY to system administrators.
        if (!elnUser || !elnUser.isAdmin) {
          return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'eln-header-quick-setup';
        wrapper.innerHTML = `
          <button type="button" class="eln-qs-trigger" aria-expanded="false" aria-haspopup="true" title="Quick Setup &amp; Control Center">
            <span class="eln-qs-gear" aria-hidden="true">⚙️</span>
            <span class="eln-qs-trigger-label">Quick Setup</span>
          </button>
          <div class="eln-qs-dropdown" role="menu" hidden>
            <div class="eln-qs-dropdown-header">
              <strong>⚡ Quick Setup</strong>
              <a href="/admin/eln-quick-setup">Control Center →</a>
            </div>
            <a href="/admin/eln-quick-setup?section=lab#section-lab" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">🏛️</span>
              <div>
                <strong>1. Lab Basic Information</strong>
                <small>Site name, tagline &amp; lab brief</small>
              </div>
            </a>
            <a href="/admin/eln-quick-setup?section=llm#section-llm" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">🤖</span>
              <div>
                <strong>2. LLM Provider &amp; Model</strong>
                <small>AI provider, model &amp; RAG settings</small>
              </div>
            </a>
            <a href="/admin/eln-quick-setup?section=users#section-users" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">👥</span>
              <div>
                <strong>3. Users &amp; Privileges</strong>
                <small>Create user with proper privileges</small>
              </div>
            </a>
            <a href="/admin/eln-quick-setup?section=content#section-content" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">📝</span>
              <div>
                <strong>4. Content Create / Manage</strong>
                <small>Create &amp; manage notebooks &amp; notes</small>
              </div>
            </a>
            <a href="/admin/eln-quick-setup?section=backup#section-backup" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">💾</span>
              <div>
                <strong>5. Backup / Restore / Transfer</strong>
                <small>Full database &amp; config snapshot</small>
              </div>
            </a>
            <a href="/admin/eln-quick-setup?section=mail#section-mail" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">📧</span>
              <div>
                <strong>6. Email / Gmail SMTP</strong>
                <small>Lab Gmail notification server</small>
              </div>
            </a>
          </div>
        `;

        const trigger = wrapper.querySelector('.eln-qs-trigger');
        const dropdown = wrapper.querySelector('.eln-qs-dropdown');

        trigger.addEventListener('click', (e) => {
          e.stopPropagation();
          const isOpen = !dropdown.hidden;
          dropdown.hidden = isOpen;
          trigger.setAttribute('aria-expanded', String(!isOpen));
        });

        document.addEventListener('click', (e) => {
          if (!wrapper.contains(e.target)) {
            dropdown.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
          }
        });

        headerInner.appendChild(wrapper);
      });
    }
  };

  /**
   * Gemini Notebook Hub interactive filtering, live search & Grid/List toggle.
   */
  Drupal.behaviors.elnGeminiNotebookHub = {
    attach(context) {
      once('eln-gn-hub', '.gn-notebook-hub', context).forEach((hub) => {
        hub.querySelectorAll('[data-gn-set-view]').forEach((btn) => {
          btn.addEventListener('click', () => {
            const mode = btn.getAttribute('data-gn-set-view');
            hub.setAttribute('data-gn-view', mode);
            hub.querySelectorAll('[data-gn-set-view]').forEach((b) => b.classList.toggle('is-active', b === btn));
          });
        });

        const featuredSec = hub.querySelector('[data-gn-section="featured"]');
        hub.querySelectorAll('[data-gn-filter]').forEach((tab) => {
          tab.addEventListener('click', () => {
            const filter = tab.getAttribute('data-gn-filter');
            hub.querySelectorAll('[data-gn-filter]').forEach((t) => {
              t.classList.toggle('is-active', t === tab);
              t.setAttribute('aria-selected', String(t === tab));
            });

            if (featuredSec) {
              featuredSec.style.display = (filter === 'recent' || filter === 'category') ? 'none' : '';
            }

            hub.querySelectorAll('[data-gn-item]').forEach((card) => {
              const kind = card.getAttribute('data-gn-kind') || 'notebook';
              if (filter === 'category') {
                card.style.display = kind === 'category' ? '' : 'none';
              }
              else {
                card.style.display = '';
              }
            });
          });
        });

        hub.querySelectorAll('[data-gn-search]').forEach((input) => {
          input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            hub.querySelectorAll('[data-gn-item]').forEach((card) => {
              const text = (card.getAttribute('data-gn-title') || card.textContent || '').toLowerCase();
              card.style.display = (!q || text.includes(q)) ? '' : 'none';
            });
          });
        });
      });
    }
  };

  Drupal.behaviors.soloSubTheme = {
    attach(context) {
      once('eln-responsive-table', '#sidebar-box-main table', context).forEach((table) => {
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
