q# AiELN

AiELN 是以 Drupal 11 建置的電子實驗紀錄與研究協作系統，包含論壇式研究筆記、回應與附件、行事曆、相簿、私訊、語音輸入，以及可切換 OpenAI／Ollama 的 AI Assistant。

本專案建議使用 Docker Compose 啟動，服務包含：

| 服務 | 預設位置 | 用途 |
| --- | --- | --- |
| Drupal | <http://localhost:8080> | AiELN 網站 |
| MariaDB | Docker 內部 `db:3306` | 網站資料庫 |
| Whisper | <http://127.0.0.1:5000/health> | 語音轉文字 |
| Local LLM（獨立部署） | <http://127.0.0.1:11434/api/tags> | 選用的 Ollama 模型服務 |

## LLM 架構

```mermaid
flowchart LR
    UI[AiELN AI Model Settings] --> P[Drupal AI Provider Layer]
    P --> O[OpenAI Cloud]
    P --> R[Remote OpenAI-compatible / LiteLLM]
    P --> L[Independent Local LLM Docker]
    L --> M[(Ollama Model Volume)]
```

AiELN 與地端模型服務沒有映像或啟動相依性。模型服務只接收 Provider API
請求，不直接連線 Drupal 資料庫；停止或升級地端模型時，AiELN 網站本體仍可運行並切換至遠端 Provider。

## 下載前須知

GitHub repository 只保存可公開版本控制的原始碼，不包含下列資料：

- Drupal 資料庫與既有帳號、論壇、貼文；
- `sites/default/files` 使用者上傳檔；
- Composer `vendor`、Drupal core 與 contrib modules；
- OpenAI API Key、密碼及 AiELN master key；
- Ollama 與 Whisper 模型檔。

因此有兩種啟動方式：

1. **還原既有 AiELN（建議）**：除了 GitHub 原始碼，還需要管理者提供的資料庫備份、上傳檔備份與 master key。
2. **建立全新站台**：只使用 GitHub 原始碼，啟動後執行 Drupal 安裝；不會包含既有內容與完整正式站設定。

## 系統需求

- Git 或 GitHub CLI
- Docker Engine 24+ 或 Docker Desktop
- Docker Compose v2（指令為 `docker compose`）
- 建議至少 16 GB RAM、20 GB 可用磁碟空間
- NVIDIA GPU 與 NVIDIA Container Toolkit（選用地端 GPU 推論時）

OpenAI 或其他遠端 Provider 不要求本機 GPU。地端 LLM 位於獨立的
[`llm-service`](llm-service/README.md) Compose 專案；CPU 是預設模式，只有在明確加入
`docker-compose.gpu.yml` 時才會使用 NVIDIA GPU。

## 快速啟動

### 1. 下載原始碼

此 repository 為 Private，登入有權限的 GitHub 帳號後執行：

```bash
gh repo clone cylin2022/AIELN
cd AIELN
```

也可以使用 Git：

```bash
git clone https://github.com/cylin2022/AIELN.git
cd AIELN
```

### 2. 安裝 PHP／Drupal 相依套件

```bash
cd migration-package/drupal11-site
composer install --no-dev --optimize-autoloader
```

若主機沒有 Composer，可使用 Docker：

```bash
docker run --rm \
  -v "$PWD:/app" \
  -w /app \
  composer:2 install --no-dev --optimize-autoloader
```

### 3. 套用 AiELN 維護版本

Composer 安裝的是上游 contrib modules；建置映像前，必須把 repository 內維護的 AiELN 版本覆蓋回正確位置：

```bash
cp -a ../../custom_patches/ai_chatbot/. \
  web/modules/contrib/ai/modules/ai_chatbot/

cp -a ../../custom_patches/ai_vdb_provider_mysql/. \
  web/modules/contrib/ai_vdb_provider_mysql/

cp -a ../../custom_patches/solo_subtheme/. \
  web/themes/contrib/solo/solo_subtheme/
```

每次重新執行 `composer install` 或更新 Drupal AI modules 後，都應重新執行這三組複製指令。

### 4. 準備資料庫

建立初始化目錄：

```bash
mkdir -p docker/init-db
```

若要還原既有 AiELN，請在**第一次啟動前**放入 SQL 備份：

```bash
cp /安全位置/drupal.sql docker/init-db/drupal.sql
```

若是壓縮備份，先解壓縮：

```bash
gzip -dc /安全位置/drupal.sql.gz > docker/init-db/drupal.sql
```

若要建立全新空白站台，保持 `docker/init-db` 為空即可。

### 5. 設定正式環境密碼

啟動正式站台前，請修改
[`docker-compose.yml`](migration-package/drupal11-site/docker/docker-compose.yml) 中至少以下值：

- `DB_PASSWORD`
- `MYSQL_ROOT_PASSWORD`
- `MYSQL_PASSWORD`（必須與 `DB_PASSWORD` 相同）
- `HASH_SALT`

請勿把正式密碼、API Key 或 master key commit 至 GitHub。

### 6. 建置並啟動 AiELN

```bash
cd docker
docker compose up -d --build
```

第一次建置與匯入大型資料庫可能需要數分鐘。查看狀態：

```bash
docker compose ps
docker compose logs -f db drupal
```

看到 Drupal 與 MariaDB 均為 running／healthy 後，開啟：

<http://localhost:8080>

### 7. 啟動獨立地端 LLM（選用）

地端模型服務與 AiELN 分開啟停及升級。從 repository 根目錄執行：

```bash
cd llm-service
cp .env.example .env
docker compose up -d

docker compose exec ollama ollama pull llama3.1:8b
docker compose exec ollama ollama pull nomic-embed-text:latest
docker compose exec ollama ollama pull bge-m3:latest
```

模型會保存在 Docker volume，後續重啟不必重新下載。

接著讓 Drupal 加入地端 LLM 的私有網路：

```bash
cd ../migration-package/drupal11-site/docker
docker compose \
  -f docker-compose.yml \
  -f docker-compose.local-llm.yml \
  up -d --build
```

使用 NVIDIA GPU 時，地端服務改用：

```bash
cd llm-service
docker compose -f docker-compose.yml -f docker-compose.gpu.yml up -d
```

## 還原既有 AiELN

### 還原上傳檔

啟動服務後，將管理者提供的 `files-backup.tar.gz` 複製進 Drupal container 並解壓縮：

```bash
docker compose cp /安全位置/files-backup.tar.gz drupal:/tmp/files-backup.tar.gz
docker compose exec drupal \
  tar xzf /tmp/files-backup.tar.gz -C /var/www/html/web/sites/default
docker compose exec drupal \
  chown -R www-data:www-data /var/www/html/web/sites/default/files
```

### 還原 API Key master key

API Key 在資料庫中為加密內容。若還原既有資料庫，還必須取得原站的 `aieln-master.key`：

```bash
docker compose cp /安全位置/aieln-master.key \
  drupal:/var/www/secrets/aieln-master.key
docker compose exec drupal \
  chown www-data:www-data /var/www/secrets/aieln-master.key
docker compose exec drupal \
  chmod 600 /var/www/secrets/aieln-master.key
```

master key 遺失時，既有加密 API Key 無法復原；請登入後重新輸入新的 API Key。不要將 master key 與資料庫備份存放在同一位置，也不要上傳 GitHub。

### 清除快取與執行更新

```bash
docker compose exec drupal ./vendor/bin/drush updb -y
docker compose exec drupal ./vendor/bin/drush cr
```

既有站台使用原資料庫內的帳號登入，帳號密碼不會存放於本 repository。

## 建立全新站台

若沒有資料庫備份，開啟 <http://localhost:8080> 後依 Drupal 安裝精靈建立管理者帳號。資料庫連線請填：

| 欄位 | 值 |
| --- | --- |
| Database type | MySQL / MariaDB |
| Database name | `drupal` |
| Database username | `drupal` |
| Database password | `docker-compose.yml` 中設定的密碼 |
| Host | `db` |
| Port | `3306` |

完成 Drupal 安裝後，可依需求啟用 AiELN modules。完整正式站台的欄位、Views、論壇階層與內容仍建議透過資料庫備份還原。

## 設定 AI Assistant

### OpenAI

1. 以管理者登入。
2. 至 `/admin/config/system/keys` 新增或更新 OpenAI Key。
3. 至 `/admin/config/ai/providers` 完成 OpenAI Authentication。
4. 至 `/admin/config/ai/aieln-model-settings` 選擇 Provider 與模型。
5. 按 **Test configuration**，通過後再按 **Save active model**。

建議模型為 `gpt-4.1-mini`。AiELN 不會在模型設定頁顯示 API Key；Key 會使用 server-side master key 加密保存。OpenAI Moderation 預設開啟。

### 地端 Ollama

先啟動獨立 `llm-service`，再至 `/admin/config/ai/aieln-model-settings` 的
**Local LLM service** 區塊設定：

```text
Host: http://llm-service
Port: 11434
```

按 **Test local service** 確認連線，再於 **Assistant model** 選擇
`Local LLM — Ollama` 與模型。大型本機模型的速度取決於 GPU、VRAM 與同時使用人數。

### 遠端 OpenAI-compatible／LiteLLM

在同一設定頁的 **Remote OpenAI-compatible service** 區塊輸入：

- 遠端 API Base URL（例如 `https://llm.example.org/v1`）；
- 由 Drupal Key 加密保存的 API Key；
- 遠端服務是否支援 OpenAI-compatible Moderation。

按 **Test remote service** 取得模型清單，再選擇
`Remote LLM — OpenAI-compatible / LiteLLM`。API Key 不會顯示於頁面或寫入日誌。

## 基本使用

- 使用上方圖示列進入 Forum、Calendar、Messages、Album、Research 與 Members。
- 在 Forum 中建立研究主題、貼文與回應，可插入圖片及附件。
- 右下角 AI Assistant 可連結目前頁面內容、摘要、分析，或將回覆插入編輯器。
- AI Assistant 標題會顯示目前實際使用的 Provider 與模型。
- 語音輸入由 Whisper 或瀏覽器語音功能提供。

請只將允許傳送給外部 Provider 的內容交給 OpenAI。含機密研究資料時，應依機構規範改用核准的本機模型或服務。

## 常用管理指令

以下指令需在 `migration-package/drupal11-site/docker` 執行：

```bash
# 查看服務
docker compose ps

# 查看所有即時日誌
docker compose logs -f

# 清除 Drupal 快取
docker compose exec drupal ./vendor/bin/drush cr

# 執行 Drupal cron
docker compose exec drupal ./vendor/bin/drush cron

# 進入 Drupal container
docker compose exec drupal bash

# 重啟服務
docker compose restart drupal

# 停止服務（保留資料）
docker compose down
```

AiELN 目錄下的 `docker compose down -v` 會刪除資料庫、上傳檔及 master key volumes；
`llm-service` 目錄下執行相同指令則會刪除模型 volume。除非已有可驗證的備份，否則不要執行。

## 更新程式

```bash
git pull --ff-only
cd migration-package/drupal11-site
composer install --no-dev --optimize-autoloader

cp -a ../../custom_patches/ai_chatbot/. \
  web/modules/contrib/ai/modules/ai_chatbot/
cp -a ../../custom_patches/ai_vdb_provider_mysql/. \
  web/modules/contrib/ai_vdb_provider_mysql/
cp -a ../../custom_patches/solo_subtheme/. \
  web/themes/contrib/solo/solo_subtheme/

cd docker
docker compose up -d --build
docker compose exec drupal ./vendor/bin/drush updb -y
docker compose exec drupal ./vendor/bin/drush cr
```

更新前請先備份資料庫、`sites/default/files` 與 `/var/www/secrets/aieln-master.key`。

## 疑難排解

### 網站無法開啟

```bash
docker compose ps
docker compose logs --tail=200 drupal db
```

### 資料庫備份沒有自動匯入

MariaDB 只會在 `db_data` volume 第一次建立時執行 `docker/init-db`。若 volume 已存在，可手動匯入：

```bash
docker compose exec -T db \
  mariadb -u drupal -p drupal < init-db/drupal.sql
```

系統會互動式要求資料庫密碼。匯入前務必先備份現有資料。

### Ollama 無法連線

```bash
cd llm-service
docker compose logs --tail=200 ollama
docker compose exec ollama ollama list
```

確認地端服務先啟動、AiELN 使用 `docker-compose.local-llm.yml` 啟動，且 Drupal
設定為 Host `http://llm-service`、Port `11434`。

### OpenAI 模型清單無法載入

- 確認 server 可以連線至 OpenAI API。
- 確認 Key 已在 `/admin/config/system/keys` 更新。
- 到 `/admin/config/ai/aieln-model-settings` 執行 **Test configuration**。
- 不要把 API Key 寫入 `docker-compose.yml` 或 Git repository。

### 上傳檔權限錯誤

```bash
docker compose exec drupal \
  chown -R www-data:www-data /var/www/html/web/sites/default/files
docker compose exec drupal ./vendor/bin/drush cr
```

## 進一步文件

- [Docker 說明](migration-package/drupal11-site/docker/README.md)
- [獨立地端 LLM 服務](llm-service/README.md)
- [站台遷移說明](migration-package/drupal11-site/docker/MIGRATION.md)
- [Drupal modules 文件](migration-package/drupal11-site/MODULES_DOCUMENTATION.md)
- [安全 API Key 模組](migration-package/drupal11-site/web/modules/custom/eln_secure_key/README.md)
- [AI 模型設定模組](migration-package/drupal11-site/web/modules/custom/eln_ai_config/README.md)

## 授權

本專案僅允許個人、教育及非商業研究用途；修改、衍生或商業用途需取得書面許可。完整條款請見 [LICENSE.md](LICENSE.md)。
