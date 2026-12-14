#!/usr/bin/env bash
# Installs PHP 8.6 CLI (plus the extensions the test suite needs) on an
# Ubuntu 24.04 (noble) sandbox, e.g. a Claude Code cloud session, and makes it
# the default `php`. Uses the ondrej/php PPA over plain HTTP via
# ppa.launchpad.net (ppa.launchpadcontent.net is often blocked by sandbox
# proxies); packages are still verified against the PPA signing key.
set -euo pipefail

if php -r 'exit(PHP_VERSION_ID >= 80600 ? 0 : 1);' 2>/dev/null; then
    echo "PHP $(php -r 'echo PHP_VERSION;') already installed."
    exit 0
fi

SUDO=""
if [ "$(id -u)" -ne 0 ]; then
    SUDO="sudo"
fi

KEY_FINGERPRINT="14AA40EC0831756756D7F66C4F4EA0AAE5267A6C"
KEYRING="/etc/apt/keyrings/ondrej-php.gpg"
LIST="/etc/apt/sources.list.d/ondrej-php.list"

tmpkey="$(mktemp)"
trap 'rm -f "$tmpkey"' EXIT
curl -fsSL "http://keyserver.ubuntu.com/pks/lookup?op=get&search=0x${KEY_FINGERPRINT}" \
    | gpg --dearmor > "$tmpkey"
if ! gpg --show-keys --with-colons "$tmpkey" | grep -q "^fpr:::::::::${KEY_FINGERPRINT}:"; then
    echo "Downloaded key does not match ${KEY_FINGERPRINT}" >&2
    exit 1
fi
$SUDO mkdir -p /etc/apt/keyrings
$SUDO install -m 0644 "$tmpkey" "$KEYRING"
echo "deb [signed-by=${KEYRING}] http://ppa.launchpad.net/ondrej/php/ubuntu noble main" \
    | $SUDO tee "$LIST" > /dev/null

$SUDO apt-get update -q \
    -o Dir::Etc::sourcelist="$LIST" -o Dir::Etc::sourceparts=- -o APT::Get::List-Cleanup=0
$SUDO env DEBIAN_FRONTEND=noninteractive apt-get install -y -q \
    php8.6-cli php8.6-sqlite3 php8.6-mysql php8.6-mbstring php8.6-intl php8.6-curl \
    php8.6-gd php8.6-bcmath php8.6-gmp php8.6-zip php8.6-xml
$SUDO update-alternatives --set php /usr/bin/php8.6

php -v | head -n 1
