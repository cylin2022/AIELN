# AiELN: AI-First Electronic Lab Notebook & Collaborative Research Platform 🧪✨

[![Docker Image](https://img.shields.io/badge/docker-lsbnb%2Faieln-blue.svg)](https://hub.docker.com/r/lsbnb/aieln)
[![Drupal Version](https://img.shields.io/badge/Drupal-11.4.13-0678BE.svg)](https://www.drupal.org/)
[![PHP Version](https://img.shields.io/badge/PHP-8.3-777BB4.svg)](https://www.php.net/)
[![Port Mapping](https://img.shields.io/badge/port%20mapping-8080%3A80-important.svg)](https://hub.docker.com/r/lsbnb/aieln)

> ⚡ **CRITICAL DOCKER PORT MAPPING REQUIREMENT (`8080` → `80/tcp`):**
> To open AiELN in your browser at **`http://localhost:8080`**, you **MUST** map Host Port **`8080`** to Container Port **`80/tcp`**:
> - **Docker Desktop (GUI — Recommended)**: Click **Run** → expand **Optional settings** → under **Ports**, enter **`8080`** in **Host port** (for `:80/tcp`).
> - **Command Line (CLI)**: Run with `-p 8080:80` (see Method B below).
> *Leaving Host port blank causes Docker Desktop to assign a random port or leave the web interface unreachable!*

---

## 🧬 Overview

**AiELN** (*AI-First Electronic Lab Notebook*) is a turnkey, privacy-preserving electronic lab notebook and research collaboration platform built on **Drupal 11**, combining structured project notebooks, strict member-level access control, interactive scientific charting, and a **Hybrid AI Research Assistant ("Stella / 小星 / きらり")** in a single self-contained container.

Developed by the **Lab of Systems Biology and Network Biology (LSBNB)**, Institute of Information Science, Academia Sinica, Taiwan.

---

## 🌟 Key Features

- **📦 True All-in-One Turnkey Container**: Ships with Nginx, PHP 8.3-FPM, MariaDB, Drupal 11.4.13, and Whisper speech-to-text pre-configured inside one image. First launch automatically initializes the database — **no Composer, manual SQL setup, or command-line steps required**.
- **🛡️ Hybrid AI Architecture with Zero Raw-Data Egress**:
  - **Route A — Confidential Lab Chat & Notebook RAG Search (100% Local)**: Connects to your local or LAN **Ollama** instance (e.g., `llama3.1:8b` + `nomic-embed-text` / `bge-m3`) so internal lab protocols, notes, and vector embeddings **never leave your local network**.
  - **Route B — Scientific Statistics & Publication-Grade Plotly Charts**: Switchable between **Local Ollama** and **Remote Cloud Models** (Google Gemini, OpenAI, Groq, DeepSeek, or custom OpenAI-compatible vLLM/LiteLLM). Even when using a cloud model for code generation, AiELN enforces **Zero Raw-Data Egress** — transmitting *only* column names and inferred data types (`0 bytes` of raw experimental measurements) and automatically falling back to local Ollama if offline.
- **🔒 Default-Deny Per-Notebook Access Control & Visitor Concealment**: Researchers only see notebooks to which they are explicitly assigned as `Lab Member` or `Project Leader`. Anonymous visitors cannot view member accounts, author names, or avatars prior to login.
- **⚡ Browser-Based Quick Setup Control Center (`/admin/eln-quick-setup`)**: Manage lab identity, Hybrid AI model routing & live connection tests, user creation & role/notebook assignment, one-click database backup/restore, Gmail SMTP notifications, and system updates directly from the web UI.
- **📊 Rich Scientific Authoring & Export**: Drag-and-drop attachments, voice-to-text dictation, interactive Plotly charts with one-click 2x high-DPI insertion & resize handles in CKEditor 5, full revision history, one-click **A4 PDF export**, clean **Direct Print**, batch photo albums, lab calendar, asset/consumables inventory, and member-scoped Private Message sharing.

---

## 🚀 Quick Start Guide (Docker Desktop First — Zero CLI)

### Method A: Docker Desktop Graphical Interface (Recommended for Windows / macOS / Linux)

You can deploy and run the entire AiELN platform purely from the **Docker Desktop** interface without opening a terminal:

#### Step 1 — Install & Launch Docker Desktop
1. Download and install **[Docker Desktop](https://www.docker.com/products/docker-desktop/)** for Windows, macOS, or Linux, then open the application and wait until the engine status shows **Engine running** (bottom-left green indicator).

#### Step 2 — Get the AiELN Image
- **From Docker Hub**: Click the top **Search** bar in Docker Desktop, type **`lsbnb/aieln`**, and click **Pull**.
- *(Alternative — Offline Image Archive)*: If you received an exported `.tar` / `.tar.gz` image file, go to the **Images** tab → click **Import** (top-right) and select the archive.

#### Step 3 — Configure Port & Persistent Folders in GUI
1. Open the **Images** tab on the left sidebar, find **`lsbnb/aieln`** (tag `latest`), and click the **▶ Run** button.
2. Click **Optional settings** to expand the configuration panel and fill in:
   - **Container name**: `aieln` *(optional, easy to identify)*
   - **Ports (`Host port` → `:80/tcp`)**: Type **`8080`** *(leave `:9000/tcp` blank — internal PHP-FPM only)*.
   - **Volumes *(Strongly Recommended — keeps your database & uploaded files safe across container updates)* **:
     1. Row 1 (Database): Select a local folder on your computer (e.g., `D:\AiELN\db` or `~/AiELN/db`) in **Host path**, and enter **`/var/lib/mysql`** in **Container path**.
     2. Row 2 (Uploaded Lab Files): click **+** to add a second volume, select another local folder (e.g., `D:\AiELN\files` or `~/AiELN/files`) in **Host path**, and enter **`/var/www/html/web/sites/default/files`** in **Container path**.
3. Click **Run**.

#### Step 4 — Wait for First-Run Initialization & Open Browser
1. Docker Desktop will automatically switch to the container's **Logs** tab.
2. On the **very first launch**, MariaDB initializes and imports the base schema (~30–90 seconds). Wait until you see:
   ```text
   === Services starting via Supervisord ===
   ```
3. Click the **`8080:80`** link at the top of Docker Desktop, or open your browser to:
   👉 **[http://localhost:8080](http://localhost:8080)**

---

### 🧭 First-Time Configuration in the Browser (No CLI Needed)

Once logged in as Administrator at `http://localhost:8080`, click **Quick Setup (`/admin/eln-quick-setup`)** to configure your lab in minutes:

1. **🏛️ 1. Lab Basic Information**: Set your Lab Name, Institution/Department, Principal Investigator (PI), and Lab Research Brief.
2. **🤖 2. Hybrid AI Architecture & Model Routing**:
   - **Using Ollama on the Same Computer (Docker Desktop)**: Install [Ollama](https://ollama.com/), pull `llama3.1:8b` and `nomic-embed-text`, then in Quick Setup set **Ollama Host URL** to **`http://host.docker.internal`** and **Port** to **`11434`**. Click **🔌 Test Connection**.
   - **Using a LAN GPU Server**: Enter your lab GPU server's IP (e.g., `http://192.168.x.x`) and port `11434`.
   - **Optional Cloud Scientific Codegen (Route B)**: Select **Remote Cloud Model**, choose a preset (**Google Gemini**, **OpenAI**, **Groq**, **DeepSeek**, or **Custom vLLM/LiteLLM**), paste your API key, and click **⚡ Test Remote Connection**.
3. **👥 3. Members & Privileges**: Create researcher accounts (`Lab Member`, `Project Leader`, `Property & Supplies`, `Content Editor`, `Administrator`) and assign them to specific project notebooks.
4. **📝 4. Notebooks & Content**: Create top-level or nested research notebooks and start recording experiments.
5. **💾 5. Backup & Restore**: Create instant `.sql.gz` database backups and download them directly through your browser at any time.
6. **📧 6. Email Notifications**: Optional 3-step Gmail App Password setup with one-click live test email.

---

### 💻 Managing AiELN Everyday in Docker Desktop

All routine operations can be done with one click inside Docker Desktop → **Containers** → **`aieln`**:
- **Stop / Start / Restart**: Use the **⏹ Stop**, **▶ Start**, or **↻ Restart** buttons at the top-right (your notes, accounts, and attachments remain intact in your mapped Volumes).
- **View Live Logs**: Click the **Logs** tab to inspect Nginx, PHP-FPM, and MariaDB output.
- **Inspect Files or Run Maintenance *(Optional)* **: Use the **Files** or **Exec** tab directly inside Docker Desktop if needed.

---

### Method B: Command Line Interface (Optional — Linux Headless Servers)

If deploying on a remote Linux server without a desktop GUI, run:

```bash
docker run -d \
  --name aieln \
  -p 8080:80 \
  -v eln_db:/var/lib/mysql \
  -v eln_files:/var/www/html/web/sites/default/files \
  --restart unless-stopped \
  lsbnb/aieln:latest
```

Then open **`http://<your-server-ip>:8080`** in your browser.

---

## ⚙️ Optional Container Reference

### Persistent Volume Paths

| Container Path | Purpose | Recommended Host Mapping |
| :--- | :--- | :--- |
| `/var/lib/mysql` | MariaDB database (accounts, notebooks, posts, vectors) | Local folder or named volume (`eln_db`) |
| `/var/www/html/web/sites/default/files` | Researcher uploads, embedded charts, avatars, backups | Local folder or named volume (`eln_files`) |

### Optional Environment Variables

Can be left at defaults or customized under Docker Desktop **Optional settings → Environment variables**:

| Variable | Default | Description |
| :--- | :--- | :--- |
| `DB_NAME` | `drupal` | Internal MariaDB database name |
| `DB_USER` | `drupal` | Internal MariaDB username |
| `DB_PASSWORD` | `drupal` | Internal MariaDB password (set before first initialization if customizing) |
| `WHISPER_MODEL` | `base` | Built-in speech-to-text model size (`tiny`, `base`, `small`, `medium`) |
| `WHISPER_DEVICE` | `cpu` | Whisper inference device (`cpu` or `cuda`) |

---

## 🔗 Connect With Us

- **GitHub**: [cylin2022/AIELN](https://github.com/cylin2022/AIELN)
- **Lab**: Lab of Systems Biology and Network Biology (LSBNB), Institute of Information Science, Academia Sinica, Taiwan

---
© 2026 Lab of Systems Biology and Network Biology (LSBNB) @ Institute of Information Science, Academia Sinica, TAIWAN.
