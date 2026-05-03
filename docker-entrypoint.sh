#!/bin/bash
set -e

# Wait for MySQL to be ready
echo "Waiting for MySQL to be ready..."
while ! mysqladmin ping -h"${DB_HOST:-mysql}" --silent; do
    sleep 1
done
echo "MySQL is ready!"

# Wait for Redis to be ready
echo "Waiting for Redis to be ready..."
while ! redis-cli -h "${REDIS_HOST:-redis}" ping > /dev/null 2>&1; do
    sleep 1
done
echo "Redis is ready!"

# Run migrations if they exist
if [ -f "migrations/001_create_crawler_tables.sql" ]; then
    echo "Running database migrations..."
    mysql -h"${DB_HOST:-mysql}" -u"${DB_USER:-root}" -p"${DB_PASSWORD}" "${DB_NAME:-crawler_db}" < migrations/001_create_crawler_tables.sql 2>/dev/null || true
    echo "Migrations complete!"
fi

# Execute the main command
exec "$@"