// The admin's shared confirmation dialog (admin.js: confirmDialogHtml, confirmAction, answerConfirm, confirmKeydown).
import { makeContext, makePage, load, run, suite, HOSTILE, tags, problems } from './support.mjs';

const { check, done } = suite('admin confirmation dialog');

// The page: the dialog and the elements its buttons would be. (confirmResolve / confirmOpener are `let` globals in
// admin.js, which this harness does not run, so the context declares them.)
const page = makePage();
const modal = page.add('confirm-modal', 'hidden');
const body = page.add('confirm-body');
const okButton = page.add('confirm-ok', '', { tag: 'button' });
const cancelButton = page.add('confirm-cancel', '', { tag: 'button' });
const context = makeContext({ document: page });
run(context, 'var confirmResolve = null; var confirmOpener = null;');
load(context, 'admin', ['escapeHtml', 'escapeAttr', 'confirmDialogHtml', 'confirmAction', 'answerConfirm', 'confirmKeydown']);

const html = options => run(context, `confirmDialogHtml(${JSON.stringify(options)})`);
const count = (markup, name) => tags(markup).filter(t => t.name === name).length;

// ── hostile text stays text ─────────────────────────────────────────────────────────────────────────────────────
for (const evil of HOSTILE) {
  const out = html({ title: evil, message: evil, items: [{ label: evil, detail: evil }], confirmLabel: evil, danger: true });
  check(`hostile text stays inert: ${evil.slice(0, 24)}`, problems(out).length === 0 && count(out, 'script') === 0 && count(out, 'img') === 0, problems(out).join('; '));
}

// ── the list of affected things ─────────────────────────────────────────────────────────────────────────────────
const twelve = Array.from({ length: 12 }, (_, i) => ({ label: `Product ${i + 1}`, detail: '0 → 20' }));
const long = html({ title: 'Restock?', message: 'm', items: twelve, confirmLabel: 'Restock 12 products' });
check('twelve items show eight rows', count(long, 'li') === 8, `${count(long, 'li')} rows`);
check('the rest are counted, not listed', long.includes('and 4 more') && !long.includes('Product 9'));
const few = html({ title: 't', message: 'm', items: twelve.slice(0, 3), confirmLabel: 'Go' });
check('three items show three rows and no "and N more"', count(few, 'li') === 3 && !few.includes(' more'));
check('an item shows its detail', few.includes('0 → 20'));

// ── buttons ─────────────────────────────────────────────────────────────────────────────────────────────────────
const danger = html({ title: 't', message: 'm', confirmLabel: 'Delete', danger: true });
check('a dangerous action has a red confirm button', danger.includes('bg-red-500') && danger.includes('answerConfirm(true)'));
const calm = html({ title: 't', message: 'm', confirmLabel: 'Go' });
check('a calm action has a purple confirm button', calm.includes('bg-indigo-500') && !calm.includes('bg-red-500'));
const info = html({ title: 't', message: 'm', confirmLabel: null });
check('information only: no confirm button, only Close', !info.includes('answerConfirm(true)') && info.includes('answerConfirm(false)') && info.includes('>Close<'));
check('the title carries the id the dialog is labelled by', html({ title: 'Hello', message: 'm' }).includes('id="confirm-title"'));

// ── opening and answering ───────────────────────────────────────────────────────────────────────────────────────
const opener = page.add('opener', '', { tag: 'button' });
page.activeElement = opener;

let answer;
const first = run(context, `confirmAction({ title: 'Delete it?', message: 'Gone for good.', confirmLabel: 'Delete', danger: true })`).then(v => { answer = v; });
check('opening shows the dialog and fills it', !modal.classList.contains('hidden') && body.innerHTML.includes('Delete it?'));
check('a dangerous dialog focuses Cancel first', cancelButton.focused && !okButton.focused);

run(context, 'answerConfirm(true)');
await first;
check('Confirm resolves true', answer === true);
check('answering hides the dialog and disables the buttons', modal.classList.contains('hidden') && okButton.disabled && cancelButton.disabled);
check('focus goes back to what opened it', opener.focused);
check('a second click (double click) finds nothing to answer', run(context, 'confirmResolve') === null && (run(context, 'answerConfirm(true)'), run(context, 'confirmResolve') === null));

okButton.disabled = false; cancelButton.disabled = false; okButton.focused = false; cancelButton.focused = false;
const second = run(context, `confirmAction({ title: 'Restock?', message: 'm', confirmLabel: 'Restock' })`);
check('a calm dialog focuses Confirm first', okButton.focused && !cancelButton.focused);
run(context, 'answerConfirm(false)');
check('Cancel resolves false', (await second) === false);

const third = run(context, `confirmAction({ title: 'Nope', message: 'm', confirmLabel: null })`);
run(context, 'answerConfirm(false)');
check('an information dialog resolves false', (await third) === false);

// ── keyboard ────────────────────────────────────────────────────────────────────────────────────────────────────
const fourth = run(context, `confirmAction({ title: 'Esc?', message: 'm', confirmLabel: 'Go' })`);
run(context, `confirmKeydown({ key: 'Enter' })`);
check('other keys leave the dialog open', !modal.classList.contains('hidden'));
run(context, `confirmKeydown({ key: 'Escape' })`);
check('Escape cancels', (await fourth) === false && modal.classList.contains('hidden'));
check('Escape with no dialog open does nothing', (run(context, `confirmKeydown({ key: 'Escape' })`), true));

done();
