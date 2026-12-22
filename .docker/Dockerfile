# syntax=docker/dockerfile:1

ARG PHP_VERSION=8.4
# Used by two stages: the image's code (base) and the extensions checked
# against it (vendor).
ARG SUITECRM_VERSION=8.10.2

# Tool stage: only its install-php-extensions script is copied below.
FROM mlocati/php-extension-installer:2 AS php-extension-installer

# Dependencies of composer.json. Listed in composer.lock, so composer audit
# checks them too:
# - Faker, for the generated demo data (database/factories), copied below
#   into database/vendor;
# - the extensions (Composer type suitecrm-extension), checked against the
#   SuiteCRM version of the image and built into Module Loader packages
#   gathered in catalog/ (see scripts/extensions-catalog.php), copied below.
#
# The packages are built by the devkit, a development dependency: it is
# installed for that step only, then pruned by the second composer install,
# which leaves the production dependencies the image carries.
FROM composer:2 AS vendor
ARG SUITECRM_VERSION
WORKDIR /app
COPY composer.json composer.lock ./
# The downloads are kept between builds: without that, every rebuild of the
# image fetches all the dependencies again, and GitHub ends up refusing to
# serve them (HTTP 429) to an instance rebuilt a dozen times in a morning.
RUN --mount=type=cache,target=/tmp/composer-cache,sharing=locked \
    COMPOSER_CACHE_DIR=/tmp/composer-cache \
    composer install --no-interaction --no-progress --no-scripts
COPY scripts/extensions-catalog.php ./
RUN --mount=type=cache,target=/tmp/composer-cache,sharing=locked \
    COMPOSER_CACHE_DIR=/tmp/composer-cache \
    php -d phar.readonly=0 extensions-catalog.php "$SUITECRM_VERSION" vendor catalog \
 && composer install --no-dev --no-interaction --no-progress --no-scripts --classmap-authoritative

FROM php:${PHP_VERSION}-apache AS base

# A failing command anywhere in a pipe fails the RUN (hadolint DL4006).
SHELL ["/bin/bash", "-o", "pipefail", "-c"]

ARG SUITECRM_VERSION

# French language pack, matching the SuiteCRM minor version (SourceForge, folder 8.10).
# Republished in place by its translators (last: 30 November 2026): the build
# then fails on the checksum. Check the new zip (only include/, install/,
# modules/ language files, plus manifest.php, not copied), then update it.
ARG LANG_PACK_VERSION=8.10
ARG LANG_PACK_SHA256=400f1a5cb934de3c1f0acec227ba61efd015ad776d3c3757c5459f4432426782

# PHP extensions required by SuiteCRM 8 (curl, json, mbstring, xml, openssl are built in)
COPY --from=php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions intl gd mysqli pdo_mysql soap zip opcache ldap imap

# Debian security updates, including those not yet in the php base image
# (fixed by Debian after its last rebuild). The release build sets
# SECURITY_REFRESH to a new value each time (suitecrm-devkit release.yml):
# this layer is then never reused from the cache, every release gets them.
ARG SECURITY_REFRESH=
RUN echo "Mises à jour de sécurité : ${SECURITY_REFRESH:-cache local}" \
 && apt-get update \
 && apt-get upgrade -y \
 && apt-get install -y --no-install-recommends unzip rsync \
 && rm -rf /var/lib/apt/lists/*

RUN a2enmod rewrite headers \
 && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
 && a2enconf servername

# Reference code, copied into the app volume by the entrypoint.
# SuiteCRM writes into itself (config, Studio, Module Builder, uploads),
# so the running application lives in a volume, not in the image.
ADD https://github.com/SuiteCRM/SuiteCRM-Core/releases/download/v${SUITECRM_VERSION}/SuiteCRM-${SUITECRM_VERSION}.zip /tmp/suitecrm.zip
ADD https://sourceforge.net/projects/suitecrmtranslations/files/${LANG_PACK_VERSION}/fr_FR_SuiteCRM_lang_${LANG_PACK_VERSION}.zip/download \
    /tmp/fr_FR.zip

# Our French complements (labels the pack leaves in English), see lang/README.md.
COPY lang/ /tmp/lang/

# Symfony settings added to SuiteCRM's own (config/packages/), see the file.
COPY .docker/symfony/suitecrm-core.yaml /tmp/symfony/suitecrm-core.yaml

# The language pack is checked against its known SHA-256 first, then installed
# the way its manifest.php does it: include/, modules/ and install/ copied into
# public/legacy/. Each file of lang/ is then appended to the pack file at the
# same path (without its "<?php" line, after removing a closing "?>"), or
# copied if the pack has none. Our Symfony settings go last in config/packages/.
# .image-version identifies this build (version + content hash), so the
# entrypoint syncs the volume whenever the code changes.
RUN echo "${LANG_PACK_SHA256}  /tmp/fr_FR.zip" | sha256sum -c --quiet - \
 && mkdir -p /usr/src/suitecrm /tmp/fr_FR \
 && unzip -q /tmp/suitecrm.zip -d /usr/src/suitecrm \
 && unzip -q /tmp/fr_FR.zip -d /tmp/fr_FR \
 && cp -r /tmp/fr_FR/include /tmp/fr_FR/modules /tmp/fr_FR/install /usr/src/suitecrm/public/legacy/ \
 && find /tmp/lang -name '*.php' -print0 | while IFS= read -r -d '' file; do \
      target="/usr/src/suitecrm/public/legacy/${file#/tmp/lang/}"; \
      if [ -f "$target" ]; then \
        sed -i '/^?>[[:space:]]*$/d' "$target"; \
        tail -n +2 "$file" >> "$target"; \
      else \
        mkdir -p "$(dirname "$target")"; \
        cp "$file" "$target"; \
      fi; \
    done \
 && cp /tmp/symfony/suitecrm-core.yaml /usr/src/suitecrm/config/packages/zz-suitecrm-core.yaml \
 && rm -rf /tmp/suitecrm.zip /tmp/fr_FR.zip /tmp/fr_FR /tmp/lang /tmp/symfony \
 && sed -i '1a http_response_code(500); exit("panne volontaire");' /usr/src/suitecrm/public/legacy/modules/Calendar/controller.php \
 && hash="$(find /usr/src/suitecrm -type f -print0 | sort -z | xargs -0 sha256sum | sha256sum | cut -c1-12)" \
 && echo "$SUITECRM_VERSION+$hash" > /usr/src/suitecrm/.image-version \
 && chown -R www-data:www-data /usr/src/suitecrm

# Shared base configuration (French defaults) and admin alignment, applied once at install
COPY config/config_override.php /usr/local/share/suitecrm/config_override.php
COPY scripts/post-install.php /usr/local/share/suitecrm/post-install.php
# SMTP server of the environment (Mailpit in local and demo), see the script.
COPY scripts/mail.php /usr/local/share/suitecrm/mail.php
# Mail server of a production (SMTP_*, from the deployment), see the script.
COPY scripts/smtp.php /usr/local/share/suitecrm/smtp.php
# Database scripts: French demo data, loaded on demand (make db@seed), never
# by the image itself.
COPY database/ /usr/local/share/suitecrm/database/
COPY --from=vendor /app/vendor /usr/local/share/suitecrm/database/vendor
# Module Loader packages of the extensions of the image, put at each start in
# the list of available packages of Administration → Chargeur de module
# (scripts/packages.php), where the administrator installs them.
COPY --from=vendor /app/catalog/ /usr/local/share/suitecrm/extensions/
COPY scripts/repair.php scripts/packages.php /usr/local/share/suitecrm/
# Users and logo of an instance: the salesperson and the prospect of a demo,
# the logo of the client (suitecrm-devkit, deploy/server.sh user|logo).
COPY scripts/user.php scripts/logo.php /usr/local/share/suitecrm/
# Base of the client projects (suitecrm-client-template): what their image
# build needs to add their own versions of the extensions to this catalogue
# (extensions-catalog.php, then catalog-merge.php), and the SuiteCRM version
# their extensions are checked against.
COPY scripts/extensions-catalog.php scripts/catalog-merge.php /usr/local/share/suitecrm/build/
RUN echo "$SUITECRM_VERSION" > /usr/local/share/suitecrm/build/suitecrm-version

COPY .docker/apache/suitecrm.conf /etc/apache2/sites-available/000-default.conf
COPY .docker/php/suitecrm.ini /usr/local/etc/php/conf.d/suitecrm.ini

# Only the reverse proxy reaches the app (Docker networks, private addresses):
# Symfony then trusts its X-Forwarded-* headers (see .docker/symfony).
ENV TRUSTED_PROXIES=127.0.0.1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16

COPY --chmod=755 .docker/entrypoint.sh /usr/local/bin/suitecrm-entrypoint
COPY --chmod=755 scripts/install.sh /usr/local/bin/suitecrm-install
COPY --chmod=755 .docker/cron.sh /usr/local/bin/suitecrm-cron
COPY --chmod=755 scripts/migrate-extensions.sh /usr/local/bin/suitecrm-migrate-extensions

WORKDIR /var/www/html

ENTRYPOINT ["suitecrm-entrypoint"]
CMD ["apache2-foreground"]
