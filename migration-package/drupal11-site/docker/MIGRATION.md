# ELN Mobile Site - Migration Guide

How to move this system to another server.

---

## Option 1: Docker Compose (Recommended)

### On Source Server

```bash
cd ~/drupal11-site

# 1. Export database
ddev export-db --gzip=false -f docker/init-db/drupal.sql

# 2. Copy uploaded files
tar czf docker/files-backup.tar.gz -C web/sites/default files/

# 3. Create deployment package
tar czf eln-deployment.tar.gz \
    --exclude='vendor' \
    --exclude='.git' \
    --exclude='.ddev' \
    --exclude='node_modules' \
    .

# Package size will be ~700MB (mostly database)
```

### Transfer to Target Server

```bash
scp eln-deployment.tar.gz user@target-server:~/
```

### On Target Server

```bash
# 1. Prerequisites
# Install Docker: https://docs.docker.com/engine/install/
# Install Docker Compose: usually included with Docker Desktop

# 2. Extract
mkdir ~/drupal11-site
cd ~/drupal11-site
tar xzf ~/eln-deployment.tar.gz

# 3. Install composer dependencies
docker run --rm -v $(pwd):/app composer:2 install --no-dev --optimize-autoloader

# 4. Start services
cd docker
docker compose up -d --build

# 5. Wait for database import (first time takes a few minutes)
docker compose logs -f db

# 6. Pull Ollama models
./pull-ollama-models.sh

# 7. Restore uploaded files
tar xzf files-backup.tar.gz -C ../web/sites/default/

# 8. Fix permissions
docker compose exec drupal chown -R www-data:www-data /var/www/html/web/sites/default/files

# 9. Clear cache
docker compose exec drupal ./vendor/bin/drush cr
```

### Access
- **Site:** http://target-server:8080
- **Whisper:** http://target-server:5000
- **Ollama:** http://target-server:11434

---

## Option 2: Pre-built Docker Images

### On Source Server

```bash
cd ~/drupal11-site/docker

# 1. Build images
docker compose build

# 2. Save images
docker save eln-drupal eln-whisper | gzip > eln-images.tar.gz

# 3. Export database
ddev export-db -f drupal-db.sql.gz

# 4. Export files
tar czf files.tar.gz -C ../web/sites/default files/

# 5. Copy docker configs
tar czf docker-configs.tar.gz docker-compose.yml nginx.conf supervisord.conf entrypoint.sh init-db/
```

### Transfer

```bash
scp eln-images.tar.gz drupal-db.sql.gz files.tar.gz docker-configs.tar.gz user@target:~/
```

### On Target Server

```bash
# 1. Load images
docker load < eln-images.tar.gz

# 2. Pull Ollama (it's from Docker Hub, no need to save/load)
docker pull ollama/ollama:latest

# 3. Setup directory
mkdir -p ~/eln-site/docker/init-db
cd ~/eln-site/docker
tar xzf ~/docker-configs.tar.gz

# 4. Import database
gunzip -c ~/drupal-db.sql.gz > init-db/drupal.sql

# 5. Start
docker compose up -d

# 6. Restore files
tar xzf ~/files.tar.gz -C /var/lib/docker/volumes/docker_drupal_files/_data/

# 7. Pull Ollama models
docker exec eln-ollama ollama pull llama3.1:8b
docker exec eln-ollama ollama pull nomic-embed-text:latest
docker exec eln-ollama ollama pull bge-m3:latest
```

---

## Option 3: DDEV to DDEV

If target server also uses DDEV:

### On Source Server

```bash
cd ~/drupal11-site

# 1. Export database
ddev export-db -f drupal-db.sql.gz

# 2. Create archive
tar czf drupal11-site.tar.gz \
    --exclude='.ddev/.gitignore' \
    --exclude='.git' \
    .
```

### On Target Server

```bash
# 1. Extract
mkdir ~/drupal11-site
cd ~/drupal11-site
tar xzf ~/drupal11-site.tar.gz

# 2. Start DDEV
ddev start

# 3. Import database
ddev import-db < drupal-db.sql.gz

# 4. Clear cache
ddev drush cr
```

---

## What to Move

| Item | Size | Required |
|------|------|----------|
| Codebase (excluding vendor) | ~50 MB | ✅ Yes |
| vendor/ | ~200 MB | Reinstall with composer |
| Database | ~644 MB | ✅ Yes |
| files/ (uploads) | Varies | ✅ Yes |
| Ollama models | ~10 GB | Re-download or copy |
| Whisper models | ~500 MB | Auto-downloads on start |

---

## Post-Migration Checklist

1. **Update Drupal config** (if hostname changed):
   ```bash
   docker compose exec drupal ./vendor/bin/drush config:set system.site base_url "https://new-domain.com" -y
   ```

2. **Update trusted hosts** in settings.php:
   ```php
   $settings['trusted_host_patterns'] = [
     '^new-domain\.com$',
     '^localhost$',
   ];
   ```

3. **Test AI chatbot** - ensure Ollama connection works

4. **Test speech-to-text** - ensure Whisper connection works

5. **Check file uploads** - ensure permissions are correct

6. **Run cron**:
   ```bash
   docker compose exec drupal ./vendor/bin/drush cron
   ```

7. **Re-index search** (if using vector search):
   ```bash
   docker compose exec drupal ./vendor/bin/drush search-api:index
   ```

---

## Troubleshooting

### Database won't import
```bash
# Check MariaDB logs
docker compose logs db

# Manually import
docker compose exec db mysql -u drupal -pdrupal drupal < /docker-entrypoint-initdb.d/drupal.sql
```

### Ollama not connecting
```bash
# Check Drupal Ollama config
docker compose exec drupal ./vendor/bin/drush config:get ai_provider_ollama.settings

# Update to use container name
docker compose exec drupal ./vendor/bin/drush config:set ai_provider_ollama.settings host_name http://ollama -y
```

### Permission denied on files
```bash
docker compose exec drupal chown -R www-data:www-data /var/www/html/web/sites/default/files
docker compose exec drupal chmod -R 755 /var/www/html/web/sites/default/files
```

### White screen / PHP errors
```bash
# Check PHP error log
docker compose exec drupal tail -f /var/log/php-fpm.log

# Clear cache
docker compose exec drupal ./vendor/bin/drush cr
```
