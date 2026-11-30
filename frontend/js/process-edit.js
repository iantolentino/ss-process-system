// Step rows for the process form: add / remove / reorder (buttons or drag), then renumber so posted indexes stay 0..n-1.
// "Go to" lists show step names but post step numbers; they are rebuilt whenever steps move or are renamed.
const box = document.getElementById('steps');
const rows = () => [...box.querySelectorAll('[data-step]')];

function renumber() {
  rows().forEach((row, i) => {
    row.querySelector('[data-num]').textContent = i + 1;
    row.querySelectorAll('[name^="steps["]').forEach(el => { el.name = el.name.replace(/^steps\[[^\]]*\]/, `steps[${i}]`); });
  });
  refreshTargets();
}

// Every "go to" list offers all other steps by number and name; the chosen one stays chosen.
function refreshTargets() {
  const all = rows(), titles = all.map(r => r.querySelector('[data-title]').value.trim());
  all.forEach((row, i) => row.querySelectorAll('select[data-target]').forEach(sel => {
    const keep = sel.value;
    sel.replaceChildren(new Option(sel.dataset.blank, ''));
    titles.forEach((t, j) => { if (j !== i) sel.add(new Option(`${j + 1}. ${t || '(step without a name)'}`, j + 1)); });
    sel.value = [...sel.options].some(o => o.value === keep) ? keep : '';
  }));
}

// After a move or delete, each "go to" must still point at the same step (not the same number).
function keepJumps(change) {
  const before = rows();
  const targets = [...box.querySelectorAll('select[data-target]')].map(el => [el, before[+el.value - 1]]);
  change();
  renumber();
  const after = rows();
  targets.forEach(([el, row]) => { if (!el.isConnected || !row) return; const i = after.indexOf(row); el.value = i < 0 ? '' : i + 1; });
}

box.addEventListener('click', e => {
  const act = e.target.dataset.act, row = e.target.closest('[data-step]');
  if (!act || !row) return;
  if (act === 'del' && !(box.children.length > 1 && confirm('Remove this step? Arrows that went to it are cleared.'))) return;
  keepJumps(() => {
    if (act === 'up' && row.previousElementSibling) row.previousElementSibling.before(row);
    if (act === 'down' && row.nextElementSibling) row.nextElementSibling.after(row);
    if (act === 'del') row.remove();
  });
});

// Drag a step by its number to move it (the arrow buttons do the same without a mouse).
let dragged = null;
box.addEventListener('dragstart', e => { dragged = e.target.closest('[data-step]'); dragged?.classList.add('dragging'); });
box.addEventListener('dragend', () => { dragged?.classList.remove('dragging'); dragged = null; });
box.addEventListener('dragover', e => { if (dragged) e.preventDefault(); });
box.addEventListener('drop', e => {
  const target = e.target.closest('[data-step]');
  if (!dragged || !target || target === dragged) return;
  e.preventDefault();
  const down = rows().indexOf(dragged) < rows().indexOf(target);
  keepJumps(() => (down ? target.after(dragged) : target.before(dragged)));
});
const makeDraggable = row => { const n = row.querySelector('[data-num]'); n.draggable = true; n.title = 'Drag to move this step'; };

// A yes/no question has two targets; a plain step can have one (under More options). The same field moves between the two places.
box.addEventListener('change', e => {
  if (!e.target.matches('[data-decision]')) return;
  const row = e.target.closest('[data-step]'), on = e.target.checked;
  row.querySelector('[data-nogoto]').hidden = !on;
  row.querySelector('[data-plain-goto]').hidden = on;
  const go = row.querySelector('select[name$="[goto]"]');
  if (go) on ? row.querySelector('[data-yes-slot]').append(go) : row.querySelector('[data-plain-goto] .form-label').after(go);
});
box.addEventListener('input', e => { if (e.target.matches('[data-title]')) refreshTargets(); });

// Filter a long tick list (related policies and forms) by typing.
document.querySelectorAll('[data-filter-list]').forEach(inp => inp.addEventListener('input', () => {
  const q = inp.value.trim().toLowerCase();
  document.getElementById(inp.dataset.filterList).querySelectorAll('label').forEach(l => { l.hidden = q !== '' && !l.textContent.toLowerCase().includes(q); });
}));

document.getElementById('add-step').addEventListener('click', () => {
  box.append(document.getElementById('step-template').content.cloneNode(true));
  makeDraggable(box.lastElementChild);
  renumber();
  window.a11y?.(box.lastElementChild);
  box.lastElementChild.querySelector('input').focus();
});

rows().forEach(makeDraggable);
renumber();
