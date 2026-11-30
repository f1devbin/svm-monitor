#!/bin/bash
# Deploy SVM Monitor from this checkout into a web root.
# Usage: sudo bash deploy.sh [WEB_ROOT]      (default: /var/www/localhost)
set -euo pipefail
SRC="$(cd "$(dirname "$0")" && pwd)"
DST="${1:-/var/www/localhost}"
STAMP="$(date +%Y%m%d-%H%M%S)"
BAK="/var/backups/svm-monitor-$STAMP.tar.gz"

[ -f "$SRC/index.php" ] || { echo "run from the repository checkout" >&2; exit 1; }
[ -d "$DST" ] || { echo "web root not found: $DST" >&2; exit 1; }

mkdir -p /var/backups
tar -C "$DST" -czf "$BAK" index.php api css js lib 2>/dev/null || true
echo "backup: $BAK"

install -d -o www-data -g www-data -m 755 "$DST/api" "$DST/lib" "$DST/js" "$DST/css"
for f in index.php js/app.js css/style.css api/*.php lib/*.php; do
    install -o www-data -g www-data -m 644 "$SRC/$f" "$DST/$f"
done

echo "deployed to $DST"
echo "note: $DST/lib/db.php is host-specific and is never overwritten"
