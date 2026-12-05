// The count on the Products menu item says what it counts (admin.js: lowBadgeInfo, updateLowBadge).
import { makeContext, makePage, load, run, suite } from './support.mjs';

const { check, done } = suite('admin Products badge');

const page = makePage();
const badge = page.add('low-stock-badge', 'hidden');
const context = makeContext({ document: page, products: [] });
load(context, 'admin', ['statusOf', 'lowBadgeInfo', 'updateLowBadge']);

const stock = (...quantities) => quantities.map((qty, i) => ({ id: String(i + 1), name: `Secret Product ${i + 1}`, qty }));
const info = list => run(context, `lowBadgeInfo(${JSON.stringify(list)})`);

// ── the numbers ─────────────────────────────────────────────────────────────────────────────────────────────────
const eight = info(stock(1, 2, 3, 10, 4, 0, 0, 0, 50, 99));
check('five low and three out make eight to restock', eight.count === 8 && eight.low === 5 && eight.out === 3, JSON.stringify(eight));
check('the words say so', eight.text === '8 to restock' && eight.detail === '5 low stock, 3 out of stock', `${eight.text} / ${eight.detail}`);
check('one is still "1 to restock"', info(stock(4, 50)).text === '1 to restock');
check('plenty of stock counts nothing', info(stock(11, 50, 200)).count === 0);
check('an empty list counts nothing', info([]).count === 0);

// ── the badge on the page ───────────────────────────────────────────────────────────────────────────────────────
context.products = stock(1, 0, 0, 20);
run(context, 'updateLowBadge()');
check('the badge shows the words', badge.innerHTML.includes('3 to restock') && !badge.classList.contains('hidden'), badge.innerHTML);
check('its tooltip says how it splits', badge.attrs.title === '1 low stock, 2 out of stock', badge.attrs.title);
check('a screen reader hears the split too', badge.innerHTML.includes('sr-only') && badge.innerHTML.includes('1 low stock, 2 out of stock'));
check('it never shows product names', !badge.innerHTML.includes('Secret') && !badge.attrs.title.includes('Secret'));

context.products = stock(30, 40);
run(context, 'updateLowBadge()');
check('with nothing to restock the badge hides', badge.classList.contains('hidden'));

done();
