(() => {
  const link = document.querySelector('[data-radio-link]');
  if (!link) return;
  const state = link.querySelector('[data-radio-state]');
  const current = link.querySelector('[data-radio-current]');
  let timer, pending = false;
  function show(live, title) {
    const label = live === true ? 'В эфире' : live === false ? 'Нет эфира' : 'Статус неизвестен';
    link.dataset.radioLive = live === true ? 'true' : live === false ? 'false' : 'unknown';
    state.textContent = label;
    current.textContent = title;
    current.hidden = !title;
    link.title = 'Радио Русь — ' + label + (title ? ' · ' + title : '');
    link.setAttribute('aria-label', link.title + ' (в новой вкладке)');
  }
  async function refresh() {
    clearTimeout(timer);
    if (pending || document.hidden) return;
    pending = true;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);
    try {
      const response = await fetch('https://s275108.hostiman.com/radio/api', {
        credentials: 'omit', referrerPolicy: 'no-referrer', signal: controller.signal
      });
      if (!response.ok) throw new Error('Radio status unavailable');
      const data = await response.json();
      if (data.ok !== true || typeof data.live !== 'boolean') throw new Error('Invalid radio status');
      const title = data.live && typeof data.current?.title === 'string' ? data.current.title.trim().slice(0, 200) : '';
      show(data.live, title);
    } catch {
      show(null, '');
    } finally {
      clearTimeout(timeout);
      pending = false;
      if (!document.hidden) timer = setTimeout(refresh, 30000);
    }
  }
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) clearTimeout(timer);
    else refresh();
  });
  refresh();
})();
