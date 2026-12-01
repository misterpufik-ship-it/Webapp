# OpenRouter transport on BeGet

Direct requests from the hosting account returned HTTP 403 with `Access denied by security policy`, while the same key worked through the supplied VLESS/Reality route.
The source of the provider policy change is unknown; this is not an API-key validation failure.

Private deployment configuration supports:

- `openrouter_proxy`: cURL proxy URL, e.g. `socks5h://127.0.0.1:19088`.
- `openrouter_proxy_start`: absolute path to a private startup script.

Store Xray and its credentials outside `public_html`, in a directory accessible to the site's dedicated PHP user.
BeGet uses a different user for web PHP than for SSH, so an SSH-only directory is insufficient.
Use `scripts/ensure-openrouter-proxy.sh` alongside `xray` and `config.json`.
The config must listen only on loopback and have a dedicated, unused port.
The script detects a running listener and otherwise starts Xray detached, allowing startup before its shell exits.
The application starts it on demand, so it does not require a system-wide proxy or a desktop session.

Do not commit server configs, proxy credentials or provider keys.
Diagnostics log only HTTP status, cURL error number and proxy usage; message text and credentials are excluded.
Check actual generation through web PHP, including startup with the proxy stopped, rather than relying on SSH or the health endpoint alone.
