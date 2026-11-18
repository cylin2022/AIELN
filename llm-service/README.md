# AiELN Local LLM Service

This is an independent Ollama deployment that provides model inference to
AiELN over an internal Docker network. It has its own image lifecycle and model
volume, so upgrading or restarting it does not rebuild Drupal.

## Start (CPU)

```bash
cd llm-service
cp .env.example .env
docker compose up -d
```

## Start with NVIDIA GPU

NVIDIA Container Toolkit must already be installed:

```bash
docker compose -f docker-compose.yml -f docker-compose.gpu.yml up -d
```

## Install and manage models

```bash
docker compose exec ollama ollama pull llama3.1:8b
docker compose exec ollama ollama pull nomic-embed-text:latest
docker compose exec ollama ollama list
docker compose exec ollama ollama rm MODEL_NAME
```

Models are stored in the `aieln-llm-models` volume and survive container
replacement.

## Connect AiELN

Start AiELN with its optional network override:

```bash
cd ../migration-package/drupal11-site/docker
docker compose \
  -f docker-compose.yml \
  -f docker-compose.local-llm.yml \
  up -d --build
```

In the AiELN model settings page, set the local Ollama endpoint to:

```text
Host: http://llm-service
Port: 11434
```

The Ollama API is published to `127.0.0.1:11434` for host-side diagnostics,
but Drupal communicates through the private `aieln-llm` Docker network.

## Upgrade or roll back

For reproducible production deployments, replace `latest` in `.env` with an
explicit Ollama image tag.

```bash
docker compose pull
docker compose up -d
docker compose ps
docker compose logs --tail=200 ollama
```

To roll back, restore the earlier `OLLAMA_IMAGE` tag and run `pull` and `up -d`
again. Do not run `docker compose down -v` unless the model volume may be
deleted.

## Security

- The host port binds to `127.0.0.1` by default.
- Do not expose an unauthenticated Ollama API directly to a public network.
- Restrict access to the Docker host and the `aieln-llm` network.
- Remote or authenticated OpenAI-compatible services should be configured in
  AiELN through the LiteLLM Provider and encrypted Key storage.
