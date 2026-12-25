#!/usr/bin/env bash
# Installs Proxex on a normal Hostinger web hosting plan, and updates it when run again.
#
#   bash <(curl -fsSL https://raw.githubusercontent.com/anwarhk-19/proxex/HEAD/deploy/hostinger.sh) print.example.com
#
# Run it over SSH. It deletes nothing and touches no other website.
set -euo pipefail

COMPOSER_URL=https://github.com/composer/composer/releases/download/2.8.12/composer.phar
COMPOSER_SHA256=f446ea719708bb85fcbf4ef18def5d0515f1f9b4d703f6d820c9c1656e10a2f2
REPOSITORY=${PROXEX_REPOSITORY:-https://github.com/anwarhk-19/proxex.git}
APP=${PROXEX_DIR:-$HOME/proxex}

say() { printf '\n\033[1m%s\033[0m\n' "$*"; }
stop() { printf '\n\033[31m%s\033[0m\n' "$*" >&2; exit 1; }

find_php() {
    local candidate
    for candidate in php /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php /usr/bin/php8.4 /usr/bin/php8.3; do
        if command -v "$candidate" >/dev/null && "$candidate" -r 'exit(PHP_VERSION_ID >= 80300 && extension_loaded("pdo_mysql") ? 0 : 1);' 2>/dev/null; then
            PHP=$(command -v "$candidate")
            return
        fi
    done
    stop 'PHP 8.3 was not found. In hPanel, open PHP Configuration for this website and choose PHP 8.3 or 8.4.'
}

# Hostinger blocks some functions by default. The installer itself needs them, the website does not.
php_free() { "$PHP" -d disable_functions= "$@"; }

find_web_folder() {
    local parent=${DOMAIN#*.} name=${DOMAIN%%.*} folder
    for folder in "$HOME/domains/$DOMAIN/public_html" "$HOME/domains/$parent/public_html/$name"; do
        if [[ -e $folder || -L $folder ]]; then
            WEB=$folder
            return
        fi
    done
    stop "No folder was found for $DOMAIN. Add it in hPanel first (Websites, Add website, or Subdomains), then run this again."
}

# Hostinger's own Git deployment puts the app in the web folder itself. Then it stays there,
# and the .htaccess file next to it keeps everything but public/ private.
use_deployed_copy() {
    IN_PLACE=
    if [[ ! -L $WEB ]] && grep -qs '"name": "proxex/proxex"' "$WEB/composer.json"; then
        IN_PLACE=yes
        APP=$WEB
        [[ -f $APP/.htaccess ]] || stop 'The app on the server is an old copy. In hPanel, open Git and press Deploy, then run this again.'
    fi
}

get_code() {
    if [[ -n $IN_PLACE ]]; then
        say "Using the app in $APP"
    elif [[ -d $APP/.git ]]; then
        say 'Updating the app'
        git -C "$APP" pull --quiet --ff-only --autostash
    elif [[ -e $APP ]]; then
        stop "$APP already exists and is something else. Rename it, then run this again."
    else
        say 'Downloading the app'
        git clone --quiet --depth 1 "$REPOSITORY" "$APP"
    fi

    local composer=$APP/storage/composer.phar
    if ! echo "$COMPOSER_SHA256  $composer" | sha256sum --check --status 2>/dev/null; then
        curl -fsSL -o "$composer" "$COMPOSER_URL"
        echo "$COMPOSER_SHA256  $composer" | sha256sum --check --status || stop 'The download of Composer was damaged. Run this again.'
    fi
    cd "$APP"
    rm -f bootstrap/cache/{config,packages,services,routes-v7,events}.php
    php_free "$composer" install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
}

set_env() { # name, value
    NAME=$1 VALUE=$2 "$PHP" -r '
        $line = getenv("NAME")."=\x27".getenv("VALUE")."\x27";
        $env = file_get_contents(".env");
        $pattern = "/^".preg_quote(getenv("NAME"), "/")."=.*$/m";
        $env = preg_match($pattern, $env) ? preg_replace_callback($pattern, fn () => $line, $env) : rtrim($env)."\n".$line."\n";
        file_put_contents(".env", $env);'
}

configure() {
    if [[ -f .env.ready ]]; then return; fi

    say 'Your database (hPanel, Databases, Management)'
    local name user password
    while true; do
        read -rp 'Database name (such as u123456789_proxex): ' name
        read -rp 'Database user: ' user
        read -rsp 'Database password (nothing is shown while you type): ' password
        echo
        if [[ $password == *\'* || $password == *\\* ]]; then
            echo "Choose a database password without ' or \\ in it."
            continue
        fi
        NAME=$name USERNAME=$user PASSWORD=$password "$PHP" -r '
            try {
                $db = new PDO("mysql:host=".(getenv("PROXEX_DB_HOST") ?: "localhost").";dbname=".getenv("NAME"), getenv("USERNAME"), getenv("PASSWORD"));
                exit($db->query("show tables")->fetch() === false || $db->query("show tables like \x27print_files\x27")->fetch() !== false ? 0 : 2);
            } catch (PDOException) { exit(1); }' && break
        [[ $? == 2 ]] && echo 'That database already contains something else. Create a new, empty one.' || echo 'Could not connect with these details. Try again.'
    done

    if [[ -f .env ]]; then mv .env ".env.before-$(date +%s)"; fi
    # Only this account may read it.
    (umask 077 && cp .env.example .env)
    set_env APP_ENV production
    set_env APP_DEBUG false
    set_env APP_URL "https://$DOMAIN"
    set_env LOG_LEVEL warning
    set_env SESSION_SECURE_COOKIE true
    set_env DB_HOST "${PROXEX_DB_HOST:-localhost}"
    set_env DB_DATABASE "$name"
    set_env DB_USERNAME "$user"
    set_env DB_PASSWORD "$password"
    "$PHP" artisan key:generate --force --quiet
    touch .env.ready
}

publish() {
    [[ -L public/storage ]] || ln -s ../storage/app/public public/storage
    [[ -z $IN_PLACE ]] || return 0
    if [[ -L $WEB ]]; then
        [[ $(readlink "$WEB") == "$APP/public" ]] || stop "$WEB already points to something else."
        return
    fi

    # Hostinger's own welcome page may go aside. Anything else is somebody's website.
    local other
    other=$(find "$WEB" -mindepth 1 -maxdepth 1 ! -name default.php ! -name .well-known ! -name .htaccess ! -name cgi-bin | head -5)
    [[ -z $other ]] || stop "There is already a website in $WEB:"$'\n'"$other"$'\n''Nothing was changed there. Use an empty subdomain.'
    mv "$WEB" "$WEB.before-proxex"
    ln -s "$APP/public" "$WEB"
}

check_website() {
    say 'Checking the website'
    local probe answer
    probe=check-$(od -An -N8 -tx1 /dev/urandom | tr -d ' \n').php
    trap 'rm -f "$APP/public/'"$probe"'"' EXIT
    cat > "public/$probe" <<'PHP'
<?php
$missing = array_filter(['pdo_mysql', 'imagick', 'gd', 'fileinfo', 'mbstring', 'openssl'], fn ($name) => ! extension_loaded($name));
echo PHP_VERSION_ID < 80300 ? 'Choose PHP 8.3 or 8.4 for this website. It now uses '.PHP_VERSION.'.' : ($missing ? 'Turn on these PHP extensions: '.implode(', ', $missing).'.' : 'ok');
PHP
    answer=$(curl -fsS -m 20 "https://$DOMAIN/$probe" 2>&1) || true
    rm -f "public/$probe"
    if [[ $answer != ok ]]; then
        echo "$answer" | head -c 400
        stop "https://$DOMAIN is not ready yet. PHP settings are in hPanel, PHP Configuration. A new address or SSL certificate can take a while. Then run this again."
    fi
}

check_cron() {
    if curl -fsS -m 10 "https://$DOMAIN/up/deletions" >/dev/null 2>&1; then return; fi
    say 'One step left, and files are NOT deleted without it'
    cat <<TEXT
In hPanel, open Advanced, Cron Jobs. Choose Custom, paste this command, and set every field to * (every minute):

$PHP $APP/artisan schedule:run

Waiting for it to run. Leave this window open.
TEXT
    local try
    for try in $(seq 60); do
        if curl -fsS -m 10 "https://$DOMAIN/up/deletions" >/dev/null 2>&1; then
            echo 'It works.'
            return
        fi
        sleep 5
    done
    stop 'It has not run yet. Check the cron job, then run this again.'
}

main() {
    DOMAIN=${1:-}
    [[ -n $DOMAIN || ! -f $APP/.env ]] || DOMAIN=$(sed -nE "s|^APP_URL='?https://([^/']+).*|\1|p" "$APP/.env")
    [[ $DOMAIN =~ ^[a-z0-9-]+(\.[a-z0-9-]+)+$ ]] || stop 'Add the web address, such as: hostinger.sh print.example.com'

    find_php
    find_web_folder
    use_deployed_copy
    get_code
    configure
    php_free artisan migrate --force
    # A copy that hPanel updates must not keep old routes and pages in a cache.
    if [[ -n $IN_PLACE ]]; then php_free artisan optimize:clear --quiet; else php_free artisan optimize --quiet; fi
    publish
    check_website
    if ! php_free artisan proxex:setup --check; then
        say 'Your shop'
        until php_free artisan proxex:setup; do echo 'Try again.'; done
    fi
    curl -fsS -m 20 -o /dev/null "https://$DOMAIN/login" || stop "The sign-in page does not open. The reason is at the end of $APP/storage/logs/laravel.log"
    check_cron
    say "Ready: https://$DOMAIN/login"
}

# Read completely before it runs, because an update replaces this file.
main "$@"; exit
