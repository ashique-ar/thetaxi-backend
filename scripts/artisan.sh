#!/usr/bin/env bash

# Run Laravel Artisan with the PHP CLI selected for this app.
set -euo pipefail

app_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
php_bin="$(bash "$app_root/scripts/php-cli.sh")"

exec "$php_bin" "$app_root/artisan" "$@"
