#!/usr/bin/env bash
# Installs SuiteCRM in the app volume, once: does nothing if already installed.
# Runs inside the app container as www-data; settings come from the environment.
#
# @usage docker exec -u www-data -e DB_NAME -e DB_USER -e DB_PASSWORD -e APP_HOST \
#          -e ADMIN_USER -e ADMIN_PASSWORD <container> suitecrm-install
set -euo pipefail
cd /var/www/html

if [ -f public/legacy/config.php ]; then
  echo "  SuiteCRM déjà installé : rien à faire."
  exit 0
fi

for var in DB_NAME DB_USER DB_PASSWORD APP_HOST ADMIN_USER ADMIN_PASSWORD; do
  [ -n "${!var:-}" ] || { echo "suitecrm-install : $var manquant" >&2; exit 1; }
done

./bin/console suitecrm:app:install -n \
  -H db -Z 3306 -N "$DB_NAME" -U "$DB_USER" -P "$DB_PASSWORD" \
  -u "$ADMIN_USER" -p "$ADMIN_PASSWORD" \
  -S "https://$APP_HOST" -d no -W true

# The silent-install config holds the passwords in clear.
rm -f public/legacy/config_si.php

# Shared base configuration, everything but its "<?php" line. A closing "?>"
# would turn the appended lines into plain text: remove it first.
override=public/legacy/config_override.php
sed -i '/^?>[[:space:]]*$/d' "$override"
echo >> "$override"
tail -n +2 /usr/local/share/suitecrm/config_override.php >> "$override"
echo "  Configuration de base appliquée."

# Extensions a new instance gets without being asked (composer.json,
# extra.suitecrm.required-extensions): the fixes of SuiteCRM itself, and the
# French settings of french-locale. The others are installed from
# Administration → Chargeur de module, or by « make extensions@install ».
# The entrypoint has already put every package of the image in that list.
# Before post-install.php: that one aligns the administrator on the
# configuration, which french-locale has just made French.
php /usr/local/share/suitecrm/packages.php install --required

# The admin was created before the base configuration: align its preferences.
php /usr/local/share/suitecrm/post-install.php

# Local and demo: every email goes to Mailpit (MAIL_SMTP_HOST, see compose.*.yaml).
if [ -n "${MAIL_SMTP_HOST:-}" ]; then
  php /usr/local/share/suitecrm/mail.php
# Production: the client's mail server, when the deployment gives one (SMTP_*).
elif [ -n "${SMTP_HOST:-}" ]; then
  php /usr/local/share/suitecrm/smtp.php
fi
