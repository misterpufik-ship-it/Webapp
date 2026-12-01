"""Exercise real PHP HTTP endpoints in an isolated disposable file-storage site."""
import hashlib
import hmac
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
TOKEN = '123456789:test-fixture-secret-not-a-real-bot-token'

def signed(user_id):
    fields = {'auth_date': str(int(time.time())), 'user': json.dumps({'id': user_id, 'first_name': 'Test user'}, separators=(',', ':'))}
    secret = hmac.new(b'WebAppData', TOKEN.encode(), hashlib.sha256).digest()
    fields['hash'] = hmac.new(secret, '\n'.join(f'{k}={v}' for k, v in sorted(fields.items())).encode(), hashlib.sha256).hexdigest()
    return urllib.parse.urlencode(fields)

def main():
    with tempfile.TemporaryDirectory(prefix='couples-account-tests-') as temp:
        domain = Path(temp) / 'domain'
        site = domain / 'public_html' / 'WeApp'
        shutil.copytree(ROOT / 'public_html', site, ignore=shutil.ignore_patterns('*.local.php', '*.json'))
        private = domain / '.couples-miniapp'
        private.mkdir()
        (private / 'telegram.php').write_text("<?php return ['bot_token' => '" + TOKEN + "'];", encoding='utf-8')
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            port = sock.getsockname()[1]
        with open(Path(temp) / 'php.log', 'w', encoding='utf-8') as log:
            process = subprocess.Popen([shutil.which('php'), '-S', f'127.0.0.1:{port}', '-t', str(site)], stdout=log, stderr=log,
                creationflags=subprocess.CREATE_NO_WINDOW if os.name == 'nt' else 0)
            try:
                base = f'http://127.0.0.1:{port}/api/'
                for _ in range(100):
                    try:
                        urllib.request.urlopen(base + 'health.php', timeout=1).close()
                        break
                    except OSError:
                        time.sleep(0.05)
                count = 0
                def request(endpoint, body=None, token='', expect=200):
                    nonlocal count
                    req = urllib.request.Request(base + endpoint, data=json.dumps(body).encode() if body is not None else None,
                        headers={'Content-Type': 'application/json', 'X-Account-Token': token})
                    try:
                        with urllib.request.urlopen(req, timeout=10) as response:
                            status, data = response.status, json.load(response)
                    except urllib.error.HTTPError as error:
                        status, data = error.code, json.load(error)
                    assert status == expect, (endpoint, expect, status, data)
                    count += 1
                    return data

                owner = request('account.php', {'action': 'bootstrap'})['token']
                stranger = request('account.php', {'action': 'bootstrap'})['token']
                request('account.php', {'action': 'bootstrap', 'init_data': 'forged'}, expect=409)
                pair = request('pair.php', {'action': 'create', 'display_name': 'Owner'}, owner)['pair']
                code, invite = pair['code'], pair['invite']
                profile = {'display_name': 'Owner', 'questionnaire': {'block_a': {'A6_hard_topics': 'private owner fact'}, 'nicknames': {'call_partner': 'Sun'}}}
                request('pair.php', {'action': 'save_profile', 'code': code, 'role': 'owner', 'profile': profile}, owner)
                request('pair.php?code=' + code, token=stranger, expect=403)
                request('pair.php', {'action': 'save_profile', 'code': code, 'role': 'owner', 'profile': {}}, stranger, expect=403)
                request('pair.php', {'action': 'translate_context', 'code': code, 'role': 'partner'}, owner, expect=403)
                request('pair.php', {'action': 'create', 'display_name': 'Guest'}, expect=403)

                link = request('account.php', {'action': 'issue_link', 'kind': 'telegram'}, owner)['link']
                request('account.php', {'action': 'redeem_link', 'kind': 'telegram', 'link': link}, stranger, expect=409)
                tg = request('account.php', {'action': 'bootstrap', 'init_data': signed(1001)})['token']
                linked = request('account.php', {'action': 'redeem_link', 'kind': 'telegram', 'link': link, 'init_data': signed(1001)}, tg)
                assert linked['account']['pair']['code'] == code and linked['account']['telegram_linked']
                assert linked['account']['profile'] == profile
                tg = linked['token']
                request('account.php', {'action': 'redeem_link', 'kind': 'telegram', 'link': link, 'init_data': signed(1001)}, tg, expect=409)
                restored = request('account.php', {'action': 'bootstrap', 'init_data': signed(1001)})
                assert restored['account']['pair']['role'] == 'owner'
                assert request('account.php', {'action': 'me'}, owner)['account']['telegram_linked']

                partner = request('account.php', {'action': 'bootstrap', 'init_data': signed(1002)})['token']
                joined = request('pair.php', {'action': 'join', 'invite': invite, 'display_name': 'Partner'}, partner)
                assert joined['pair']['role'] == 'partner'
                request('pair.php', {'action': 'join', 'invite': invite, 'display_name': 'Third'}, stranger, expect=403)
                request('pair.php', {'action': 'save_profile', 'code': code, 'role': 'owner', 'profile': {}}, partner, expect=403)
                context = request('pair.php', {'action': 'translate_context', 'code': code, 'role': 'partner'}, partner)
                assert 'private owner fact' not in json.dumps(context)
                assert request('pair.php', {'action': 'join', 'invite': invite, 'display_name': 'Owner'}, owner)['pair']['role'] == 'owner'

                browser_link = request('account.php', {'action': 'issue_link', 'kind': 'browser'}, partner)['link']
                browser = request('account.php', {'action': 'redeem_link', 'kind': 'browser', 'link': browser_link}, stranger)
                assert browser['account']['pair']['role'] == 'partner'
                request('account.php', {'action': 'redeem_link', 'kind': 'browser', 'link': browser_link}, stranger, expect=409)
                conflict_link = request('account.php', {'action': 'issue_link', 'kind': 'browser'}, owner)['link']
                request('account.php', {'action': 'redeem_link', 'kind': 'browser', 'link': conflict_link}, partner, expect=409)

                expired = request('account.php', {'action': 'issue_link', 'kind': 'browser'}, owner)['link']
                state = json.loads((private / 'accounts.json').read_text(encoding='utf-8'))
                state['links'][hashlib.sha256(expired.encode()).hexdigest()]['expires'] = 1
                (private / 'accounts.json').write_text(json.dumps(state), encoding='utf-8')
                request('account.php', {'action': 'redeem_link', 'kind': 'browser', 'link': expired}, owner, expect=409)

                # Importing a legacy questionnaire creates a new identity, never claims the old pair.
                legacy = request('account.php', {'action': 'bootstrap'})['token']
                imported = request('account.php', {'action': 'migrate', 'code': code, 'role': 'owner', 'display_name': 'Legacy', 'questionnaire': {'block_a': {'A1_upset_need': 'Imported'}}}, legacy)
                assert imported['account']['pair']['code'] != code
                assert imported['account']['profile']['questionnaire']['block_a']['A1_upset_need'] == 'Imported'
                assert request('account.php', {'action': 'me'}, owner)['account']['profile'] == profile
                request('pair.php', {'action': 'join', 'invite': invite, 'display_name': 'Legacy'}, legacy, expect=403)
                print(f'{count} HTTP checks passed: web, Telegram, linking, replay, expiry, invite, access control, legacy import')
            finally:
                process.terminate()
                process.wait(timeout=10)

if __name__ == '__main__':
    main()
