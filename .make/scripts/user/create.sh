#!/usr/bin/env bash
# Creates or updates an administrator of the running instance, by login
# (scripts/user.php in the image). The hash of a password (make user@password-hash)
# is asked for: the user then logs in with that password. Left empty, a
# single-use password is generated and shown here, to change at the first login.
# Asked, not given on the command line: make would read the $ signs of a hash.
#
# @usage make user@create USER_NAME=simon USER_FIRST_NAME=Simon USER_LAST_NAME=Cyclo \
#          [USER_EMAIL=simon@example.com]
set -euo pipefail
. vendor/david-grosskost/suitecrm-devkit/.make/scripts/lib.sh

load_env user@create
container="${APP_SLUG:?APP_SLUG manquant dans .env}-app"
docker inspect "$container" >/dev/null 2>&1 \
  || die "user@create : conteneur $container absent — lancer « make app@start »"
[ -n "${USER_NAME:-}" ] && [ -n "${USER_LAST_NAME:-}" ] \
  || die "user@create : indiquer au moins USER_NAME et USER_LAST_NAME, ex. USER_NAME=simon USER_FIRST_NAME=Simon USER_LAST_NAME=Cyclo"

read -rp "  Empreinte du mot de passe (make user@password-hash), ou Entrée pour un mot de passe à usage unique : " USER_PASSWORD_HASH
export USER_PASSWORD_HASH USER_PASSWORD="" USER_PASSWORD_ONCE=""
if [ -z "$USER_PASSWORD_HASH" ]; then
  USER_PASSWORD="$(docker exec "$container" php -r 'echo bin2hex(random_bytes(9));')"
  USER_PASSWORD_ONCE=1
fi

# Values passed by name (-e KEY): none appears in the command shown.
run docker exec -u www-data \
  -e USER_NAME -e USER_FIRST_NAME -e USER_LAST_NAME -e USER_EMAIL \
  -e USER_PASSWORD_HASH -e USER_PASSWORD -e USER_PASSWORD_ONCE \
  "$container" php /usr/local/share/suitecrm/user.php

if [ -n "$USER_PASSWORD" ]; then
  info "Mot de passe à usage unique de $USER_NAME : $USER_PASSWORD"
fi
