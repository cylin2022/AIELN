# ELN Mobile Site - Developer Documentation

**Drupal Version:** 11.2.5  
**Site URL:** https://drupal11-site.ddev.site

## Development Environment

### Prerequisites
- Docker Desktop
- [DDEV](https://ddev.readthedocs.io/en/stable/) (v1.24+)

### Start Development Server
```bash
cd ~/drupal11-site
ddev start
ddev launch   # Opens browser to site
```

### Database Access
- **Host:** 127.0.0.1:32768 (check `ddev describe`)
- **User:** db
- **Password:** db
- **Database:** db

---

## Themes

- **Default Theme:** solo_subtheme (located in `web/themes/contrib/solo/solo_subtheme/`)
  - Custom CSS: sidebar menu, bookmark icons, user menu, emoji icons (635 lines)
  - Custom hooks: block suggestions, menu preprocessing
- **Admin Theme:** gin (with gin_toolbar, gin_login)

---

## Key Concepts

**Forum Access Control:** Uses `field_project_leader` and `field_members` on forum taxonomy terms. Users only see forums they're assigned to.

**File Upload Paths:** Admins → `public://admin/{username}`, others → `public://users/user{uid}`

**AI Chatbot:** RAG-based using vector search. Modified for performance (~2.5s vs 60s).

---

## Custom Modules

Located in `web/modules/custom/`

### bookmark

Lets users bookmark any page and organize them into folders.

**Key Files:**
- `bookmark.module`
  - Uses `hook_page_attachments()` to add JS and pass current page info
  - Uses `hook_theme()` to register bookmark page template
- `bookmark.install`
  - Creates 3 database tables: bookmark, bookmark_folder, bookmark_folder_mapping
- `src/Controller/BookmarkController.php`
  - JSON API endpoints: /bookmark/toggle, /bookmarks, /bookmark/folder/create, etc.
  - Integrates with Flag module for bookmark state storage

### card_view

Card grid layouts for content lists, especially forums.

**Key Files:**
- `card_view.module`
  - Uses `hook_theme_registry_alter()` to override forum templates
  - Uses `hook_preprocess_forums()` to prepare card data
  - Auto-grabs images from field_image, field_thumbnail, field_cover
- `src/Plugin/views/style/CardGrid.php`
  - Views style plugin for responsive grid layout
  - Configurable column count (auto/2/3/4/5)
- `src/Plugin/views/row/CardRow.php`
  - Views row plugin for card display
  - Options for image, summary, author, comment count

### ckeditor_file_drop

Drag-drop ANY file type into CKEditor 5, not just images.

**Key Files:**
- `ckeditor_file_drop.module`
  - Uses `hook_page_attachments()` to attach JS for drop events
- `src/Controller/FileUploadController.php`
  - Endpoint: `/ckeditor-file-drop/upload`
  - Saves to `public://admin/{username}` for admins
  - Saves to `public://users/user{uid}` for regular users
  - Handles filename conflicts (replace or rename)
  - Supports pdf, doc, xls, ppt, zip, mp3, mp4, and more

### ckeditor_speech

Speech-to-text in CKEditor 5 with multiple backends.

**Key Files:**
- `ckeditor_speech.module`
  - Uses `hook_page_attachments()` to attach JS and settings
- `src/Form/CkeditorSpeechSettingsForm.php`
  - Config page at `/admin/config/content/ckeditor-speech`
  - Backend options: Local Whisper Server (WebSocket), Browser Whisper (Transformers.js), Web Speech API
  - Settings for model, language, streaming, simplified-to-traditional Chinese

### forum_access_control

Access control for forums using project leader and members fields.

**Key Files:**
- `forum_access_control.module` (627 lines)
  - Uses `hook_taxonomy_term_access()` to control forum term access
  - Uses `hook_node_access()` to control forum node access
  - Uses `hook_form_user_form_alter()` to add forum permission checkboxes to user edit
  - Uses `hook_taxonomy_term_presave()` to propagate permissions to children
  - Uses `hook_taxonomy_term_insert()` to inherit from parent forums
  - Checks `field_project_leader` and `field_members` on taxonomy terms
  - Permission inheritance: parent → children, ancestors → new child

### private_message_enhance

Replaces PM recipient autocomplete with checkboxes.

**Key Files:**
- `private_message_enhance.module`
  - Uses `hook_form_alter()` on `private_message_add_form`
  - Replaces `members` autocomplete with checkboxes
  - Only shows users with "use private messaging system" permission
  - Excludes current user, sorts alphabetically
  - Validates at least one recipient selected
  - Supports `?recipient={uid}` URL param for pre-selection

### role_upload_path

Moves uploaded files to correct IMCE folders based on role.

**Key Files:**
- `role_upload_path.module`
  - Uses `hook_file_presave()` to intercept file saves
  - Admins → `public://admin/{username}`
  - Others → `public://users/user{uid}`
  - Handles token patterns like `[user:name]`, `[user:uid]`
  - Handles generic paths: public://users/, public://uploads/, temporary://
  - Auto-creates target directory, uses EXISTS_RENAME for conflicts

### youtube_embed

Text filter converting YouTube URLs to embedded iframes.

**Key Files:**
- `src/Plugin/Filter/YoutubeEmbedFilter.php`
  - Filter type: TYPE_TRANSFORM_IRREVERSIBLE
  - Handles `<a>` tags with YouTube links
  - Handles youtu.be short URLs
  - Handles full youtube.com/watch URLs
  - Extracts 11-char video ID
  - Outputs responsive iframe (max-width:100%)
  - Configurable width (default 560) and height (default 315)

---

## ⚠️ Modified Contrib Modules

**WARNING:** These contrib modules have been directly modified. Updates via composer will overwrite these changes!

### ai_vdb_provider_mysql

**Location:** `web/modules/contrib/ai_vdb_provider_mysql/`

**Modified Files:**
- `src/Plugin/VdbProvider/MysqlProvider.php`
  - Lines 531-620: Complete rewrite of `vectorSearch()` method
  - Uses PHP-based cosine similarity instead of SQL for performance (~2.5s vs >60s for 22k vectors)
  - Lines 557-588: Commented-out access control filter using forum permissions
  - Lines 665-800: Enhanced content building with entity type/ID/URL at top
  - Custom skip list for "noisy fields" (uuid, vid, langcode, etc.)
  - Special handling for forum/taxonomy references
  - Truncation of text fields to 10000 chars
  - Lines 857-895: Custom `getAllowedForumIds()` method for forum access control

**Purpose:** Performance optimization for vector search and site-specific forum access control integration.

---

### ai_chatbot (submodule of drupal/ai)

**Location:** `web/modules/contrib/ai/modules/ai_chatbot/`

**Modified Files:**
- `src/EventSubscriber/AiAgentSystemPromptSubscriber.php`
  - Added static `$allowExternalKnowledge` flag
  - Added custom "CRITICAL OVERRIDE INSTRUCTION" prompts to override system behavior
  - Added `file_put_contents('php://stderr', ...)` DEBUG logging statements
  - Custom logic to enable "General Knowledge Mode" to bypass search/context limitations

- `src/Controller/DeepChatApi.php`
  - Added DEBUG logging statements
  - Added "Retry with General Knowledge" command handling
  - Added session storage for last question
  - Added special handling for `dummy_loading` messages
  - Integration with `AiAgentSystemPromptSubscriber::$allowExternalKnowledge`

**Purpose:** Adds a "Retry with General Knowledge" feature that allows users to bypass RAG/search results and get answers directly from the AI's training data.

**Recommendation:** Move this to a custom module using event subscribers, or create patches in composer.json for proper tracking.

---

## Contrib Modules - Enabled (Unmodified)

Located in `web/modules/contrib/`

### Administration
- admin_toolbar (3.5.3)
- admin_toolbar_tools (3.5.3)
- module_matrix (1.0.8)

### AI
- ai (1.0.0-beta15)
- ai_agents (1.0.0-beta15)
- ai_assistants_api (1.0.0-beta15)
- ai_automators (1.0.0-beta15)
- ai_chatbot (1.0.0-beta15)
- ai_content (1.0.0-beta15)
- ai_ckeditor (1.0.0-beta15)
- ai_log (1.0.0-beta15)
- ai_search (1.0.0-beta15)
- ai_provider_huggingface (1.0.0-alpha2)
- ai_provider_ollama (1.0.0-beta5)
- ai_provider_openai (1.0.0-beta9)
- ai_vdb_provider_mysql (1.0.0-alpha2)
- ai_vdb_provider_pinecone (1.0.0-beta3)

### Calendar
- fullcalendar (3.0.3)
- fullcalendar_legend (3.0.3)
- fullcalendar_view (5.2.5)

### Content/Fields
- diff (8.x-1.7)
- inline_entity_form (3.0.0-rc21)
- pathauto (8.x-1.14)
- token (8.x-1.16)

### Flags
- flag (5.0.3)
- flag_bookmark (5.0.3)
- flag_count (5.0.3)
- flag_follower (5.0.3)

### Forum
- forum (1.0.2)

### Group
- group (3.3.5)
- flexible_permissions (2.0.1)

### Media
- dropzonejs (8.x-2.11)
- dropzonejs_eb_widget (8.x-2.11)
- entity_browser (8.x-2.15)
- entity_browser_entity_form (8.x-2.15)
- imce (3.1.4)
- imce_field_widget (1.0.2)

### Message
- message (8.x-1.8)
- message_notify (8.x-1.5)

### Migration
- migrate_plus (6.0.8)
- migrate_source_csv (8.x-3.7)
- migrate_tools (6.1.2)

### Private Message
- private_message (3.0.7)
- private_message_notify (3.0.7)

### Search
- search_api (8.x-1.39)

### SEO
- metatag (2.2.0)

### Security
- key (8.x-1.20)

### Speech
- speech_to_text (1.0.0)

### UI/UX
- gin_login (2.1.3)
- gin_toolbar (3.0.2)
- multiselect_dropdown (1.2.4)
- select2 (2.0.0)

### Other
- ctools (4.2.0)
- entity (8.x-1.6)
- event (2.0.0-rc3)
- modeler_api (1.0.4)

---

## Summary

- Custom Modules: 8
- Modified Contrib: 2 (ai_vdb_provider_mysql, ai_chatbot)
- Contrib Modules: ~55

---

## Quick Reference

### Common Commands
```bash
ddev drush cr                     # Clear cache
ddev drush uli                    # Admin login link
ddev drush config:export          # Export config
ddev drush search-api:index       # Re-index search
ddev export-db > backup.sql.gz    # Database backup
ddev drush watchdog:show --count=50   # View logs
```

### Key Admin URLs
| Path | Purpose |
|------|---------|
| /admin/content | Content overview |
| /admin/structure/forum | Forum structure |
| /admin/config/content/ckeditor-speech | Speech settings |
| /admin/people | User management |
| /admin/config/media/imce | File browser |

### ⚠️ Before Updating Contrib
Backup modified files first:
- `web/modules/contrib/ai_vdb_provider_mysql/src/Plugin/VdbProvider/MysqlProvider.php`
- `web/modules/contrib/ai/modules/ai_chatbot/src/EventSubscriber/AiAgentSystemPromptSubscriber.php`
- `web/modules/contrib/ai/modules/ai_chatbot/src/Controller/DeepChatApi.php`

---

## File Structure

```
drupal11-site/
├── web/
│   ├── modules/custom/     # 8 custom modules
│   ├── modules/contrib/    # ~55 contrib modules
│   ├── themes/contrib/     # solo_subtheme, gin
│   └── sites/default/files/  # Uploaded files
├── vendor/                 # Composer dependencies
├── composer.json
├── docker/                 # Docker deployment files
└── .ddev/                  # DDEV config
```

---

## Docker Deployment

Located in `docker/` folder. Full stack with Drupal, MariaDB, Whisper, and Ollama.

### Services

| Service | Port | Description |
|---------|------|-------------|
| drupal | 8080 | Main web app (PHP 8.3 + nginx) |
| db | 3306 | MariaDB 10.11 |
| whisper | 5000 | Speech-to-text (faster-whisper) |
| ollama | 11434 | LLM inference (GPU supported) |

### Files

| File | Purpose |
|------|---------|
| Dockerfile | Drupal image |
| Dockerfile.whisper | Whisper server image |
| docker-compose.yml | Full stack config |
| whisper_server.py | Speech-to-text server |
| pull-ollama-models.sh | Download Ollama models |
| MIGRATION.md | Full migration guide |

### Quick Start

```bash
# Export database
ddev export-db --gzip=false -f docker/init-db/drupal.sql

# Build and run
cd docker
docker compose up -d --build

# Pull Ollama models (first time)
./pull-ollama-models.sh
```

Access: http://localhost:8080

---

## Migration Guide

### Option 1: DDEV Migration (Tested & Recommended)

This method has been tested and confirmed working.

#### On Source Server

```bash
# 1. Export database
cd ~/drupal11-site
ddev export-db --gzip --file=db.sql.gz

# 2. Package Drupal site (includes everything)
cd ~
tar -czf drupal-site.tar.gz drupal11-site/

# 3. Package Whisper server (has custom modifications)
tar -czf whisper-server.tar.gz whisper-server/

# 4. Transfer to target
scp drupal-site.tar.gz whisper-server.tar.gz user@target-server:~/
```

#### On Target Server

```bash
# 1. Install DDEV (if not installed)
# See: https://ddev.readthedocs.io/en/stable/users/install/

# 2. Extract Drupal site
mkdir ~/drupal11-site
tar xzf drupal-site.tar.gz -C ~/drupal11-site --strip-components=1
cd ~/drupal11-site

# 3. (Optional) Change project name if running on same server
# Edit .ddev/config.yaml and change "name: drupal11-site" to new name

# 4. Start DDEV
ddev start

# 5. Import database
ddev import-db --file=db.sql.gz

# 6. Clear cache
ddev drush cr

# 7. Verify site works
ddev drush status
```

#### Whisper Server Setup

```bash
# 1. Extract Whisper server
cd ~
tar xzf whisper-server.tar.gz

# 2. Create Python virtual environment (if venv not working)
cd ~/whisper-server
python3 -m venv .
source bin/activate

# 3. Install dependencies
pip install faster-whisper==1.2.1 gevent gevent-websocket flask opencc-python-reimplemented

# 4. Run server (or set up as systemd service)
python whisper_server.py
# Runs on port 5000

# 5. (Optional) Install as systemd service
sudo cp whisper.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable whisper
sudo systemctl start whisper
```

#### Ollama Setup

```bash
# 1. Install Ollama
curl -fsSL https://ollama.com/install.sh | sh

# 2. Pull required models
ollama pull llama3.1:8b      # ~4.9 GB - Main chat model
ollama pull gemma3           # ~3.3 GB - Alternative model
ollama pull nomic-embed-text # ~274 MB - Text embeddings
ollama pull bge-m3           # ~1.2 GB - Multilingual embeddings

# 3. Verify Ollama is running
curl http://localhost:11434/api/tags
```

#### Update Drupal Configuration (if hostnames changed)

```bash
cd ~/drupal11-site

# Update Whisper endpoint (if different from localhost:5000)
ddev drush config:set enhic_whisper.settings whisper_url "http://localhost:5000/transcribe" -y

# Update Ollama endpoint (if different from localhost:11434)
ddev drush config:set ai_provider_ollama.settings host_name "http://localhost" -y
ddev drush config:set ai_provider_ollama.settings port "11434" -y

ddev drush cr
```

### Option 2: Docker Deployment

See `docker/README.md` for Docker Compose setup that includes:
- Drupal + PHP 8.3 + Nginx
- MariaDB 10.11
- Whisper server
- Ollama

```bash
cd ~/drupal11-site/docker
docker compose up -d --build
./pull-ollama-models.sh
```

### What to Move

| Item | Size | Notes |
|------|------|-------|
| drupal-site.tar.gz | ~727 MB | Full site including vendor |
| db.sql.gz | ~248 MB | Database backup |
| whisper-server.tar.gz | ~500 MB | Custom Whisper with OpenCC |
| Ollama models | ~10 GB | Re-download or copy ~/.ollama |

### Whisper Server Details

The Whisper server has custom modifications:
- Uses `faster-whisper` for efficient transcription
- Includes `opencc-python-reimplemented` for Traditional Chinese conversion
- WebSocket support via `gevent-websocket`
- Custom `whisper_server.py` script

Location: `~/whisper-server/`

### Post-Migration Checklist

- [ ] Site accessible at correct URL
- [ ] User login works
- [ ] File uploads accessible
- [ ] Whisper transcription works (test voice input)
- [ ] Ollama chat works (test chatbot)
- [ ] Search works (may need reindex: `ddev drush search-api:index`)
- [ ] Cron running (`ddev drush cron`)

## eln_ui — Compact forum authoring

This custom module applies to forum add/edit forms in both Solo and Gin. Enable
with `vendor/bin/drush en eln_ui -y`, then rebuild caches. The original saved form
display is left intact: `hook_entity_form_display_alter` selects Drupal's native
multi-value autocomplete at runtime for `field_forum_keyword`. Existing term
references, autocreation and validation use the original selection handler.

The form enhancement moves the existing secondary panel into a closed native
`details` element below the writing fields. It also collapses format help and
keeps format selection available, retaining existing DOM nodes and AJAX handlers.
Advanced controls reopen on client validation errors. Without JavaScript, the
original secondary panel remains available. Required record dates remain in the
main form. Styling is scoped to forum forms; it does not change authorization.

The title microphone belongs to the separate `speech_to_text` module and uses
browser speech recognition. `eln_ui` adds a name and keyboard support to its icon;
this does not establish that live microphone transcription works in every
browser. Real audio was not tested.

Verification evidence: `scripts/debug/forum-form-verification-2026-11-17.json`.
Admin and member layouts passed at 320, 390, 768, 1024 and 1440px. A member preview
and return-to-edit retained the title and two existing keyword references, while
the forum node count stayed unchanged. Test-only preview drafts were removed.
Disabling `eln_ui` restores the configured forum widgets without migrating data.


### Forum action clarity

The `eln_ui/forum-actions` library decorates only links already rendered by
Drupal on forum pages. It preserves destinations, query parameters, confirmation
routes and access checks. Existing create, reply, edit, delete and view links get
consistent SVGs and explicit visible names. Create is teal, reply blue, edit pale
blue and delete red. The global navigation remains a separate icon-only desktop
control; content actions retain text to make their meaning clear.

Forum form actions are named 保存/預覽 equivalents (`儲存貼文`, `儲存變更`,
`預覽貼文`, `送出回覆`, `預覽回覆`) through Form API, not client-side changes to
submit values. The reply labels are applied in a root form process callback
because Solo otherwise renames them after module form-alter hooks. The delete
confirmation reads `確認刪除貼文`, with `取消，保留貼文`; core confirmation tokens
and handlers are unchanged. No new links or permissions are synthesized.

Read-only flow checks passed on mobile and desktop: create preserved the selected
forum, reply rendered, delete required confirmation, cancel kept the post, and a
member deleting someone else's protected post still received HTTP 403. No replies
were submitted and no posts were deleted during these checks. See the same JSON
verification report for layout, navigation and action evidence.
