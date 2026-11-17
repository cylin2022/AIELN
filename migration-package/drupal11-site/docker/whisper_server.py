#!/usr/bin/env python3
"""
Local Whisper Speech-to-Text Server
Uses faster-whisper for efficient local transcription.
Converts Simplified Chinese to Traditional Chinese.
Supports both batch transcription and real-time streaming via WebSocket.
"""

import os
import io
import tempfile
import threading
import queue
import time
import numpy as np
from flask import Flask, request, jsonify
from flask_cors import CORS
from flask_sock import Sock
from faster_whisper import WhisperModel

# Import OpenCC for Simplified to Traditional Chinese conversion
try:
    from opencc import OpenCC
    cc = OpenCC('s2t')  # Simplified to Traditional
    HAS_OPENCC = True
except ImportError:
    HAS_OPENCC = False
    cc = None

app = Flask(__name__)
CORS(app)
sock = Sock(app)

model = None
MODEL_SIZE = os.environ.get("WHISPER_MODEL", "base")
DEVICE = os.environ.get("WHISPER_DEVICE", "auto")
COMPUTE_TYPE = os.environ.get("WHISPER_COMPUTE_TYPE", "default")

def get_model():
    global model
    if model is None:
        device = DEVICE
        if device == "auto":
            try:
                import torch
                device = "cuda" if torch.cuda.is_available() else "cpu"
            except Exception:
                device = "cpu"
        
        compute_type = COMPUTE_TYPE
        if compute_type == "default":
            compute_type = "float16" if device == "cuda" else "int8"

        print(f"Loading Whisper model: {MODEL_SIZE} on {device} ({compute_type})")
        model = WhisperModel(MODEL_SIZE, device=device, compute_type=compute_type)
        print(f"Model {MODEL_SIZE} loaded successfully on {device}")
        if HAS_OPENCC:
            print("OpenCC loaded - will convert Chinese to Traditional")
    return model

@app.route('/health', methods=['GET'])
def health():
    return jsonify({
        "status": "ok", 
        "model": MODEL_SIZE,
        "traditional_chinese": HAS_OPENCC
    })

@app.route('/transcribe', methods=['POST'])
def transcribe():
    if 'audio' not in request.files:
        return jsonify({"error": "No audio file provided"}), 400
    
    audio_file = request.files['audio']
    language = request.form.get('language', None)
    task = request.form.get('task', 'transcribe')
    
    with tempfile.NamedTemporaryFile(delete=False, suffix='.webm') as tmp:
        audio_file.save(tmp.name)
        tmp_path = tmp.name
    
    try:
        whisper_model = get_model()
        
        segments, info = whisper_model.transcribe(
            tmp_path,
            language=language,
            task=task,
            beam_size=5,
            vad_filter=True,
        )
        
        full_text = ""
        segment_list = []
        for segment in segments:
            full_text += segment.text
            segment_list.append({
                "start": segment.start,
                "end": segment.end,
                "text": segment.text
            })
        
        # Convert Simplified Chinese to Traditional Chinese
        if HAS_OPENCC and info.language == 'zh':
            full_text = cc.convert(full_text)
            for seg in segment_list:
                seg['text'] = cc.convert(seg['text'])
        
        return jsonify({
            "text": full_text.strip(),
            "language": info.language,
            "language_probability": info.language_probability,
            "segments": segment_list,
            "converted_to_traditional": HAS_OPENCC and info.language == 'zh'
        })
        
    except Exception as e:
        return jsonify({"error": str(e)}), 500
    finally:
        if os.path.exists(tmp_path):
            os.unlink(tmp_path)

@app.route('/models', methods=['GET'])
def list_models():
    return jsonify({
        "current": MODEL_SIZE,
        "available": ["tiny", "base", "small", "medium", "large-v3"],
        "note": "Set WHISPER_MODEL env var to change model",
        "streaming": "Connect to /stream WebSocket endpoint for real-time transcription"
    })


class StreamingTranscriber:
    """
    Handles progressive audio transcription with sliding window.
    Transcribes periodically to provide real-time-like feedback.
    """
    
    def __init__(self, whisper_model, language=None, min_chunk_duration=2.0):
        self.whisper_model = whisper_model
        self.language = language
        self.min_chunk_duration = min_chunk_duration  # Seconds between transcriptions
        self.sample_rate = 16000
        self.audio_buffer = np.array([], dtype=np.float32)
        self.last_transcribe_time = time.time()
        self.last_text = ""
        self.confirmed_text = ""  # Text we're confident about
        
    def add_audio_chunk(self, audio_bytes):
        """Add audio chunk to buffer. Expects raw PCM float32 audio at 16kHz."""
        try:
            chunk = np.frombuffer(audio_bytes, dtype=np.float32)
            if len(chunk) > 0:
                self.audio_buffer = np.concatenate([self.audio_buffer, chunk])
        except Exception as e:
            print(f"Error adding audio chunk: {e}")
        
    def get_buffer_duration(self):
        """Get duration of buffered audio in seconds."""
        return len(self.audio_buffer) / self.sample_rate
    
    def should_transcribe(self):
        """Check if enough time has passed to transcribe again."""
        elapsed = time.time() - self.last_transcribe_time
        duration = self.get_buffer_duration()
        # Transcribe if we have at least 1 second of audio and enough time has passed
        return duration >= 1.0 and elapsed >= self.min_chunk_duration
    
    def transcribe_buffer(self, is_final=False):
        """Transcribe the current buffer and return text."""
        duration = self.get_buffer_duration()
        
        if duration < 0.5:  # Need at least 0.5 seconds of audio
            return None
            
        # Only transcribe periodically unless it's final
        if not is_final and not self.should_transcribe():
            return None
        
        self.last_transcribe_time = time.time()
        
        try:
            # Direct in-memory transcription with faster-whisper (avoids disk I/O)
            segments, info = self.whisper_model.transcribe(
                self.audio_buffer,
                language=self.language,
                beam_size=1 if not is_final else 3,  # Fast beam for partials
                vad_filter=True,
                without_timestamps=True,
                condition_on_previous_text=False,
            )
            
            full_text = "".join(segment.text for segment in segments)
            
            # Convert to Traditional Chinese if applicable
            if HAS_OPENCC and info.language == 'zh':
                full_text = cc.convert(full_text)
            
            new_text = full_text.strip()
            self.last_text = new_text

            # Sliding window optimization: if buffer exceeds 20 seconds during streaming,
            # retain the last 8 seconds of audio context to prevent quadratic latency growth
            if not is_final and duration > 20.0:
                cutoff_samples = int((duration - 8.0) * self.sample_rate)
                self.audio_buffer = self.audio_buffer[cutoff_samples:]
            
            return {
                "text": new_text,
                "language": info.language,
                "is_final": is_final,
                "buffer_duration": duration
            }
            
        except Exception as e:
            print(f"Transcription error: {e}")
            return {"error": str(e)}
    
    def clear(self):
        """Clear the audio buffer."""
        self.audio_buffer = np.array([], dtype=np.float32)
        self.last_text = ""
        self.confirmed_text = ""
        self.last_transcribe_time = time.time()


@sock.route('/stream')
def stream_transcribe(ws):
    """
    WebSocket endpoint for streaming transcription.
    
    Client sends:
    - Binary audio data (raw PCM float32 at 16kHz mono)
    - JSON message {"type": "config", "language": "zh", "chunk_duration": 2.0}
    - JSON message {"type": "end"} to signal end of stream
    
    Server sends:
    - JSON {"type": "partial", "text": "...", "language": "..."} for interim results
    - JSON {"type": "final", "text": "..."} when stream ends
    """
    import json
    
    whisper_model = get_model()
    transcriber = StreamingTranscriber(whisper_model, min_chunk_duration=2.0)
    
    print("WebSocket client connected for streaming")
    
    try:
        while True:
            message = ws.receive(timeout=0.1)  # Non-blocking receive
            
            if message is None:
                # Check if we should do periodic transcription even without new audio
                result = transcriber.transcribe_buffer(is_final=False)
                if result and "text" in result and result["text"]:
                    ws.send(json.dumps({
                        "type": "partial",
                        "text": result["text"],
                        "language": result.get("language", "unknown"),
                        "buffer_duration": result.get("buffer_duration", 0)
                    }))
                continue
                
            # Check if it's a text message (JSON command)
            if isinstance(message, str):
                try:
                    cmd = json.loads(message)
                    if cmd.get("type") == "config":
                        transcriber.language = cmd.get("language")
                        transcriber.min_chunk_duration = float(cmd.get("chunk_duration", 2.0))
                        ws.send(json.dumps({
                            "type": "config_ack", 
                            "language": transcriber.language,
                            "chunk_duration": transcriber.min_chunk_duration
                        }))
                        print(f"Configured: language={transcriber.language}, chunk_duration={transcriber.min_chunk_duration}")
                    elif cmd.get("type") == "end":
                        # Final transcription
                        result = transcriber.transcribe_buffer(is_final=True)
                        if result and "text" in result:
                            ws.send(json.dumps({
                                "type": "final",
                                "text": result["text"],
                                "language": result.get("language", "unknown")
                            }))
                        transcriber.clear()
                        break
                    elif cmd.get("type") == "clear":
                        transcriber.clear()
                        ws.send(json.dumps({"type": "cleared"}))
                except json.JSONDecodeError:
                    pass
            else:
                # Binary audio data
                transcriber.add_audio_chunk(message)
                
                # Try to transcribe if enough time has passed
                result = transcriber.transcribe_buffer(is_final=False)
                if result and "text" in result and result["text"]:
                    ws.send(json.dumps({
                        "type": "partial",
                        "text": result["text"],
                        "language": result.get("language", "unknown"),
                        "buffer_duration": result.get("buffer_duration", 0)
                    }))
                    
    except Exception as e:
        print(f"WebSocket error: {e}")
        try:
            ws.send(json.dumps({"type": "error", "message": str(e)}))
        except:
            pass
    finally:
        print("WebSocket client disconnected")


# Preload model when running with Gunicorn
def on_starting(server):
    """Gunicorn hook to preload the model."""
    print("Preloading Whisper model for Gunicorn...")
    get_model()
    print("Model preloaded!")


# Preload for direct run and gunicorn
print("Starting Whisper server...")
get_model()
print("Server ready!")


if __name__ == '__main__':
    app.run(host='0.0.0.0', port=5000, debug=False)
