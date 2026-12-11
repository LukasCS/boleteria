// Runs public/js/door.js against a tiny fake page in Node (no browser here):
// the camera is reported as missing, a code is typed into the manual box, and
// the script must send it to the scan URL and show the server's answer.
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const els = {};
const el = (id, extra = {}) => (els[id] = { id, textContent: '', hidden: false, className: '', value: '', dataset: {}, listeners: {},
  addEventListener(t, f) { this.listeners[t] = f; }, getContext: () => ({}), ...extra });
el('door', { dataset: { scanUrl: '/staff/door/x/scan' } });
['video', 'frame', 'camera-status', 'camera-start', 'result', 'result-title', 'result-detail', 'admitted', 'sold', 'manual', 'manual-code'].forEach((id) => el(id));

const calls = [];
const sandbox = {
  document: {
    getElementById: (id) => els[id],
    querySelector: () => ({ content: 'csrf-123' }),
  },
  navigator: {},
  window: {},
  fetch: async (url, opts) => {
    calls.push({ url, opts });
    return { ok: true, json: async () => ({ result: 'admitted', ok: true, message: 'Welcome in.', ticket: { number: 7, holder: 'Ana' }, admitted: 12, sold: 40 }) };
  },
  AudioContext: class { createOscillator() { return { frequency: {}, connect: (g) => g, start() {}, stop() {} }; } createGain() { return { gain: {}, connect() {} }; } },
  setTimeout, requestAnimationFrame: () => {}, Date,
};
sandbox.window = sandbox;
vm.runInNewContext(readFileSync(new URL('../public/js/door.js', import.meta.url), 'utf8'), sandbox);

const fail = (m) => { console.error('FAIL ' + m); process.exit(1); };
if (!els['camera-status'].textContent.includes('cannot use the camera')) fail('camera message: ' + els['camera-status'].textContent);

els['manual-code'].value = '  BOL1.ABC.DEF ';
els.manual.listeners.submit({ preventDefault() {} });
await new Promise((r) => setTimeout(r, 20));

if (calls.length !== 1) fail('expected one request, got ' + calls.length);
const body = JSON.parse(calls[0].opts.body);
if (calls[0].url !== '/staff/door/x/scan' || body.payload !== 'BOL1.ABC.DEF') fail('request ' + JSON.stringify(calls[0]));
if (calls[0].opts.headers['X-CSRF-TOKEN'] !== 'csrf-123') fail('csrf header');
if (els['result-title'].textContent !== 'Let in' || !els.result.className.includes('ok')) fail('result ' + els['result-title'].textContent);
if (els.admitted.textContent !== 12 || els.sold.textContent !== 40) fail('counters');
if (els['manual-code'].value !== '') fail('input not cleared');
console.log('door page script: ok (manual code sent, answer shown, counters updated)');
