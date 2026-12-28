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


## Attended Composer updates

Administrators use Quick Setup → 系統更新 → 備份並選擇套件更新.
The batch verifies a database dump and a code/files archive in the private
`private/backups` directory before opening Automatic Updates package selection.
Drupal stages the selected updates, validates them, and asks the administrator
before applying them. Background/unattended updates remain disabled.

The installed workflow uses Automatic Updates 4.1 and Drupal's experimental
Package Manager. Requirements are Composer, rsync, PHP FFI, writable package
locations, and the included `sites/default/settings.web-updates.php` settings.
The container entrypoints include that file when present. Rebuilds run
`composer install` against the committed lock file and retain `patches/` and
`tuf/`; an existing installation also needs `drush pm:enable automatic_updates`.
The existing composer-patches plugin is explicitly trusted and patch failures
are fatal. TUF signature, hash, and size verification remain enabled.

Native installer routes are restricted to UID 1 or the `administrator` role,
including sites with other Drupal super-roles. A session-bound backup proof
expires after two hours; both backup files must still exist. Apply is also
blocked if an affected package contains read-only directories. Keep private
backups on persistent storage and copy them outside the container for recovery.

Verification on 2026-11-21: backup creation/integrity, role access, missing-backup
blocking, native sandbox creation, and the read-only apply guard passed. A real
sandbox update of Flag 5.2.1 → 5.2.2 was stopped before any live changes: the
Drupal repository's signed `drupal/history.json` length/hash differed from the
served content (1,195 versus 1,240 bytes). This is an upstream TUF metadata
problem, not permission to bypass validation. Package installation remains
blocked until consistent signed metadata is served. See the official
[infrastructure issue](https://git.drupalcode.org/project/infrastructure/-/work_items/3579174).
