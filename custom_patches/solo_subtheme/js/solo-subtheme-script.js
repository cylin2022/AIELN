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
    const clean = (path || '').replace(/^\/(?:ja|zh-hant|en)(?=\/|$)/, '') || '/';
    if (/recent-posts/.test(clean)) return 'recent';
    if (/forum/.test(clean)) return 'forum';
    if (/calendar/.test(clean)) return 'calendar';
    if (/messages/.test(clean)) return 'messages';
    if (/album/.test(clean)) return 'album';
    if (/help/.test(clean)) return 'help';
    if (/news/.test(clean)) return 'news';
    if (/research/.test(clean)) return 'research';
    if (/members/.test(clean)) return 'members';
    if (/contact/.test(clean)) return 'contact';
    if (/logout/.test(clean)) return 'logout';
    if (/bookmark/.test(clean)) return 'bookmark';
    if (/inventory|property|supplies/.test(clean)) return 'research';
    return clean === '/' ? 'home' : 'link';
  }

  Drupal.behaviors.elnNavigationIcons = {
    attach(context) {
      // Relocate .flag-following out of narrow avatar boxes into inline author row.
      context.querySelectorAll('.comment__picture .flag-following, .node__author-image .flag-following').forEach((flagEl) => {
        const commentHeader = flagEl.closest('.comment__header');
        if (commentHeader) {
          const authorP = commentHeader.querySelector('.comment__author');
          if (authorP) {
            authorP.appendChild(flagEl);
          }
        }
        else {
          const nodeMeta = flagEl.closest('.node__meta');
          const authorInfo = nodeMeta && nodeMeta.querySelector('.node__author-info');
          if (authorInfo) {
            authorInfo.appendChild(flagEl);
          }
        }
      });
      context.querySelectorAll('.flag.flag-following a').forEach((a) => {
        const isUnflag = a.closest('.flag-following')?.classList.contains('action-unflag');
        const label = isUnflag ? Drupal.t('Unfollow this user') : Drupal.t('Follow this user');
        a.setAttribute('title', label);
        a.setAttribute('aria-label', label);
      });
      context.querySelectorAll('.comment__permalink a').forEach((a) => {
        const label = Drupal.t('Direct link (permalink) to this reply');
        a.setAttribute('title', label);
        a.setAttribute('aria-label', label);
      });
      void Drupal.t('new');
      once('eln-new-comment-badge', 'mark.new-comment', context).forEach((markEl) => {
        const syncBadge = () => {
          const label = Drupal.t('New reply');
          const tip = Drupal.t('Unread reply since your last visit');
          if (markEl.getAttribute('title') !== tip) {
            markEl.setAttribute('title', tip);
          }
          if (!markEl.classList.contains('hidden') && markEl.textContent.trim() !== label) {
            markEl.textContent = label;
          }
        };
        syncBadge();
        const obs = new MutationObserver(syncBadge);
        obs.observe(markEl, { attributes: true, attributeFilter: ['class'], childList: true, characterData: true });
      });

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
   * System management shortcuts, filtered by the current account access.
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
            img.alt = elnUser.name || Drupal.t('Avatar');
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

        const qsUrl = Drupal.url('admin/eln-quick-setup');
        const updUrl = Drupal.url('admin/eln-system-updates');
        const wrapper = document.createElement('div');
        wrapper.className = 'eln-header-quick-setup';
        wrapper.innerHTML = `
          <button type="button" class="eln-header-quick-setup-btn eln-qs-trigger" aria-expanded="false" aria-haspopup="true" title="${Drupal.checkPlain(Drupal.t('Quick Setup & Management Center'))}">
            <span class="eln-qs-gear" aria-hidden="true">⚙️</span>
            <span class="eln-qs-trigger-label">${Drupal.checkPlain(Drupal.t('Quick Setup'))}</span>
          </button>
          <div class="eln-qs-dropdown" role="menu" hidden>
            <div class="eln-qs-dropdown-header">
              <strong>⚡ ${Drupal.checkPlain(Drupal.t('Quick Setup'))}</strong>
              <a href="${qsUrl}">${Drupal.checkPlain(Drupal.t('Open the management center'))} →</a>
            </div>
            <a href="${qsUrl}?section=lab#section-lab" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">🏛️</span>
              <div>
                <strong>1. ${Drupal.checkPlain(Drupal.t('Lab info'))}</strong>
                <small>${Drupal.checkPlain(Drupal.t('Site name, tagline & lab brief'))}</small>
              </div>
            </a>
            <a href="${qsUrl}?section=llm#section-llm" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">🤖</span>
              <div>
                <strong>2. ${Drupal.checkPlain(Drupal.t('AI models'))}</strong>
                <small>${Drupal.checkPlain(Drupal.t('AI provider, model & RAG settings'))}</small>
              </div>
            </a>
            <a href="${qsUrl}?section=users#section-users" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">👥</span>
              <div>
                <strong>3. ${Drupal.checkPlain(Drupal.t('Members & permissions'))}</strong>
                <small>${Drupal.checkPlain(Drupal.t('Create users with the right permissions'))}</small>
              </div>
            </a>
            <a href="${qsUrl}?section=content#section-content" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">📝</span>
              <div>
                <strong>4. ${Drupal.checkPlain(Drupal.t('Notebooks & content'))}</strong>
                <small>${Drupal.checkPlain(Drupal.t('Create & manage notebooks and records'))}</small>
              </div>
            </a>
            <a href="${qsUrl}?section=backup#section-backup" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">💾</span>
              <div>
                <strong>5. ${Drupal.checkPlain(Drupal.t('Backup & restore'))}</strong>
                <small>${Drupal.checkPlain(Drupal.t('Full database & configuration snapshot'))}</small>
              </div>
            </a>
            <a href="${qsUrl}?section=mail#section-mail" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">📧</span>
              <div>
                <strong>6. ${Drupal.checkPlain(Drupal.t('Email notifications'))}</strong>
                <small>${Drupal.checkPlain(Drupal.t('Lab Gmail notification server'))}</small>
              </div>
            </a>
            ${elnUser.canManageUpdates ? `
            <a href="${updUrl}" class="eln-qs-menu-item" role="menuitem">
              <span class="eln-qs-item-icon">🔄</span>
              <div>
                <strong>7. ${Drupal.checkPlain(Drupal.t('System updates'))}</strong>
                <small>${Drupal.checkPlain(Drupal.t('Check for updates and version info'))}</small>
              </div>
            </a>` : ''}
          </div>
        `;

        const trigger = wrapper.querySelector('.eln-qs-trigger');
        const dropdown = wrapper.querySelector('.eln-qs-dropdown');
        dropdown.style.maxHeight = 'calc(100dvh - 100px)';
        dropdown.style.overflowY = 'auto';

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
        const own = (selector) => Array.from(hub.querySelectorAll(selector))
          .filter((element) => element.closest('.gn-notebook-hub') === hub);
        own('[data-gn-set-view]').forEach((btn) => {
          btn.addEventListener('click', () => {
            const mode = btn.getAttribute('data-gn-set-view');
            hub.setAttribute('data-gn-view', mode);
            own('[data-gn-set-view]').forEach((b) => {
              b.classList.toggle('is-active', b === btn);
              b.setAttribute('aria-pressed', String(b === btn));
            });
          });
        });

        const cards = own('[data-gn-item]');
        const search = own('[data-gn-search]')[0];
        const empty = own('.gn-filter-empty')[0];
        let filter = 'all';
        const applyFilter = () => {
          const q = (search?.value || '').trim().toLowerCase();
          let visible = 0;
          cards.forEach((card) => {
            const kind = card.getAttribute('data-gn-kind') || 'notebook';
            const matchesFilter = filter === 'all'
              || (filter === 'recent' && card.getAttribute('data-gn-recent') === '1')
              || (filter === 'category' && kind === 'category');
            const title = (card.getAttribute('data-gn-title') || '').toLowerCase();
            card.hidden = !(matchesFilter && (!q || title.includes(q)));
            if (!card.hidden) visible++;
          });
          if (empty) empty.hidden = visible > 0;
        };
        own('[data-gn-filter]').forEach((tab) => {
          tab.addEventListener('click', () => {
            filter = tab.getAttribute('data-gn-filter');
            own('[data-gn-filter]').forEach((t) => {
              t.classList.toggle('is-active', t === tab);
              t.setAttribute('aria-pressed', String(t === tab));
            });
            applyFilter();
          });
        });
        if (search) search.addEventListener('input', applyFilter);
        applyFilter();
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
