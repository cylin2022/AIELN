/**
 * @file
 * CKEditor 5 File Drop functionality.
 *
 * Enables drag and drop upload for all file types in CKEditor 5.
 * Images are inserted as <img>, other files as <a> links.
 */

(function (Drupal, once) {
  'use strict';

  const imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
  let settings = {};
  let pasteSequence = 0;

  Drupal.behaviors.ckeditorFileDrop = {
    attach: function (context, drupalSettings) {
      settings = drupalSettings;

      const editables = once('ckeditor-file-drop', '.ck-editor__editable', context);
      editables.forEach(function (editable) {
        initFileDrop(editable, settings);
        initImageResizeControls(editable);
      });

      if (context === document || context === document.body) {
        setupObserver();
      }
    }
  };

  let observerSetup = false;
  function setupObserver() {
    if (observerSetup) return;
    observerSetup = true;

    const observer = new MutationObserver(function (mutations) {
      mutations.forEach(function (mutation) {
        mutation.addedNodes.forEach(function (node) {
          if (node.nodeType === 1) {
            if (node.classList && node.classList.contains('ck-editor__editable')) {
              attachToEditable(node);
            }
            const editables = node.querySelectorAll ? node.querySelectorAll('.ck-editor__editable') : [];
            editables.forEach(attachToEditable);
          }
        });
      });
    });

    observer.observe(document.body, { childList: true, subtree: true });
  }

  function attachToEditable(editable) {
    const result = once('ckeditor-file-drop', editable);
    if (result.length > 0) {
      initFileDrop(editable, settings);
      initImageResizeControls(editable);
    }
  }

  function isImageFile(file) {
    const extension = file.name.split('.').pop().toLowerCase();
    return imageExtensions.includes(extension);
  }

  function showNotification(message, isError) {
    const existing = document.querySelector('.ck-file-drop-toast');
    if (existing) {
      existing.remove();
    }

    const toast = document.createElement('div');
    toast.className = 'ck-file-drop-toast' + (isError ? ' is-error' : '');
    toast.textContent = message;
    document.body.appendChild(toast);

    setTimeout(function () {
      toast.classList.add('show');
    }, 10);

    setTimeout(function () {
      toast.classList.remove('show');
      setTimeout(function () {
        toast.remove();
      }, 300);
    }, 3200);
  }

  function initFileDrop(editable, settings) {
    const config = settings.ckeditorFileDrop || {};
    const uploadUrl = config.uploadUrl || '/ckeditor-file-drop/upload';
    const remoteUploadUrl = '/ckeditor-file-drop/upload-remote';
    const allowedExtensions = (config.allowedExtensions || '').split(' ').filter(Boolean);
    const maxFileSize = config.maxFileSize || 50 * 1024 * 1024;

    editable.addEventListener('drop', function (e) {
      // Check for files first
      if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
        const files = Array.from(e.dataTransfer.files);
        e.preventDefault();
        e.stopPropagation();

        files.forEach(function (file) {
          handleFile(file, editable, uploadUrl, allowedExtensions, maxFileSize);
        });
        return;
      }

      // Check for image URL (dragged from website)
      const html = e.dataTransfer.getData('text/html');
      const url = e.dataTransfer.getData('text/uri-list') || e.dataTransfer.getData('text/plain');

      // Try to extract image URL from HTML
      let imageUrl = null;
      if (html) {
        const match = html.match(/<img[^>]+src=["']([^"']+)["']/i);
        if (match) {
          imageUrl = match[1];
        }
      }

      // If no image in HTML, check if URL is an image
      if (!imageUrl && url && isImageUrl(url)) {
        imageUrl = url;
      }

      if (imageUrl) {
        e.preventDefault();
        e.stopPropagation();
        handleRemoteImage(imageUrl, editable, remoteUploadUrl);
      }
    }, true);

    editable.addEventListener('dragover', function (e) {
      if (e.dataTransfer && e.dataTransfer.types) {
        const hasFiles = e.dataTransfer.types.includes('Files');
        const hasUrl = e.dataTransfer.types.includes('text/uri-list') || e.dataTransfer.types.includes('text/html');
        if (hasFiles || hasUrl) {
          e.preventDefault();
          editable.classList.add('ck-file-drop-highlight');
        }
      }
    }, false);

    editable.addEventListener('dragleave', function () {
      editable.classList.remove('ck-file-drop-highlight');
    }, false);

    editable.addEventListener('dragend', function () {
      editable.classList.remove('ck-file-drop-highlight');
    }, false);

    // Handle paste events for external images
    editable.addEventListener('paste', function (e) {
      const clipboardData = e.clipboardData || window.clipboardData;
      if (!clipboardData) return;

      // Check for pasted files (e.g., screenshots, copied images)
      if (clipboardData.files && clipboardData.files.length > 0) {
        const files = Array.from(clipboardData.files);
        const imageFiles = files.filter(function (file) {
          return file.type.startsWith('image/');
        });

        if (imageFiles.length > 0) {
          e.preventDefault();
          e.stopPropagation();
          imageFiles.forEach(function (file) {
            handleFile(uniquePastedImage(file), editable, uploadUrl, allowedExtensions, maxFileSize);
          });
          return;
        }
      }

      // Check for HTML content with external images
      const html = clipboardData.getData('text/html');
      if (html) {
        const imgRegex = /<img[^>]+src=["']([^"']+)["'][^>]*>/gi;
        const externalImages = [];
        let match;

        while ((match = imgRegex.exec(html)) !== null) {
          const imgUrl = match[1];
          if (imgUrl && (imgUrl.startsWith('http://') || imgUrl.startsWith('https://')) &&
              !imgUrl.includes(window.location.hostname)) {
            externalImages.push(imgUrl);
          }
        }

        if (externalImages.length > 0) {
          e.preventDefault();
          e.stopPropagation();

          externalImages.forEach(function (imageUrl) {
            handleRemoteImage(imageUrl, editable, remoteUploadUrl);
          });
        }
      }
    }, true);
  }

  function isImageUrl(url) {
    if (!url) return false;
    const imagePattern = /\.(jpg|jpeg|png|gif|webp|bmp|svg)(\?.*)?$/i;
    return imagePattern.test(url) || url.includes('/image') || url.includes('imgur.com');
  }

  /**
   * Clipboard images repeatedly use names such as image.png. Give every paste
   * a unique name so a second image is never mistaken for duplicate content.
   */
  function uniquePastedImage(file) {
    const mimeExtension = {
      'image/jpeg': 'jpg',
      'image/png': 'png',
      'image/gif': 'gif',
      'image/webp': 'webp',
      'image/bmp': 'bmp',
      'image/svg+xml': 'svg'
    };
    const originalExtension = file.name && file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
    const extension = mimeExtension[file.type] || originalExtension || 'png';
    pasteSequence += 1;
    const filename = 'pasted-image-' + Date.now() + '-' + pasteSequence + '.' + extension;
    try {
      return new File([file], filename, { type: file.type, lastModified: Date.now() });
    } catch (e) {
      return file;
    }
  }

  function getEditorForEditable(editable) {
    let editor = null;
    if (Drupal.CKEditor5Instances) {
      Drupal.CKEditor5Instances.forEach(function (instance) {
        if (instance.ui && instance.ui.view && instance.ui.view.editable) {
          if (instance.ui.view.editable.element === editable) {
            editor = instance;
          }
        }
        if (instance.sourceElement) {
          const wrapper = instance.sourceElement.closest('.js-form-item');
          if (wrapper && wrapper.contains(editable)) {
            editor = instance;
          }
        }
      });
    }
    return editor;
  }

  function initImageResizeControls(editable) {
    editable.addEventListener('click', function (event) {
      if (!event.target.closest('img')) return;
      window.setTimeout(function () {
        const editor = getEditorForEditable(editable);
        const selected = editor?.model.document.selection.getSelectedElement();
        const command = editor?.commands.get('resizeImage');
        if (!editor || !selected || !command || !['imageBlock', 'imageInline'].includes(selected.name)) return;
        showImageSizePanel(event.target.closest('img'), editor);
      }, 0);
    });
  }

  function showImageSizePanel(image, editor) {
    document.querySelector('.ck-image-size-panel')?.remove();
    const panel = document.createElement('div');
    panel.className = 'ck-image-size-panel';
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-label', Drupal.t('Image size'));

    const heading = document.createElement('strong');
    heading.textContent = Drupal.t('Image size');
    const hint = document.createElement('span');
    hint.textContent = Drupal.t('Height scales proportionally');
    const presets = document.createElement('div');
    presets.className = 'ck-image-size-presets';

    const applyWidth = function (width) {
      editor.execute('resizeImage', { width: width });
      editor.editing.view.focus();
      panel.remove();
    };
    [
      [Drupal.t('Small'), '320px'],
      [Drupal.t('Medium'), '640px'],
      [Drupal.t('Large'), '960px'],
      [Drupal.t('Original'), null]
    ].forEach(function (preset) {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = preset[0];
      button.addEventListener('click', function () { applyWidth(preset[1]); });
      presets.appendChild(button);
    });

    const custom = document.createElement('div');
    custom.className = 'ck-image-size-custom';
    const input = document.createElement('input');
    input.type = 'number';
    input.min = '50';
    input.max = '2400';
    input.step = '10';
    input.placeholder = Drupal.t('Width in px');
    input.setAttribute('aria-label', Drupal.t('Custom image width in pixels'));
    const apply = document.createElement('button');
    apply.type = 'button';
    apply.textContent = Drupal.t('Apply');
    apply.addEventListener('click', function () {
      const width = Math.max(50, Math.min(2400, Number(input.value) || 0));
      if (width) applyWidth(width + 'px');
    });
    input.addEventListener('keydown', function (event) {
      if (event.key === 'Enter') {
        event.preventDefault();
        apply.click();
      }
      if (event.key === 'Escape') panel.remove();
    });
    custom.append(input, apply);
    panel.append(heading, hint, presets, custom);
    document.body.appendChild(panel);

    const rect = image.getBoundingClientRect();
    const panelRect = panel.getBoundingClientRect();
    panel.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - panelRect.width - 8)) + 'px';
    const below = rect.bottom + 8;
    panel.style.top = (below + panelRect.height <= window.innerHeight ? below : Math.max(8, rect.top - panelRect.height - 8)) + 'px';

    window.setTimeout(function () {
      const close = function (event) {
        if (!panel.contains(event.target) && event.target !== image) {
          panel.remove();
          document.removeEventListener('pointerdown', close, true);
        }
      };
      document.addEventListener('pointerdown', close, true);
    }, 0);
  }

  function buildSafeInsertHtml(url, fileName, isImage) {
    const safeUrl = Drupal.checkPlain(url);
    const safeFileName = Drupal.checkPlain(fileName);
    if (isImage) {
      return '<img src="' + safeUrl + '" alt="' + safeFileName + '">';
    }
    return '<a href="' + safeUrl + '" target="_blank" rel="noopener noreferrer">' + safeFileName + '</a>';
  }

  function insertIntoEditor(editable, url, fileName, isImage) {
    const editor = getEditorForEditable(editable);
    const insertHtml = buildSafeInsertHtml(url, fileName, isImage);

    if (editor) {
      try {
        const viewFragment = editor.data.processor.toView(insertHtml);
        const modelFragment = editor.data.toModel(viewFragment);
        editor.model.insertContent(modelFragment);
        Drupal.announce(Drupal.t('File uploaded: @name', { '@name': fileName }));
        showNotification(Drupal.t('Uploaded: @name', { '@name': fileName }), false);
      } catch (e) {
        try {
          const currentData = editor.getData();
          editor.setData(currentData + insertHtml);
          showNotification(Drupal.t('Uploaded: @name', { '@name': fileName }), false);
        } catch (e2) {
          showNotification(Drupal.t('File uploaded to @url', { '@url': url }), false);
        }
      }
    } else {
      showNotification(Drupal.t('File uploaded to @url', { '@url': url }), false);
    }
  }

  function handleRemoteImage(imageUrl, editable, uploadUrl) {
    editable.classList.remove('ck-file-drop-highlight');

    const loadingDiv = document.createElement('div');
    loadingDiv.className = 'ck-file-drop-loading';
    loadingDiv.textContent = '⏳ ' + Drupal.t('Downloading image...');
    document.body.appendChild(loadingDiv);

    const formData = new FormData();
    formData.append('url', imageUrl);

    fetch(uploadUrl, {
      method: 'POST',
      body: formData,
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        'X-CSRF-Token': (settings.ckeditorFileDrop && settings.ckeditorFileDrop.csrfToken) || ''
      }
    })
      .then(function (response) { return response.json(); })
      .then(function (data) {
        loadingDiv.remove();

        if (data.error) {
          showNotification(Drupal.t('Failed to download image: @err', { '@err': data.error }), true);
          return;
        }

        if (data.url) {
          insertIntoEditor(editable, data.url, data.fileName || 'image', true);
        }
      })
      .catch(function (error) {
        loadingDiv.remove();
        showNotification(Drupal.t('Failed to download image: @err', { '@err': error.message }), true);
      });
  }

  function handleFile(file, editable, uploadUrl, allowedExtensions, maxFileSize) {
    if (file.size > maxFileSize) {
      showNotification(
        Drupal.t('File too large: @name (Max @max MB)', {
          '@name': file.name,
          '@max': Math.round(maxFileSize / 1024 / 1024)
        }),
        true
      );
      return;
    }

    const extension = file.name.split('.').pop().toLowerCase();
    if (allowedExtensions.length > 0 && !allowedExtensions.includes(extension)) {
      showNotification(Drupal.t('File type not allowed: .@ext', { '@ext': extension }), true);
      return;
    }

    checkFileExists(file, editable, uploadUrl);
  }

  function checkFileExists(file, editable, uploadUrl) {
    const checkUrl = '/ckeditor-file-drop/check?filename=' + encodeURIComponent(file.name);

    fetch(checkUrl, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    })
      .then(function (response) { return response.json(); })
      .then(function (data) {
        if (data.exists) {
          showDuplicateDialog(file, editable, uploadUrl, data.filename);
        } else {
          uploadFile(file, editable, uploadUrl, 'rename');
        }
      })
      .catch(function () {
        uploadFile(file, editable, uploadUrl, 'rename');
      });
  }

  function showDuplicateDialog(file, editable, uploadUrl, existingFilename) {
    const overlay = document.createElement('div');
    overlay.className = 'ck-file-drop-overlay';

    const dialog = document.createElement('div');
    dialog.className = 'ck-file-drop-dialog';

    const header = document.createElement('div');
    header.className = 'ck-file-drop-dialog-header';
    const h3 = document.createElement('h3');
    h3.textContent = Drupal.t('File Already Exists');
    header.appendChild(h3);

    const body = document.createElement('div');
    body.className = 'ck-file-drop-dialog-body';
    const p1 = document.createElement('p');
    p1.textContent = Drupal.t('A file with this name already exists:');
    const strong = document.createElement('strong');
    strong.className = 'ck-file-drop-filename';
    strong.textContent = existingFilename;
    const p2 = document.createElement('p');
    p2.textContent = Drupal.t('What would you like to do?');
    body.appendChild(p1);
    body.appendChild(strong);
    body.appendChild(p2);

    const buttons = document.createElement('div');
    buttons.className = 'ck-file-drop-dialog-buttons';

    const replaceBtn = document.createElement('button');
    replaceBtn.type = 'button';
    replaceBtn.className = 'ck-file-drop-btn ck-file-drop-btn-replace';
    replaceBtn.textContent = Drupal.t('Replace existing file');
    replaceBtn.addEventListener('click', function () {
      overlay.remove();
      uploadFile(file, editable, uploadUrl, 'replace');
    });

    const renameBtn = document.createElement('button');
    renameBtn.type = 'button';
    renameBtn.className = 'ck-file-drop-btn ck-file-drop-btn-rename';
    renameBtn.textContent = Drupal.t('Keep both (add number)');
    renameBtn.addEventListener('click', function () {
      overlay.remove();
      uploadFile(file, editable, uploadUrl, 'rename');
    });

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'ck-file-drop-btn ck-file-drop-btn-cancel';
    cancelBtn.textContent = Drupal.t('Cancel');
    cancelBtn.addEventListener('click', function () {
      overlay.remove();
    });

    buttons.appendChild(replaceBtn);
    buttons.appendChild(renameBtn);
    buttons.appendChild(cancelBtn);

    dialog.appendChild(header);
    dialog.appendChild(body);
    dialog.appendChild(buttons);
    overlay.appendChild(dialog);
    document.body.appendChild(overlay);

    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) {
        overlay.remove();
      }
    });
  }

  function uploadFile(file, editable, uploadUrl, action) {
    editable.classList.remove('ck-file-drop-highlight');

    const formData = new FormData();
    formData.append('upload', file);
    formData.append('action', action || 'rename');

    fetch(uploadUrl, {
      method: 'POST',
      body: formData,
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        'X-CSRF-Token': (settings.ckeditorFileDrop && settings.ckeditorFileDrop.csrfToken) || ''
      }
    })
      .then(function (response) {
        return response.text().then(function (text) {
          try {
            return JSON.parse(text);
          } catch (e) {
            throw new Error('Invalid response from server');
          }
        });
      })
      .then(function (data) {
        if (data.error) {
          showNotification(Drupal.t('Upload failed: @err', { '@err': data.error }), true);
          return;
        }

        if (data.url) {
          const fileName = data.fileName || file.name;
          insertIntoEditor(editable, data.url, fileName, isImageFile(file));
        }
      })
      .catch(function (error) {
        showNotification(Drupal.t('Upload failed: @err', { '@err': error.message }), true);
      });
  }

  // CSS styles (Dark Glassmorphism aligned)
  const style = document.createElement('style');
  style.textContent = `
    .ck-file-drop-highlight {
      background-color: rgba(59, 130, 246, 0.12) !important;
      outline: 2px dashed #3b82f6 !important;
      outline-offset: -2px;
    }
    .ck-file-drop-loading {
      position: fixed;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%);
      background: rgba(24, 30, 44, 0.96);
      color: #fff;
      padding: 14px 24px;
      border-radius: 12px;
      border: 1px solid rgba(255, 255, 255, 0.14);
      box-shadow: 0 12px 32px rgba(0, 0, 0, 0.45);
      z-index: 10000;
      font-size: 14px;
    }
    .ck-image-size-panel {
      position: fixed;
      z-index: 10020;
      display: grid;
      gap: 8px;
      width: min(330px, calc(100vw - 16px));
      padding: 12px;
      border: 1px solid #cbd5e1;
      border-radius: 10px;
      color: #1e293b;
      background: #fff;
      box-shadow: 0 12px 32px rgba(15, 23, 42, 0.24);
      box-sizing: border-box;
    }
    .ck-image-size-panel > span {
      color: #64748b;
      font-size: 12px;
    }
    .ck-image-size-presets,
    .ck-image-size-custom {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }
    .ck-image-size-panel button,
    .ck-image-size-panel input {
      min-height: 36px;
      border: 1px solid #94a3b8;
      border-radius: 6px;
      box-sizing: border-box;
    }
    .ck-image-size-panel button {
      padding: 6px 10px;
      color: #1e293b;
      background: #f8fafc;
      cursor: pointer;
    }
    .ck-image-size-panel button:hover,
    .ck-image-size-panel button:focus-visible {
      color: #fff;
      border-color: #1d4ed8;
      background: #1d4ed8;
    }
    .ck-image-size-custom input {
      flex: 1 1 130px;
      min-width: 0;
      padding: 6px 9px;
    }
    .ck-file-drop-toast {
      position: fixed;
      bottom: 30px;
      left: 50%;
      transform: translateX(-50%) translateY(100px);
      background: rgba(24, 30, 44, 0.96);
      color: #fff;
      padding: 12px 24px;
      border-radius: 10px;
      border: 1px solid rgba(255, 255, 255, 0.15);
      box-shadow: 0 10px 30px rgba(0, 0, 0, 0.4);
      z-index: 10001;
      font-size: 14px;
      transition: transform 0.3s ease;
    }
    .ck-file-drop-toast.is-error {
      border-color: rgba(239, 68, 68, 0.5);
      color: #fca5a5;
    }
    .ck-file-drop-toast.show {
      transform: translateX(-50%) translateY(0);
    }
    .ck-file-drop-overlay {
      position: fixed;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: rgba(0, 0, 0, 0.7);
      backdrop-filter: blur(4px);
      display: flex;
      align-items: center;
      justify-content: center;
      z-index: 10000;
    }
    .ck-file-drop-dialog {
      background: #1e2433;
      color: #f3f4f6;
      border-radius: 16px;
      border: 1px solid rgba(255, 255, 255, 0.12);
      box-shadow: 0 20px 60px rgba(0, 0, 0, 0.55);
      max-width: 420px;
      width: 90%;
      overflow: hidden;
    }
    .ck-file-drop-dialog-header {
      background: rgba(255, 255, 255, 0.04);
      padding: 16px 22px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    }
    .ck-file-drop-dialog-header h3 {
      margin: 0;
      font-size: 17px;
      font-weight: 600;
      color: #fff;
    }
    .ck-file-drop-dialog-body {
      padding: 20px 22px;
    }
    .ck-file-drop-dialog-body p {
      margin: 0 0 10px;
      font-size: 14px;
      color: rgba(255, 255, 255, 0.8);
    }
    .ck-file-drop-filename {
      display: block;
      margin: 8px 0 14px;
      padding: 8px 12px;
      background: rgba(255, 255, 255, 0.06);
      border-radius: 6px;
      color: #93c5fd;
      word-break: break-all;
      font-size: 13px;
    }
    .ck-file-drop-dialog-buttons {
      padding: 16px 22px;
      background: rgba(0, 0, 0, 0.2);
      border-top: 1px solid rgba(255, 255, 255, 0.08);
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .ck-file-drop-btn {
      padding: 10px 16px;
      border: none;
      border-radius: 8px;
      cursor: pointer;
      font-size: 14px;
      font-weight: 500;
      transition: all 0.2s ease;
    }
    .ck-file-drop-btn-replace {
      background: rgba(239, 68, 68, 0.2);
      color: #fca5a5;
      border: 1px solid rgba(239, 68, 68, 0.4);
    }
    .ck-file-drop-btn-replace:hover {
      background: rgba(239, 68, 68, 0.35);
    }
    .ck-file-drop-btn-rename {
      background: #3b82f6;
      color: #fff;
    }
    .ck-file-drop-btn-rename:hover {
      background: #2563eb;
    }
    .ck-file-drop-btn-cancel {
      background: rgba(255, 255, 255, 0.08);
      color: rgba(255, 255, 255, 0.85);
    }
    .ck-file-drop-btn-cancel:hover {
      background: rgba(255, 255, 255, 0.14);
    }
  `;
  document.head.appendChild(style);

})(Drupal, once);
