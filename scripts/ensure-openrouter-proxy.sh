#!/bin/sh
# Install outside public_html; private config.json is provisioned separately.
set -eu
proxy_dir=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
if /usr/local/bin/php8.3 -r '$s = @fsockopen("127.0.0.1", 19088, $e, $m, 2); if ($s) { fclose($s); exit(0); } exit(1);'; then
    exit 0
fi
cd "$proxy_dir"
nohup setsid "$proxy_dir/xray" run -config "$proxy_dir/config.json" > "$proxy_dir/runtime.log" 2>&1 < /dev/null &
# Allow the child to detach before the hosting shell exits.
sleep 1
