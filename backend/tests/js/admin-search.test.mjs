// One search box in the top bar, but each page (Products, Orders) keeps its own text and its own hint.
import { makeContext, makePage, load, run, suite, source, fn } from './support.mjs';

const { check, done } = suite('admin search per page');

const page = makePage();
const box = page.add('topbar-search', 'items-center');
const input = page.add('table-search', '', { tag: 'input' });
const calls = [];
const context = makeContext({
  document: page,
  currentView: 'products',
  productsQ: '',
  ordersQ: '',
  renderProductsTable: () => calls.push('products'),
  renderHistoryTable: () => calls.push('orders'),
  brandFilter: null,
});
load(context, 'admin', ['searchHintFor', 'updateSearchBox', 'filterTable', 'narrowByBrandAndSearch']);

// ── the hints ───────────────────────────────────────────────────────────────────────────────────────────────────
const hint = view => run(context, `searchHintFor(${JSON.stringify(view)})`);
check('Products says what it searches', hint('products') === 'Search products, brands, categories…', hint('products'));
check('Orders says what it searches', hint('history') === 'Search orders, customers, items…', hint('history'));
for (const view of ['dashboard', 'add', 'messages', 'brands', 'categories', 'admins', 'report']) {
  check(`${view} has no search`, hint(view) === null);
}

// ── typing only filters the page you are on ─────────────────────────────────────────────────────────────────────
context.currentView = 'products';
run(context, `filterTable('acme')`);
check('typing on Products re-draws only Products', calls.join() === 'products' && context.productsQ === 'acme' && context.ordersQ === '', calls.join());

calls.length = 0;
context.currentView = 'history';
run(context, `filterTable('dara')`);
check('typing on Orders re-draws only Orders', calls.join() === 'orders' && context.ordersQ === 'dara' && context.productsQ === 'acme', calls.join());

calls.length = 0;
context.currentView = 'brands';
run(context, `filterTable('x')`);
check('typing where there is no search changes nothing', calls.length === 0 && context.productsQ === 'acme' && context.ordersQ === 'dara');

// ── the box follows the page ────────────────────────────────────────────────────────────────────────────────────
run(context, `updateSearchBox('history')`);
check('Orders shows its own hint and its own text', input.placeholder === 'Search orders, customers, items…' && input.value === 'dara', `${input.placeholder} / ${input.value}`);
check('the box is shown with "flex", not hidden', box.classList.contains('flex') && !box.classList.contains('hidden'));
run(context, `updateSearchBox('products')`);
check('Products shows its hint and its text again', input.placeholder === 'Search products, brands, categories…' && input.value === 'acme', `${input.placeholder} / ${input.value}`);
run(context, `updateSearchBox('brands')`);
check('a page with no search hides the box with "hidden", not "flex"', box.classList.contains('hidden') && !box.classList.contains('flex'));

// ── the product list is filtered by the Products text only ──────────────────────────────────────────────────────
const list = [
  { name: 'Phone', brand: 'Acme', category: 'phones', categoryName: 'Phones', brandId: 1 },
  { name: 'Cable', brand: 'Other', category: 'chargers', categoryName: 'Chargers', brandId: 2 },
];
context.productsQ = 'acme'; context.ordersQ = 'zzz';
check('Products are narrowed by the Products text', run(context, `narrowByBrandAndSearch(${JSON.stringify(list)})`).length === 1);
context.productsQ = ''; context.ordersQ = 'acme';
check('and not by the Orders text', run(context, `narrowByBrandAndSearch(${JSON.stringify(list)})`).length === 2);

// ── no leftover shared state, and showView hands the box to updateSearchBox ─────────────────────────────────────
const admin = source('admin');
check('the old shared searchQ is gone', !/\bsearchQ\b/.test(admin));
const showView = fn(admin, 'showView');
check('showView updates the search box', showView.includes('updateSearchBox(view)'));
check('showView no longer toggles the box itself', !showView.includes('topbar-search'));

done();
