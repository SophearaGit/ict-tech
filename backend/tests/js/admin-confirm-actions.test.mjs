// Bulk Restock and the four deletes (product, brand, category, admin) must ask first and send nothing on Cancel.
// Real functions from admin.js, categories.js and admins.js run against stand-ins for apiFetch and confirmAction.
import { makeContext, load, run, suite } from './support.mjs';

const { check, done } = suite('admin confirmations before risky actions');

/** A fresh world: its own data, a recording apiFetch, and a confirmAction that answers `answer`. */
function world({ answer = true, failing = [], outOfStock = 3 } = {}) {
  const calls = [];
  const dialogs = [];
  const toasts = [];
  const state = { refreshed: 0 };
  const products = [
    ...Array.from({ length: outOfStock }, (_, i) => ({ id: String(i + 1), name: `Phone ${'ABCDEFGH'[i] ?? i}`, qty: 0 })),
    { id: '90', name: 'Case', qty: 30 },
    { id: '91', name: 'Cable', qty: 4 },
  ];
  const context = makeContext({
    products,
    brands: [{ id: 1, name: 'Acme', productCount: 2 }, { id: 2, name: 'Solo', productCount: 1 }, { id: 3, name: 'Empty', productCount: 0 }],
    categories: [{ id: 1, name: 'Phones', productCount: 5 }, { id: 2, name: 'Chargers', productCount: 0 }],
    admins: [{ id: 7, name: 'Dara', email: 'dara@example.test', role: 'staff' }],
    apiFetch: (url, options = {}) => {
      calls.push({ url, method: options.method || 'GET', body: options.body });
      if (failing.some(id => url.endsWith(`/${id}`))) return Promise.reject(new Error('boom'));
      return Promise.resolve(options.body ? JSON.parse(options.body) : {});
    },
    confirmAction: options => { dialogs.push(options); return Promise.resolve(answer); },
    toast: message => toasts.push(message),
    toastError: (error, fallback) => toasts.push(fallback),
    refreshAll: () => { state.refreshed++; },
    renderBrandsTable() {}, renderBrandSelects() {}, renderCategoriesTable() {}, renderCategorySelects() {}, renderAdminsTable() {},
    escapeHtml: text => String(text),
  });
  load(context, 'admin', ['statusOf', 'showBulkRestock', 'deleteProduct', 'deleteBrand']);
  load(context, 'categories', ['deleteCategory']);
  load(context, 'admins', ['deleteAdmin']);
  return { context, calls, dialogs, toasts, state };
}
const deletes = w => w.calls.filter(c => c.method === 'DELETE');
const puts = w => w.calls.filter(c => c.method === 'PUT');

// ── Bulk Restock ────────────────────────────────────────────────────────────────────────────────────────────────
{
  const w = world({ outOfStock: 0 });
  await run(w.context, 'showBulkRestock()');
  check('nothing out of stock: a message, no dialog, no request', w.dialogs.length === 0 && w.calls.length === 0 && w.toasts.includes('No out-of-stock items to restock!'));
}
{
  const w = world({ answer: false });
  await run(w.context, 'showBulkRestock()');
  const d = w.dialogs[0] ?? {};
  check('Bulk Restock asks first, naming how many products', w.dialogs.length === 1 && d.title === 'Restock 3 out-of-stock products?', d.title);
  check('it says each is set to 20 and that every brand is included', /20 units/.test(d.message) && /every brand/.test(d.message), d.message);
  check('it lists each product as "0 → 20"', d.items?.length === 3 && d.items[0].label === 'Phone A' && d.items[0].detail === '0 → 20', JSON.stringify(d.items));
  check('its button says what it will do', d.confirmLabel === 'Restock 3 products' && d.danger !== true, d.confirmLabel);
  check('Cancel sends nothing', w.calls.length === 0);
}
{
  const w = world({ answer: true });
  await run(w.context, 'showBulkRestock()');
  check('Confirm sets each out-of-stock product to 20', puts(w).length === 3 && puts(w).every(c => c.body === '{"qty":20}'), JSON.stringify(w.calls));
  check('and says so', w.toasts.includes('✅ Restocked 3 items to 20 units each'), w.toasts.join(' | '));
  check('and the products now hold 20', run(w.context, 'products.filter(p => p.qty === 20).length') === 3);
}
{
  const w = world({ answer: true, failing: ['2'] });
  await run(w.context, 'showBulkRestock()');
  check('one failed request: the table is still refreshed', w.state.refreshed >= 1);
  check('one failed request: the toast says some failed', w.toasts.includes('Some items failed to restock.'), w.toasts.join(' | '));
}
{
  const w = world({ answer: false, outOfStock: 1 });
  await run(w.context, 'showBulkRestock()');
  check('one product reads in the singular', w.dialogs[0]?.title === 'Restock 1 out-of-stock product?' && w.dialogs[0]?.confirmLabel === 'Restock 1 product', w.dialogs[0]?.title);
}

// ── delete a product ────────────────────────────────────────────────────────────────────────────────────────────
{
  const w = world({ answer: false });
  await run(w.context, `deleteProduct('90')`);
  check('delete product asks first, naming it and warning', w.dialogs.length === 1 && w.dialogs[0].message.includes('Case') && /cannot be undone/.test(w.dialogs[0].message) && w.dialogs[0].danger === true, JSON.stringify(w.dialogs));
  check('Cancel deletes nothing', deletes(w).length === 0);
}
{
  const w = world({ answer: true });
  await run(w.context, `deleteProduct('90')`);
  check('Confirm deletes the product', deletes(w).length === 1 && deletes(w)[0].url === '/admin/products/90', JSON.stringify(w.calls));
  check('and removes it from the list', run(w.context, `products.some(p => p.id === '90')`) === false);
  check('and refreshes and says so', w.state.refreshed === 1 && w.toasts.includes('Product deleted.'));
}
{
  const w = world();
  await run(w.context, `deleteProduct('nope')`);
  check('an unknown product opens no dialog', w.dialogs.length === 0 && w.calls.length === 0);
}

// ── delete a brand ──────────────────────────────────────────────────────────────────────────────────────────────
{
  const w = world({ answer: true });
  await run(w.context, 'deleteBrand(1)');
  const d = w.dialogs[0] ?? {};
  check('a brand with products explains and offers only Close', w.dialogs.length === 1 && d.confirmLabel === null && d.message === 'Acme still has 2 products. Move or delete them first.', JSON.stringify(d));
  check('a brand with products is never deleted', deletes(w).length === 0);
}
{
  const w = world({ answer: true });
  await run(w.context, 'deleteBrand(2)');
  check('one product reads in the singular', w.dialogs[0]?.message === 'Solo still has 1 product. Move or delete them first.', w.dialogs[0]?.message);
}
{
  const w = world({ answer: false });
  await run(w.context, 'deleteBrand(3)');
  check('an empty brand asks first', w.dialogs.length === 1 && w.dialogs[0].confirmLabel && w.dialogs[0].danger === true && w.dialogs[0].message.includes('Empty'), JSON.stringify(w.dialogs));
  check('Cancel deletes nothing', deletes(w).length === 0);
}
{
  const w = world({ answer: true });
  await run(w.context, 'deleteBrand(3)');
  check('Confirm deletes the brand', deletes(w).length === 1 && deletes(w)[0].url === '/admin/brands/3', JSON.stringify(w.calls));
  check('and removes it from the list', run(w.context, 'brands.some(b => b.id === 3)') === false && w.toasts.includes('Brand deleted.'));
}

// ── delete a category ───────────────────────────────────────────────────────────────────────────────────────────
{
  const w = world({ answer: true });
  await run(w.context, 'deleteCategory(1)');
  check('a category with products explains and offers only Close', w.dialogs[0]?.confirmLabel === null && w.dialogs[0]?.message === 'Phones still has 5 products. Move or delete them first.', JSON.stringify(w.dialogs[0]));
  check('a category with products is never deleted', deletes(w).length === 0);
}
{
  const w = world({ answer: false });
  await run(w.context, 'deleteCategory(2)');
  check('an empty category asks first and Cancel deletes nothing', w.dialogs.length === 1 && w.dialogs[0].danger === true && deletes(w).length === 0);
}
{
  const w = world({ answer: true });
  await run(w.context, 'deleteCategory(2)');
  check('Confirm deletes the category', deletes(w).length === 1 && deletes(w)[0].url === '/admin/categories/2' && w.toasts.includes('Category deleted.'), JSON.stringify(w.calls));
}

// ── delete an admin ─────────────────────────────────────────────────────────────────────────────────────────────
{
  const w = world({ answer: false });
  await run(w.context, 'deleteAdmin(7)');
  const d = w.dialogs[0] ?? {};
  check('delete admin asks first and says what follows', w.dialogs.length === 1 && d.title.includes('Dara') && d.message.includes('They will no longer be able to sign in.') && d.danger === true, JSON.stringify(d));
  check('Cancel deletes nothing', deletes(w).length === 0);
}
{
  const w = world({ answer: true });
  await run(w.context, 'deleteAdmin(7)');
  check('Confirm deletes the admin', deletes(w).length === 1 && deletes(w)[0].url === '/admin/admins/7' && w.toasts.includes('Dara was deleted.'), JSON.stringify(w.calls));
}

done();
