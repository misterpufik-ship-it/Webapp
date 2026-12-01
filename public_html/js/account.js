const TOKEN_KEY = 'couples_account_token_v1';
const BOT = 'https://t.me/WeAppbot';
const BASE = new URL('../', import.meta.url).href;
const element = id => document.getElementById(id);
const tg = () => window.Telegram?.WebApp;

export const Account = {
  data: null,
  pendingInvite: '',
  legacy: null,
  headers() { return {'Content-Type': 'application/json', 'X-Account-Token': localStorage.getItem(TOKEN_KEY) || ''}; },
  async request(body) {
    const response = await fetch('api/account.php', {method: 'POST', headers: this.headers(), body: JSON.stringify(body), cache: 'no-store'});
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.error || 'Не удалось подключить профиль.');
    if (result.token) localStorage.setItem(TOKEN_KEY, result.token);
    if (result.account) { this.data = result.account; this.render(); }
    return result;
  },
  message(text) { element('account-status').textContent = text; },
  render() {
    const linked = this.data?.telegram_linked;
    this.message(linked ? `Telegram привязан · ${this.data.name || 'твой профиль'}. Сайт и Telegram используют одну анкету.` : 'Вход через сайт. Привяжи Telegram, чтобы открывать эту же анкету в боте.');
    element('btn-link-telegram').hidden = linked;
    element('btn-browser-link').hidden = !linked;
    element('btn-account-refresh').hidden = !!tg()?.initData;
  },
  telegramInvite() { return this.data?.invite ? `${BOT}?startapp=p_${this.data.invite}` : ''; },
  webInvite() { return this.data?.invite ? `${BASE}?invite=${this.data.invite}` : ''; },
  async refresh() { return this.request({action: 'me'}); },
  async bootstrap(legacy) {
    this.legacy = legacy;
    const url = new URL(location.href);
    const start = tg()?.initDataUnsafe?.start_param || url.searchParams.get('tgWebAppStartParam') || '';
    this.pendingInvite = /^p_[a-f0-9]{32}$/.test(start) ? start.slice(2) : (url.searchParams.get('invite') || '');
    const connect = new URLSearchParams(url.hash.slice(1)).get('connect');
    const link = /^l_[a-f0-9]{32}$/.test(start) ? start.slice(2) : connect;
    element('btn-link-telegram').onclick = () => this.issue('telegram');
    element('btn-browser-link').onclick = () => this.issue('browser');
    element('btn-account-refresh').onclick = () => location.reload();
    element('btn-migrate-account').onclick = async () => {
      try {
        await this.request({action: 'migrate', ...this.legacy, display_name: element('input-name').value.trim() || this.legacy.display_name});
        this.message('Анкета сохранена в новой паре. Пригласи партнёра по новой ссылке.');
        location.reload();
      } catch (error) { this.message(error.message); }
    };
    await this.request({action: 'bootstrap', init_data: tg()?.initData || ''});
    if (link) {
      element('account-confirm').hidden = false;
      element('btn-confirm-link').textContent = connect ? 'Открыть мой профиль в этом браузере' : 'Привязать мой Telegram к профилю с сайта';
      element('btn-confirm-link').onclick = async () => {
        try {
          await this.request({action: 'redeem_link', link, kind: connect ? 'browser' : 'telegram', init_data: tg()?.initData || ''});
          url.hash = ''; url.searchParams.delete('tgWebAppStartParam');
          history.replaceState({}, '', url.pathname + url.search);
          // Telegram retains start_param until closed. Hide this used prompt for this session.
          sessionStorage.setItem('couples_used_link', link);
          location.reload();
        } catch (error) { this.message(error.message); }
      };
      if (sessionStorage.getItem('couples_used_link') === link) element('account-confirm').hidden = true;
    }
    if (legacy.code && !this.data.pair) {
      element('btn-migrate-account').hidden = false;
      this.message('В браузере есть старая анкета. Сохрани её в новой защищённой паре и пригласи партнёра заново. Старые данные останутся сохранены.');
    }
    return this.data;
  },
  async issue(kind) {
    try {
      if (this.legacy?.code && !this.data.pair) throw new Error('Сначала перенеси старую анкету кнопкой ниже.');
      const result = await this.request({action: 'issue_link', kind});
      const url = kind === 'telegram' ? `${BOT}?startapp=l_${result.link}` : `${BASE}#connect=${result.link}`;
      const anchor = element('account-private-link');
      anchor.href = url;
      anchor.onclick = event => {
        if (kind === 'browser' && tg()?.initData) { event.preventDefault(); tg().openLink(url); }
        else if (kind === 'telegram' && tg()?.initData) { event.preventDefault(); tg().openTelegramLink(url); }
      };
      anchor.textContent = kind === 'telegram' ? 'Открыть Telegram и привязать мой профиль' : 'Открыть мой профиль в браузере';
      anchor.hidden = false;
      element('btn-copy-private-link').hidden = false;
      element('btn-copy-private-link').onclick = async () => {
        try { await navigator.clipboard.writeText(url); this.message('Личная ссылка скопирована. Открой её на своём устройстве в течение 10 минут.'); }
        catch { this.message('Открой личную ссылку ниже или скопируй её адрес вручную.'); }
      };
      this.message('Это твоя личная одноразовая ссылка на 10 минут. Не отправляй её партнёру.');
    } catch (error) { this.message(error.message); }
  },
};
