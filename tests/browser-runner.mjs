// Node 22+, local PHP and Chrome. No HTTP server or installed JS packages required.
import { execFileSync, spawn } from 'node:child_process';
import { appendFileSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { setTimeout as delay } from 'node:timers/promises';
import assert from 'node:assert/strict';

const dir = mkdtempSync(join(tmpdir(), 'wsg-browser-'));
console.log('Diagnostics', dir);
const profile = process.argv.includes('--profile');
const screenshots = process.argv.includes('--screenshots');
const smoke = process.argv.includes('--smoke');
const negative = process.argv.includes('--negative');
const only = process.argv.find(arg => arg.startsWith('--only='))?.slice(7);
const width = process.argv.find(arg => arg.startsWith('--width='))?.slice(8);
if (width !== undefined) { assert(/^[1-9]\d{2,3}$/.test(width) && !smoke, 'Specify one viewport'); }
const widths = width ? [Number(width)] : smoke ? [1280] : [320,360,375,390,414,480,768,1024,1280,1440];
const controls = {
    phase3: ["JSON.stringify(bank) === JSON.stringify(words)", 'Word bank'],
    phase4: ["tokens().length === 20", 'Ordinary twenty questions'],
    phase5: ["grid().querySelectorAll('td').length === 144", 'Rendered sample grid'],
    phase7d: ["!root.querySelector('[data-wsg-action=\"worksheet-pdf\"]').disabled", 'PDF action enabled']
};
if (only) { assert(Object.hasOwn(controls, only), 'Unknown suite'); }
let html;
try {
    html = execFileSync(process.env.PHP || 'php', ['phase3-contract-test.php', '--browser-fixture', ...(screenshots || profile ? ['--screenshots'] : [])],
        { cwd: import.meta.dirname, encoding: 'utf8' });
} catch (error) {
    writeFileSync(join(dir, 'fixture.log'), error.stderr || error.message);
    throw new Error('Fixture generation failed: ' + (error.code || error.status));
}
for (const file of ['../assets/js/frontend.js', '../assets/css/frontend.css', ...(screenshots || profile ? [] : ['browser-harness.js',
    ...Object.keys(controls).map(key => key + '-browser-test.js')])]) {
    assert(html.includes(readFileSync(join(import.meta.dirname, file), 'utf8')), 'Missing current ' + file);
}
for (const type of ['word-search', 'word-scramble']) {
    assert(html.includes('data-wsg-generator="' + type + '" data-wsg-endpoint="/worksheet-generator/v1/generate"'), type);
}
for (const marker of ['data-wsg-input=', 'data-wsg-form', 'data-wsg-sample', 'data-wsg-content', 'window.wsgSearchCases=']) {
    assert(html.includes(marker), marker);
}
writeFileSync(join(dir, 'suite.html'), html);
const log = chunk => appendFileSync(join(dir, 'chrome.log'), chunk);
const browser = spawn(process.env.CHROME || 'google-chrome', [
    '--headless', '--disable-gpu', '--no-first-run', '--disable-background-timer-throttling',
    '--disable-renderer-backgrounding', '--disable-backgrounding-occluded-windows',
    '--remote-debugging-pipe', '--user-data-dir=' + join(dir, 'chrome'), 'about:blank'
], { stdio: ['ignore','ignore','pipe','pipe','pipe'] });
browser.stderr.on('data', log);
const pending = new Map();
let buffer = '';
let id = 0;
let stopped;
function stop(error) {
    stopped = error;
    for (const reject of pending.values()) { reject({error: error.message}); }
}
browser.on('error', stop);
browser.stdio[3].on('error', stop);
browser.stdio[4].on('error', stop);
browser.on('exit', (code, signal) => {
    console.log('Chrome exit', code, signal);
    if (code !== 0) { process.exitCode = 1; }
    stop(new Error('Chrome exited ' + (signal || code)));
});
browser.stdio[4].setEncoding('utf8').on('data', chunk => {
    buffer += chunk;
    let end;
    while ((end = buffer.indexOf('\0')) >= 0) {
        const msg = JSON.parse(buffer.slice(0, end));
        buffer = buffer.slice(end + 1);
        if (['Runtime.exceptionThrown','Runtime.consoleAPICalled','Log.entryAdded','Network.loadingFailed'].includes(msg.method) ||
            (msg.method === 'Network.responseReceived' && msg.params.response.status >= 400)) {
            log(JSON.stringify(msg) + '\n');
            if (msg.method === 'Runtime.exceptionThrown' || msg.method.startsWith('Network.') ||
                (msg.method === 'Runtime.consoleAPICalled' && msg.params.type === 'error' && !negative) ||
                msg.params.entry?.level === 'error') { process.exitCode = 1; }
        }
        pending.get(msg.id)?.(msg);
    }
});
function call(method, params = {}, sessionId) {
    return new Promise((resolve, reject) => {
        if (stopped) { return reject(stopped); }
        const n = ++id;
        const timeout = setTimeout(() => {
            pending.delete(n);
            reject(new Error('Chrome timeout ' + method));
        }, 10000);
        pending.set(n, msg => {
            clearTimeout(timeout);
            pending.delete(n);
            if (msg.error) { reject(new Error(JSON.stringify(msg.error))); }
            else { resolve(msg.result); }
        });
        browser.stdio[3].write(JSON.stringify({ id: n, method, params, sessionId }) + '\0');
    });
}
try {
    const {targetId} = await call('Target.createTarget', {url: 'about:blank'});
    const {sessionId} = await call('Target.attachToTarget', {targetId, flatten: true});
    await call('Log.enable', {}, sessionId);
    await call('Network.enable', {}, sessionId);
    await call('Runtime.enable', {}, sessionId);
    await call('Emulation.setDeviceMetricsOverride', {width:1280, height:768, mobile:false, deviceScaleFactor:1}, sessionId);
    if (profile) {
        const {runProfile} = await import('./browser-profile.mjs');
        await runProfile((method, params) => call(method, params, sessionId), dir);
    } else if (screenshots) {
        const { review } = await import('./browser-review.mjs');
        await review((method, params) => call(method, params, sessionId), dir);
    } else for (const [suite, [condition, label]] of Object.entries(controls)) {
        if (only && only !== suite) { continue; }
        let file = join(dir, 'suite.html');
        if (negative) {
            const needle = "check(" + condition + ", '" + label + "')";
            assert.equal(html.split(needle).length, 2, 'Missing unique assertion ' + needle);
            file = join(dir, suite + '-control.html');
            writeFileSync(file, html.replace(needle, "check(false, '" + label + "')"));
        }
        const url = pathToFileURL(file).href + '?only=' + suite + (smoke ? '&smoke' : width ? '&width=' + width : '');
        await call('Page.navigate', {url}, sessionId);
        let report;
        for (let attempt = 0; attempt < 100 * widths.length; attempt++) {
            await delay(250);
            const {result} = await call('Runtime.evaluate', {
                expression: "location.href === " + JSON.stringify(url) + " && document.querySelector('body > pre[data-complete]')?.textContent",
                returnByValue:true
            }, sessionId);
            if (result.value) { report = result.value.trim(); break; }
        }
        console.log(report || suite + ' missing completion');
        const expected = widths.map(w => suite + ' ' + w + ' px: ' + (negative ? 'FAIL ' + label : 'PASS')).join('\n');
        if (report !== expected) { process.exitCode = 1; }
    }
} finally {
    if (!stopped) {
        try { await call('Browser.close'); }
        finally { setTimeout(() => browser.kill(), 3000).unref(); }
    }
}
