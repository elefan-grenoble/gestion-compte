#!/usr/bin/env bash
#
# Smoke test of the production stack (.docker/prod/compose.yaml)
#
# Starts the whole stack (web, php, cron, database) under a throwaway
# compose project, plain HTTP on a random loopback port, with a fresh
# database and generated configuration in a temporary directory. Everything
# (containers, volumes, network, files) is removed on exit; nothing outside
# that project is touched.
#
# Usage: tests/docker/prod-stack-smoke.sh
#   Images are built from the working tree, unless APP_IMAGE, WEB_IMAGE and
#   APP_VERSION designate already built images (CI).
#   The generated configuration is bind-mounted: TMPDIR must be visible to
#   the Docker daemon (not a private /tmp).
#
set -uo pipefail

readonly PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
readonly COMPOSE_FILE="${PROJECT_DIR}/.docker/prod/compose.yaml"

PASSED=0
FAILED=0

pass() { printf '  \033[0;32mok\033[0m   %s\n' "$1"; PASSED=$((PASSED + 1)); }
fail() { printf '  \033[0;31mFAIL\033[0m %s\n' "$1"; FAILED=$((FAILED + 1)); }
check() { # check <description> <command...>
    local description="$1"; shift
    if "$@" >/dev/null 2>&1; then pass "${description}"; else fail "${description}"; fi
}
not() { ! "$@"; }

# An empty WORK_DIR (mktemp failing, TMPDIR missing) would send every path below
# to the root of the filesystem, and the cleanup would glob there: stop first
WORK_DIR="$(mktemp -d)" && [ -d "${WORK_DIR}" ] || { printf 'cannot create a temporary directory (TMPDIR=%s)\n' "${TMPDIR:-unset}" >&2; exit 1; }
readonly WORK_DIR
readonly PROJECT="gcsmoke$$"
readonly HTTP_PORT="$((20000 + RANDOM % 20000))"
readonly BASE_URL="http://127.0.0.1:${HTTP_PORT}"

export APP_IMAGE="${APP_IMAGE:-gestion-compte-smoke}"
export WEB_IMAGE="${WEB_IMAGE:-gestion-compte-smoke-web}"
export APP_VERSION="${APP_VERSION:-local}"
# Tag given to the same images to simulate a version change (see Update)
readonly NEXT_VERSION="${APP_VERSION}-next$$"

dc() { docker compose -p "${PROJECT}" -f "${COMPOSE_FILE}" --env-file "${WORK_DIR}/stack.env" "$@"; }

cleanup() {
    dc down --volumes --remove-orphans >/dev/null 2>&1
    # Only removes the tags this run added, never the images themselves
    docker image rm "${APP_IMAGE}:${NEXT_VERSION}" "${WEB_IMAGE}:${NEXT_VERSION}" >/dev/null 2>&1
    rm -f "${WORK_DIR}/stack.env" "${WORK_DIR}/app.env" "${WORK_DIR}/body" \
        "${WORK_DIR}/secrets.yaml" "${WORK_DIR}/database_url" "${WORK_DIR}/app_secret" \
        "${WORK_DIR}"/backups/*.sql.gz "${WORK_DIR}"/backups/*.tar.gz
    rmdir "${WORK_DIR}/backups" "${WORK_DIR}"
}
trap cleanup EXIT

db_password="$(head -c 18 /dev/urandom | base64 | tr -d '+/=')"

# The stack configuration, one NAME=value entry per element: the same entries
# feed the env file (for compose) and the exports below, so a path containing
# a space (TMPDIR="/tmp/smoke work") stays intact.
stack_vars=(
    "APP_VERSION=${APP_VERSION}"
    "APP_ENV_FILE=${WORK_DIR}/app.env"
    "BACKUP_DIR=${WORK_DIR}/backups"
    "SITE_ADDRESS=:80"
    "HTTP_PUBLISH=127.0.0.1:${HTTP_PORT}"
    "HTTPS_PUBLISH=127.0.0.1:$((HTTP_PORT + 1))"
    "MARIADB_DATABASE=gestion_compte"
    "MARIADB_USER=gestion_compte"
    "MARIADB_PASSWORD=${db_password}"
    "MARIADB_ROOT_PASSWORD=${db_password}root"
)
printf '%s\n' "${stack_vars[@]}" > "${WORK_DIR}/stack.env"

# The application configuration: the template, switched to production
sed -e 's/^APP_ENV=.*/APP_ENV=prod/' \
    -e "s/^APP_SECRET=.*/APP_SECRET=${db_password}secret/" \
    -e "s|^DATABASE_URL=.*|DATABASE_URL=\"mysql://gestion_compte:${db_password}@database:3306/gestion_compte?serverVersion=mariadb-10.11.19\&charset=utf8mb4\"|" \
    -e 's|^MAILER_DSN=.*|MAILER_DSN=null://null|' \
    "${PROJECT_DIR}/.env.dist" > "${WORK_DIR}/app.env"
# The host the checks below address, as a production instance would set it
printf "TRUSTED_HOSTS='%s'\n" '^127\.0\.0\.1$' >> "${WORK_DIR}/app.env"
chmod 0644 "${WORK_DIR}/app.env"

# Compose gives the shell environment precedence over --env-file: export the
# generated values, so that a variable inherited from the caller (an
# APP_ENV_FILE pointing to a real instance, say) cannot override them. The
# other stack variables fall back to their defaults.
for entry in "${stack_vars[@]}"; do
    # shellcheck disable=SC2163 # exporting the NAME=value entry is the point
    export "${entry}"
done
unset CADDY_TRUSTED_PROXIES TZ FPM_MAX_CHILDREN PHP_MEMORY_LIMIT
# Created here (not by Docker as root) so that cleanup can empty it
mkdir "${WORK_DIR}/backups"

printf '\nprod stack (project %s, %s)\n' "${PROJECT}" "${BASE_URL}"

if [ "${APP_IMAGE}" = gestion-compte-smoke ]; then
    printf '  building images...\n'
    if ! dc build >"${WORK_DIR}/body" 2>&1; then
        tail -n 40 "${WORK_DIR}/body"
        fail "the prod and web images build"
        exit 1
    fi
fi

if ! dc up --detach --wait --wait-timeout 300 >"${WORK_DIR}/body" 2>&1; then
    tail -n 20 "${WORK_DIR}/body"
    dc logs --tail 40
    fail "the stack starts and becomes healthy"
    exit 1
fi
pass "the stack starts and becomes healthy"

# --- Image -------------------------------------------------------------------

check "PHP is the patched 7.4.33" \
    dc exec -T php php -r 'exit(PHP_VERSION === "7.4.33" ? 0 : 1);'
check "php-fpm carries the CVE-2026-109618/109619 fix" \
    dc exec -T php grep -q zend_new_array_singleton /usr/local/sbin/php-fpm
check "session upload progress is disabled" \
    dc exec -T php php -r 'exit(ini_get("session.upload_progress.enabled") ? 1 : 0);'
check "php runs as www-data" \
    test "$(dc exec -T php id -un)" = www-data
check "cron runs as www-data" \
    test "$(dc exec -T cron id -un)" = www-data
# PHP ignores TZ on its own: without date.timezone it would run in UTC, while
# the cron schedules and `date` in the crontab follow TZ
check "PHP follows TZ (default Europe/Paris)" \
    test "$(dc exec -T php php -r 'echo date_default_timezone_get();')" = Europe/Paris
check "PHP follows TZ in cron" \
    test "$(dc exec -T cron php -r 'echo date_default_timezone_get();')" = Europe/Paris
# (read into a variable: `grep -q` closing the pipe early would fail it)
fpm_follows_tz() {
    local info
    info="$(dc exec -T php php-fpm -i)" && grep -q '^date.timezone => Europe/Paris' <<< "${info}"
}
check "php-fpm follows TZ" fpm_follows_tz
# Read from TZ, not hard-coded: another zone must be followed too
follows_other_tz() {
    test "$(dc run --rm --no-deps -T -e TZ=America/New_York php php -r 'echo date_default_timezone_get();')" = America/New_York
}
check "PHP follows another TZ" follows_other_tz
# Must fail, and for the right reason (a missing image would fail too)
refuses_without_env() {
    local out
    out="$(docker run --rm "${APP_IMAGE}:${APP_VERSION}" true 2>&1)" && return 1
    grep -q 'app-entrypoint: /var/www/app/.env is missing' <<< "${out}"
}
check "the image refuses to start without the instance's .env" refuses_without_env
# Fail closed: an inspection that fails must not read as "nothing found"
no_config_file_in_image() {
    local found
    found="$(docker run --rm --entrypoint find "${APP_IMAGE}:${APP_VERSION}" /var/www/app \
        -path /var/www/app/vendor -prune -o \( -name '.env*' -o -name '*.env' \) \
        ! -name '.env.dist' -print)" || return 1
    [ -z "${found}" ]
}
check "no configuration file other than the templates is in the image" no_config_file_in_image
check "php-fpm accepts its configuration with a single worker" \
    docker run --rm -e FPM_MAX_CHILDREN=1 --entrypoint php-fpm "${APP_IMAGE}:${APP_VERSION}" -t

# --- Network exposure --------------------------------------------------------

# The images EXPOSE their ports: what matters is a binding on the host
# (pipefail: a failing `dc ps` or a missing jq fails the check)
publishes_no_port() {
    local ports
    ports="$(dc ps --format json "$1" | jq -er '[.Publishers[]? | select(.PublishedPort != 0) | .TargetPort] | join(",")')" || return 1
    [ -z "${ports}" ]
}
check "php-fpm publishes no port" publishes_no_port php
check "the database publishes no port" publishes_no_port database
check "cron publishes no port" publishes_no_port cron

# --- Database ----------------------------------------------------------------

if dc exec -T php php bin/console doctrine:migrations:migrate --no-interaction >"${WORK_DIR}/body" 2>&1; then
    pass "migrations run against MariaDB 10.11"
else
    tail -n 20 "${WORK_DIR}/body"
    fail "migrations run against MariaDB 10.11"
fi
check "the Doctrine mapping is valid" \
    dc exec -T php php bin/console doctrine:schema:validate --skip-sync

# --- HTTP --------------------------------------------------------------------

status() { curl -s -o "${WORK_DIR}/body" -w '%{http_code}' "${BASE_URL}$1"; }

check "the login page answers 200" test "$(status /login)" = 200
check "build assets are served by Caddy" test "$(status /build/manifest.json)" = 200
check "build assets are cached as immutable" \
    sh -c "curl -sI '${BASE_URL}/build/manifest.json' | grep -qi 'cache-control: .*immutable'"

dc exec -T php sh -c 'printf "uploaded" > public/uploads/event/smoke.txt'
dc exec -T php sh -c 'printf "<?php echo \"EXEC\" . \"UTED\";" > public/uploads/event/smoke.php'
# Precondition: without the files, the checks below would pass on a request
# that Caddy routes to the front controller anyway (404, no marker)
check "the uploaded test files are visible to Caddy" \
    dc exec -T web sh -c 'test -f /var/www/app/public/uploads/event/smoke.txt && test -f /var/www/app/public/uploads/event/smoke.php'

# answered_without <path> <marker>: a real answer (not a connection error,
# not a 5xx) whose body does not contain <marker>
answered_without() {
    local code
    code="$(status "$1")"
    [ "${code}" != 000 ] && [ "${code}" -lt 500 ] && ! grep -q "$2" "${WORK_DIR}/body"
}

check "an uploaded file is served from the shared volume" \
    sh -c "test \"\$(curl -s '${BASE_URL}/uploads/event/smoke.txt')\" = uploaded"
check "uploaded files are sandboxed (CSP)" \
    sh -c "curl -sI '${BASE_URL}/uploads/event/smoke.txt' | grep -qi 'content-security-policy: sandbox'"
check "an uploaded PHP file is never executed" answered_without /uploads/event/smoke.php EXECUTED
check "an uploaded PHP file is never executed (path info)" answered_without /uploads/event/smoke.php/x EXECUTED
check "an uploaded PHP file is not served as source" answered_without /uploads/event/smoke.php '<?php'
check "dotfiles are not served" test "$(status /uploads/.htaccess)" = 404
check "the front controller source is not served" answered_without /index.php '<?php'

# A refused Host used to send the error page into an unbounded recursion that
# exhausted the worker's memory (502): a cheap denial of service
status_with_host() { # status_with_host <host> <path>
    curl -s --max-time 5 -o "${WORK_DIR}/body" -w '%{http_code}' -H "Host: $1" "${BASE_URL}$2"
}
# fpm_worker_deaths: how many php-fpm workers have died so far, a recycled
# worker (code 0) aside (prints nothing if the logs cannot be read, so that
# the comparison below fails)
fpm_worker_deaths() {
    local logs
    logs="$(dc logs --no-log-prefix php 2>&1)" || return 1
    grep -c 'exited with code [1-9]\|exited on signal' <<< "${logs}"
}
no_worker_died_since() { # no_worker_died_since <count before>
    local now
    now="$(fpm_worker_deaths)"
    [ -n "$1" ] && [ -n "${now}" ] && [ "${now}" = "$1" ]
}
deaths_before="$(fpm_worker_deaths)"
check "a Host not matching TRUSTED_HOSTS gets 400" test "$(status_with_host evil.example /login)" = 400
check "a malformed Host gets 400" test "$(status_with_host 'x!y' /login)" = 400
check "a refused Host kills no php-fpm worker" no_worker_died_since "${deaths_before}"

# --- Cron --------------------------------------------------------------------

check "supercronic accepts the crontab" \
    dc exec -T cron supercronic -test /etc/supercronic/crontab
# Scheduling is only logged at debug level: a short debug run lists the jobs.
# Distinct jobs are counted, not lines: when the run crosses a minute, the
# every-minute job runs and logs its next schedule a second time.
scheduled_jobs() {
    local log
    # (timeout always ends the run with 124: not a failure here)
    log="$(dc exec -T cron sh -c 'timeout 3 supercronic -debug /etc/supercronic/crontab 2>&1; true')" \
        && grep 'job will run next' <<< "${log}" | grep -o 'job\.position=[0-9]*' | sort -u | wc -l
}
check "supercronic schedules the 7 jobs" test "$(scheduled_jobs)" -eq 7
check "a scheduled command runs (date arithmetic included)" \
    dc exec -T cron sh -c 'php bin/console app:shift:generate "$(date -d "+27 days" +%Y-%m-%d)"'

# --- Backups (the command of doc/install.serveur.docker.md) -----------------

# backup <password-variable> <name>: the documented dump, written inside the
# container (the file name travels in $f, as in the guide)
backup() {
    dc exec -T -e "f=$2.sql.gz" database bash -o pipefail -c "umask 077; mariadb-dump --single-transaction --routines --triggers -uroot -p\"\$$1\" \"\$MARIADB_DATABASE\" | gzip > \"/backups/\$f\" || { rm -f \"/backups/\$f\"; exit 1; }"
}
# A complete dump ends with mariadb-dump's "Dump completed" trailer. Read from
# the container: the dump is root-only (umask 077), as it holds personal data.
# (Read into a variable: under pipefail, `grep -q` closing the pipe early
# would make the stream fail with SIGPIPE.)
backup_is_complete() {
    local dump
    backup MARIADB_ROOT_PASSWORD ok \
        && dc exec -T database sh -c 'gzip -t /backups/ok.sql.gz' \
        && dump="$(dc exec -T database sh -c 'gunzip -c /backups/ok.sql.gz')" \
        && grep -q 'migration_versions' <<< "${dump}" \
        && [[ "$(tail -n 1 <<< "${dump}")" == *'Dump completed'* ]]
}
check "the documented backup produces a complete dump" backup_is_complete
check "the dump is readable by its owner only" \
    test "$(dc exec -T database stat -c %a /backups/ok.sql.gz)" = 600
# Wrong password (the user name): the pipeline must fail, and remove the file
# the redirection had already created (it would look like a backup)
check "a failing dump makes the backup command fail" not backup MARIADB_USER broken
check "a failing dump leaves no file behind" \
    dc exec -T database sh -c 'test -d /backups && test ! -e /backups/broken.sql.gz'
# A dump written without error but truncated afterwards (disk full, say):
# the check of a fresh dump must fail and remove it. Defined here, used
# again by the restore and the update below.
verify_new_backup() {
    dc exec -T -e "f=$1" database bash -o pipefail -c 'gzip -t "/backups/$f" && gunzip -c "/backups/$f" | tail -n 1 | grep "Dump completed" || { rm -f "/backups/$f"; exit 1; }'
}
truncated_backup_is_removed() {
    backup MARIADB_ROOT_PASSWORD truncated \
        && dc exec -T database sh -c 'head -c 200 /backups/truncated.sql.gz > /backups/t.sql.gz && mv /backups/t.sql.gz /backups/truncated.sql.gz' \
        && dc exec -T database test -f /backups/truncated.sql.gz \
        && ! verify_new_backup truncated.sql.gz \
        && dc exec -T database sh -c 'test -d /backups && test ! -e /backups/truncated.sql.gz'
}
check "a fresh dump that fails its check is removed" truncated_backup_is_removed

# The uploads backup of the guide: the archive is made by the application
# image (no other image to pull) and written by the host shell, root-only.
# Keep in sync with "Sauvegardes" in doc/install.serveur.docker.md (same
# run options and archive commands; only the destination path differs)
uploads_backup() {
    (umask 077; f="${WORK_DIR}/backups/uploads.tar.gz"
        dc run --rm --no-deps -T php tar -C public/uploads -cz . > "${f}" && gzip -t "${f}" || { rm -f "${f}"; exit 1; })
}
uploads_backup_is_complete() {
    local listing
    uploads_backup && listing="$(tar -tzf "${WORK_DIR}/backups/uploads.tar.gz")" \
        && grep -qx './event/smoke.txt' <<< "${listing}"
}
check "the documented uploads backup holds the uploaded files" uploads_backup_is_complete
check "the uploads backup is readable by its owner only" \
    test "$(stat -c %a "${WORK_DIR}/backups/uploads.tar.gz")" = 600

# --- Restore (the procedure of doc/install.serveur.docker.md) ----------------

# verify_archive <file>: the guide's check of a dump, run inside the container
verify_archive() {
    dc exec -T -e "f=$1" database bash -o pipefail -c 'gzip -t "/backups/$f" && gunzip -c "/backups/$f" | tail -n 1 | grep "Dump completed"'
}
# (verify_new_backup, defined above, is the check of a dump just written: it
# removes the file on failure, so it is never used on an archive to restore)
# restore <file>: steps 1 to 5 of "Restaurer une sauvegarde", chained
restore() {
    verify_archive "$1" \
        && dc stop web php cron \
        && backup MARIADB_ROOT_PASSWORD avant-restauration \
        && verify_new_backup avant-restauration.sql.gz \
        && dc exec -T -e "f=$1" database bash -o pipefail -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "DROP DATABASE IF EXISTS $MARIADB_DATABASE; CREATE DATABASE $MARIADB_DATABASE" && gunzip -c "/backups/$f" | mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"' \
        && dc up --detach --wait --wait-timeout 300
}
# table_count <table>: 1 if the table exists in the application database, else 0
# (prints nothing when the query itself fails, so that a comparison fails)
table_count() {
    dc exec -T -e "t=$1" database sh -c 'mariadb -N -uroot -p"$MARIADB_ROOT_PASSWORD" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = \"$MARIADB_DATABASE\" AND table_name = \"$t\""'
}

# A table created after the backup: a restore into the existing database
# would leave it in place
dc exec -T database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE" -e "CREATE TABLE smoke_after_backup (id INT)"'
# Precondition: without it, the "removed" check below would pass on a table
# that never existed
check "a table exists that the backup does not contain" \
    test "$(table_count smoke_after_backup)" = 1
if restore ok.sql.gz >"${WORK_DIR}/body" 2>&1; then
    pass "the documented restore succeeds"
else
    tail -n 20 "${WORK_DIR}/body"
    fail "the documented restore succeeds"
fi
check "the restore removes the tables created after the backup" \
    test "$(table_count smoke_after_backup)" = 0
check "the restore brings back the dumped tables" \
    test "$(table_count migration_versions)" = 1
# Reads migration_versions with the application's own DATABASE_URL (the
# schema validation above only checks the mapping, it never reads the data)
check "the application user can read the restored database" \
    dc exec -T php php bin/console doctrine:migrations:up-to-date
check "the application answers again after the restore" test "$(status /login)" = 200

# --- Update (the sequence of "Mettre à jour", without the download steps) ----

# The backup is taken once web, php and cron are stopped (nothing can write
# after it, not even a request web had already passed to php); web and cron
# stay down while the schema migrates, so that the new code never serves a
# request on the old schema
update_stack() {
    dc stop web php cron \
        && backup MARIADB_ROOT_PASSWORD avant-maj \
        && verify_new_backup avant-maj.sql.gz \
        && dc up --detach --wait --wait-timeout 300 php \
        && [ "$(dc ps --status running --format '{{.Service}}' | sort | tr '\n' ' ')" = "database php " ] \
        && dc exec -T php php bin/console doctrine:migrations:migrate --no-interaction \
        && dc up --detach --wait --wait-timeout 300
}
# A real update changes the image: the same images under a new tag make
# compose recreate php (and later web and cron), as a new version would
php_before="$(dc ps -q php)"
if docker tag "${APP_IMAGE}:${APP_VERSION}" "${APP_IMAGE}:${NEXT_VERSION}" \
    && docker tag "${WEB_IMAGE}:${APP_VERSION}" "${WEB_IMAGE}:${NEXT_VERSION}"; then
    export APP_VERSION="${NEXT_VERSION}"
else
    # The update then runs on the same version, and the recreation check fails
    fail "the images can be tagged as a new version"
fi
check "the documented update sequence succeeds" update_stack
# php_before is not empty: otherwise any container would pass for a new one
runs_new_version() {
    local id
    id="$(dc ps -q php)" && [ -n "${php_before}" ] && [ -n "${id}" ] && [ "${id}" != "${php_before}" ] \
        && [ "$(docker inspect --format '{{.Config.Image}}' "${id}")" = "${APP_IMAGE}:${NEXT_VERSION}" ]
}
check "the update recreates php on the new version" runs_new_version
check "web and cron run again after the update" \
    test "$(dc ps --status running --format '{{.Service}}' | sort | tr '\n' ' ')" = "cron database php web "
check "the application answers after the update" test "$(status /login)" = 200

# --- Persistence -------------------------------------------------------------

dc exec -T php sh -c 'mkdir -p var/sessions/prod && printf x > var/sessions/prod/sess_smoke'
# A failed recreation would leave the original container, and its session
# file, in place: the persistence check below would pass without proving anything
check "the php container is recreated" \
    dc up --detach --wait --force-recreate php
check "sessions survive a php container recreation" \
    dc exec -T php test -f var/sessions/prod/sess_smoke

# --- Secrets as files (NAME_FILE, see doc/install.serveur.docker.md) ---------

# The guide's compose.override.yaml, for APP_SECRET and DATABASE_URL. The
# files are bind-mounted as they are: readable by www-data, as app.env.
printf '%s' "mysql://gestion_compte:${db_password}@database:3306/gestion_compte?serverVersion=mariadb-10.11.19&charset=utf8mb4" \
    > "${WORK_DIR}/database_url"
# Not the APP_SECRET of app.env, and with the newline an editor would leave
printf '%s\n' "${db_password}file" > "${WORK_DIR}/app_secret"
chmod 0644 "${WORK_DIR}/database_url" "${WORK_DIR}/app_secret"
cat > "${WORK_DIR}/secrets.yaml" <<EOF
services:
  php: &secrets
    environment:
      APP_SECRET_FILE: /run/secrets/app_secret
      DATABASE_URL_FILE: /run/secrets/database_url
    secrets: [app_secret, database_url]
  cron: *secrets
secrets:
  app_secret:
    file: "${WORK_DIR}/app_secret"
  database_url:
    file: "${WORK_DIR}/database_url"
EOF
dc_secrets() { docker compose -p "${PROJECT}" -f "${COMPOSE_FILE}" -f "${WORK_DIR}/secrets.yaml" --env-file "${WORK_DIR}/stack.env" "$@"; }

# From here on, the DATABASE_URL of app.env cannot connect: only the file can.
# (sed -i writes a new file: a container sees it once recreated.)
sed -i 's|^DATABASE_URL=.*|DATABASE_URL="mysql://gestion_compte:wrong@database:3306/gestion_compte?serverVersion=mariadb-10.11.19\&charset=utf8mb4"|' \
    "${WORK_DIR}/app.env"
# Precondition: without it, the checks below would pass with app.env alone
dc up --detach --wait --force-recreate php >/dev/null 2>&1
check "without the files, the wrong DATABASE_URL of app.env breaks the login page" \
    test "$(status /login)" = 500

check "php and cron start with secrets given as files" \
    dc_secrets up --detach --wait --wait-timeout 300 php cron
check "the login page reads the database through the file (php-fpm)" test "$(status /login)" = 200
check "a console command reads the database through the file (php)" \
    dc_secrets exec -T php php bin/console doctrine:migrations:up-to-date
check "a console command reads the database through the file (cron)" \
    dc_secrets exec -T cron php bin/console doctrine:migrations:up-to-date
check "the trailing newline of a file is not part of the secret" \
    dc_secrets exec -T -e expected="${db_password}file" php \
        php -r 'require "config/bootstrap.php"; exit($_SERVER["APP_SECRET"] === getenv("expected") ? 0 : 1);'
# Must fail, and for the right reason (a missing image would fail too)
refuses_missing_secret_file() {
    local out
    out="$(docker run --rm -v "${WORK_DIR}/app.env:/var/www/app/.env:ro" \
        -e DATABASE_URL_FILE=/run/secrets/missing "${APP_IMAGE}:${APP_VERSION}" true 2>&1)" && return 1
    grep -q 'DATABASE_URL_FILE: "/run/secrets/missing" is missing' <<< "${out}"
}
check "the image refuses to start when a secret file is missing" refuses_missing_secret_file

printf '\n%d passed, %d failed\n' "${PASSED}" "${FAILED}"
[ "${FAILED}" -eq 0 ]
