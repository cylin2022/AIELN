#!/bin/bash
# Pull required Ollama models after container starts

echo "Pulling Ollama models..."

# Wait for Ollama to be ready
until curl -s http://localhost:11434/api/tags > /dev/null 2>&1; do
    echo "Waiting for Ollama..."
    sleep 2
done

echo "Ollama is ready. Pulling models..."

# Main LLM models
ollama pull llama3.1:8b
ollama pull gemma3:latest

# Embedding models for vector search
ollama pull nomic-embed-text:latest
ollama pull bge-m3:latest

echo "Done! Models pulled:"
ollama list
