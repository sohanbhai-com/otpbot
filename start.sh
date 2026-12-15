#!/bin/sh
# Render যে PORT দেয় সেটাতে Apache চালানো
PORT="${PORT:-10000}"
echo "Listen ${PORT}" > /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# ডাটা ফোল্ডার (Render Disk এখানে মাউন্ট করলে ডাটা স্থায়ী থাকবে)
DATA="${DATA_DIR:-/var/www/html/data}"
mkdir -p "$DATA" /var/www/html/cache/avatars
chown -R www-data:www-data "$DATA" /var/www/html/cache

exec apache2-foreground
