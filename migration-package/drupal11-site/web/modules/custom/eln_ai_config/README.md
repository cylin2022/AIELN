# AiELN AI Model Settings

This module provides one administration page for the model used by the live
AiELN Assistant:

`/admin/config/ai/aieln-model-settings`

It follows the same operational principles used by NetMedEx:

- provider and model are selected in one place;
- model options are loaded from the selected provider;
- an incompatible model is reset when the provider changes;
- Drupal's chat defaults and the active `agent` assistant are saved together;
- provider readiness can be tested without exposing credentials;
- API keys remain in encrypted server-side Key storage;
- OpenAI moderation is described and controlled explicitly;
- the active provider and model are shown in the Assistant header.

The same page also manages two independent connection types:

- **Local LLM — Ollama:** points Drupal to the separately deployed
  `llm-service` Docker project (normally `http://llm-service:11434`).
- **Remote OpenAI-compatible / LiteLLM:** stores the remote base URL and a
  reference to an encrypted Drupal Key, then verifies model discovery.

The model runtime remains outside Drupal. Restarting or upgrading the local LLM
service does not rebuild AiELN, and switching to a remote endpoint does not
require changing application code.

The page requires the `administer ai providers` permission.

