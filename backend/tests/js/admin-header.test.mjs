// The top-bar button follows the page (admin.js: headerActionFor, updateHeaderAction, runHeaderAction, showView).
import { makeContext, makePage, load, run, suite, source, fn } from './support.mjs';

const { check, done } = suite('admin header action');

const page = makePage();
const button = page.add('header-action', 'flex', { tag: 'button' });
const label = page.add('header-action-label');
const icon = page.add('header-action-icon');
const brandInput = page.add('brand-add-name', '', { tag: 'input' });
const categoryInput = page.add('category-add-name', '', { tag: 'input' });
const adminInput = page.add('admin-add-name', '', { tag: 'input' });

const shown = [];
let ordersLoaded = 0;
const context = makeContext({
  document: page,
  currentView: 'dashboard',
  showView: view => shown.push(view),
  loadOrders: () => { ordersLoaded++; },
});
load(context, 'admin', ['headerActionFor', 'updateHeaderAction', 'runHeaderAction']);

// ── which page gets which button ────────────────────────────────────────────────────────────────────────────────
const expected = {
  dashboard: 'Add product', products: 'Add product', add: null, history: 'Refresh', messages: null,
  brands: 'Add brand', categories: 'Add category', admins: 'Add admin', report: null,
};
for (const [view, text] of Object.entries(expected)) {
  const action = run(context, `headerActionFor(${JSON.stringify(view)})`);
  check(`${view}: ${text ?? 'no button'}`, (action ? action.label : null) === text, JSON.stringify(action));
}
check('an unknown page has no button either', run(context, `headerActionFor('nope')`) === null);

// ── the button follows the page ─────────────────────────────────────────────────────────────────────────────────
run(context, `updateHeaderAction('report')`);
check('a page with no action hides the button', button.classList.contains('hidden'));
run(context, `updateHeaderAction('brands')`);
check('a page with an action shows it, named for the page', !button.classList.contains('hidden') && label.textContent === 'Add brand' && button.attrs['aria-label'] === 'Add brand', `${label.textContent} / ${button.attrs['aria-label']}`);
check('adding shows a plus', icon.innerHTML.includes('M12 4v16m8-8H4'));
run(context, `updateHeaderAction('history')`);
check('Orders shows Refresh with a refresh icon, not a plus', label.textContent === 'Refresh' && !icon.innerHTML.includes('M12 4v16m8-8H4') && icon.innerHTML.includes('<path'));

// ── what the button does ────────────────────────────────────────────────────────────────────────────────────────
for (const view of ['dashboard', 'products']) {
  shown.length = 0;
  context.currentView = view;
  run(context, 'runHeaderAction()');
  check(`${view}: opens the Add Product page`, shown.length === 1 && shown[0] === 'add', shown.join(','));
}
for (const [view, input] of [['brands', brandInput], ['categories', categoryInput], ['admins', adminInput]]) {
  input.focused = false;
  shown.length = 0;
  context.currentView = view;
  run(context, 'runHeaderAction()');
  check(`${view}: puts the cursor in the page's own add form`, input.focused === true && shown.length === 0);
}
context.currentView = 'history';
run(context, 'runHeaderAction()');
check('orders: reloads the orders', ordersLoaded === 1);
for (const view of ['messages', 'report', 'add']) {
  shown.length = 0; ordersLoaded = 0;
  context.currentView = view;
  run(context, 'runHeaderAction()');
  check(`${view}: nothing to do, nothing happens`, shown.length === 0 && ordersLoaded === 0);
}

// ── showView keeps the button in step ───────────────────────────────────────────────────────────────────────────
const showView = fn(source('admin'), 'showView');
const guard = showView.indexOf('return;');
const call = showView.indexOf('updateHeaderAction(view)');
check('showView updates the button, after the check that the page exists', call > guard && guard > -1, `guard at ${guard}, call at ${call}`);

done();
