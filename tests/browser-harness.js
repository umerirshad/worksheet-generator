// One fresh document per suite and width. Install transport before production initialization.
(function () {
    'use strict';
    if (window === window.top) {
        document.addEventListener('DOMContentLoaded', async () => {
            const source = '<!doctype html>' + document.documentElement.outerHTML;
            const report = document.createElement('pre');
            document.body.replaceChildren(report);
            const params = new URLSearchParams(location.search);
            const widths = params.has('width') ? [Number(params.get('width'))] : params.has('smoke') ? [1280] : [320,360,375,390,414,480,768,1024,1280,1440];
            for (const suite of ['phase3', 'phase4', 'phase5', 'phase7d']) {
                if (params.has('only') && params.get('only') !== suite) { continue; }
                for (const width of widths) {
                    const frame = document.createElement('iframe');
                    frame.width = width;
                    frame.height = params.has('smoke') ? 768 : 2400;
                    frame.name = suite;
                    frame.srcdoc = source;
                    const result = await new Promise(resolve => {
                        function finish(value) {
                            clearTimeout(timer);
                            window.removeEventListener('message', receive);
                            resolve(value);
                        }
                        function receive(event) {
                            if (event.source === frame.contentWindow && event.data?.suite === suite &&
                                event.data.width === width && typeof event.data.result === 'string') {
                                finish(event.data.result);
                            }
                        }
                        const timer = setTimeout(() => finish('FAIL timeout'), 20000);
                        window.addEventListener('message', receive);
                        document.body.append(frame);
                    });
                    report.textContent += suite + ' ' + width + ' px: ' + result + '\n';
                    frame.remove();
                }
            }
            report.dataset.complete = 'true';
        });
        return;
    }

    const suite = window.name;
    const width = innerWidth;
    const requests = [];
    const originalFetch = window.fetch;
    const originalAbort = window.AbortController;
    let failure;
    let assertions = 0;
    function check(value, message) {
        if (!value) { throw new Error(message); }
        assertions++;
    }
    function record(error) {
        failure ||= String(error?.message || error).replace(/[\r\n]+/g, ' ');
        console.error(error?.stack || error);
    }
    window.addEventListener('error', event => record(event.error || event.message));
    window.addEventListener('unhandledrejection', event => record(event.reason));
    if (width <= 768) { window.AbortController = undefined; }
    // Deliberately allow late settlements even after cancellation.
    window.fetch = (url, options) => new Promise((resolve, reject) => {
        requests.push({
            url, resolve, reject, method: options.method, body: JSON.parse(options.body),
            headers: options.headers, credentials: options.credentials, signal: options.signal
        });
    });
    const roots = [...document.querySelectorAll('[data-wsg-generator]')];
    const [scramble, search] = roots;
    if (suite === 'phase4') { search?.remove(); }
    if (suite === 'phase5') { scramble?.remove(); }
    const tick = () => new Promise(resolve => setTimeout(resolve, 0));
    document.addEventListener('DOMContentLoaded', async () => {
        try {
            check(roots.map(root => root.dataset.wsgGenerator).join() === 'word-scramble,word-search', 'Both generator fixtures present');
            for (const root of roots.filter(node => node.isConnected)) {
                check(root.dataset.wsgEndpoint.endsWith('/generate') && !root.querySelector('[type=submit]').disabled, 'Initialized generation form');
                check(root.querySelectorAll('[data-wsg-sample]').length === 2 && root.querySelector('[data-wsg-reset]'), 'Sample and reset controls');
                for (const action of ['shuffle', 'print', 'worksheet-pdf', 'answer-key-pdf']) {
                    check(root.querySelector('[data-wsg-action="' + action + '"]').disabled, 'Initially disabled ' + action);
                }
            }
            check(!requests.length, 'No automatic request');
            const before = assertions;
            if (suite === 'phase3') { await testShared(roots, requests, check, tick); }
            if (suite === 'phase4') { await testScramble(scramble, requests, check, tick); }
            if (suite === 'phase5') { await testSearch(search, requests, check, tick); }
            if (suite === 'phase7d') { await testDownloads(roots, requests, check, tick); }
            check(assertions > before && requests.length > 0, 'Suite assertions and requests executed');
            await tick();
        } catch (error) {
            record(error);
        } finally {
            window.fetch = originalFetch;
            window.AbortController = originalAbort;
            parent.postMessage({ suite, width, result: failure ? 'FAIL ' + failure : 'PASS' }, '*');
        }
    });
}());
