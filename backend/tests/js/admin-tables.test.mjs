// The admin tables (Products, Admins, Brands): few columns, big targets, rare actions under a More menu.
// Real functions from admin.js / admins.js run against a stand-in page. (moreMenus, moreMenuEl and moreMenuButton are
// `let` globals in the scripts, which this harness does not run, so the context declares them.)
import { makeContext, makePage, load, run, suite, HOSTILE, problems } from './support.mjs';

const { check, done } = suite('admin tables and the More menu');

function world() {
  const page = makePage();
  const tbody = page.add('products-tbody', '', { tag: 'tbody' });
  page.add('products-empty', 'hidden');
  page.add('products-empty-title');
  page.add('products-empty-hint');
  const context = makeContext({
    document: page,
    innerWidth: 1200,
    innerHeight: 800,
    products: [],
    tableFilter: 'all',
    brandFilter: null,
    productsQ: '',
    safeImageUrl: url => url || '',
    productPlaceholderHTML: () => '<span class="ph"></span>',
  });
  run(context, 'var moreMenus = {}; var moreMenuEl = null; var moreMenuButton = null;');
  load(context, 'admin', [
    'escapeHtml', 'escapeAttr', 'statusOf', 'statusBadge', 'stockBarHtml', 'brandCellHtml', 'categoryCellHtml',
    'productThumbHtml', 'narrowByBrandAndSearch', 'setEmptyProductsText', 'renderProductsTable', 'formatMoney',
    'moreMenuHtml', 'moreMenuItemsHtml', 'openMoreMenu', 'closeMoreMenu', 'moreMenuKeydown', 'moreMenuOutsideClick',
  ]);
  return { page, tbody, context };
}

const product = (id, over = {}) => ({
  id: String(id), name: `Product ${id}`, qty: 50, price: 100, brand: 'Acme', brandId: 1, brandActive: true,
  category: 'phones', categoryName: 'Phones', categoryActive: true, trending: false, image: '', ...over,
});
const rows = html => html.split('<tr').slice(1).map(r => '<tr' + r);
const count = (text, part) => text.split(part).length - 1;
/** The classes of the quantity number itself (the buttons beside it have hover colours of their own). */
const qtyClasses = row => (/<span class="([^"]*)w-8 text-right">/.exec(row) ?? [, ''])[1];

// ── the Products table ──────────────────────────────────────────────────────────────────────────────────────────
{
  const w = world();
  w.context.products = [product(1, { qty: 0, price: '79906.00' }), product(2, { qty: 5 }), product(3, { qty: 50 })];
  run(w.context, 'renderProductsTable()');
  const html = w.tbody.innerHTML;
  const [out, low, plenty] = rows(html);

  check('three products make three rows', rows(html).length === 3);
  check('a row has five cells: product, price, stock, status, actions', count(out, '<td') === 5, `${count(out, '<td')} cells`);
  check('each cell is labelled for the phone card layout', ['Price', 'Stock', 'Status', 'Actions'].every(l => out.includes(`data-label="${l}"`)));
  check('Edit and Restock stay visible', out.includes(`openEdit('1')`) && out.includes(`openRestock('1')`));
  check('Delete is not a button in the row', !html.includes('deleteProduct('));
  check('the row has a More button naming the product', out.includes('aria-haspopup="menu"') && out.includes('More actions for Product 1'));
  check('Delete lives in that row\'s More menu', JSON.stringify(run(w.context, `moreMenus['product-1']`)) === JSON.stringify([{ label: 'Delete', onclick: `deleteProduct('1')`, danger: true }]), JSON.stringify(run(w.context, `moreMenus['product-1']`)));
  check('brand and category sit under the name', out.includes('Acme · Phones'));
  check('the price uses the shared money format', out.includes('>$79,906</td>'), out.match(/data-label="Price">[^<]*/)?.[0]);
  check('every row has five targets at least 36 px', rows(html).every(r => count(r, 'w-9 h-9') >= 5), rows(html).map(r => count(r, 'w-9 h-9')).join(','));
  check('out of stock reads red', qtyClasses(out).includes('text-red-600') && !qtyClasses(out).includes('text-amber-700'), qtyClasses(out));
  check('low stock reads amber', qtyClasses(low).includes('text-amber-700') && !qtyClasses(low).includes('text-red-600'), qtyClasses(low));
  check('plenty of stock reads plain', qtyClasses(plenty) !== '' && !qtyClasses(plenty).includes('text-red-600') && !qtyClasses(plenty).includes('text-amber-700'), qtyClasses(plenty));
  check('the badges still say it in words', out.includes('Out of Stock') && low.includes('Low Stock') && plenty.includes('In Stock'));
}
for (const evil of HOSTILE) {
  const w = world();
  w.context.products = [product(1, { name: evil, brand: evil, categoryName: evil, qty: 3 })];
  run(w.context, 'renderProductsTable()');
  check(`hostile product text stays inert: ${evil.slice(0, 22)}`, problems(w.tbody.innerHTML).length === 0, problems(w.tbody.innerHTML).join('; '));
}

// ── the More menu ───────────────────────────────────────────────────────────────────────────────────────────────
{
  const w = world();
  const items = [{ label: 'Rename', onclick: 'rename(1)' }, { label: 'Delete', onclick: `del('1')`, danger: true }];
  const trigger = run(w.context, `moreMenuHtml('t-1', 'Some "name"', ${JSON.stringify(items)})`);
  check('the trigger is a labelled menu button of at least 36 px', trigger.includes('aria-haspopup="menu"') && trigger.includes('aria-label="More actions for Some &quot;name&quot;"') && trigger.includes('w-9 h-9'), trigger);
  check('its items are remembered by menu id', JSON.stringify(run(w.context, `moreMenus['t-1']`)) === JSON.stringify(items));

  for (const evil of HOSTILE) {
    const out = run(w.context, `moreMenuHtml('x', ${JSON.stringify(evil)}, [{ label: ${JSON.stringify(evil)}, onclick: 'noop()' }]) + moreMenuItemsHtml([{ label: ${JSON.stringify(evil)}, onclick: 'noop()' }])`);
    check(`hostile menu labels stay inert: ${evil.slice(0, 22)}`, problems(out).length === 0, problems(out).join('; '));
  }

  const itemsHtml = run(w.context, `moreMenuItemsHtml(${JSON.stringify(items)})`);
  check('menu items are menuitem buttons, the dangerous one red', itemsHtml.includes('role="menuitem"') && itemsHtml.includes('text-red-600'), itemsHtml);
  check('choosing an item closes the menu first, then runs its action', itemsHtml.includes(`onclick="closeMoreMenu(); rename(1)"`) && itemsHtml.includes(`onclick="closeMoreMenu(); del('1')"`), itemsHtml);

  // opening and closing
  const trigger1 = w.page.add('trigger-1', '', { tag: 'button' });
  trigger1.getBoundingClientRect = () => ({ left: 900, right: 940, top: 100, bottom: 136 });
  const trigger2 = w.page.add('trigger-2', '', { tag: 'button' });
  trigger2.getBoundingClientRect = () => ({ left: 900, right: 940, top: 300, bottom: 336 });
  run(w.context, `moreMenus['m'] = ${JSON.stringify(items)}`);
  w.context.t1 = trigger1; w.context.t2 = trigger2;

  run(w.context, `openMoreMenu(t1, 'm')`);
  const menu = w.page.body.children[0];
  check('opening adds one floating menu to the page', w.page.body.children.length === 1 && menu.id === 'more-menu' && menu.attrs.role === 'menu');
  check('it lists the items', menu.innerHTML.includes('Rename') && menu.innerHTML.includes('Delete'));
  // The page gets its styles from the Tailwind CDN, which writes the CSS for a new element a moment AFTER it is added.
  // The position is measured at once, so what the placing depends on must not wait for a class to take effect.
  check('its placing does not depend on a CSS class arriving later', menu.style.position === 'fixed' && menu.style.minWidth === '10rem' && menu.style.zIndex === '60', JSON.stringify(menu.style));
  check('it is placed under the button, inside the screen', /^\d+(\.\d+)?px$/.test(menu.style.left) && /^\d+(\.\d+)?px$/.test(menu.style.top) && parseFloat(menu.style.left) >= 8 && parseFloat(menu.style.left) + 160 <= 1200, `${menu.style.left} ${menu.style.top}`);
  check('the button says it is expanded', trigger1.attrs['aria-expanded'] === 'true');

  run(w.context, `openMoreMenu(t1, 'm')`);
  check('a second click on the same button closes it', menu.removed === true && trigger1.attrs['aria-expanded'] === 'false');

  run(w.context, `openMoreMenu(t1, 'm')`);
  const menuA = w.page.body.children.at(-1);
  run(w.context, `openMoreMenu(t2, 'm')`);
  check('opening another closes the first', menuA.removed === true && w.page.body.children.at(-1) !== menuA && trigger2.attrs['aria-expanded'] === 'true');

  trigger1.focused = false; trigger2.focused = false;
  const menuB = w.page.body.children.at(-1);
  run(w.context, `moreMenuKeydown({ key: 'ArrowDown', preventDefault() {} })`);
  check('other keys leave it open', menuB.removed !== true);
  run(w.context, `moreMenuKeydown({ key: 'Escape', preventDefault() {} })`);
  check('Escape closes it and gives the focus back to its button', menuB.removed === true && trigger2.focused === true && trigger2.attrs['aria-expanded'] === 'false');

  run(w.context, `openMoreMenu(t1, 'm')`);
  const menuC = w.page.body.children.at(-1);
  trigger1.focused = false;
  run(w.context, `moreMenuOutsideClick({ target: { closest: s => (s === '#more-menu' ? {} : null) } })`);
  check('a click inside the menu leaves it open', menuC.removed !== true);
  run(w.context, `moreMenuOutsideClick({ target: { closest: () => null } })`);
  check('a click elsewhere closes it without stealing the focus', menuC.removed === true && trigger1.focused === false);
  check('with nothing open, Escape and clicks do nothing', (run(w.context, `moreMenuKeydown({ key: 'Escape', preventDefault() {} })`), run(w.context, `moreMenuOutsideClick({ target: { closest: () => null } })`), true));
}

// ── the Admins and Brands tables ────────────────────────────────────────────────────────────────────────────────
function world2() {
  const page = makePage();
  const adminsBody = page.add('admins-tbody', '', { tag: 'tbody' });
  const brandsBody = page.add('brands-tbody', '', { tag: 'tbody' });
  page.add('brands-empty', 'hidden');
  const context = makeContext({
    document: page,
    admins: [
      { id: 1, name: 'Owner', email: 'o@example.test', role: 'owner', isActive: true, lastLogin: 'Today', isYou: true },
      { id: 2, name: 'Dara', email: 'd@example.test', role: 'staff', isActive: true, lastLogin: null, isYou: false },
    ],
    resettingAdminId: null,
    brands: [
      { id: 1, name: 'Acme', isActive: true, logoUrl: null, productCount: 2 },
      { id: 2, name: 'Solo', isActive: true, logoUrl: '/uploads/brands/solo.png', productCount: 0 },
    ],
    renamingBrandId: null,
  });
  run(context, 'var moreMenus = {};');
  load(context, 'admin', ['escapeHtml', 'escapeAttr', 'moreMenuHtml', 'brandLogoHtml', 'brandSwitchHtml', 'renderBrandsTable']);
  load(context, 'admins', ['adminSwitchHtml', 'renderAdminsTable']);
  return { page, adminsBody, brandsBody, context };
}
const menu = (w, id) => JSON.stringify(run(w.context, `moreMenus['${id}']`));

{
  const w = world2();
  run(w.context, 'renderAdminsTable()');
  const [owner, staff] = rows(w.adminsBody.innerHTML);

  check('a staff row keeps Reset password in view', staff.includes('startResetPassword(2)') && staff.includes('Reset password'));
  check('Reset password is at least 36 px tall', /onclick="startResetPassword\(2\)" class="[^"]*min-h-\[36px\]/.test(staff), staff);
  check('a staff row has a More button naming the admin', staff.includes('aria-haspopup="menu"') && staff.includes('More actions for Dara'));
  check('Delete is not a button in the row', !w.adminsBody.innerHTML.includes('deleteAdmin('));
  check('Delete lives in that row\'s More menu', menu(w, 'admin-2') === JSON.stringify([{ label: 'Delete', onclick: 'deleteAdmin(2)', danger: true }]), menu(w, 'admin-2'));
  check('the owner row has no actions and no menu', !owner.includes('startResetPassword') && !owner.includes('aria-haspopup') && menu(w, 'admin-1') === undefined);
  check('every cell is labelled for the phone card layout', ['Email', 'Role', 'Last sign-in', 'Status', 'Actions'].every(l => staff.includes(`data-label="${l}"`)) && staff.includes('data-label=""'));

  run(w.context, 'resettingAdminId = 2; renderAdminsTable()');
  const resetting = rows(w.adminsBody.innerHTML)[1];
  check('while resetting, the row shows the password box and Save/Cancel instead of the menu', resetting.includes('admin-reset-password') && resetting.includes('saveResetPassword(2)') && resetting.includes('cancelResetPassword()') && !resetting.includes('aria-haspopup'));
}
for (const evil of HOSTILE) {
  const w = world2();
  w.context.admins = [{ id: 2, name: evil, email: evil, role: 'staff', isActive: true, lastLogin: evil, isYou: false }];
  run(w.context, 'renderAdminsTable()');
  check(`hostile admin text stays inert: ${evil.slice(0, 22)}`, problems(w.adminsBody.innerHTML).length === 0, problems(w.adminsBody.innerHTML).join('; '));
}
{
  const w = world2();
  run(w.context, 'renderBrandsTable()');
  const [plain, logo] = rows(w.brandsBody.innerHTML);

  check('a brand row keeps Rename in view', plain.includes('startRenameBrand(1)') && plain.includes('Rename'));
  check('Rename is at least 36 px tall', /min-h-\[36px\]/.test(plain));
  check('a brand row has a More button naming the brand', plain.includes('aria-haspopup="menu"') && plain.includes('More actions for Acme'));
  check('logo, delete and the like are not buttons in the row', !/pickBrandLogo|removeBrandLogo|deleteBrand/.test(w.brandsBody.innerHTML));
  check('a brand without a logo offers Add logo and Delete', menu(w, 'brand-1') === JSON.stringify([{ label: 'Add logo', onclick: 'pickBrandLogo(1)' }, { label: 'Delete', onclick: 'deleteBrand(1)', danger: true }]), menu(w, 'brand-1'));
  check('a brand with a logo offers Change logo, Remove logo and Delete', menu(w, 'brand-2') === JSON.stringify([{ label: 'Change logo', onclick: 'pickBrandLogo(2)' }, { label: 'Remove logo', onclick: 'removeBrandLogo(2)' }, { label: 'Delete', onclick: 'deleteBrand(2)', danger: true }]), menu(w, 'brand-2'));
  check('every cell is labelled for the phone card layout', ['Brand', 'Products', 'Status', 'Actions'].every(l => logo.includes(`data-label="${l}"`)) && logo.includes('data-label=""'));

  run(w.context, 'renamingBrandId = 1; renderBrandsTable()');
  const renaming = rows(w.brandsBody.innerHTML)[0];
  check('while renaming, the row shows Save and Cancel instead of the menu', renaming.includes('saveRenameBrand(1)') && renaming.includes('cancelRenameBrand()') && !renaming.includes('aria-haspopup'));
}
for (const evil of HOSTILE) {
  const w = world2();
  w.context.brands = [{ id: 1, name: evil, isActive: true, logoUrl: null, productCount: 0 }];
  run(w.context, 'renderBrandsTable()');
  check(`hostile brand text stays inert: ${evil.slice(0, 22)}`, problems(w.brandsBody.innerHTML).length === 0, problems(w.brandsBody.innerHTML).join('; '));
}

done();
