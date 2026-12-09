#!/bin/sh
set -e

# Render PORT দেয় (ডিফল্ট 10000)
PORT="${PORT:-10000}"
sed -ri "s/Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Persistent disk এর রুট (Render Disk mount path)। না থাকলে লোকাল ফোল্ডারে চলবে (রিডিপ্লয়ে ডেটা মুছবে!)
DATA_ROOT="${DATA_ROOT:-/var/data}"
if ! mkdir -p "$DATA_ROOT" 2>/dev/null || [ ! -w "$DATA_ROOT" ]; then
  echo "WARNING: $DATA_ROOT writable নয় — ডেটা স্থায়ী হবে না। Render Disk যোগ করুন।"
  DATA_ROOT=/var/www/html/storage
  mkdir -p "$DATA_ROOT"
fi

mkdir -p "$DATA_ROOT/data" "$DATA_ROOT/uploads"
export DATA_DIR="$DATA_ROOT/data"

# আপলোড ফোল্ডারে PHP চালানো বন্ধ
cat > "$DATA_ROOT/uploads/.htaccess" <<'HT'
php_flag engine off
RemoveHandler .php .phtml
HT

# /var/www/html/uploads → disk এর uploads
rm -rf /var/www/html/uploads
ln -s "$DATA_ROOT/uploads" /var/www/html/uploads

chown -R www-data:www-data "$DATA_ROOT"
chmod -R u+rwX "$DATA_ROOT"

exec "$@"
