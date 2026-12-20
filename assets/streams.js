/** Kept independent of the browser so duration boundaries can be checked directly. */
function ntaStreamCountdownParts(seconds) {
  const total = Math.max(0, Math.ceil(seconds));
  return {days: Math.floor(total / 86400), hours: Math.floor(total % 86400 / 3600), minutes: Math.floor(total % 3600 / 60), seconds: total % 60};
}
(() => {
  const root = document.querySelector('[data-nta-stream]');
  if (!root) return;
  const poster = root.querySelector('[data-stream-poster]');
  const image = root.querySelector('[data-stream-image]');
  const status = root.querySelector('[data-stream-status]');
  const counter = root.querySelector('[data-stream-countdown]');
  const startDate = root.querySelector('[data-stream-start]');
  const message = root.querySelector('[data-stream-message]');
  const refresh = root.querySelector('[data-stream-refresh]');
  const feedback = root.querySelector('[data-stream-feedback]');
  const player = root.querySelector('[data-stream-player]');
  const controls = root.querySelector('[data-stream-controls]');
  let event = null, clockAt = performance.now(), serverAt = Date.now() / 1000, playing = '', timer, inFlight = false;
  const serverNow = () => serverAt + (performance.now() - clockAt) / 1000;
  const labels = {countdown: 'Scheduled Stream', waiting: 'Starting soon', live: 'Live now', ended: 'This gathering has ended.', empty: 'Join our next gathering.'};
  function tick() {
    if (event && event.state !== 'ended' && serverNow() >= event.end) { render({...event, state: 'ended', confirmed: true, serverTime: serverNow()}); poll(); return; }
    if (!event || !['countdown', 'waiting'].includes(event.state)) return;
    const seconds = event.state === 'waiting' ? 0 : Math.max(0, Math.ceil(event.start - serverNow()));
    const parts = ntaStreamCountdownParts(seconds);
    for (const [unit, value] of Object.entries(parts)) {
      const label = counter.querySelector(`[data-stream-unit="${unit}"]`);
      if (label) label.textContent = String(value).padStart(2, '0');
    }
    counter.setAttribute('aria-label', Object.entries(parts).map(([unit, value]) => `${value} ${value === 1 ? unit.slice(0, -1) : unit}`).join(', ') + ' until the gathering');
    if (seconds === 0) {
      status.textContent = event.interrupted ? 'Broadcast interrupted' : labels.waiting;
      message.textContent = event.interrupted ? 'We’re checking for the next live stream. Use the refresh button to check again.' : 'We’ll begin here as soon as the broadcast is live.';
    }
  }
  function render(next) {
    // Do not interrupt a confirmed live player during a temporary YouTube API failure.
    if (event?.state === 'live' && next.id === event.id && next.occurrence === event.occurrence && next.confirmed === false && serverNow() < event.end) { next.state = 'live'; next.video = event.video; }
    const previous = event;
    // Keep the interruption visible while the same occurrence awaits a replacement.
    if (next.state === 'waiting' && previous?.id === next.id && previous.occurrence === next.occurrence
        && (previous.state === 'live' || previous.interrupted)) next.interrupted = true;
    if (next.state === 'empty' && previous && serverNow() >= previous.end) {
      next = {...previous, state: 'ended', serverTime: next.serverTime, confirmed: true};
    }
    root.hidden = next.state === 'empty';
    event = next;
    window.dispatchEvent(new CustomEvent('nta:stream', {detail: next}));
    const feedbackButton = root.querySelector('[data-open-feedback]');
    document.querySelectorAll('[data-open-feedback]').forEach(button => { button.hidden = next.state !== 'live'; });
    serverAt = next.serverTime; clockAt = performance.now();
    const live = next.state === 'live';
    root.dataset.streamState = next.state;
    if (controls) controls.hidden = live;
    root.setAttribute('aria-label', live ? 'Live broadcast' : 'Online gathering. Focus to reveal stream controls.');
    status.textContent = labels[next.state] || labels.waiting;
    if (startDate && next.start) {
      startDate.dateTime = new Date(next.start * 1000).toISOString();
      startDate.textContent = new Intl.DateTimeFormat('en-GB', {weekday:'long',day:'numeric',month:'long',year:'numeric',hour:'2-digit',minute:'2-digit',hour12:true,timeZoneName:'short',timeZone:next.timezone || 'UTC'}).format(new Date(next.start * 1000));
    }
    message.hidden = next.state === 'countdown' || (next.state === 'waiting' && !next.interrupted);
    counter.hidden = !['countdown', 'waiting'].includes(next.state);
    poster.hidden = live;
    refresh.hidden = live || next.state === 'ended';
    player.hidden = !live;
    if (next.thumbnail) { image.src = next.thumbnail; image.hidden = false; } else { image.hidden = true; image.removeAttribute('src'); }
    message.textContent = next.state === 'ended' ? 'Continue studying and reflecting through our messages and teaching notes.' : next.state === 'empty' ? 'See our meeting schedule below, or explore past messages.' : next.state === 'live' ? 'You’re joining live. Use the player controls to enable sound or enter fullscreen.' : 'Gather with us for worship, the Word, and prayer.';
    if (live && playing !== next.video) {
      const frame = document.createElement('iframe');
      frame.src = `https://www.youtube.com/embed/${encodeURIComponent(next.video)}?autoplay=1&mute=1&playsinline=1&controls=1&fs=1&rel=0`;
      frame.title = next.title || 'New Tribes Assembly live broadcast';
      frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
      frame.allowFullscreen = true;
      frame.referrerPolicy = 'strict-origin-when-cross-origin';
      player.replaceChildren(frame);
      playing = next.video;
    } else if (!live && playing) { player.replaceChildren(); playing = ''; }
    tick();
  }
  async function poll(force = false) {
    if (inFlight) { if (force) feedback.textContent = 'A check is already running. Please try again in a moment.'; return; }
    inFlight = true;
    if (force) { refresh.disabled = true; refresh.textContent = 'Checking…'; feedback.textContent = 'Looking for the live broadcast…'; }
    try {
      const response = await fetch(force ? root.dataset.refreshEndpoint : root.dataset.endpoint, {method: force ? 'POST' : 'GET', cache: 'no-store', credentials: 'same-origin', headers: {Accept: 'application/json'}});
      if (response.ok) {
        const next = await response.json();
        if (['empty', 'countdown', 'waiting', 'live', 'ended'].includes(next.state)) render(next);
        if (force) feedback.textContent = next.refreshNotice || 'Check complete.';
      }
      else if (force) feedback.textContent = 'The check could not be completed. Please try again.';
    } catch (_) { if (force) feedback.textContent = 'Connection interrupted. Please try again.'; }
    if (force) { refresh.textContent = 'Check for live stream ↻'; setTimeout(() => { refresh.disabled = false; }, 60000); }
    inFlight = false;
    clearTimeout(timer);
    timer = setTimeout(() => poll(), document.hidden ? 60000 : 30000);
  }
  try { render(JSON.parse(root.dataset.initial)); } catch (_) { /* Poll supplies fresh state if initial markup is unavailable. */ }
  setInterval(tick, 1000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) { clearTimeout(timer); poll(); } });
  refresh.addEventListener('click', () => poll(true));
  poll();
})();
