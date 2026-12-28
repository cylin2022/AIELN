/**
 * @file
 * CKEditor 5 Speech to Text functionality.
 *
 * Supports multiple backends:
 * - local_whisper: Streaming transcription via WebSocket to local Whisper server
 * - browser_whisper: Browser-based Whisper using Transformers.js
 * - web_speech_api: Browser native speech recognition
 */

(function (Drupal, drupalSettings, once) {
  'use strict';

  const initializedEditors = new WeakSet();
  const settings = drupalSettings.ckeditorSpeech || {};
  
  // Settings from Drupal config
  const BACKEND = settings.backend || 'local_whisper';
  const WHISPER_SERVER = settings.whisperServer || 'http://localhost:5000';
  const WHISPER_WS_URL = settings.whisperWsUrl || 'ws://localhost:5000/stream';
  const STREAMING_ENABLED = settings.streamingEnabled !== false;
  const STREAMING_CHUNK_DURATION = settings.streamingChunkDuration || 1.5;
  const WHISPER_MODEL = settings.whisperModel || 'Xenova/whisper-tiny';
  const UI_LANG_MAP = { 'ja': 'ja', 'en': 'en', 'zh-hant': 'zh', 'zh-hans': 'zh' };
  const DEFAULT_LANGUAGE = UI_LANG_MAP[settings.language] || settings.defaultLanguage || 'zh';
  const CONVERT_TO_TRADITIONAL = settings.convertToTraditional !== false;
  const SHOW_BACKEND_SELECTOR = settings.showBackendSelector || false;

  // Language mapping
  const LANGUAGES = {
    'zh': { display: '繁', title: '繁體中文' },
    'en': { display: 'EN', title: 'English' },
    'ja': { display: '日', title: '日本語' },
    'ko': { display: '한', title: '한국어' },
    'auto': { display: 'A', title: 'Auto-detect' }
  };

  /**
   * Base STT Handler class.
   */
  class STTHandler {
    constructor(editable, callbacks) {
      this.editable = editable;
      this.callbacks = callbacks;
      this.isRecording = false;
      this.language = DEFAULT_LANGUAGE;
    }

    async start() { throw new Error('Not implemented'); }
    stop() { throw new Error('Not implemented'); }
    setLanguage(lang) { this.language = lang; }
  }

  /**
   * Local Whisper Server with Progressive HTTP Transcription.
   * Sends audio for transcription every few seconds while recording.
   * Auto-commits text after silence and continues recording.
   */
  class LocalWhisperHandler extends STTHandler {
    constructor(editable, callbacks) {
      super(editable, callbacks);
      this.mediaRecorder = null;
      this.stream = null;
      this.audioChunks = [];
      this.transcribeInterval = null;
      this.lastTranscribedText = '';
      this.previousText = '';  // Text that hasn't changed
      this.isTranscribing = false;
      this.silenceCount = 0;  // Count of intervals with same text (silence detection)
      this.SILENCE_THRESHOLD = 2;  // Commit after 2 intervals (~4 sec) of no change
      this.isRestarting = false;  // Flag to pause transcription during MediaRecorder restart
    }

    async start() {
      try {
        this.stream = await navigator.mediaDevices.getUserMedia({ 
          audio: {
            echoCancellation: true,
            noiseSuppression: true
          }
        });

        this.audioChunks = [];
        this.lastTranscribedText = '';
        this.previousText = '';
        this.silenceCount = 0;
        
        this.mediaRecorder = new MediaRecorder(this.stream, {
          mimeType: 'audio/webm;codecs=opus'
        });

        this.mediaRecorder.ondataavailable = (event) => {
          if (event.data.size > 0) {
            this.audioChunks.push(event.data);
          }
        };

        // Start recording with small timeslices for more frequent data
        this.mediaRecorder.start(500);
        this.isRecording = true;
        this.callbacks.onStart();

        // Set up periodic transcription if streaming enabled
        if (STREAMING_ENABLED) {
          const intervalMs = STREAMING_CHUNK_DURATION * 1000;
          this.transcribeInterval = setInterval(() => {
            this.transcribeCurrentBuffer(false);
          }, intervalMs);
        }

      } catch (error) {
        this.callbacks.onError(Drupal.t('Microphone access denied: !err', { '!err': error.message }));
      }
    }

    async transcribeCurrentBuffer(isFinal) {
      // Skip if already transcribing or restarting MediaRecorder
      if (this.isTranscribing || this.isRestarting) {
        return;
      }

      // If no audio chunks yet, show listening status (but don't skip for final)
      if (this.audioChunks.length === 0) {
        if (!isFinal && this.isRecording) {
          this.callbacks.onStatus(Drupal.t('🎤 Listening...'));
        }
        return;
      }

      // Need at least 4 chunks (~2 seconds) for reliable transcription
      if (!isFinal && this.audioChunks.length < 4) {
        this.callbacks.onStatus(Drupal.t('🎤 Recording...'));
        return;
      }

      this.isTranscribing = true;

      try {
        // Create blob from current chunks
        const audioBlob = new Blob(this.audioChunks, { type: 'audio/webm' });
        
        // Skip if audio is too small
        if (audioBlob.size < 1000) {
          this.isTranscribing = false;
          return;
        }

        const formData = new FormData();
        formData.append('audio', audioBlob, 'recording.webm');
        if (this.language !== 'auto') {
          formData.append('language', this.language);
        }

        const response = await fetch(WHISPER_SERVER + '/transcribe', {
          method: 'POST',
          body: formData,
        });

        if (!response.ok) {
          const errorText = await response.text();
          console.error('Server error:', response.status, errorText);
          throw new Error('Transcription failed: ' + response.status);
        }

        const result = await response.json();

        if (result.error) {
          throw new Error(result.error);
        }

        const text = result.text ? result.text.trim() : '';

        if (text) {
          if (isFinal) {
            // Final result - insert text
            this.callbacks.onFinalResult(text);
            this.resetBuffer();
          } else {
            // Check if text changed from last time
            if (text === this.lastTranscribedText) {
              this.silenceCount++;
              
              // Auto-commit after silence threshold
              if (this.silenceCount >= this.SILENCE_THRESHOLD && text.length > 0) {
                this.callbacks.onFinalResult(text);
                this.resetBuffer();
                // Show that we're still recording after auto-save
                this.callbacks.onStatus(Drupal.t('🎤 Auto-saved! Still recording...'), 2000);
                // Ensure isTranscribing is reset before returning
                this.isTranscribing = false;
                return;
              }
            } else {
              // Text changed, reset silence counter
              this.silenceCount = 0;
            }
            
            this.lastTranscribedText = text;
            // Show partial result with longer display
            this.callbacks.onPartialResult(text);
          }
        } else if (isFinal) {
          this.callbacks.onStatus(Drupal.t('No speech detected'), 2000);
        } else if (this.audioChunks.length > 0) {
          // No text detected but we have audio - still recording
          this.callbacks.onStatus(Drupal.t('🎤 Listening...'));
        }

      } catch (error) {
        console.error('Transcription error:', error);
        if (isFinal) {
          this.callbacks.onError(Drupal.t('Transcription error: !err', { '!err': error.message }));
        }
      } finally {
        this.isTranscribing = false;
      }
    }

    resetBuffer() {
      // Clear buffer for new recording segment
      this.lastTranscribedText = '';
      this.previousText = '';
      this.silenceCount = 0;
      this.isRestarting = true;  // Pause transcription during restart
      
      // Restart MediaRecorder to get fresh WebM header
      // (WebM chunks without header are invalid)
      if (this.mediaRecorder && this.stream && this.isRecording) {
        const self = this;
        
        // IMPORTANT: Detach old handler BEFORE stopping to prevent stale data
        // (stopping triggers ondataavailable with remaining audio that has no header)
        this.mediaRecorder.ondataavailable = null;
        
        // Now clear the chunks (after detaching handler)
        this.audioChunks = [];
        
        // Stop current recorder
        if (this.mediaRecorder.state === 'recording') {
          this.mediaRecorder.stop();
        }
        
        // Restart after a brief pause
        setTimeout(function() {
          if (self.stream && self.stream.active && self.isRecording) {
            try {
              self.mediaRecorder = new MediaRecorder(self.stream, {
                mimeType: 'audio/webm;codecs=opus'
              });
              self.mediaRecorder.ondataavailable = function(event) {
                if (event.data.size > 0) {
                  self.audioChunks.push(event.data);
                }
              };
              self.mediaRecorder.start(500);
              self.callbacks.onStatus(Drupal.t('🎤 Recording...'));
              // Resume transcription after MediaRecorder is stable
              setTimeout(function() {
                self.isRestarting = false;
              }, 500);
            } catch (e) {
              self.isRestarting = false;
            }
          } else {
            self.isRestarting = false;
          }
        }, 300);
      } else {
        this.audioChunks = [];
        this.isRestarting = false;
      }
    }

    async stop() {
      // Stop the periodic transcription
      if (this.transcribeInterval) {
        clearInterval(this.transcribeInterval);
        this.transcribeInterval = null;
      }

      // Stop recording
      if (this.mediaRecorder && this.mediaRecorder.state !== 'inactive') {
        this.mediaRecorder.stop();
      }

      // Wait a moment for final data
      await new Promise(resolve => setTimeout(resolve, 300));

      // Do final transcription if there's remaining audio
      if (this.audioChunks.length > 0) {
        await this.transcribeCurrentBuffer(true);
      }

      // Cleanup
      if (this.stream) {
        this.stream.getTracks().forEach(track => track.stop());
      }

      this.isRecording = false;
      this.callbacks.onStop();
    }

    static async checkHealth() {
      try {
        const response = await fetch(WHISPER_SERVER + '/health');
        const data = await response.json();
        return { available: true, model: data.model };
      } catch {
        return { available: false };
      }
    }
  }

  /**
   * Web Speech API Handler.
   */
  class WebSpeechHandler extends STTHandler {
    constructor(editable, callbacks) {
      super(editable, callbacks);
      this.recognition = null;
    }

    async start() {
      const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
      
      if (!SpeechRecognition) {
        this.callbacks.onError(Drupal.t('Web Speech API not supported in this browser'));
        return;
      }

      this.recognition = new SpeechRecognition();
      this.recognition.continuous = true;
      this.recognition.interimResults = true;
      this.recognition.lang = this.getLanguageCode();

      this.recognition.onresult = (event) => {
        let interimTranscript = '';
        let finalTranscript = '';

        for (let i = event.resultIndex; i < event.results.length; i++) {
          const transcript = event.results[i][0].transcript;
          if (event.results[i].isFinal) {
            finalTranscript += transcript;
          } else {
            interimTranscript += transcript;
          }
        }

        if (finalTranscript) {
          this.callbacks.onFinalResult(finalTranscript);
        } else if (interimTranscript) {
          this.callbacks.onPartialResult(interimTranscript);
        }
      };

      this.recognition.onerror = (event) => {
        this.callbacks.onError(Drupal.t('Speech recognition error: !err', { '!err': event.error }));
      };

      this.recognition.onend = () => {
        if (this.isRecording) {
          // Restart if still recording (continuous mode)
          this.recognition.start();
        }
      };

      this.recognition.start();
      this.isRecording = true;
      this.callbacks.onStart();
    }

    stop() {
      this.isRecording = false;
      if (this.recognition) {
        this.recognition.stop();
      }
      this.callbacks.onStop();
    }

    getLanguageCode() {
      const langMap = {
        'zh': 'zh-TW',
        'en': 'en-US',
        'ja': 'ja-JP',
        'ko': 'ko-KR',
        'auto': navigator.language
      };
      return langMap[this.language] || 'zh-TW';
    }

    static async checkHealth() {
      const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
      return { available: !!SpeechRecognition };
    }
  }

  /**
   * Browser Whisper Handler using Transformers.js
   */
  class BrowserWhisperHandler extends STTHandler {
    constructor(editable, callbacks) {
      super(editable, callbacks);
      this.mediaRecorder = null;
      this.audioChunks = [];
      this.stream = null;
      this.pipeline = null;
    }

    async start() {
      try {
        this.stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        
        this.audioChunks = [];
        this.mediaRecorder = new MediaRecorder(this.stream);

        this.mediaRecorder.ondataavailable = (event) => {
          if (event.data.size > 0) {
            this.audioChunks.push(event.data);
          }
        };

        this.mediaRecorder.onstop = async () => {
          await this.transcribe();
        };

        this.mediaRecorder.start(1000);
        this.isRecording = true;
        this.callbacks.onStart();
      } catch (error) {
        this.callbacks.onError(Drupal.t('Microphone access denied: !err', { '!err': error.message }));
      }
    }

    async transcribe() {
      if (this.audioChunks.length === 0) return;

      this.callbacks.onStatus(Drupal.t('🔄 Loading model...'));

      try {
        // Check if Transformers.js is loaded
        if (typeof Transformers === 'undefined' && typeof pipeline === 'undefined') {
          throw new Error('Transformers.js not loaded. Please enable browser_whisper backend.');
        }

        const pipelineFn = window.Transformers?.pipeline || window.pipeline;
        
        if (!this.pipeline) {
          this.callbacks.onStatus(Drupal.t('📥 Downloading Whisper model (first time only)...'));
          this.pipeline = await pipelineFn('automatic-speech-recognition', WHISPER_MODEL, {
            progress_callback: (progress) => {
              if (progress.status === 'downloading') {
                const pct = Math.round((progress.loaded / progress.total) * 100);
                this.callbacks.onStatus(Drupal.t('📥 Downloading: @pct%', { '@pct': pct }));
              }
            }
          });
        }

        this.callbacks.onStatus(Drupal.t('🔄 Transcribing...'));

        // Convert audio chunks to audio data
        const audioBlob = new Blob(this.audioChunks, { type: 'audio/webm' });
        const arrayBuffer = await audioBlob.arrayBuffer();
        
        // Decode audio
        const audioContext = new (window.AudioContext || window.webkitAudioContext)();
        const audioBuffer = await audioContext.decodeAudioData(arrayBuffer);
        const audioData = audioBuffer.getChannelData(0);

        // Transcribe
        const result = await this.pipeline(audioData, {
          language: this.language === 'auto' ? null : this.language,
          task: 'transcribe',
        });

        if (result && result.text) {
          this.callbacks.onFinalResult(result.text.trim());
        } else {
          this.callbacks.onStatus(Drupal.t('No speech detected'));
        }

        audioContext.close();
      } catch (error) {
        console.error('Browser Whisper error:', error);
        this.callbacks.onError(Drupal.t('Transcription error: !err', { '!err': error.message }));
      }
    }

    stop() {
      if (this.mediaRecorder && this.mediaRecorder.state !== 'inactive') {
        this.mediaRecorder.stop();
      }
      if (this.stream) {
        this.stream.getTracks().forEach(track => track.stop());
      }
      this.isRecording = false;
      this.callbacks.onStop();
    }

    static async checkHealth() {
      const hasTransformers = typeof Transformers !== 'undefined' || typeof pipeline !== 'undefined';
      return { available: hasTransformers, model: WHISPER_MODEL };
    }
  }

  /**
   * Get the appropriate handler based on backend setting.
   */
  function getHandler(backend, editable, callbacks) {
    switch (backend) {
      case 'browser_whisper':
        return new BrowserWhisperHandler(editable, callbacks);
      case 'web_speech_api':
        return new WebSpeechHandler(editable, callbacks);
      case 'local_whisper':
      default:
        return new LocalWhisperHandler(editable, callbacks);
    }
  }

  /**
   * Initialize Speech to Text for a CKEditor instance.
   */
  function initSpeechToText(ckEditorWrapper) {
    if (initializedEditors.has(ckEditorWrapper)) {
      return;
    }
    if (ckEditorWrapper.querySelector('.ck-speech-button')) {
      return;
    }

    const editable = ckEditorWrapper.querySelector('.ck-editor__editable');
    
    if (!editable) {
      return;
    }

    initializedEditors.add(ckEditorWrapper);

    // Create UI elements
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'ck-speech-button';
    button.textContent = '🎤';
    button.title = Drupal.t('Click to start voice input');

    const langButton = document.createElement('button');
    langButton.type = 'button';
    langButton.className = 'ck-speech-lang-button';
    langButton.textContent = LANGUAGES[DEFAULT_LANGUAGE]?.display || '繁';
    langButton.title = Drupal.t('Switch language (current: @lang)', { '@lang': LANGUAGES[DEFAULT_LANGUAGE]?.title || '繁體中文' });
    
    const status = document.createElement('div');
    status.className = 'ck-speech-status';
    
    ckEditorWrapper.style.position = 'relative';
    ckEditorWrapper.appendChild(button);
    ckEditorWrapper.appendChild(langButton);
    ckEditorWrapper.appendChild(status);

    let currentLang = DEFAULT_LANGUAGE;
    let currentBackend = BACKEND;
    let handler = null;
    let partialText = '';

    // Callbacks for handler
    const callbacks = {
      onStart: () => {
        button.classList.add('listening');
        button.textContent = '⏹️';
        showStatus(Drupal.t('🎤 Recording... (click to stop)'));
        editable.focus();
      },
      onStop: () => {
        button.classList.remove('listening');
        button.textContent = '🎤';
        hideStatus();
      },
      onPartialResult: (text) => {
        partialText = text;
        // Show partial text - stays visible until next update (no timeout)
        showStatus('🎤 ' + text);
      },
      onFinalResult: (text) => {
        if (text && text.trim()) {
          editable.focus();
          insertText(text.trim());
          showStatus(Drupal.t('✓ Inserted: !text', { '!text': text.substring(0, 25) + (text.length > 25 ? '...' : '') }), 3000);
        }
        partialText = '';
      },
      onStatus: (message, duration) => {
        showStatus(message, duration);
      },
      onError: (message) => {
        showStatus('❌ ' + message, 3000);
        button.classList.remove('listening');
        button.textContent = '🎤';
      }
    };

    function getEditor() {
      if (!Drupal.CKEditor5Instances) {
        return null;
      }

      const ckEditorIdEl = ckEditorWrapper.querySelector('[data-ckeditor5-id]');
      if (ckEditorIdEl) {
        const ckEditorId = ckEditorIdEl.getAttribute('data-ckeditor5-id');
        const editor = Drupal.CKEditor5Instances.get(ckEditorId);
        if (editor) {
          return editor;
        }
      }
      
      for (const [id, editor] of Drupal.CKEditor5Instances) {
        if (editor && editor.ui && editor.ui.view && editor.ui.view.editable) {
          const editableEl = editor.ui.view.editable.element;
          if (ckEditorWrapper.contains(editableEl)) {
            return editor;
          }
        }
      }
      
      return null;
    }

    function insertText(text) {
      const editor = getEditor();
      
      if (!editor) {
        editable.focus();
        document.execCommand('insertText', false, text);
        return;
      }

      try {
        editor.model.change(writer => {
          const root = editor.model.document.getRoot();
          const selection = editor.model.document.selection;
          let position = selection.getFirstPosition();
          
          if (position) {
            const parent = position.parent;
            if (parent === root) {
              const lastChild = root.getChild(root.childCount - 1);
              if (lastChild && lastChild.is('element', 'paragraph')) {
                position = writer.createPositionAt(lastChild, 'end');
              } else {
                const paragraph = writer.createElement('paragraph');
                writer.append(paragraph, root);
                position = writer.createPositionAt(paragraph, 'end');
              }
            }
            writer.insertText(text, position);
            // Move cursor to end of inserted text
            const newPosition = position.getShiftedBy(text.length);
            writer.setSelection(newPosition);
          } else {
            const lastChild = root.getChild(root.childCount - 1);
            
            if (lastChild && lastChild.is('element', 'paragraph')) {
              const endOfParagraph = writer.createPositionAt(lastChild, 'end');
              writer.insertText(text, endOfParagraph);
              // Move cursor to end of inserted text
              const newPosition = endOfParagraph.getShiftedBy(text.length);
              writer.setSelection(newPosition);
            } else {
              const paragraph = writer.createElement('paragraph');
              writer.append(paragraph, root);
              writer.insertText(text, paragraph);
              // Move cursor to end of inserted text
              const endPosition = writer.createPositionAt(paragraph, 'end');
              writer.setSelection(endPosition);
            }
          }
        });
      } catch (e) {
        editable.focus();
        document.execCommand('insertText', false, text);
      }
    }

    function showStatus(message, duration) {
      status.textContent = message;
      status.classList.add('visible');
      
      if (duration) {
        setTimeout(function() {
          status.classList.remove('visible');
        }, duration);
      }
    }

    function hideStatus() {
      status.classList.remove('visible');
    }

    // Main button click handler
    button.addEventListener('click', async function (e) {
      e.preventDefault();
      e.stopPropagation();
      
      if (handler && handler.isRecording) {
        handler.stop();
        handler = null;
      } else {
        handler = getHandler(currentBackend, editable, callbacks);
        handler.setLanguage(currentLang);
        await handler.start();
      }
    });

    // Language toggle
    const langKeys = Object.keys(LANGUAGES);
    langButton.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      
      const currentIndex = langKeys.indexOf(currentLang);
      const nextIndex = (currentIndex + 1) % langKeys.length;
      currentLang = langKeys[nextIndex];
      
      const langInfo = LANGUAGES[currentLang];
      langButton.textContent = langInfo.display;
      langButton.title = Drupal.t('Switch language (current: @lang)', { '@lang': langInfo.title });
      button.title = Drupal.t('Click to start voice input (@lang)', { '@lang': langInfo.title });
      showStatus(Drupal.t('Language: @lang', { '@lang': langInfo.title }), 1500);
      
      if (handler) {
        handler.setLanguage(currentLang);
      }
    });

    // Check backend health
    async function checkBackendHealth() {
      let health;
      
      switch (currentBackend) {
        case 'local_whisper':
          health = await LocalWhisperHandler.checkHealth();
          if (health.available) {
            button.title = Drupal.t('Voice input ready (Whisper @model)', { '@model': health.model });
          } else {
            button.title = Drupal.t('Whisper server not available - click to try anyway');
          }
          break;
        case 'browser_whisper':
          health = await BrowserWhisperHandler.checkHealth();
          button.title = health.available ? 
            Drupal.t('Voice input ready (Browser Whisper)') : 
            Drupal.t('Loading Transformers.js...');
          break;
        case 'web_speech_api':
          health = await WebSpeechHandler.checkHealth();
          if (health.available) {
            button.title = Drupal.t('Voice input ready (Web Speech API)');
          } else {
            button.disabled = true;
            button.title = Drupal.t('Web Speech API not supported');
            button.textContent = '🎤❌';
          }
          break;
      }
    }

    checkBackendHealth();
  }

  // Drupal behavior
  Drupal.behaviors.ckeditorSpeech = {
    attach: function (context) {
      once('ckeditor-speech', '.ck-editor', context).forEach(function (wrapper) {
        initSpeechToText(wrapper);
      });

      setTimeout(function() {
        document.querySelectorAll('.ck-editor').forEach(function(wrapper) {
          initSpeechToText(wrapper);
        });
      }, 1000);
    }
  };

  // MutationObserver for dynamically added editors
  if (typeof MutationObserver !== 'undefined') {
    const observer = new MutationObserver(function(mutations) {
      mutations.forEach(function(mutation) {
        mutation.addedNodes.forEach(function(node) {
          if (node.nodeType === 1 && node.classList) {
            if (node.classList.contains('ck-editor')) {
              setTimeout(function() { initSpeechToText(node); }, 100);
            }
            const editors = node.querySelectorAll('.ck-editor');
            editors.forEach(function(ed) {
              setTimeout(function() { initSpeechToText(ed); }, 100);
            });
          }
        });
      });
    });

    if (document.body) {
      observer.observe(document.body, { childList: true, subtree: true });
    } else {
      document.addEventListener('DOMContentLoaded', function() {
        observer.observe(document.body, { childList: true, subtree: true });
      });
    }
  }

})(Drupal, drupalSettings, once);
