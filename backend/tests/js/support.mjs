// Helpers shared by the storefront script checks (tests/js/*.test.mjs).
//
// The project has no JavaScript test runner, and the shop's scripts are plain browser files, not modules. These checks
// load the REAL functions out of public/assets/js/*.js (found by name, matched by braces), run them in Node's `vm`
// with a tiny stand-in for the page, and look at what they produce. No packages are needed, only Node itself.
// `php artisan test` runs every *.test.mjs file (see tests/Feature/StorefrontScriptsTest.php) and skips them when
// Node is not installed. A file prints "ok" or "FAIL" per check and exits 1 when any check failed.
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const here = dirname(fileURLToPath(import.meta.url));
export const jsDir = resolve(here, '../../public/assets/js');

/** The text of one script file (LF line endings, whatever the working copy uses). */
export const source = name => readFileSync(resolve(jsDir, `${name}.js`), 'utf8').replace(/\r\n/g, '\n');

/** The text of `function name(...) {...}` (or `async function name`) from a source, found by matching braces. */
export function fn(src, name) {
  const found = new RegExp(`(?:async\\s+)?function\\s+${name}\\s*\\(`).exec(src);
  if (!found) throw new Error(`function ${name}() was not found`);
  let i = src.indexOf('{', src.indexOf(')', found.index));
  let depth = 0;
  for (; i < src.length; i++) {
    if (src[i] === '{') depth++;
    else if (src[i] === '}' && --depth === 0) return src.slice(found.index, i + 1);
  }
  throw new Error(`function ${name}() has unbalanced braces`);
}

/** Runs the named functions of a script file inside a context (so they can call each other and read its globals). */
export function load(context, file, names) {
  const src = source(file);
  for (const name of names) vm.runInContext(fn(src, name), context);
}

/** `code` evaluated in the context. */
export const run = (context, code) => vm.runInContext(code, context);

// ── a very small stand-in for the page ────────────────────────────────────────────────────────────────────────

const escapeText = text => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

/** An element: classes, attributes, dataset, text/HTML, a value, children and listeners; just what the scripts touch. */
export class El {
  constructor(id = '', tag = 'div', classes = '') {
    this.id = id;
    this.tagName = tag.toUpperCase();
    this.attrs = {};
    this.dataset = {};
    this.style = {};
    this.value = '';
    this.disabled = false;
    this.children = [];
    this.listeners = {};
    this.focused = false;
    this.mode = 'html';
    this._html = '';
    this._text = '';
    this._classes = new Set(classes.split(/\s+/).filter(Boolean));
    const owner = this;
    this.classList = {
      add: (...names) => names.forEach(n => owner._classes.add(n)),
      remove: (...names) => names.forEach(n => owner._classes.delete(n)),
      contains: name => owner._classes.has(name),
      toggle: (name, force) => {
        const on = force === undefined ? !owner._classes.has(name) : !!force;
        on ? owner._classes.add(name) : owner._classes.delete(name);
        return on;
      },
    };
  }

  get className() { return [...this._classes].join(' '); }
  set className(value) { this._classes = new Set(String(value).split(/\s+/).filter(Boolean)); }

  // setting textContent and reading innerHTML is how the scripts escape text (see escapeHtml in script.js)
  get textContent() { return this.mode === 'text' ? this._text : this._html.replace(/<[^>]*>/g, ''); }
  set textContent(value) { this.mode = 'text'; this._text = String(value ?? ''); }
  get innerHTML() { return this.mode === 'text' ? escapeText(this._text) : this._html; }
  set innerHTML(value) { this.mode = 'html'; this._html = String(value ?? ''); }

  setAttribute(name, value) { this.attrs[name] = String(value); }
  getAttribute(name) { return name in this.attrs ? this.attrs[name] : null; }
  removeAttribute(name) { delete this.attrs[name]; }
  hasAttribute(name) { return name in this.attrs; }
  focus() { this.focused = true; }
  blur() { this.focused = false; }
  click() { (this.listeners.click || []).forEach(fn => fn({ target: this, preventDefault() {}, stopPropagation() {} })); }
  addEventListener(type, handler) { (this.listeners[type] ||= []).push(handler); }
  querySelector() { return null; }
  querySelectorAll() { return []; }
  closest() { return null; }
  contains(other) { return other === this; }
  remove() { this.removed = true; }
  appendChild(child) { this.children.push(child); return child; }
}

/** Does this element match a simple selector such as `.cat-tab`, `#id`, `[data-x]`, `[data-x="y"]` or `button.a.b`? */
function matches(el, selector) {
  return selector.split(',').some(part => {
    const sel = part.trim();
    const tag = /^[a-z][a-z0-9]*/i.exec(sel);
    if (tag && el.tagName !== tag[0].toUpperCase()) return false;
    for (const [, kind, name, value] of sel.matchAll(/([.#])([\w-]+)|\[([\w-]+)(?:="([^"]*)")?\]/g).map(m => m[1] ? [m[0], m[1], m[2]] : [m[0], '[', m[3], m[4]])) {
      if (kind === '.' && !el._classes.has(name)) return false;
      if (kind === '#' && el.id !== name) return false;
      if (kind === '[') {
        const have = name.startsWith('data-') ? el.dataset[name.slice(5).replace(/-([a-z])/g, (_, c) => c.toUpperCase())] : el.attrs[name];
        if (have === undefined || (value !== undefined && have !== value)) return false;
      }
    }
    return true;
  });
}

/** A document that knows the elements you register with `add()`. */
export function makePage() {
  const registered = [];
  const doc = {
    body: new El('', 'body'),
    documentElement: new El('', 'html'),
    listeners: {},
    createElement: tag => new El('', tag),
    getElementById: id => registered.find(e => e.id === id) ?? null,
    querySelectorAll: selector => registered.filter(e => matches(e, selector)),
    querySelector: selector => registered.find(e => matches(e, selector)) ?? null,
    addEventListener(type, handler) { (doc.listeners[type] ||= []).push(handler); },
    fire(type, event = {}) { (doc.listeners[type] || []).forEach(h => h(event)); },
    /** Register an element: `page.add('brand-pills', 'brand-pill', { dataset: { brand: 'apple' } })`. */
    add(id, classes = '', props = {}) {
      const tag = props.tag || 'div';
      const el = new El(id, tag, classes);
      Object.assign(el.dataset, props.dataset || {});
      Object.assign(el.attrs, props.attrs || {});
      if (props.value !== undefined) el.value = props.value;
      registered.push(el);
      return el;
    },
  };
  return doc;
}

/** A plain object with the browser globals the scripts expect, ready to hand to `vm.createContext`. */
export function makeContext(extra = {}) {
  const page = extra.document ?? makePage();
  const store = () => { const data = new Map(); return { getItem: k => (data.has(k) ? data.get(k) : null), setItem: (k, v) => data.set(k, String(v)), removeItem: k => data.delete(k) }; };
  const timers = [];
  const context = {
    console,
    document: page,
    localStorage: store(),
    sessionStorage: store(),
    navigator: {},
    location: { pathname: '/', search: '', href: '' },
    setTimeout: (fn, ms) => { timers.push({ fn, ms }); return timers.length; },
    clearTimeout() {},
    setInterval: () => 0,
    clearInterval() {},
    requestAnimationFrame: fn => fn(),
    Number, String, Math, JSON, Set, Map, Array, Object, Date, RegExp, Promise,
    ...extra,
    timers,
  };
  context.window = context.window ?? context;
  vm.createContext(context);
  return context;
}

// ── looking at the HTML the scripts produce ───────────────────────────────────────────────────────────────────

/** The tags in an HTML string with their attributes, as a browser would read them (comments skipped). */
export function tags(html) {
  const out = [];
  let i = 0;
  while (i < html.length) {
    if (html.startsWith('<!--', i)) { i = html.indexOf('-->', i) + 3 || html.length; continue; }
    if (html[i] === '<' && /[a-zA-Z]/.test(html[i + 1] ?? '')) {
      let j = i + 1;
      while (j < html.length && !/[\s/>]/.test(html[j])) j++;
      const tag = { name: html.slice(i + 1, j).toLowerCase(), attrs: [] };
      for (;;) {
        while (j < html.length && /[\s/]/.test(html[j])) j++;
        if (j >= html.length || html[j] === '>') { j++; break; }
        let k = j;
        while (k < html.length && !/[\s=>/]/.test(html[k])) k++;
        const name = html.slice(j, k).toLowerCase();
        j = k;
        while (/\s/.test(html[j] ?? '')) j++;
        let value = '';
        if (html[j] === '=') {
          j++;
          while (/\s/.test(html[j] ?? '')) j++;
          if (html[j] === '"' || html[j] === "'") {
            const quote = html[j];
            const end = html.indexOf(quote, j + 1);
            value = html.slice(j + 1, end < 0 ? html.length : end);
            j = (end < 0 ? html.length : end) + 1;
          } else {
            let e = j;
            while (e < html.length && !/[\s>]/.test(html[e])) e++;
            value = html.slice(j, e);
            j = e;
          }
        }
        tag.attrs.push([name, value]);
      }
      out.push(tag);
      i = j;
      continue;
    }
    i++;
  }
  return out;
}

const OK_TAGS = new Set(['strong', 'article', 'div', 'span', 'img', 'h2', 'h3', 'p', 'button', 'svg', 'path', 'a', 'label', 'input', 'br', 'section', 'ul', 'li', 'select', 'option', 'table', 'thead', 'tbody', 'tr', 'th', 'td']);
const OK_ATTRS = /^(class|style|id|src|alt|loading|onclick|onerror|onchange|role|type|href|fill|stroke|d|viewbox|xmlns|width|height|disabled|tabindex|value|title|aria-[a-z-]+|data-[a-z-]+|stroke-[a-z]+)$/;

/** What would be real injection in this HTML, however hostile text was meant to break out: tags or attributes that no
 *  template of ours writes, scripts inside handlers, and javascript:/data: addresses. */
export function problems(html) {
  const found = [];
  for (const t of tags(html)) {
    if (!OK_TAGS.has(t.name)) found.push(`unexpected <${t.name}> tag`);
    for (const [name, value] of t.attrs) {
      if (!OK_ATTRS.test(name)) found.push(`unexpected attribute "${name}" on <${t.name}>`);
      if (/^on/.test(name) && /alert|fetch\(|document\.cookie/.test(value)) found.push(`script injected into ${name}`);
      if (/^(src|href)$/.test(name) && /^\s*(javascript|data):/i.test(value)) found.push(`${name} points at a ${value.split(':')[0]}: address`);
    }
    if (t.name === 'img' && t.attrs.some(([n, v]) => n === 'src' && v === 'x')) found.push('an injected <img src=x>');
  }
  return [...new Set(found)];
}

/** Text that tries to break out of an HTML attribute, a text node, a quoted JS string, or an address. */
export const HOSTILE = [
  '"><img src=x onerror=alert(1)>',
  `x" onmouseover="alert(1)`,
  `x'); alert(1); ('`,
  '<script>alert(1)</script>',
  'javascript:alert(1)',
];

/** Does the HTML contain an emoji or pictograph? (A neutral placeholder must never.) */
export const hasEmoji = html => /[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/u.test(html);

// ── reporting ─────────────────────────────────────────────────────────────────────────────────────────────────

/** `const { check, done } = suite('title')`: check(label, ok, detail) prints a line; done() ends the process. */
export function suite(title) {
  let failed = 0;
  return {
    check(label, ok, detail = '') {
      console.log(`${ok ? 'ok   ' : 'FAIL '} ${label}${ok ? '' : ` -- ${detail}`}`);
      if (!ok) failed++;
    },
    done() {
      console.log(failed ? `\n${title}: ${failed} check(s) FAILED` : `\n${title}: all checks passed`);
      process.exit(failed ? 1 : 0);
    },
  };
}
