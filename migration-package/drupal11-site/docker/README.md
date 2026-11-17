# ELN Mobile Site - Full Stack Docker

Complete deployment with Drupal, MariaDB, Whisper (speech-to-text), and Ollama (AI).

## Services

| Service | Port | Description |
|---------|------|-------------|
| Drupal | 8080 | Main web application |
| MariaDB | 3306 | Database |
| Whisper | 5000 | Speech-to-text (faster-whisper) |
| Ollama | 11434 | LLM inference |

---

## Quick Start

### 1. Export database from DDEV
```bash
cd ~/drupal11-site
ddev export-db --gzip=false -f docker/init-db/drupal.sql
```

### 2. Build and run
```bash
cd docker
docker compose up -d --build
```

### 3. Pull Ollama models (first time only)
```bash
./pull-ollama-models.sh
```

### 4. Access
- **Site:** http://localhost:8080
- **Whisper API:** http://localhost:5000/health
- **Ollama API:** http://localhost:11434/api/tags

---

## Ollama Models

The `pull-ollama-models.sh` script pulls:

| Model | Size | Purpose |
|-------|------|---------|
| llama3.1:8b | 4.9 GB | Main LLM for chatbot |
| gemma3:latest | 3.3 GB | Alternative LLM |
| nomic-embed-text | 274 MB | Text embeddings |
| bge-m3 | 1.2 GB | Multilingual embeddings |

For larger models (if you have GPU memory):
```bash
docker exec eln-ollama ollama pull llama3.1:70b
docker exec eln-ollama ollama pull gemma3:27b
```

---

## GPU Support

The docker-compose.yml includes NVIDIA GPU support for Ollama. If you don't have a GPU, remove the `deploy` section from the ollama service:

```yaml
  ollama:
    image: ollama/ollama:latest
    # Remove the deploy section for CPU-only
```

---

## Whisper Configuration

Set the model size via environment variable:

| Model | Size | Speed | Accuracy |
|-------|------|-------|----------|
| tiny | 75 MB | Fastest | Lower |
| base | 142 MB | Fast | Good |
| small | 466 MB | Medium | Better |
| medium | 1.5 GB | Slow | High |
| large-v3 | 3 GB | Slowest | Best |

Change in docker-compose.yml:
```yaml
  whisper:
    environment:
      - WHISPER_MODEL=medium
```

---

## Drupal Configuration

After deployment, update Drupal settings:

### Ollama Provider
```bash
docker exec eln-drupal ./vendor/bin/drush config:set ai_provider_ollama.settings host_name http://ollama -y
docker exec eln-drupal ./vendor/bin/drush config:set ai_provider_ollama.settings port 11434 -y
```

### Speech-to-Text (if using WebSocket)
Update `/admin/config/content/ckeditor-speech` to use `ws://whisper:5000/stream`

---

## Volume Mounts

| Volume | Purpose |
|--------|---------|
| db_data | MariaDB data |
| drupal_files | Uploaded files |
| whisper_models | Cached Whisper models |
| ollama_models | Ollama model files |

---

## Common Commands

```bash
# View logs
docker compose logs -f

# Enter Drupal container
docker compose exec drupal bash

# Clear Drupal cache
docker compose exec drupal ./vendor/bin/drush cr

# Restart a service
docker compose restart whisper

# Stop all
docker compose down

# Stop and remove volumes (⚠️ deletes data)
docker compose down -v
```

---

## Export for Transfer

```bash
# Save all images
docker save eln-drupal eln-whisper ollama/ollama | gzip > eln-full-stack.tar.gz

# Export volumes
docker run --rm -v eln_db_data:/data -v $(pwd):/backup alpine tar czf /backup/db_data.tar.gz /data
docker run --rm -v eln_ollama_models:/data -v $(pwd):/backup alpine tar czf /backup/ollama_models.tar.gz /data
```
