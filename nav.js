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

    if (window.Chart) Object.values(Chart.instances).forEach(c => c.destroy());
    const url = response.url + hash;
    if (push) history.pushState(null, '', url);
    shown = location.pathname + location.search;
    document.title = page.title;
    const scripts = [...page.body.querySelectorAll('script')].filter(s => !s.src.includes('nav.js'));
    scripts.forEach(s => s.remove());
    document.querySelectorAll('body > script[src]:not([src*="nav.js"]):not([src*="chart.umd"])').forEach(s => s.remove());
    document.querySelector('.app').replaceWith(document.adoptNode(app));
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

  // saving and deleting
  document.addEventListener('submit', async e => {
    const form = e.target;
    if (e.defaultPrevented || form.method !== 'post') return;   // "Delete this entry?" was cancelled
    e.preventDefault();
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
    if (location.pathname + location.search !== shown) go(location.href, false);
  });
})();
