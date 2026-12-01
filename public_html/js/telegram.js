(() => {
  const tg = window.Telegram?.WebApp;
  if (!tg?.initData) return;
  document.documentElement.classList.add('telegram-app');
  const updateInsets = () => {
    for (const side of ['top', 'bottom', 'left', 'right']) {
      const inset = (tg.safeAreaInset?.[side] || 0) + (tg.contentSafeAreaInset?.[side] || 0);
      document.documentElement.style.setProperty(`--miniapp-${side}`, `${inset}px`);
    }
  };
  updateInsets();
  tg.onEvent('safeAreaChanged', updateInsets);
  tg.onEvent('contentSafeAreaChanged', updateInsets);
  tg.ready();
  tg.expand();
  if (tg.isVersionAtLeast('6.1')) {
    tg.setHeaderColor('#0f0f12');
    tg.setBackgroundColor('#0f0f12');
  }
})();
