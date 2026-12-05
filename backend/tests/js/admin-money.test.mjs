// One price format across the admin (admin.js: formatMoney; analytics.js: formatAnalyticsMoney delegates to it).
import { makeContext, load, run, suite, source } from './support.mjs';

const { check, done } = suite('admin money format');

const context = makeContext();
load(context, 'admin', ['formatMoney']);
const money = value => run(context, `formatMoney(${typeof value === 'string' ? JSON.stringify(value) : String(value)})`);

// ── the format ──────────────────────────────────────────────────────────────────────────────────────────────────
const cases = [
  [79906, '$79,906'],
  ['79906.00', '$79,906'],
  [1299.5, '$1,299.50'],
  [0, '$0'],
  [12, '$12'],
  [0.1 + 0.2, '$0.30'],
  [1234567.891, '$1,234,567.89'],
  [-5, '-$5'],
  [999.999, '$1,000'],
  ['12.30', '$12.30'],
];
for (const [input, expected] of cases) {
  check(`${JSON.stringify(input)} reads ${expected}`, money(input) === expected, money(input));
}
for (const bad of ['null', 'undefined', 'NaN', '"abc"', '""']) {
  check(`${bad} reads $0`, run(context, `formatMoney(${bad})`) === '$0', run(context, `formatMoney(${bad})`));
}

// ── the dashboard and report figures follow it ──────────────────────────────────────────────────────────────────
load(context, 'analytics', ['formatAnalyticsMoney']);
check('the dashboard and report figures use the same format', run(context, 'formatAnalyticsMoney(1234.5)') === '$1,234.50' && run(context, 'formatAnalyticsMoney(2500)') === '$2,500');

// ── nothing in the admin still formats a price its own way ──────────────────────────────────────────────────────
const admin = source('admin');
check('the product tables no longer print the raw price', !admin.includes('$${p.price}'));
check('the order total no longer uses toFixed(2)', !admin.includes('.toFixed(2)'));
check('the product and order cells call formatMoney', (admin.match(/formatMoney\(/g) || []).length >= 4, `${(admin.match(/formatMoney\(/g) || []).length} calls`);

done();
