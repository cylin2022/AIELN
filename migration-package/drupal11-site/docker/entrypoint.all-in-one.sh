#!/bin/bash
set -e

# Default environment variables
export DB_HOST=${DB_HOST:-"127.0.0.1"}
export DB_PORT=${DB_PORT:-"3306"}
export DB_NAME=${DB_NAME:-"drupal"}
export DB_USER=${DB_USER:-"drupal"}
export DB_PASSWORD=${DB_PASSWORD:-"drupal"}
export HASH_SALT=${HASH_SALT:-"d1263da5a1b9cd2759ae5f539d658d3198db0707019620d336238bf3100a5b43"}
export WHISPER_MODEL=${WHISPER_MODEL:-"base"}
export WHISPER_DEVICE=${WHISPER_DEVICE:-"cpu"}

echo "=== Starting ELN All-in-One Container ==="

# 1. Initialize MariaDB datadir if empty
if [ ! -d "/var/lib/mysql/mysql" ]; then
    echo "Initializing MariaDB system tables..."
    mariadb-install-db --user=mysql --datadir=/var/lib/mysql > /dev/null
    chown -R mysql:mysql /var/lib/mysql
fi

# 2. Check and import database on first run
echo "Starting temporary MariaDB to verify database..."
mysqld_safe --datadir=/var/lib/mysql --skip-networking &
MARIADB_PID=$!

# Wait for MariaDB socket
until mariadb-admin ping --socket=/run/mysqld/mysqld.sock --silent; do
    sleep 1
done

# Check if 'drupal' database exists
DB_EXISTS=$(mariadb -u root -e "SHOW DATABASES LIKE '$DB_NAME';" | grep "$DB_NAME" || true)

if [ -z "$DB_EXISTS" ]; then
    echo "Database '$DB_NAME' not found. Creating and importing..."
    mariadb -u root -e "
        CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
        CREATE USER IF NOT EXISTS '$DB_USER'@'%' IDENTIFIED BY '$DB_PASSWORD';
        CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASSWORD';
        GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'%';
        GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
        FLUSH PRIVILEGES;
    "

    # Import initial database dump if available
    INIT_SQL="/opt/init-data/db.sql"
    if [ -f "$INIT_SQL" ]; then
        echo "Importing $INIT_SQL into database (this may take 1-2 minutes)..."
        mariadb -u root "$DB_NAME" < "$INIT_SQL"
        echo "Database import complete!"
    fi
fi

# Shutdown temporary MariaDB instance so supervisor can manage it
echo "Stopping temporary MariaDB instance..."
mariadb-admin shutdown --socket=/run/mysqld/mysqld.sock
wait $MARIADB_PID 2>/dev/null || true

# Load the attended web-update settings when supplied with the project.
SETTINGS_FILE="/var/www/html/web/sites/default/settings.php"
if [ -f /var/www/html/web/sites/default/settings.web-updates.php ] && [ -f "$SETTINGS_FILE" ] && ! grep -q 'settings.web-updates.php' "$SETTINGS_FILE"; then
    printf '\nrequire __DIR__ . "/settings.web-updates.php";\n' >> "$SETTINGS_FILE"
fi

# 3. Fix Drupal files permissions
mkdir -p /var/www/html/web/sites/default/files
chown -R www-data:www-data /var/www/html/web/sites/default/files
chmod -R 775 /var/www/html/web/sites/default/files

echo "=== Services starting via Supervisord ==="
exec "$@"
