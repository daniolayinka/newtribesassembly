#!/bin/sh
# Development only: Google credentials stay outside the web root and Git.
set -eu
script_dir=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
wp_root=$(CDPATH= cd -- "$script_dir/../../../../.." && pwd)
client_file=${NTA_GOOGLE_CLIENT_FILE:-"$HOME/.config/newtribes/google-oauth-dev.json"}
if [ ! -f "$client_file" ]; then
    printf '%s\n' 'Google client JSON not found. Set NTA_GOOGLE_CLIENT_FILE to its private absolute path.' >&2
    exit 1
fi
umask 077
log_dir="$HOME/.config/newtribes"
mkdir -p "$log_dir"
printf '%s\n' 'Google sign-in dev site: http://localhost:8787/sign-in/'
printf '%s\n' 'Open it in Chrome to complete Google sign-in. Press Ctrl+C to stop.'
export NTA_GOOGLE_CLIENT_FILE="$client_file"
exec php -S localhost:8787 -t "$wp_root" "$script_dir/oauth-router.php" > "$log_dir/oauth-dev-server.log" 2>&1
