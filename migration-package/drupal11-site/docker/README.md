# AiELN Docker Deployment

This Compose project runs the AiELN application stack. The local LLM runtime is
intentionally maintained as a separate project in
[`llm-service`](../../../llm-service/README.md), so Drupal can run with either
local or remote model providers and the model runtime can be upgraded
independently.

## AiELN services

| Service | Port | Description |
| --- | --- | --- |
| Drupal | `8080` | AiELN web application |
| MariaDB | internal `3306` | Site database |
| Whisper | `127.0.0.1:5000` | Speech-to-text API |

## Start without a local LLM

Use this mode for OpenAI or another remote provider:

```bash
docker compose up -d --build
```

## Start with the separate local LLM

Start the model service first from the repository root:

```bash
cd llm-service
cp .env.example .env
docker compose up -d
docker compose exec ollama ollama pull llama3.1:8b
```

Then attach Drupal to its private Docker network:

```bash
cd ../migration-package/drupal11-site/docker
docker compose \
  -f docker-compose.yml \
  -f docker-compose.local-llm.yml \
  up -d --build
```

Configure the local endpoint at `/admin/config/ai/aieln-model-settings`:

```text
Host: http://llm-service
Port: 11434
```

The base stack does not depend on the local model service. If that service is
stopped, AiELN remains available and can be switched to a remote provider.

## Remote LLM providers

The same AiELN settings page supports:

- OpenAI through the native OpenAI provider;
- LiteLLM, vLLM, OpenRouter, and other OpenAI-compatible endpoints through the
  LiteLLM provider;
- encrypted API Key selection through Drupal Key storage;
- endpoint and model discovery tests before activation.

## Whisper configuration

The default model is `small`. Change `WHISPER_MODEL` in `docker-compose.yml` to
`tiny`, `base`, `medium`, or `large-v3` according to available resources.

## Persistent volumes

| Volume | Purpose |
| --- | --- |
| `db_data` | MariaDB data |
| `drupal_files` | User uploads |
| `drupal_secrets` | API Key encryption master key |
| `whisper_models` | Whisper model cache |

Ollama models are not stored in this project. They remain in the independent
`aieln-llm-models` volume managed by `llm-service`.

## Common commands

```bash
docker compose ps
docker compose logs -f
docker compose exec drupal ./vendor/bin/drush cr
docker compose exec drupal ./vendor/bin/drush cron
docker compose restart drupal
docker compose down
```

Do not run `docker compose down -v` without verified backups; it deletes the
volumes owned by the current Compose project.

See the repository root [README](../../../README.md) for installation,
database restoration, API Key recovery, updates, and troubleshooting.
