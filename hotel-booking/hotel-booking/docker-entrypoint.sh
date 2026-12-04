#!/bin/sh
# Puts storage/ (ID photos, logs, installed.lock) on the Railway volume so it survives redeploys.
# Mount the volume at /data. Without a volume the app still runs, but those files are lost on every deploy.
set -e
APP=/var/www/html
DATA=/data

if [ -d "$DATA" ]; then
  mkdir -p "$DATA/storage/ids" "$DATA/storage/logs"
  [ -f "$DATA/storage/.htaccess" ]      || cp /opt/storage-seed/.htaccess      "$DATA/storage/.htaccess"
  [ -f "$DATA/storage/ids/.htaccess" ]  || cp /opt/storage-seed/.htaccess      "$DATA/storage/ids/.htaccess"
  [ -f "$DATA/storage/logs/.htaccess" ] || cp /opt/storage-seed/logs/.htaccess "$DATA/storage/logs/.htaccess"
  chown -R www-data:www-data "$DATA/storage"
  rm -rf "$APP/storage"
  ln -s "$DATA/storage" "$APP/storage"
else
  mkdir -p "$APP/storage/ids" "$APP/storage/logs"
  [ -f "$APP/storage/ids/.htaccess" ] || cp /opt/storage-seed/.htaccess "$APP/storage/ids/.htaccess"
  chown -R www-data:www-data "$APP/storage"
  echo "WARNING: no volume at /data. Uploaded IDs, logs and the install lock will be lost on redeploy."
fi

exec docker-php-entrypoint "$@"
