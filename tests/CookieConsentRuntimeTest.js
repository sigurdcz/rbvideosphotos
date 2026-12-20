// Run with node tests/CookieConsentRuntimeTest.js. No browser storage or remote calls.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../public/assets/cookie-consent-runtime.js'), 'utf8');
const key = 'cookie_consent_preferences';
const all = {analytics:true, marketing:true, externalVideos:true};

function storage() {
  const values = new Map();
  return {
    getItem(name) { return values.get(name) ?? null; },
    setItem(name, value) { values.set(name, value); },
    removeItem(name) { values.delete(name); },
  };
}

function page(config = {}, localStorage = storage(), sessionStorage = storage()) {
  const settings = {cookieConsentEnabled:true, ...config};
  const listeners = new Map();
  const scripts = [];
  const updates = [];
  const errors = [];
  const win = {
    localStorage, sessionStorage,
    addEventListener(type, fn) { listeners.set(type, fn); },
    removeEventListener(type) { listeners.delete(type); },
    emit(type, detail = {}) { listeners.get(type)?.(detail); },
    console: {error(...args) { errors.push(args); }},
    reloads: 0,
    location: {reload() { win.reloads++; }},
    CustomEvent: class { constructor(type, data = {}) { this.type = type; this.detail = data.detail; } },
    document: {
      querySelector() { return {content:JSON.stringify(settings)}; },
      createElement() { return {}; },
      head: {appendChild(script) { scripts.push(script.src); }},
      getElementsByTagName() { return [{parentNode:{insertBefore(script) { scripts.push(script.src); }}}]; },
      addEventListener(type, fn) { listeners.set(type, fn); },
      dispatchEvent(event) {
        if (event.type === 'cms-cookie-consent:updated') updates.push(event.detail);
        win.emit(event.type, event);
      },
    },
  };
  win.window = win;
  vm.runInNewContext(source, win, {filename:'cookie-consent-runtime.js'});
  return {win, api:win.cmsCookieConsent, scripts, updates, errors};
}

const prefs = storage();
prefs.setItem(key, JSON.stringify({version:'1.0', analytics:true, marketing:true}));
const legacy = page({}, prefs);
assert(legacy.api.canLoadAnalytics() && legacy.api.canLoadMarketing());
assert.equal(legacy.api.canLoadExternalVideos(), false, 'Old grants must not expand to video.');
const disabled = page({cookieConsentEnabled:false, trackingLoaderMode:'gtm', googleTagManagerId:'GTM-TEST', clarityId:'test'}, prefs);
assert.equal(disabled.api.canLoadAnalytics(), false);
assert.equal(disabled.api.canLoadMarketing(), false);
assert.equal(disabled.api.canLoadExternalVideos(), false);
disabled.api.savePreferences(all);
disabled.win.emit('pointerdown');
assert.deepEqual(disabled.scripts, []);
assert.equal(disabled.updates.at(-1).analytics, false);
assert.equal(disabled.updates.at(-1).marketing, false);
assert.equal(disabled.updates.at(-1).externalVideos, true);
assert(page({cookieConsentEnabled:false}, prefs).api.canLoadExternalVideos());
disabled.api.savePreferences(disabled.api.defaultPreferences());
assert.equal(disabled.updates.at(-1).externalVideos, false);

const active = page({clarityId:'test'});
active.api.savePreferences({analytics:true});
active.win.emit('keydown');
assert.equal(active.scripts.length, 1);
assert.equal(active.api.canLoadExternalVideos(), false);
active.api.savePreferences({externalVideos:true});
assert.equal(active.win.reloads, 1, 'Clarity alone needs an unload on withdrawal.');
const [action, denial] = active.win.clarity.q[0];
assert.equal(action, 'consentv2');
assert.equal(denial.analytics_Storage, 'denied');
assert.equal(denial.ad_Storage, 'denied');
assert(active.api.canLoadExternalVideos());

const waiting = page({clarityId:'test'});
waiting.api.savePreferences({analytics:true});
waiting.api.savePreferences({});
waiting.win.emit('pointerdown');
assert.deepEqual(waiting.scripts, [], 'A delayed activation must recheck the current grant.');
waiting.api.savePreferences({analytics:true});
waiting.win.emit('keydown');
assert.equal(waiting.scripts.length, 1);

const shared = storage();
const first = page({}, shared);
first.api.savePreferences(all);
const other = page({clarityId:'test',trackingLoaderMode:'gtm',googleTagManagerId:'GTM-TEST'}, shared);
other.win.emit('pointerdown');
assert.equal(other.scripts.length, 2);
first.api.savePreferences({marketing:true});
other.win.emit('storage', {key});
assert.equal(other.win.reloads, 1, 'Keep marketing, unload Clarity in the other tab.');
assert.equal(other.updates.at(-1).externalVideos, false);
assert.equal(other.api.canLoadMarketing(), true);
const restored = page({}, shared);
shared.removeItem(key);
restored.win.emit('pageshow', {persisted:true});
assert.equal(restored.updates.at(-1).marketing, false);

const broken = page({clarityId:'test'});
broken.api.savePreferences(all);
broken.win.emit('pointerdown');
const setItem = broken.win.localStorage.setItem;
broken.win.localStorage.setItem = () => { throw new Error('Quota'); };
assert.equal(broken.api.savePreferences({}), null);
assert.equal(broken.api.hasStorageError(), true);
assert.equal(broken.win.localStorage.getItem(key), null);
assert.equal(broken.api.canLoadAnalytics(), false);
assert.equal(broken.api.canLoadMarketing(), false);
assert.equal(broken.api.canLoadExternalVideos(), false);
assert.equal(broken.updates.at(-1).externalVideos, false);
assert.equal(broken.win.reloads, 1);
assert.equal(broken.errors.length, 1);
const retry = page({}, broken.win.localStorage, broken.win.sessionStorage);
assert(retry.api.hasStorageError());
retry.win.localStorage.setItem = setItem;
retry.api.savePreferences({externalVideos:true});
assert(!retry.api.hasStorageError() && retry.api.canLoadExternalVideos());
assert(!retry.api.canLoadAnalytics() && !retry.api.canLoadMarketing());

console.log('PASS consent scope, disabled banner, Clarity withdrawal, tabs and storage errors');
