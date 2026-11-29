(() => {
  const passwordToggle = document.querySelector('[data-toggle-password]');
  if (passwordToggle) passwordToggle.addEventListener('click', () => {
    const input = document.getElementById(passwordToggle.getAttribute('aria-controls'));
    const show = input.type === 'password'; input.type = show ? 'text' : 'password';
    passwordToggle.textContent = show ? 'Hide' : 'Show';
    passwordToggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  });
  document.querySelectorAll('[data-auth-register], [data-auth-recovery]').forEach(link => link.addEventListener('click', e => {
    e.preventDefault(); const help = document.getElementById('member-help'); help.open = true;
    help.querySelector('select[name="mode"]').value = link.hasAttribute('data-auth-recovery') ? 'recover' : 'register';
    help.scrollIntoView({behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth', block: 'start'});
    help.querySelector('input[type="tel"]').focus({preventScroll: true});
  }));
  const eventStatus = document.querySelector('[data-event-status]');
  if (eventStatus) {
    async function updateEvent() {
      try {
        const response = await fetch(eventStatus.dataset.endpoint, {cache: 'no-store'});
        if (!response.ok) return;
        const current = await response.json(), now = current.serverTime;
        if (current.id === Number(eventStatus.dataset.eventId) && current.occurrence !== eventStatus.dataset.occurrence) {
          eventStatus.dataset.start = current.start; eventStatus.dataset.end = current.end; eventStatus.dataset.occurrence = current.occurrence;
          const schedule = document.querySelector('[data-event-schedule]');
          const format = new Intl.DateTimeFormat('en-GB', {day:'numeric', month:'long', year:'numeric', hour:'2-digit', minute:'2-digit', timeZoneName:'short', timeZone:current.timezone});
          if (schedule) schedule.textContent = `${format.format(new Date(current.start * 1000))} – ${format.format(new Date(current.end * 1000))}`;
        }
        const start = Number(eventStatus.dataset.start), end = Number(eventStatus.dataset.end);
        eventStatus.textContent = !start || !end ? 'Schedule to be confirmed' : now >= end ? 'This meeting has ended' : now < start ? 'Scheduled stream' : current.id === Number(eventStatus.dataset.eventId) && current.state === 'live' ? 'Live now' : 'Starting soon';
      } catch (_) { /* Retain the last server-rendered status. */ }
    }
    updateEvent(); setInterval(() => { if (!document.hidden) updateEvent(); }, 30000);
  }
  window.addEventListener('nta:stream', ({detail}) => {
    document.querySelectorAll('[data-event-card]').forEach(card => {
      if (['ended', 'empty'].includes(detail.state)) { if (Number(card.dataset.end) <= detail.serverTime) card.hidden = true; return; }
      if (Number(card.dataset.eventCard) !== detail.id) { if (Number(card.dataset.end) <= detail.serverTime) card.hidden = true; return; }
      card.hidden = false; card.dataset.end = detail.end;
      const date = card.querySelector('[data-event-card-date]');
      if (date) {
        date.dateTime = new Date(detail.start * 1000).toISOString();
        date.textContent = new Intl.DateTimeFormat('en-GB', {weekday:'short',day:'numeric',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit',timeZoneName:'short',timeZone:detail.timezone}).format(new Date(detail.start * 1000));
      }
      const label = card.querySelector('[data-event-card-state]');
      if (label) label.textContent = detail.state === 'live' ? 'Live now' : detail.state === 'waiting' ? 'Starting soon' : detail.recurring ? 'Recurring stream' : 'Scheduled stream';
    });
  });
  const list = document.querySelector('[data-playlist]');
  if (list) {
    const more = list.querySelector('[data-playlist-more]');
    const status = list.querySelector('[data-playlist-status]');
    let page = '', busy = false;
    async function load() {
      if (busy) return;
      busy = true; more.disabled = true; status.textContent = 'Loading videos…';
      try {
        const url = new URL(list.dataset.endpoint); if (page) url.searchParams.set('page', page);
        const response = await fetch(url); const data = await response.json();
        if (!response.ok) throw new Error(data.message);
        data.videos.forEach(video => {
          const button = document.createElement('button'); button.type = 'button'; button.textContent = video.title;
          button.addEventListener('click', () => {
            list.querySelector('iframe').src = `https://www.youtube.com/embed/${encodeURIComponent(video.id)}?autoplay=1&rel=0`;
            list.querySelectorAll('[aria-current]').forEach(item => item.removeAttribute('aria-current')); button.setAttribute('aria-current', 'true');
          });
          list.querySelector('[data-playlist-videos]').append(button);
        });
        page = data.next; more.hidden = !page; more.textContent = 'Load more videos'; status.textContent = '';
      } catch (error) { status.textContent = error.message || 'The video list could not be loaded. You can still use the playlist player.'; }
      busy = false; more.disabled = false;
    }
    more.addEventListener('click', load); load();
  }
  const lesson = document.querySelector('[data-lesson-form]');
  if (lesson) lesson.addEventListener('submit', async e => {
    e.preventDefault(); const button = lesson.querySelector('button'), output = lesson.querySelector('[data-lesson-result]'); button.disabled = true;
    const answers = []; for (const [key, value] of new FormData(lesson)) if (key.startsWith('answer_')) answers[Number(key.slice(7))] = Number(value);
    try {
      const response = await fetch(lesson.dataset.endpoint, {method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': lesson.dataset.nonce}, body: JSON.stringify({answers})});
      const result = await response.json(); if (!response.ok) throw new Error(result.message);
      output.textContent = result.passed ? `Lesson complete. Course progress: ${result.progress.percent}%.` : `Your score is ${result.score}%. Review the lesson and try again.`;
      if (!result.passed) button.disabled = false;
    } catch (error) { output.textContent = error.message || 'Your progress could not be saved.'; button.disabled = false; }
  });
})();
