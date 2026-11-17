/**
 * @file
 * Browser-based Whisper using Transformers.js
 * 
 * This file is loaded when the browser_whisper backend is selected.
 * It provides the Transformers.js pipeline for speech recognition.
 */

(function (Drupal, drupalSettings) {
  'use strict';

  // Cache for the loaded pipeline
  let whisperPipeline = null;
  let isLoading = false;
  let loadPromise = null;

  const settings = drupalSettings.ckeditorSpeech || {};
  const WHISPER_MODEL = settings.whisperModel || 'Xenova/whisper-tiny';

  /**
   * Preload the Whisper model.
   */
  async function preloadWhisperModel(progressCallback) {
    if (whisperPipeline) {
      return whisperPipeline;
    }

    if (isLoading && loadPromise) {
      return loadPromise;
    }

    isLoading = true;

    loadPromise = new Promise(async (resolve, reject) => {
      try {
        // Wait for Transformers.js to be fully loaded
        if (typeof Transformers === 'undefined' && typeof pipeline === 'undefined') {
          // Wait a bit for the library to initialize
          await new Promise(r => setTimeout(r, 1000));
        }

        const pipelineFn = window.Transformers?.pipeline || window.pipeline;

        if (!pipelineFn) {
          throw new Error('Transformers.js not available');
        }

        console.log('Loading Whisper model:', WHISPER_MODEL);

        whisperPipeline = await pipelineFn('automatic-speech-recognition', WHISPER_MODEL, {
          progress_callback: (progress) => {
            if (progressCallback && progress.status === 'downloading') {
              const pct = Math.round((progress.loaded / progress.total) * 100);
              progressCallback(pct);
            }
            console.log('Model loading progress:', progress);
          }
        });

        console.log('Whisper model loaded successfully');
        isLoading = false;
        resolve(whisperPipeline);
      } catch (error) {
        console.error('Failed to load Whisper model:', error);
        isLoading = false;
        reject(error);
      }
    });

    return loadPromise;
  }

  /**
   * Transcribe audio data using the browser Whisper model.
   */
  async function transcribeAudio(audioData, language, progressCallback) {
    const pipeline = await preloadWhisperModel(progressCallback);

    const result = await pipeline(audioData, {
      language: language === 'auto' ? null : language,
      task: 'transcribe',
      chunk_length_s: 30,
      stride_length_s: 5,
    });

    return result;
  }

  /**
   * Convert audio blob to Float32Array for Whisper.
   */
  async function audioBlobToFloat32Array(audioBlob) {
    const arrayBuffer = await audioBlob.arrayBuffer();
    const audioContext = new (window.AudioContext || window.webkitAudioContext)();
    
    try {
      const audioBuffer = await audioContext.decodeAudioData(arrayBuffer);
      const audioData = audioBuffer.getChannelData(0);
      
      // Resample to 16kHz if necessary
      if (audioBuffer.sampleRate !== 16000) {
        const resampledData = resampleAudio(audioData, audioBuffer.sampleRate, 16000);
        audioContext.close();
        return resampledData;
      }
      
      audioContext.close();
      return audioData;
    } catch (error) {
      audioContext.close();
      throw error;
    }
  }

  /**
   * Simple audio resampling.
   */
  function resampleAudio(audioData, fromSampleRate, toSampleRate) {
    const ratio = fromSampleRate / toSampleRate;
    const newLength = Math.round(audioData.length / ratio);
    const result = new Float32Array(newLength);
    
    for (let i = 0; i < newLength; i++) {
      const srcIndex = i * ratio;
      const srcIndexFloor = Math.floor(srcIndex);
      const srcIndexCeil = Math.min(srcIndexFloor + 1, audioData.length - 1);
      const t = srcIndex - srcIndexFloor;
      
      result[i] = audioData[srcIndexFloor] * (1 - t) + audioData[srcIndexCeil] * t;
    }
    
    return result;
  }

  // Export functions for use by the main speech module
  Drupal.ckeditorSpeechBrowserWhisper = {
    preloadModel: preloadWhisperModel,
    transcribe: transcribeAudio,
    audioBlobToFloat32Array: audioBlobToFloat32Array,
    isModelLoaded: () => whisperPipeline !== null,
    getModelName: () => WHISPER_MODEL
  };

  // Optionally preload the model on page load
  if (settings.preloadModel) {
    document.addEventListener('DOMContentLoaded', () => {
      preloadWhisperModel((pct) => {
        console.log('Preloading Whisper model: ' + pct + '%');
      }).catch(console.error);
    });
  }

})(Drupal, drupalSettings);
