// Step rows for the process form: add / remove / reorder, then renumber so posted indexes stay 0..n-1.
const box = document.getElementById('steps');

function renumber() {
  box.querySelectorAll('[data-step]').forEach((row, i) => {
    row.querySelector('[data-num]').textContent = i + 1;
    row.querySelectorAll('[name^="steps["]').forEach(el => { el.name = el.name.replace(/^steps\[[^\]]*\]/, `steps[${i}]`); });
  });
}

// "Go to step #" fields hold numbers, so after a move or delete they must follow the step they pointed at.
const jumps = () => box.querySelectorAll('[name$="[goto]"], [name$="[no_goto]"]');
function keepJumps(change) {
  const before = [...box.querySelectorAll('[data-step]')];
  const targets = [...jumps()].map(el => [el, before[+el.value - 1]]);   // which row each number pointed at
  change();
  const after = [...box.querySelectorAll('[data-step]')];
  targets.forEach(([el, row]) => { if (!el.value || !el.isConnected || !row) return; const i = after.indexOf(row); el.value = i < 0 ? '' : i + 1; });
}

box.addEventListener('click', e => {
  const act = e.target.dataset.act, row = e.target.closest('[data-step]');
  if (!act || !row) return;
  keepJumps(() => {
    if (act === 'up' && row.previousElementSibling) row.previousElementSibling.before(row);
    if (act === 'down' && row.nextElementSibling) row.nextElementSibling.after(row);
    if (act === 'del' && box.children.length > 1 && confirm('Remove this step? Arrows that went to it are cleared.')) row.remove();
  });
  renumber();
});

// Filter a long tick list (related policies and forms) by typing.
document.querySelectorAll('[data-filter-list]').forEach(inp => inp.addEventListener('input', () => {
  const q = inp.value.trim().toLowerCase();
  document.getElementById(inp.dataset.filterList).querySelectorAll('label').forEach(l => { l.hidden = q !== '' && !l.textContent.toLowerCase().includes(q); });
}));

box.addEventListener('change', e => {
  if (e.target.matches('[data-decision]')) e.target.closest('[data-step]').querySelector('[data-nogoto]').hidden = !e.target.checked;
});

document.getElementById('add-step').addEventListener('click', () => {
  box.append(document.getElementById('step-template').content.cloneNode(true));
  renumber();
  window.a11y?.(box.lastElementChild);
  box.lastElementChild.querySelector('input').focus();
});

renumber();
