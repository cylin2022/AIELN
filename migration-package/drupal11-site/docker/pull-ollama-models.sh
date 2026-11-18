#!/bin/bash
# Compatibility helper for the independently managed AiELN LLM service.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
LLM_DIR="$(cd "$SCRIPT_DIR/../../../llm-service" && pwd)"

cd "$LLM_DIR"
docker compose up -d
docker compose exec ollama ollama pull llama3.1:8b
docker compose exec ollama ollama pull gemma3:latest
docker compose exec ollama ollama pull nomic-embed-text:latest
docker compose exec ollama ollama pull bge-m3:latest
docker compose exec ollama ollama list
