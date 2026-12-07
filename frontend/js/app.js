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
navbtn?.addEventListener('click', () => navbtn.setAttribute('aria-expanded', document.body.classList.toggle('nav-open')));
document.addEventListener('keydown', e => { if (e.key === 'Escape' && document.body.classList.contains('nav-open')) { navbtn.click(); navbtn.focus(); } });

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

// Filter bars marked data-autosubmit apply a drop-down or tick box as soon as it changes (text still applies on Enter).
document.querySelectorAll('form[data-autosubmit]').forEach(f => f.addEventListener('change', e => { if (e.target.matches('select, input[type=checkbox]')) f.requestSubmit(); }));

// Settings > Select Theme: theme and light/dark, saved in this browser (head.php applies them before the page draws).
document.querySelectorAll('[data-palette-pick]').forEach(r => {
  r.checked = r.value === (localStorage.getItem('palette') || 'default');
  r.addEventListener('change', () => { localStorage.setItem('palette', r.value); location.reload(); });
});
document.querySelectorAll('[data-mode-pick]').forEach(r => {
  r.checked = r.value === document.documentElement.dataset.theme;
  r.addEventListener('change', () => { localStorage.setItem('theme', r.value); document.documentElement.dataset.theme = r.value; });
});

// Dark / light mode: remembered in this browser (head.php applies it before the page draws).
document.querySelector('[data-theme-toggle]')?.addEventListener('click', () => {
  const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
  document.documentElement.dataset.theme = next;
  localStorage.setItem('theme', next);
});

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
