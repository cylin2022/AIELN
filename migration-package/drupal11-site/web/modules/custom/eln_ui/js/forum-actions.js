/** Decorate existing authorized links; do not create new actions or endpoints. */
((Drupal, once) => {
  'use strict';
  const icons = {
    create: '<path d="M12 5v14M5 12h14"/>',
    reply: '<path d="m9 5-6 6 6 6M3 11h11a7 7 0 0 1 7 7v2"/>',
    edit: '<path d="m16 3 5 5-12 12-6 1 1-6L16 3Zm-2 2 5 5"/>',
    delete: '<path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/>',
    view: '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>'
  };
  Drupal.behaviors.elnForumActions = {
    attach(context) {
      const topicsHeader = document.querySelector('.forums-card-view .forum-topics-header');
      const selector = '#sidebar-box-main .tabs a, #sidebar-box-main a.button-action, #sidebar-box-main a[href*="/comment/reply/"], #sidebar-box-main .comment a[href$="/edit"], #sidebar-box-main .comment a[href$="/delete"]';
      once('eln-forum-action', selector, context).forEach((link) => {
        const url = new URL(link.href);
        if (url.origin !== window.location.origin) return;
        const path = url.pathname;
        let type;
        let name;
        if (/^\/node\/add\/forum$/.test(path)) {
          type = 'create'; name = Drupal.t('New post');
        }
        else if (/^\/comment\/reply\/node\//.test(path)) {
          type = 'reply'; name = link.closest('.comment') ? Drupal.t('Reply to comment') : Drupal.t('Reply to post');
        }
        else if (/^\/node\/\d+\/edit$/.test(path)) {
          type = 'edit'; name = Drupal.t('編輯貼文');
        }
        else if (/^\/node\/\d+\/delete$/.test(path)) {
          type = 'delete'; name = Drupal.t('刪除貼文');
        }
        else if (/^\/comment\/\d+\/edit$/.test(path)) {
          type = 'edit'; name = Drupal.t('編輯回覆');
        }
        else if (/^\/comment\/\d+\/delete$/.test(path)) {
          type = 'delete'; name = Drupal.t('刪除回覆');
        }
        else if (/^\/node\/\d+$/.test(path) && link.closest('.tabs')) {
          type = 'view'; name = Drupal.t('查看貼文');
        }
        if (!type) return;
        const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.setAttribute('viewBox', '0 0 24 24');
        icon.setAttribute('fill', 'none');
        icon.setAttribute('stroke', 'currentColor');
        icon.setAttribute('stroke-width', '1.8');
        icon.setAttribute('stroke-linecap', 'round');
        icon.setAttribute('stroke-linejoin', 'round');
        icon.setAttribute('aria-hidden', 'true');
        icon.setAttribute('focusable', 'false');
        icon.innerHTML = icons[type];
        const text = document.createElement('span');
        text.textContent = name;
        link.replaceChildren(icon, text);
        link.classList.add('eln-action', `eln-action--${type}`);
        link.setAttribute('aria-label', name);
        if (type === 'delete') {
          link.title = Drupal.t('前往確認頁，不會立即刪除');
        }
        if (type === 'create' && topicsHeader) {
          const oldItem = link.closest('li');
          const oldList = oldItem?.parentElement;
          link.classList.add('eln-action--icon-only');
          link.title = name;
          link.dataset.label = name;
          topicsHeader.append(link);
          oldItem?.remove();
          if (oldList && !oldList.children.length) oldList.remove();
        }
        link.closest('li')?.classList.add('eln-action-item');
      });

      document.querySelectorAll('article.node--type-forum.node--view-mode-full:not(.eln-forum-post-enhanced)').forEach((article) => {
        const header = article.querySelector(':scope > .node__header');
        const content = article.querySelector(':scope > .node__content');
        if (!content) return;

        const forum = content.querySelector(':scope > .field--name-taxonomy-forums');
        const meta = header?.querySelector('.node__meta');
        const reply = content.querySelector('a.eln-action--reply[href*="/comment/reply/node/"]');
        const bookmark = content.querySelector(':scope > .flag-bookmark, :scope > .field--name-flag-bookmark');
        if (!forum && !meta && !reply && !bookmark) return;

        const toolbar = document.createElement('div');
        toolbar.className = 'eln-forum-post-toolbar';
        const information = document.createElement('div');
        information.className = 'eln-forum-post-information';
        const actions = document.createElement('div');
        actions.className = 'eln-forum-post-actions';

        // The forum is already shown in the breadcrumb, so do not repeat it.
        if (forum) forum.hidden = true;
        if (meta) {
          // Broken/empty author pictures rendered their alt text (for example
          // "Block") as if it were useful metadata.
          meta.querySelector('.node__author-image')?.setAttribute('hidden', '');
          information.append(meta);
        }

        if (bookmark) {
          const bookmarkLink = bookmark.querySelector('a');
          if (bookmarkLink) {
            const name = bookmark.classList.contains('action-unflag') ? Drupal.t('取消收藏') : Drupal.t('收藏貼文');
            const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            icon.setAttribute('viewBox', '0 0 24 24');
            icon.setAttribute('fill', 'none');
            icon.setAttribute('stroke', 'currentColor');
            icon.setAttribute('stroke-width', '1.8');
            icon.setAttribute('aria-hidden', 'true');
            icon.innerHTML = '<path d="M6 3h12v18l-6-4-6 4V3Z"/>';
            const label = document.createElement('span');
            label.className = 'visually-hidden';
            label.textContent = name;
            bookmarkLink.replaceChildren(icon, label);
            bookmarkLink.setAttribute('aria-label', name);
            bookmarkLink.title = name;
          }
          actions.append(bookmark);
        }

        if (reply) {
          const oldItem = reply.closest('li');
          const oldList = oldItem?.parentElement;
          actions.append(reply);
          oldItem?.remove();
          if (oldList && !oldList.children.length) oldList.remove();
        }

        if (information.children.length) toolbar.append(information);
        if (actions.children.length) toolbar.append(actions);
        content.before(toolbar);
        article.classList.add('eln-forum-post-enhanced');

        if (header && !header.textContent.trim() && !header.querySelector('a, button, img, svg')) {
          header.hidden = true;
        }

        const normalize = (value) => value.replace(/\s+/g, ' ').trim();
        const pageTitle = document.querySelector('#page-title h1.page-title-text');
        const titleText = pageTitle ? normalize(pageTitle.textContent) : '';

        // The page title is already the document's H1. Stop the breadcrumb at
        // the forum and omit the duplicated current-page title.
        const currentCrumb = document.querySelector('.breadcrumb-menu > li:last-child');
        if (titleText && currentCrumb && normalize(currentCrumb.textContent) === titleText) {
          currentCrumb.hidden = true;
          currentCrumb.previousElementSibling?.querySelector(':scope > .breadcrumb-sep')?.setAttribute('hidden', '');
        }

        // Imported posts often repeat the node title as their first heading.
        // Preserve only a meaningful suffix such as a journal/source name.
        const body = content.querySelector(':scope > .field--name-body');
        const bodyHeading = body?.querySelector('h1, h2, h3');
        const bodyHeadingText = bodyHeading ? normalize(bodyHeading.textContent) : '';
        if (titleText && bodyHeadingText === titleText) {
          bodyHeading.remove();
        }
        else if (titleText && bodyHeadingText.startsWith(titleText)) {
          let suffix = bodyHeadingText.slice(titleText.length).trim();
          const parenthesized = suffix.match(/^\((.+)\)$/);
          if (parenthesized) suffix = parenthesized[1].trim();
          if (suffix) {
            bodyHeading.textContent = suffix;
            bodyHeading.classList.add('eln-forum-post-source');
          }
          else {
            bodyHeading.remove();
          }
        }
      });

      if (document.body.classList.contains('eln-forum-reply-page')) {
        const post = document.querySelector('article.node--type-forum.node--view-mode-full');
        if (post && !document.querySelector('.eln-reply-context')) {
          const currentCrumb = document.querySelector('.breadcrumb-menu > li:last-child');
          const contextCard = document.createElement('div');
          contextCard.className = 'eln-reply-context';
          const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
          icon.setAttribute('viewBox', '0 0 24 24');
          icon.setAttribute('fill', 'none');
          icon.setAttribute('stroke', 'currentColor');
          icon.setAttribute('stroke-width', '1.8');
          icon.setAttribute('aria-hidden', 'true');
          icon.innerHTML = '<path d="m9 5-6 6 6 6M3 11h11a7 7 0 0 1 7 7v2"/>';
          const text = document.createElement('span');
          const title = currentCrumb?.textContent.trim() || Drupal.t('Forum post');
          text.append(Drupal.t('Replying to'), ' ');
          const strong = document.createElement('strong');
          strong.textContent = title;
          text.append(strong);
          contextCard.append(icon, text);
          post.before(contextCard);
          post.hidden = true;
        }
      }

      document.querySelectorAll('form.eln-forum-reply-form:not(.eln-reply-form-enhanced)').forEach((form) => {
        const iconFor = (path) => {
          const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
          icon.setAttribute('viewBox', '0 0 24 24');
          icon.setAttribute('fill', 'none');
          icon.setAttribute('stroke', 'currentColor');
          icon.setAttribute('stroke-width', '1.8');
          icon.setAttribute('stroke-linecap', 'round');
          icon.setAttribute('stroke-linejoin', 'round');
          icon.setAttribute('aria-hidden', 'true');
          icon.innerHTML = path;
          return icon;
        };

        const subjectLabel = form.querySelector('.form-item-subject-0-value > label, label[for*="subject-0-value"]');
        const bodyLabel = form.querySelector('.field--name-comment-body label');
        if (subjectLabel) subjectLabel.prepend(iconFor('<path d="M4 5h16M4 12h10M4 19h7"/>'));
        if (bodyLabel) bodyLabel.prepend(iconFor('<path d="M21 11a8 8 0 0 1-8 8H7l-4 3V11a8 8 0 1 1 18 0Z"/><path d="M8 9h8M8 13h5"/>'));

        form.querySelectorAll('.field--name-comment-body :is(.filter-wrapper, .js-filter-wrapper)').forEach((wrapper) => {
          if (wrapper.closest('.eln-reply-format')) return;
          const details = document.createElement('details');
          details.className = 'eln-reply-format';
          const summary = document.createElement('summary');
          const select = wrapper.querySelector('select');
          const update = () => {
            const format = select?.options[select.selectedIndex]?.textContent.trim();
            summary.textContent = format ? Drupal.t('Text format: @format', { '@format': format }) : Drupal.t('Text format and help');
          };
          update();
          select?.addEventListener('change', update);
          wrapper.before(details);
          details.append(summary, wrapper);
        });

        const subject = form.querySelector('input[name^="subject"]');
        if (subject && !subject.placeholder) subject.placeholder = Drupal.t('Optional reply subject');
        form.classList.add('eln-reply-form-enhanced');
      });
    }
  };
})(Drupal, once);
