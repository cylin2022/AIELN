#!/bin/bash
set -e

# Wait for database if DB_HOST is set
if [ -n "$DB_HOST" ]; then
    echo "Waiting for database connection..."
    until mysql -h "$DB_HOST" -u "$DB_USER" -p"$DB_PASSWORD" -e "SELECT 1" > /dev/null 2>&1; do
        echo "Database not ready, waiting..."
        sleep 2
    done
    echo "Database is ready!"
fi

# Create Drupal settings if needed
SETTINGS_FILE="/var/www/html/web/sites/default/settings.php"
if [ -n "$DB_HOST" ] && [ ! -f "$SETTINGS_FILE" ]; then
    echo "Creating settings.php..."
    cp /var/www/html/web/sites/default/default.settings.php "$SETTINGS_FILE"
    
    cat >> "$SETTINGS_FILE" << EOF

\$databases['default']['default'] = [
  'database' => '${DB_NAME:-drupal}',
  'username' => '${DB_USER:-drupal}',
  'password' => '${DB_PASSWORD:-drupal}',
  'host' => '${DB_HOST:-db}',
  'port' => '${DB_PORT:-3306}',
  'driver' => 'mysql',
  'prefix' => '',
  'collation' => 'utf8mb4_general_ci',
];

\$settings['hash_salt'] = '${HASH_SALT:-$(openssl rand -hex 32)}';
\$settings['trusted_host_patterns'] = ['.*'];
\$settings['config_sync_directory'] = '../config/sync';
EOF
    
    chown www-data:www-data "$SETTINGS_FILE"
fi

# Load the attended web-update settings when supplied with the project.
if [ -f /var/www/html/web/sites/default/settings.web-updates.php ] && [ -f "$SETTINGS_FILE" ] && ! grep -q 'settings.web-updates.php' "$SETTINGS_FILE"; then
    printf '\nrequire __DIR__ . "/settings.web-updates.php";\n' >> "$SETTINGS_FILE"
fi

# Fix permissions
chown -R www-data:www-data /var/www/html/web/sites/default/files 2>/dev/null || true

# Clear cache if drush available
if [ -f /var/www/html/vendor/bin/drush ]; then
    cd /var/www/html
    ./vendor/bin/drush cr 2>/dev/null || true
fi

echo "Starting services..."
exec "$@"
