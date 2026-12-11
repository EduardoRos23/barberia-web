#!/bin/sh
set -e

# Exportar variables de Railway al entorno para que supervisord y php-fpm las hereden
export DB_HOST="${DB_HOST}"
export DB_PORT="${DB_PORT}"
export DB_USER="${DB_USER}"
export DB_PASSWORD="${DB_PASSWORD}"
export DB_NAME="${DB_NAME}"

# Migración automática
if [ -f /var/www/html/db_sistema_u4.sql ]; then
    echo "Running database migration..."
    mysql -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" < /var/www/html/db_sistema_u4.sql 2>/dev/null || true
fi

# Iniciar supervisord (hereda las variables exportadas)
exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf