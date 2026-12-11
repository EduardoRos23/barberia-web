#!/bin/sh
set -e

# Exportar variables de Railway al entorno
export DB_HOST="${DB_HOST}"
export DB_PORT="${DB_PORT}"
export DB_USER="${DB_USER}"
export DB_PASSWORD="${DB_PASSWORD}"
export DB_NAME="${DB_NAME}"

# Generar config PHP-FPM con valores REALES (no $VAR)
cat > /usr/local/etc/php-fpm.d/zz-env.conf <<EOF
[www]
clear_env = no
env[DB_HOST] = ${DB_HOST}
env[DB_PORT] = ${DB_PORT}
env[DB_USER] = ${DB_USER}
env[DB_PASSWORD] = ${DB_PASSWORD}
env[DB_NAME] = ${DB_NAME}
EOF

# Migración automática
if [ -f /var/www/html/db_sistema_u4.sql ]; then
    echo "Running database migration..."
    mysql -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" < /var/www/html/db_sistema_u4.sql 2>/dev/null || true
fi

# Iniciar supervisord
exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf