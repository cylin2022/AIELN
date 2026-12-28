(function (Drupal, drupalSettings, once) {
  'use strict';

  let draggedItem = null;
  let editingFolderId = null;
  let userFolders = [];

  Drupal.behaviors.bookmark = {
    attach: function (context) {
      const pageInfo = drupalSettings.bookmark;

      // Load user folders for the folder picker
      loadUserFolders();

      // Folder picker for bookmark button (replaces floating button)
      once('bookmark-picker-init', 'body', context).forEach(function () {
        if (!pageInfo || !pageInfo.entity_id) {
          return;
        }

        // Create folder picker popup (hidden by default)
        createFolderPicker(pageInfo);
      });

      // Add folder button on bookmarks page
      once('add-folder', '#addFolderBtn', context).forEach(function (btn) {
        btn.addEventListener('click', function () {
          openFolderModal();
        });
      });

      // Collapsible folders - default all collapsed except first
      once('folder-toggle', '.folder-header', context).forEach(function (header, index) {
        header.addEventListener('click', function (e) {
          // Don't toggle if clicking on action buttons
          if (e.target.closest('.folder-actions')) return;

          const folder = header.closest('.bookmark-folder');
          folder.classList.toggle('collapsed');

          // Save collapsed state to localStorage
          const folderId = folder.getAttribute('data-folder-id');
          const collapsed = JSON.parse(localStorage.getItem('bookmark_collapsed') || '{}');
          collapsed[folderId] = folder.classList.contains('collapsed');
          localStorage.setItem('bookmark_collapsed', JSON.stringify(collapsed));
        });

        // Restore collapsed state or apply default
        const folder = header.closest('.bookmark-folder');
        const folderId = folder.getAttribute('data-folder-id');
        const savedState = JSON.parse(localStorage.getItem('bookmark_collapsed') || '{}');

        // If no saved state for this folder, use default (first open, rest closed)
        if (savedState[folderId] === undefined) {
          if (index > 0) {
            folder.classList.add('collapsed');
          }
        } else if (savedState[folderId]) {
          folder.classList.add('collapsed');
        }
      });

      // Modal buttons
      once('modal-cancel', '#modalCancel', context).forEach(function (btn) {
        btn.addEventListener('click', closeModal);
      });

      once('modal-save', '#modalSave', context).forEach(function (btn) {
        btn.addEventListener('click', saveFolder);
      });

      // Folder rename/delete
      once('folder-rename', '.folder-rename', context).forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          e.stopPropagation();
          const id = btn.getAttribute('data-id');
          const folder = btn.closest('.bookmark-folder');
          const name = folder.querySelector('.folder-name').textContent;
          openFolderModal(id, name);
        });
      });

      once('folder-delete', '.folder-delete', context).forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          e.stopPropagation();
          const id = btn.getAttribute('data-id');
          openConfirmModal(
            Drupal.t('Delete Folder'),
            Drupal.t('Delete this folder? Bookmarks will be moved to Uncategorized.'),
            function () {
              deleteFolder(id);
            }
          );
        });
      });

      // Bookmark remove
      once('bookmark-remove', '.bookmark-remove', context).forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          removeBookmark(btn, btn.getAttribute('data-id'));
        });
      });

      // Drag and drop for card style
      once('bookmark-drag', '.bookmark-card', context).forEach(function (item) {
        item.addEventListener('dragstart', handleDragStart);
        item.addEventListener('dragend', handleDragEnd);
      });

      once('folder-drop', '.folder-bookmarks', context).forEach(function (zone) {
        zone.addEventListener('dragover', handleDragOver);
        zone.addEventListener('dragleave', handleDragLeave);
        zone.addEventListener('drop', handleDrop);
      });
    }
  };

  function loadUserFolders() {
    fetch('/bookmark/folders/list', {
      method: 'GET',
      credentials: 'same-origin'
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        userFolders = data.folders || [];
      })
      .catch(function () {
        userFolders = [];
      });
  }

  function getCsrfHeader() {
    return {
      'Accept': 'application/json',
      'X-CSRF-Token': (drupalSettings.bookmark && drupalSettings.bookmark.csrfToken) || ''
    };
  }

  function createFolderItemElement(folderId, folderName, isSelected) {
    const item = document.createElement('div');
    item.className = 'picker-folder-item';
    item.setAttribute('data-folder-id', String(folderId));

    const iconSpan = document.createElement('span');
    iconSpan.className = 'folder-icon';
    iconSpan.textContent = '📁';

    const nameSpan = document.createElement('span');
    nameSpan.className = 'folder-name';
    nameSpan.textContent = folderName;

    const checkSpan = document.createElement('span');
    checkSpan.className = 'folder-check';
    checkSpan.textContent = '✓';
    if (!isSelected) {
      checkSpan.style.display = 'none';
    }

    item.appendChild(iconSpan);
    item.appendChild(nameSpan);
    item.appendChild(checkSpan);
    return item;
  }

  function ensureFolderModalExists() {
    let modal = document.getElementById('folderModal');
    if (modal) {
      return modal;
    }

    modal = document.createElement('div');
    modal.className = 'bookmark-modal';
    modal.id = 'folderModal';
    modal.style.display = 'none';

    const content = document.createElement('div');
    content.className = 'bookmark-modal-content';

    const title = document.createElement('h3');
    title.id = 'modalTitle';
    title.textContent = Drupal.t('New Folder');

    const formGroup = document.createElement('div');
    formGroup.className = 'form-group';

    const label = document.createElement('label');
    label.setAttribute('for', 'folderName');
    label.textContent = Drupal.t('Folder Name');

    const input = document.createElement('input');
    input.type = 'text';
    input.id = 'folderName';
    input.placeholder = Drupal.t('Enter folder name');

    formGroup.appendChild(label);
    formGroup.appendChild(input);

    const actions = document.createElement('div');
    actions.className = 'form-actions';

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'btn-cancel';
    cancelBtn.id = 'modalCancel';
    cancelBtn.textContent = Drupal.t('Cancel');
    cancelBtn.addEventListener('click', closeModal);

    const saveBtn = document.createElement('button');
    saveBtn.type = 'button';
    saveBtn.className = 'btn-save';
    saveBtn.id = 'modalSave';
    saveBtn.textContent = Drupal.t('Save');
    saveBtn.addEventListener('click', saveFolder);

    actions.appendChild(cancelBtn);
    actions.appendChild(saveBtn);

    content.appendChild(title);
    content.appendChild(formGroup);
    content.appendChild(actions);
    modal.appendChild(content);
    document.body.appendChild(modal);

    return modal;
  }

  function openConfirmModal(titleText, messageText, onConfirm) {
    let modal = document.getElementById('bookmarkConfirmModal');
    if (modal) {
      modal.remove();
    }

    modal = document.createElement('div');
    modal.className = 'bookmark-modal';
    modal.id = 'bookmarkConfirmModal';

    const content = document.createElement('div');
    content.className = 'bookmark-modal-content';

    const title = document.createElement('h3');
    title.textContent = titleText;

    const msg = document.createElement('p');
    msg.className = 'bookmark-modal-message';
    msg.textContent = messageText;

    const actions = document.createElement('div');
    actions.className = 'form-actions';

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'btn-cancel';
    cancelBtn.textContent = Drupal.t('Cancel');
    cancelBtn.addEventListener('click', function () {
      modal.remove();
    });

    const confirmBtn = document.createElement('button');
    confirmBtn.type = 'button';
    confirmBtn.className = 'btn-danger';
    confirmBtn.textContent = Drupal.t('Delete');
    confirmBtn.addEventListener('click', function () {
      modal.remove();
      if (typeof onConfirm === 'function') {
        onConfirm();
      }
    });

    actions.appendChild(cancelBtn);
    actions.appendChild(confirmBtn);
    content.appendChild(title);
    content.appendChild(msg);
    content.appendChild(actions);
    modal.appendChild(content);
    document.body.appendChild(modal);
  }

  function createFolderPicker(pageInfo) {
    if (document.getElementById('bookmarkFolderPicker')) {
      return;
    }

    const picker = document.createElement('div');
    picker.className = 'bookmark-folder-picker';
    picker.id = 'bookmarkFolderPicker';
    picker.style.display = 'none';

    const header = document.createElement('div');
    header.className = 'picker-header';

    const titleSpan = document.createElement('span');
    titleSpan.className = 'picker-title';
    titleSpan.id = 'pickerTitle';
    titleSpan.textContent = pageInfo.bookmarked ? '📌 Bookmarked' : '☆ Add Bookmark';

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'picker-close';
    closeBtn.id = 'pickerClose';
    closeBtn.textContent = '✕';

    header.appendChild(titleSpan);
    header.appendChild(closeBtn);

    const content = document.createElement('div');
    content.className = 'picker-content';

    const foldersContainer = document.createElement('div');
    foldersContainer.className = 'picker-folders';
    foldersContainer.id = 'pickerFolders';
    foldersContainer.appendChild(createFolderItemElement(0, Drupal.t('Uncategorized'), false));

    const actions = document.createElement('div');
    actions.className = 'picker-actions';

    const newFolderBtn = document.createElement('button');
    newFolderBtn.type = 'button';
    newFolderBtn.className = 'picker-new-folder';
    newFolderBtn.id = 'pickerNewFolder';
    newFolderBtn.textContent = Drupal.t('+ New Folder');
    actions.appendChild(newFolderBtn);

    const removeContainer = document.createElement('div');
    removeContainer.className = 'picker-remove';
    removeContainer.id = 'pickerRemoveContainer';
    removeContainer.style.display = pageInfo.bookmarked ? 'block' : 'none';

    const removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'picker-remove-btn';
    removeBtn.id = 'pickerRemove';
    removeBtn.textContent = Drupal.t('Remove Bookmark');
    removeContainer.appendChild(removeBtn);

    content.appendChild(foldersContainer);
    content.appendChild(actions);
    content.appendChild(removeContainer);

    picker.appendChild(header);
    picker.appendChild(content);
    document.body.appendChild(picker);

    // Intercept Flag bookmark links using event delegation with capture phase
    document.addEventListener('click', function (e) {
      const flagLink = e.target.closest('.flag-bookmark a, .flag.flag-bookmark a, a[href*="/flag/flag/bookmark/"], a[href*="/flag/unflag/bookmark/"]');
      if (flagLink) {
        e.preventDefault();
        e.stopPropagation();
        showFolderPicker(pageInfo, flagLink);
      }
    }, true);

    closeBtn.addEventListener('click', hideFolderPicker);

    newFolderBtn.addEventListener('click', function () {
      hideFolderPicker();
      ensureFolderModalExists();
      openFolderModal(null, '', function (newFolder) {
        loadUserFolders();
        addBookmarkToFolder(pageInfo, newFolder.id);
      });
    });

    removeBtn.addEventListener('click', function () {
      removeBookmarkByEntity(pageInfo);
      hideFolderPicker();
    });

    document.addEventListener('click', function (e) {
      const activePicker = document.getElementById('bookmarkFolderPicker');
      if (activePicker && activePicker.style.display !== 'none' && !activePicker.contains(e.target) && !e.target.closest('.flag-bookmark, .flag.flag-bookmark')) {
        hideFolderPicker();
      }
    });
  }

  function showFolderPicker(pageInfo, anchor) {
    const picker = document.getElementById('bookmarkFolderPicker');
    if (!picker) return;

    const titleSpan = document.getElementById('pickerTitle');
    if (titleSpan) {
      titleSpan.textContent = pageInfo.bookmarked ? '📌 Bookmarked' : '☆ Add Bookmark';
    }

    const removeContainer = document.getElementById('pickerRemoveContainer');
    if (removeContainer) {
      removeContainer.style.display = pageInfo.bookmarked ? 'block' : 'none';
    }

    const foldersContainer = document.getElementById('pickerFolders');
    foldersContainer.replaceChildren();
    foldersContainer.appendChild(createFolderItemElement(0, Drupal.t('Uncategorized'), false));

    userFolders.forEach(function (folder) {
      foldersContainer.appendChild(createFolderItemElement(folder.id, folder.name, false));
    });

    foldersContainer.querySelectorAll('.picker-folder-item').forEach(function (item) {
      item.addEventListener('click', function () {
        const folderId = this.getAttribute('data-folder-id');
        addBookmarkToFolder(pageInfo, folderId);
        hideFolderPicker();
      });
    });

    const rect = anchor.getBoundingClientRect();
    picker.style.position = 'fixed';
    picker.style.top = Math.min(rect.bottom + 10, window.innerHeight - 320) + 'px';
    picker.style.left = Math.max(10, Math.min(rect.left, window.innerWidth - 280)) + 'px';
    picker.style.display = 'block';
  }

  function hideFolderPicker() {
    const picker = document.getElementById('bookmarkFolderPicker');
    if (picker) {
      picker.style.display = 'none';
    }
  }

  function updateFlagStateInDom(isBookmarked) {
    document.querySelectorAll('.flag-bookmark, .flag.flag-bookmark').forEach(function (el) {
      el.classList.toggle('action-unflag', isBookmarked);
      el.classList.toggle('action-flag', !isBookmarked);
      el.classList.toggle('action-flag-flagged', isBookmarked);
    });
  }

  function updateFolderCountInDom(folderEl) {
    if (!folderEl) return;
    const countEl = folderEl.querySelector('.folder-count');
    const cards = folderEl.querySelectorAll('.bookmark-card');
    if (countEl) {
      countEl.textContent = cards.length + ' ' + (cards.length === 1 ? Drupal.t('item') : Drupal.t('items'));
    }
    const container = folderEl.querySelector('.folder-bookmarks');
    if (container) {
      const existingHint = container.querySelector('.folder-empty-hint');
      if (cards.length === 0 && !existingHint) {
        const hint = document.createElement('div');
        hint.className = 'folder-empty-hint';
        const p = document.createElement('p');
        p.textContent = Drupal.t('Drag bookmarks here or bookmark pages to add them.');
        hint.appendChild(p);
        container.appendChild(hint);
      } else if (cards.length > 0 && existingHint) {
        existingHint.remove();
      }
    }
  }

  function addBookmarkToFolder(pageInfo, folderId) {
    const formData = new FormData();
    formData.append('entity_type', pageInfo.entity_type);
    formData.append('entity_id', pageInfo.entity_id);
    formData.append('folder_id', folderId);

    fetch('/bookmark/add-to-folder', {
      method: 'POST',
      body: formData,
      credentials: 'same-origin',
      headers: getCsrfHeader()
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.status === 'added') {
          pageInfo.bookmarked = true;
          updateFlagStateInDom(true);
          showToast(Drupal.t('Bookmarked to @folder', { '@folder': data.folder_name || Drupal.t('folder') }));
        }
      })
      .catch(function () {
        showToast(Drupal.t('Error adding bookmark'));
      });
  }

  function removeBookmarkByEntity(pageInfo) {
    const formData = new FormData();
    formData.append('entity_type', pageInfo.entity_type);
    formData.append('entity_id', pageInfo.entity_id);

    fetch('/bookmark/remove-by-entity', {
      method: 'POST',
      body: formData,
      credentials: 'same-origin',
      headers: getCsrfHeader()
    })
      .then(function (r) { return r.json(); })
      .then(function () {
        pageInfo.bookmarked = false;
        updateFlagStateInDom(false);
        showToast(Drupal.t('Bookmark removed'));
      })
      .catch(function () {
        showToast(Drupal.t('Error removing bookmark'));
      });
  }

  function removeBookmark(btn, id) {
    const item = btn.closest('.bookmark-card');
    const folderEl = btn.closest('.bookmark-folder');

    fetch('/bookmark/remove/' + id, {
      method: 'POST',
      credentials: 'same-origin',
      headers: getCsrfHeader()
    })
      .then(function (r) { return r.json(); })
      .then(function () {
        item.style.opacity = '0';
        item.style.transform = 'scale(0.8)';
        setTimeout(function () {
          item.remove();
          updateFolderCountInDom(folderEl);
          showToast(Drupal.t('Bookmark removed'));
        }, 200);
      });
  }

  function openFolderModal(id, name, callback) {
    editingFolderId = id || null;
    window.folderCreateCallback = callback || null;
    const modal = ensureFolderModalExists();
    document.getElementById('modalTitle').textContent = id ? Drupal.t('Rename Folder') : Drupal.t('New Folder');
    document.getElementById('folderName').value = name || '';
    modal.style.display = 'flex';
    document.getElementById('folderName').focus();
  }

  function closeModal() {
    const modal = document.getElementById('folderModal');
    if (modal) {
      modal.style.display = 'none';
    }
    editingFolderId = null;
    window.folderCreateCallback = null;
  }

  function saveFolder() {
    const nameInput = document.getElementById('folderName');
    const name = nameInput ? nameInput.value.trim() : '';
    if (!name) return;

    const url = editingFolderId
      ? '/bookmark/folder/' + editingFolderId + '/rename'
      : '/bookmark/folder/create';

    const formData = new FormData();
    formData.append('name', name);

    fetch(url, {
      method: 'POST',
      body: formData,
      credentials: 'same-origin',
      headers: getCsrfHeader()
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        const callback = window.folderCreateCallback;
        closeModal();

        if (callback && data.folder) {
          callback(data.folder);
        } else {
          location.reload();
        }
      })
      .catch(function () {
        showToast(Drupal.t('Error saving folder'));
      });
  }

  function deleteFolder(id) {
    fetch('/bookmark/folder/' + id + '/delete', {
      method: 'POST',
      credentials: 'same-origin',
      headers: getCsrfHeader()
    })
      .then(function (r) { return r.json(); })
      .then(function () {
        location.reload();
      });
  }

  // Drag and drop handlers
  function handleDragStart(e) {
    draggedItem = this;
    this.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', this.getAttribute('data-id'));
  }

  function handleDragEnd() {
    this.classList.remove('dragging');
    document.querySelectorAll('.bookmark-folder').forEach(function (f) {
      f.classList.remove('drag-over');
    });
    draggedItem = null;
  }

  function handleDragOver(e) {
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    this.closest('.bookmark-folder').classList.add('drag-over');
  }

  function handleDragLeave() {
    this.closest('.bookmark-folder').classList.remove('drag-over');
  }

  function handleDrop(e) {
    e.preventDefault();
    const targetFolder = this.closest('.bookmark-folder');
    targetFolder.classList.remove('drag-over');

    if (!draggedItem) return;

    const sourceFolder = draggedItem.closest('.bookmark-folder');
    const bookmarkId = draggedItem.getAttribute('data-id');
    const folderId = this.getAttribute('data-folder-id');

    // Move visually
    this.appendChild(draggedItem);
    updateFolderCountInDom(sourceFolder);
    updateFolderCountInDom(targetFolder);

    // Save to server
    fetch('/bookmark/move/' + bookmarkId + '/' + folderId, {
      method: 'POST',
      credentials: 'same-origin',
      headers: getCsrfHeader()
    });
  }

  function showToast(message) {
    const existing = document.querySelector('.bookmark-toast');
    if (existing) existing.remove();

    const toast = document.createElement('div');
    toast.className = 'bookmark-toast';
    toast.textContent = message;
    document.body.appendChild(toast);

    setTimeout(function () { toast.classList.add('show'); }, 10);
    setTimeout(function () {
      toast.classList.remove('show');
      setTimeout(function () { toast.remove(); }, 300);
    }, 2200);
  }

})(Drupal, drupalSettings, once);
