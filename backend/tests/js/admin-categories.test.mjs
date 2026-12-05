// A category with nothing in it is marked in the admin (categories.js: emptyCategoryTagsHtml, renderCategoriesTable).
import { makeContext, makePage, load, run, suite, HOSTILE, problems } from './support.mjs';

const { check, done } = suite('admin empty-category tags');

function world(categories) {
  const page = makePage();
  const tbody = page.add('categories-tbody', '', { tag: 'tbody' });
  page.add('categories-empty', 'hidden');
  const context = makeContext({ document: page, categories, editingCategoryId: null });
  load(context, 'admin', ['escapeHtml', 'escapeAttr']);
  load(context, 'categories', ['emptyCategoryTagsHtml', 'categorySwitchHtml', 'renderCategoriesTable']);
  return { tbody, context };
}
const category = (id, over = {}) => ({ id, name: `Category ${id}`, slug: `cat-${id}`, icon: '📦', isActive: true, productCount: 3, ...over });
const rows = html => html.split('<tr').slice(1).map(r => '<tr' + r);

// ── the tags ────────────────────────────────────────────────────────────────────────────────────────────────────
const { context } = world([]);
const tags = c => run(context, `emptyCategoryTagsHtml(${JSON.stringify(c)})`);
const on = tags({ isActive: true, productCount: 0 });
check('an empty category that is ON says so, and that the shop hides it', on.includes('No products yet') && on.includes('Hidden from shop until it has a product'), on);
const off = tags({ isActive: false, productCount: 0 });
check('an empty category that is OFF only says it is empty', off.includes('No products yet') && !off.includes('Hidden from shop'), off);
check('one product: no tag', tags({ isActive: true, productCount: 1 }) === '');
check('many products: no tag', tags({ isActive: true, productCount: 40 }) === '');
check('a missing count is treated as empty, never as full', tags({ isActive: true }).includes('No products yet'));

// ── the table ───────────────────────────────────────────────────────────────────────────────────────────────────
{
  const w = world([category(1, { productCount: 0 }), category(2), category(3, { productCount: 0, isActive: false })]);
  run(w.context, 'renderCategoriesTable()');
  const [empty, full, emptyOff] = rows(w.tbody.innerHTML);
  check('the empty category row carries the tags', empty.includes('No products yet') && empty.includes('Hidden from shop until it has a product'));
  check('a category with products carries none', !full.includes('No products yet') && !full.includes('Hidden from shop'));
  check('an empty OFF category carries only "No products yet"', emptyOff.includes('No products yet') && !emptyOff.includes('Hidden from shop'));
  check('the existing Off tag and switch are still there', emptyOff.includes('>Off</span>') && emptyOff.includes('role="switch"'));
}
for (const evil of HOSTILE) {
  const w = world([category(1, { name: evil, productCount: 0 })]);
  run(w.context, 'renderCategoriesTable()');
  check(`hostile category text stays inert: ${evil.slice(0, 22)}`, problems(w.tbody.innerHTML).length === 0, problems(w.tbody.innerHTML).join('; '));
}

done();
