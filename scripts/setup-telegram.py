"""Verify bot, install private server config and configure the Mini App menu."""
from __future__ import annotations
import io
import json
import re
import sys
import urllib.request
from pathlib import Path
import paramiko

ROOT = Path(__file__).resolve().parents[1]

def load_env(path):
    result = {}
    for line in path.read_text(encoding='utf-8-sig').splitlines():
        if '=' in line and not line.lstrip().startswith('#'):
            key, value = line.split('=', 1)
            result[key.strip()] = value.strip()
    return result

def main():
    cfg = load_env(ROOT / 'deploy/telegram.local.env')
    token = cfg.get('TELEGRAM_BOT_TOKEN', '')
    if not re.fullmatch(r'\d+:[A-Za-z0-9_-]{20,}', token):
        print('Заполни TELEGRAM_BOT_TOKEN в deploy/telegram.local.env.')
        return 1
    def api(method, body):
        request = urllib.request.Request(
            f'https://api.telegram.org/bot{token}/{method}',
            data=json.dumps(body).encode(), headers={'Content-Type': 'application/json'})
        with urllib.request.urlopen(request, timeout=20) as response:
            value = json.load(response)
        if not value.get('ok'):
            raise RuntimeError('Telegram rejected operation')
        return value['result']
    try:
        bot = api('getMe', {})
        if bot['username'].lower() != cfg['TELEGRAM_BOT_USERNAME'].lstrip('@').lower():
            print('Токен принадлежит другому боту. Настройка остановлена.')
            return 1
        ssh = load_env(ROOT / 'deploy/beget-ssh.local.env')
        client = paramiko.SSHClient()
        client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
        try:
            client.connect(ssh['BEGET_SSH_HOST'], username=ssh['BEGET_SSH_USER'],
                           password=ssh['BEGET_SSH_PASSWORD'], timeout=20,
                           allow_agent=False, look_for_keys=False)
            with client.open_sftp() as sftp:
                home = sftp.normalize('.')
                private = home + '/nostradamus-1503.ru/.couples-miniapp'
                try:
                    sftp.stat(private)
                except OSError:
                    sftp.mkdir(private, mode=0o700)
                sftp.chmod(private, 0o700)
                content = "<?php\nreturn ['bot_token' => '" + token + "'];\n"
                target = private + '/telegram.php'
                # Open with restrictive permissions before writing the secret.
                with sftp.open(target, 'w') as remote:
                    sftp.chmod(target, 0o600)
                    remote.write(content)
        finally:
            client.close()
        api('setChatMenuButton', {'menu_button': {'type': 'web_app',
             'text': 'Открыть приложение', 'web_app': {'url': cfg['TELEGRAM_APP_URL']}}})
        print(f"Готово: @{bot['username']}, кнопка запуска настроена.")
        print('Main Mini App включается отдельно в @BotFather: Bot Settings > Configure Mini App.')
        return 0
    except Exception as exc:
        # Never print exception messages: HTTP exceptions may contain the token URL.
        print('Не удалось завершить настройку (' + type(exc).__name__ + '). Токен не выведен.')
        return 1

if __name__ == '__main__':
    sys.exit(main())
