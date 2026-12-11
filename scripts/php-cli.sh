#!/usr/bin/env bash

# Print a PHP CLI whose major/minor version matches this app's Composer requirement.
set -euo pipefail

app_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$app_root"

php_requirement_line="$(grep -m1 -E '^[[:space:]]*"php"[[:space:]]*:' composer.json || true)"
required_php_minor="$(printf '%s\n' "$php_requirement_line" | sed -nE 's/^[[:space:]]*"php"[[:space:]]*:[[:space:]]*"[^0-9]*([0-9]+\.[0-9]+).*/\1/p')"

if [[ -z "$required_php_minor" ]]; then
    echo "Could not read the PHP version from composer.json." >&2
    exit 2
fi

php_bin="${PHP_BIN:-}"
if [[ -z "$php_bin" ]]; then
    php_bin="$(command -v "php${required_php_minor}" || command -v php || true)"
fi

if [[ -z "$php_bin" ]]; then
    echo "No PHP CLI was found. Install PHP ${required_php_minor} or set PHP_BIN to its path." >&2
    exit 127
fi

if ! actual_php_minor="$("$php_bin" -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;' 2>/dev/null)"; then
    echo "PHP_BIN does not point to a working PHP CLI: $php_bin" >&2
    exit 126
fi

if [[ "$actual_php_minor" != "$required_php_minor" ]]; then
    echo "This app requires PHP ${required_php_minor}. The selected CLI is PHP ${actual_php_minor}. Set PHP_BIN to the matching PHP CLI." >&2
    exit 2
fi

printf '%s\n' "$php_bin"
