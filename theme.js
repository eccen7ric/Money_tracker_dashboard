// cards slide in as you scroll; summary numbers count up
(() => {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches || !window.IntersectionObserver) return;
  function countUp(el) {
    const text = el.textContent, target = parseFloat(text.replace(/[^\d.]/g, ''));
    if (!target) return;
    const rupee = text.includes('₹'), decimals = (text.split('.')[1] || '').length;
    const sign = text.includes('-') ? '-' : '';
    const start = performance.now();
    (function step(now) {
      const p = Math.max(0, Math.min(1, (now - start) / 1100));
      el.textContent = p === 1 ? text : sign + (rupee ? '₹' : '') + (target * (1 - (1 - p) ** 3))
        .toLocaleString('en-US', {minimumFractionDigits: decimals, maximumFractionDigits: decimals});
      if (p < 1) requestAnimationFrame(step);
    })(start);
  }
  const watch = new IntersectionObserver(entries => entries.forEach(e => {
    if (!e.isIntersecting) return;
    watch.unobserve(e.target);
    e.target.classList.remove('hide');
    e.target.querySelectorAll('.big').forEach(countUp);
  }));
  document.querySelectorAll('.card').forEach((card, i) => {
    card.classList.add('hide');
    card.style.transitionDelay = card.parentElement.classList.contains('grid') ? (i % 6) * 70 + 'ms' : '0ms';
    // remove the stagger delay afterwards so hover stays quick
    card.addEventListener('transitionend', () => card.style.transitionDelay = '0ms', {once: true});
    watch.observe(card);
  });
})();

// 12-hour time boxes (hour, minutes, AM/PM) on every page.
// The original box is kept hidden and still sends 24-hour time, so PHP and MySQL need no change.
document.querySelectorAll('input[type="time"]').forEach(input => {
  const pad = n => String(n).padStart(2, '0');
  const select = (name, first, values) => {
    const s = document.createElement('select');
    s.setAttribute('aria-label', name);
    if (first) s.add(new Option(first, ''));   // AM/PM has no blank choice
    values.forEach(v => s.add(new Option(v, v)));
    s.style.cssText = 'display:inline-block;width:auto;margin:6px 8px 0 0';
    return s;
  };
  const hour = select('Hour', 'Hour', Array.from({length: 12}, (_, i) => String(i + 1)));
  const minute = select('Minutes', 'Min', Array.from({length: 60}, (_, i) => pad(i)));
  const half = select('AM or PM', null, ['AM', 'PM']);

  if (input.value) {
    const [h, m] = input.value.split(':').map(Number);
    hour.value = String(h % 12 || 12);
    minute.value = pad(m);
    half.value = h < 12 ? 'AM' : 'PM';
  }
  else if (input.name.includes('exit')) half.value = 'PM';   // leaving is usually in the afternoon
  input.type = 'hidden';
  const row = document.createElement('span');
  row.style.display = 'block';
  row.append(hour, minute, half);
  input.after(row);

  row.addEventListener('change', e => {
    if (e.target === hour) {
      if (!hour.value) minute.value = '';
      else if (!minute.value) minute.value = '00';
    }
    const done = hour.value && minute.value;
    const started = hour.value || minute.value;
    input.value = done ? pad(hour.value % 12 + (half.value === 'PM' ? 12 : 0)) + ':' + minute.value : '';
    half.setCustomValidity(started && !done ? 'Choose the hour and minutes.' : '');
  });
});

// search box: hides rows that do not match
document.getElementById('search')?.addEventListener('input', e => {
  const text = e.target.value.trim().toLowerCase();
  document.querySelectorAll('tr:not(:first-child), .item').forEach(row => {
    row.style.display = row.textContent.toLowerCase().includes(text) ? '' : 'none';
  });
});
