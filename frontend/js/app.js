// Accessibility fixes applied to the markup as rendered (keeps the PHP templates short).
let uid = 0;
window.a11y = (root = document) => {
  // Link every <label class="form-label"> to the field after it in the same group.
  root.querySelectorAll('.form-group > label:not([for])').forEach(l => {
    const f = l.parentElement.querySelector('input:not([type=hidden]),select,textarea');
    if (f && !l.contains(f)) { f.id ||= `f${++uid}`; l.htmlFor = f.id; }
  });
  // Fields with no label at all: use the placeholder, else the first column name.
  root.querySelectorAll('input:not([type=hidden]),select,textarea').forEach(f => {
    if (!f.labels.length && !f.getAttribute('aria-label')) f.setAttribute('aria-label', f.placeholder || f.title || f.name.replace(/\W+/g, ' ').trim());
  });
  // Icon-only buttons (↑ ↓ ✕) are named by their tooltip.
  root.querySelectorAll('button[title]:not([aria-label])').forEach(b => b.setAttribute('aria-label', b.title));
  root.querySelectorAll('th:not([scope])').forEach(th => th.setAttribute('scope', 'col'));
  root.querySelectorAll('th:empty').forEach(th => { th.innerHTML = '<span class="sr">Actions</span>'; });   // blank header cells (download / action columns)
  root.querySelectorAll('.table-wrap, .org-wrap').forEach(w => { w.tabIndex = 0; });   // wide tables can be scrolled with the keyboard
  root.querySelectorAll('.alert').forEach(a => a.setAttribute('role', a.classList.contains('error') ? 'alert' : 'status'));
};
a11y();

// Mobile menu
const navbtn = document.getElementById('navbtn');
const setNav = open => navbtn.setAttribute('aria-expanded', document.body.classList.toggle('nav-open', open));
navbtn?.addEventListener('click', () => setNav(!document.body.classList.contains('nav-open')));
// Close: the X in the menu, Esc, or a tap outside the menu.
document.getElementById('navclose')?.addEventListener('click', () => { setNav(false); navbtn.focus(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape' && document.body.classList.contains('nav-open')) { setNav(false); navbtn.focus(); } });
document.addEventListener('click', e => { if (document.body.classList.contains('nav-open') && !e.target.closest('#sidebar, #navbtn')) setNav(false); });

// Menu lists (Processes, Documents): the arrow opens the list under the name. GSAP slides it open when loaded; else it just shows.
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
document.querySelectorAll('.side-more').forEach(btn => btn.addEventListener('click', () => {
  const list = document.getElementById(btn.getAttribute('aria-controls')), open = btn.getAttribute('aria-expanded') !== 'true';
  btn.setAttribute('aria-expanded', open);
  if (!window.gsap || calm) { list.hidden = !open; footShade(); return; }
  gsap.killTweensOf([list, list.children]);
  if (open) {
    list.hidden = false;
    gsap.fromTo(list, { height: 0 }, { height: 'auto', duration: 0.25, ease: 'power2.out', onComplete: footShade });
    gsap.fromTo(list.children, { opacity: 0, x: -8 }, { opacity: 1, x: 0, duration: 0.2, stagger: 0.02, ease: 'power1.out' });
  } else {
    gsap.to(list, { height: 0, duration: 0.2, ease: 'power2.in', onComplete: () => { list.hidden = true; list.style.height = ''; footShade(); } });
  }
}));

// The logo + search stay at the top of the menu and the account box at the bottom; shadows show there is more to scroll.
const sideBar = document.getElementById('sidebar'), sideFoot = sideBar?.querySelector('.side-foot');
const sideHead = sideBar?.querySelector('.side-head');
const footShade = () => {   // shadows show there is more menu above (under the logo) or below (behind the account box)
  sideFoot?.classList.toggle('more-above', sideBar.scrollTop + sideBar.clientHeight < sideBar.scrollHeight - 2);
  sideHead?.classList.toggle('scrolled', sideBar.scrollTop > 2);
};
sideBar?.addEventListener('scroll', footShade); addEventListener('resize', footShade); footShade();

// Handbook: the Contents list marks the part you are reading.
const tocLinks = [...document.querySelectorAll('ol.toc a[href^="#"]')];
if (tocLinks.length && 'IntersectionObserver' in window) {
  const io = new IntersectionObserver(es => es.forEach(e => {
    if (!e.isIntersecting) return;
    tocLinks.forEach(a => a.toggleAttribute('aria-current', a.hash === '#' + e.target.id));
  }), { rootMargin: '0px 0px -70% 0px' });
  tocLinks.forEach(a => { const t = document.getElementById(a.hash.slice(1)); if (t) io.observe(t); });
}

// Start pages (Processes, Documents): the card's parts rise in gently, one after another.
if (window.gsap && !calm) gsap.from('.landing-card > *', { y: 14, opacity: 0, duration: 0.45, stagger: 0.07, ease: 'power2.out', clearProps: 'all' });

// Home "Pending to Review": "Show all" unfolds the rows past the first 5.
document.querySelector('[data-todo-more]')?.addEventListener('click', e => {
  document.querySelectorAll('#todo [data-more]').forEach(li => { li.hidden = false; });
  e.currentTarget.remove();
});

// Tabs: <div class="tabs" data-tabs> with buttons [data-tab=name] and panels [data-tabpanel=name]. Without JS every panel simply shows.
document.querySelectorAll('[data-tabs]').forEach(bar => {
  const btns = [...bar.querySelectorAll('[data-tab]')], panels = [...document.querySelectorAll('[data-tabpanel]')];
  const show = name => { btns.forEach(b => b.setAttribute('aria-selected', b.dataset.tab === name)); panels.forEach(p => { p.hidden = p.dataset.tabpanel !== name; }); };
  btns.forEach(b => b.addEventListener('click', () => { show(b.dataset.tab); history.replaceState(null, '', '#' + b.dataset.tab); }));
  show(btns.some(b => b.dataset.tab === location.hash.slice(1)) ? location.hash.slice(1) : btns[0].dataset.tab);
  bar.hidden = false;
});

// Pop-up sheets: <button data-open="id"> opens <dialog id="id" class="sheet">; [data-close] or Esc closes it. A sheet with [data-autoopen] opens on load (after a form error).
document.querySelectorAll('[data-open]').forEach(b => b.addEventListener('click', () => document.getElementById(b.dataset.open)?.showModal()));
document.querySelectorAll('dialog [data-close]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
document.querySelectorAll('dialog[data-autoopen]').forEach(d => d.showModal());
// A sheet opened from the address (users?edit=5) puts the plain address back when closed, so a reload does not reopen it.
document.querySelectorAll('dialog[data-close-href]').forEach(d => d.addEventListener('close', () => history.replaceState(null, '', d.dataset.closeHref)));

// Filter bars marked data-autosubmit apply a drop-down or tick box as soon as it changes (text still applies on Enter).
document.querySelectorAll('form[data-autosubmit]').forEach(f => f.addEventListener('change', e => { if (e.target.matches('select, input[type=checkbox]')) f.requestSubmit(); }));

// Settings > Select Theme: theme and light/dark, saved in this browser per account (head.php applies them before the page draws).
const themeKey = k => k + ':' + (document.documentElement.dataset.uid || 0);
document.querySelectorAll('[data-palette-pick]').forEach(r => {
  r.checked = r.value === (localStorage.getItem(themeKey('palette')) || 'default');
  r.addEventListener('change', () => { localStorage.setItem(themeKey('palette'), r.value); location.reload(); });
});
// Light, Dark or Auto (Auto follows the device's setting, see head.php)
document.querySelectorAll('[data-mode-pick]').forEach(r => {
  r.checked = r.value === document.documentElement.dataset.mode;
  r.addEventListener('change', () => {
    localStorage.setItem(themeKey('theme'), r.value);
    document.documentElement.dataset.mode = r.value;
    document.documentElement.dataset.theme = r.value === 'auto' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : r.value;
  });
});

// Document page: the PDF preview loads only when it is opened (each load is logged as a view).
document.querySelectorAll('details.preview').forEach(d => d.addEventListener('toggle', () => {
  const f = d.querySelector('iframe'); if (d.open && !f.src) f.src = f.dataset.src;
}));

// Sign-in pages: show or hide the password (the eye button next to the field).
document.querySelectorAll('[data-reveal]').forEach(b => b.addEventListener('click', () => {
  const i = b.previousElementSibling, show = i.type === 'password';
  i.type = show ? 'text' : 'password';
  b.setAttribute('aria-pressed', show); b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
}));
if (window.gsap && !calm) gsap.from('.auth-hero > div > *, .auth-box', { y: 20, opacity: 0, duration: 0.6, stagger: 0.1, ease: 'power3.out', clearProps: 'all' });

// Comments: "Mention someone" adds "@Full Name " to the comment box you last typed in (or the new-comment box).
(function () {
  var last = null;
  document.addEventListener('focusin', function (e) { if (e.target.matches && e.target.matches('[data-mention-box]')) last = e.target; });
  document.querySelectorAll('[data-mention-pick]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      if (!sel.value) return;
      var boxes = sel.closest('.comments').querySelectorAll('[data-mention-box]');
      var box = last && last.isConnected ? last : boxes[boxes.length - 1];
      box.value = (box.value && !/\s$/.test(box.value) ? box.value + ' ' : box.value) + '@' + sel.value + ' ';
      sel.value = ''; box.focus();
    });
  });
})();

// Flowcharts: zoom out / in and "Fit to screen", so a wide chart can be seen whole. Without JS it scrolls sideways as before.
document.querySelectorAll('.swim-wrap').forEach(wrap => {
  const svg = wrap.querySelector('svg.swim');
  if (!svg) return;
  const full = +svg.getAttribute('width');
  let zoom = 1;
  const set = z => { zoom = Math.min(1.5, Math.max(0.2, z)); svg.style.width = full * zoom + 'px'; svg.style.height = 'auto'; };
  const bar = document.createElement('div');
  bar.className = 'swim-tools';
  [['−', 'Zoom out', () => set(zoom - 0.15)], ['+', 'Zoom in', () => set(zoom + 0.15)], ['Fit to screen', '', () => set(wrap.clientWidth / full)], ['Actual size', '', () => set(1)]]
    .forEach(([text, name, act]) => {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'btn ghost inline sm'; b.textContent = text;
      if (name) b.setAttribute('aria-label', name);
      b.addEventListener('click', act);
      bar.append(b);
    });
  wrap.before(bar);
});

// Help: the filter box hides questions that do not contain the typed words (and empty groups).
document.querySelector('[data-help-filter]')?.addEventListener('input', e => {
  const words = e.target.value.toLowerCase().split(/\s+/).filter(Boolean);
  let any = false;
  document.querySelectorAll('[data-help-group]').forEach(g => {
    let shown = 0;
    g.querySelectorAll('[data-help-item]').forEach(d => {
      const hit = words.every(w => d.textContent.toLowerCase().includes(w));
      d.hidden = !hit; shown += hit;
      d.open = hit && words.length > 0 && words.join('').length > 2;
    });
    g.hidden = !shown; any ||= shown > 0;
  });
  document.querySelector('[data-help-none]').hidden = any;
  document.querySelectorAll('[data-help-hide]').forEach(x => { x.hidden = words.length > 0; });   // while searching, only the matching questions show
});

// Live updates: when someone else adds or changes something, this page reloads by itself (checked every 15 seconds).
// Never while the person is typing, has a window or preview open, or has unsent input: it waits and tries again.
const live = document.querySelector('main[data-live]');
if (live) {
  let edited = false;
  live.addEventListener('input', e => { if (e.target.closest('form[method=post]')) edited = true; });
  const busy = () => edited || document.querySelector('dialog[open], details.preview[open]') || document.activeElement?.matches('input, textarea, select');
  const check = async () => {
    if (document.hidden) return;
    const r = await fetch(live.dataset.liveUrl, { cache: 'no-store' }).catch(() => null);
    if (!r?.ok) return;
    if (r.redirected) return clearInterval(timer);   // signed out
    const stamp = await r.text();
    if (/^\d+$/.test(stamp) && stamp !== live.dataset.live && !busy()) location.reload();
  };
  const timer = setInterval(check, 15000);
  document.addEventListener('visibilitychange', check);
}
