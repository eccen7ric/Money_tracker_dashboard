// Move between pages without reloading: fetch the next page and swap it in.
(() => {
  if (!window.fetch || !history.pushState) return;
  let latest = 0, saving = false;
  let shown = location.pathname + location.search;

  // is this an address of one of the app's own pages?
  const ours = url => url.origin === location.origin &&
    (/\/$|\.php$/.test(url.pathname)) && !url.pathname.endsWith('export.php');

  function run(old) {
    return new Promise(done => {
      const s = document.createElement('script');
      if (old.src) {
        // the chart library only needs loading once
        if (old.src.includes('chart.umd') && window.Chart) return done();
        s.src = old.src;
        s.onload = s.onerror = () => { done(); };
        document.body.append(s);
      } else {
        s.textContent = '(() => {' + old.textContent + '\n})();';   // lets the same page run twice
        document.body.append(s);
        s.remove();
        done();
      }
    });
  }

  async function show(response, push, hash) {
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const app = page.querySelector('.app');
    if (!app) { location.href = response.url; return; }   // an error message page

    // fade the old page out before swapping
    const mine = latest;
    const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!calm) {
      document.querySelector('main')?.classList.add('leaving');
      await new Promise(done => setTimeout(done, 180));
      if (mine !== latest) return;   // another page was clicked meanwhile
    }

    if (window.Chart) Object.values(Chart.instances).forEach(c => c.destroy());
    const url = response.url + hash;
    if (push) history.pushState(null, '', url);
    shown = location.pathname + location.search;
    document.title = page.title;
    const scripts = [...page.body.querySelectorAll('script')].filter(s => !s.src.includes('nav.js'));
    scripts.forEach(s => s.remove());
    document.querySelectorAll('body > script[src]:not([src*="nav.js"]):not([src*="chart.umd"])').forEach(s => s.remove());
    if (!calm) app.querySelector('main')?.classList.add('entering');
    document.querySelector('.app').replaceWith(document.adoptNode(app));
    const next = document.querySelector('main');
    next?.addEventListener('animationend', e => { if (e.target === next) next.classList.remove('entering'); });
    scrollTo({top: 0, behavior: 'instant'});   // a new page starts at the top
    for (const s of scripts) await run(s);

    const year = document.querySelector('.year-wrap');
    if (year) year.scrollLeft = year.scrollWidth;
    if (hash) document.getElementById(hash.slice(1))?.scrollIntoView();
  }

  async function go(address, push = true) {
    const url = new URL(address, location.href), mine = ++latest;
    try {
      const response = await fetch(url);
      if (mine === latest) await show(response, push, url.hash);
    } catch {
      location.href = url;
    }
  }
  window.go = go;

  document.addEventListener('click', e => {
    const a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || a.target || a.download) return;
    const url = new URL(a.href);
    if (!ours(url)) return;
    if (url.hash && url.pathname + url.search === shown) return;   // jump within this page
    e.preventDefault();
    go(url);
  });

  // our own "are you sure?" window, used by any form with data-confirm
  function ask(form, button) {
    const cells = [...(form.closest('tr')?.cells || [])].slice(0, -1);
    const box = document.createElement('dialog');
    box.className = 'confirm';
    box.setAttribute('aria-labelledby', 'confirm-title');
    box.innerHTML = `
      <div class="trash"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path class="lid" d="M4 7h16M10 7V4h4v3"/><path d="M6 7l1 13h10l1-13M10 11v5M14 11v5"/></svg></div>
      <h2 id="confirm-title"></h2>
      <p class="what"></p>
      <p class="mute">You cannot undo this.</p>
      <div class="buttons"><button type="button" class="btn ghost" autofocus>Cancel</button><button type="button" class="btn yes">Delete</button></div>`;
    box.querySelector('h2').textContent = form.dataset.confirm;
    box.querySelector('.what').textContent = cells.map(c => c.textContent.trim()).filter(Boolean).join(' · ');
    box.querySelector('.ghost').onclick = () => box.close();
    box.querySelector('.yes').onclick = () => {
      box.close();
      form.dataset.ok = '1';
      form.requestSubmit(button);
    };
    box.addEventListener('click', e => { if (e.target === box) box.close(); });   // click outside
    box.addEventListener('close', () => box.remove());
    document.body.append(box);
    box.showModal();
  }

  // phone menu: the three lines open and close it; tapping elsewhere closes it
  function menu(open) {
    const aside = document.querySelector('aside');
    aside?.classList.toggle('open', open);
    aside?.querySelector('.burger')?.setAttribute('aria-expanded', open);
  }
  document.addEventListener('click', e => {
    if (e.target.closest('.burger')) menu(!document.querySelector('aside').classList.contains('open'));
    else if (!e.target.closest('aside') || e.target.closest('aside a')) menu(false);
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') menu(false); });

  // saving and deleting
  document.addEventListener('submit', async e => {
    const form = e.target;
    if (e.defaultPrevented || form.method !== 'post') return;
    e.preventDefault();
    if (form.dataset.confirm && !form.dataset.ok) return ask(form, e.submitter);
    delete form.dataset.ok;
    if (saving) return;   // no double saves
    saving = true;
    const data = new FormData(form);
    if (e.submitter?.name) data.append(e.submitter.name, e.submitter.value);
    try {
      const mine = ++latest;
      const response = await fetch(form.getAttribute('action') || location.href, {method: 'POST', body: data});
      if (mine === latest) await show(response, response.redirected, '');
    } catch {
      alert('Could not reach the server. Check that it is running, then try again.');
    } finally {
      saving = false;
    }
  });

  // Back and Forward buttons
  addEventListener('popstate', () => {
    document.querySelector('dialog.confirm')?.close();
    if (location.pathname + location.search !== shown) go(location.href, false);
  });
})();

// lets iPhones show the pressed look when something is touched
document.addEventListener('touchstart', () => {}, {passive: true});
