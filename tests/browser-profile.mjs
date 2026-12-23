// Local Chrome only. Time real shortcode initialization and rendering without HTTP.
import {readFileSync, writeFileSync} from 'node:fs';
import {join} from 'node:path';
import {pathToFileURL} from 'node:url';

function setup() {
    let ready;
    window.elementorFrontend = {hooks:{addAction(name, callback) {
        if (name === 'frontend/element_ready/widget') { ready = callback; }
    }}};
    const [scramble, search] = document.querySelectorAll('[data-wsg-generator]');
    const second = document.querySelector('#late-search').content.firstElementChild;
    const host = document.createElement('div');
    document.body.replaceChildren(host);
    const frame = window.requestAnimationFrame.bind(window);
    const next = () => new Promise(resolve => frame(resolve));
    let callbacks = 0;
    let layoutMs = 0;
    let calls = 0;
    let response;
    let pending = 0;
    window.fetch = async (url, options) => {
        calls++;
        if (!url.endsWith('/generate') || options.method !== 'POST') { throw Error('Unexpected fetch'); }
        pending++;
        return {ok:true,status:200,json:async () => { pending--; return response; }};
    };
    window.requestAnimationFrame = fn => frame(t => {
        const start = performance.now();
        fn(t);
        void host.offsetHeight;
        layoutMs += performance.now() - start;
        callbacks++;
    });
    const roots = {search:[search],scramble:[scramble],mixed:[search,second,scramble]};
    function mount(type) {
        host.replaceChildren(...roots[type].map(el => el.cloneNode(true)));
        void host.offsetHeight;
    }
    function counts() {
        return [host.querySelectorAll('*').length, host.querySelectorAll('.wsg-generator__paper').length];
    }
    const check = (ok, label) => { if (!ok) { throw Error(label); } };
    window.measureInit = type => {
        const results = [];
        for (let i = 0; i < 23; i++) {
            mount(type);
            const start = performance.now();
            ready([host]);
            void host.offsetHeight;
            const ms = performance.now()-start;
            check(!host.querySelector('button[type=submit]:disabled') && !calls, 'Startup');
            if (i >= 3) { results.push([ms,0,ms,...counts(),0]); }
        }
        host.replaceChildren();
        return results;
    };
    window.mountProfile = async type => {
        if (type) { mount(type); ready([host]); } else { host.replaceChildren(); }
        await next(); await next(); await next();
    };
    window.measure = async (key, action, iterations) => {
        const root = host.firstElementChild;
        const form = root.querySelector('form');
        const fields = form.elements;
        const isSearch = !!fields.rows;
        const fixture = isSearch ? window.wsgSearchCases[key] : window.wsgCases[key].create;
        const input = (name, value) => {
            fields[name].value = value;
            fields[name].dispatchEvent(new Event('input',{bubbles:true}));
        };
        if (action === 'create') {
            if (isSearch) {
                fields.rows.value = fixture.layout.height;
                fields.columns.value = fixture.layout.width;
                fields.diagonals.checked = key !== 'sample';
            }
            input('title',key === 'long' ? 'Our journey through the solar system and beyond' : 'Nature study');
            input('words',(isSearch ? fixture.layout.word_bank : window.wsgCases[key].words).join('\n'));
        }
        const results = [];
        for (let i = 0; i < iterations + 2; i++) {
            response = fixture;
            const initial = calls;
            layoutMs = callbacks = 0;
            const start = performance.now();
            switch (action) {
                case 'create': form.requestSubmit(); break;
                case 'shuffle': root.querySelector('[data-wsg-action=shuffle]').click(); break;
                case 'theme': input('theme_id',['plain','botanical','orbit'][i%3]); break;
                case 'case': input('case_mode', i%2 ? 'upper' : 'lower'); break;
                case 'title': input('title','Title ' + i); break;
                case 'resize': root.style.width = i%2 ? '100%' : '375px'; break;
                case 'sample': root.querySelector('[data-wsg-reset]').click(); root.querySelector('[data-wsg-sample]').click(); break;
                case 'ready': ready([host]); break;
                default: throw Error(action);
            }
            // Drain the controlled fetch and JSON promises before the next layout frame.
            await Promise.resolve(); await Promise.resolve(); await Promise.resolve();
            void host.offsetHeight;
            const immediate = performance.now()-start;
            await next(); await next();
            if (action === 'resize') { await next(); }
            const elapsed = performance.now()-start;
            const expected = ['create','shuffle','sample'].includes(action) ? 1 : 0;
            check(calls-initial === expected && !pending && !form.hasAttribute('aria-busy'),action + ' request count');
            check(isSearch ? root.querySelector('table')?.textContent === fixture.layout.grid.join('') :
                root.querySelectorAll('ol li').length === fixture.item_count, action + ' result');
            if (i >= 2) { results.push([immediate+layoutMs,layoutMs,elapsed,...counts(),callbacks]); }
        }
        return results;
    };
    window.churn = async () => {
        const initial = calls;
        for (let i = 0; i < 20; i++) {
            mount('mixed');
            ready([host]); ready([host]);
            const widgets = [...host.children];
            for (const widget of widgets) {
                response = widget.dataset.wsgGenerator === 'word-search' ? window.wsgSearchCases.sample : window.wsgCases.sample.create;
                widget.querySelector('[data-wsg-sample]').click();
                await Promise.resolve(); await Promise.resolve(); await Promise.resolve();
            }
            await next(); await next();
            check(host.querySelectorAll('table').length === 2 && host.querySelectorAll('ol li').length === 6, 'Mixed output');
            host.replaceChildren();
        }
        await next(); await next();
        check(calls-initial === 60 && !pending, 'Dynamic calls');
        return {calls:calls-initial,pending};
    };
}

function stats(values) {
    values.sort((a,b) => a-b);
    const n = values.length;
    return [values.reduce((a,b) => a+b,0)/n,(values[(n-1)>>1]+values[n>>1])/2,values[Math.ceil(.95*n)-1],values[n-1]]
        .map(v => +v.toFixed(3));
}

export async function runProfile(send, dir) {
    const source = readFileSync(join(dir,'suite.html'),'utf8');
    const script = readFileSync(join(import.meta.dirname,'../assets/js/frontend.js'),'utf8');
    const file = join(dir,'profile.html');
    writeFileSync(file,source.replace(script, () => '(' + setup + ')();\n' + script));
    const url = pathToFileURL(file).href;
    await send('Page.navigate',{url});
    async function evaluate(expression) {
        const {result,exceptionDetails} = await send('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});
        if (exceptionDetails) { throw Error(exceptionDetails.exception.description); }
        return result.value;
    }
    for (let i=0;i<80;i++) {
        if (await evaluate("typeof window.measure === 'function' && document.readyState === 'complete'")) { break; }
        await new Promise(resolve => setTimeout(resolve,50));
    }
    const data = {samples:{},summary:{},memory:{}};
    const save = () => writeFileSync(join(dir,'profile.json'),JSON.stringify(data,null,2));
    async function measure(name, expression) {
        const rows = await evaluate(expression);
        data.samples[name] = rows;
        const cols = rows[0].map((_,i) => rows.map(row => row[i]));
        data.summary[name] = [rows.length,...cols.slice(0,3).map(stats),...cols.slice(3).map(col => [Math.min(...col),Math.max(...col)])];
        save();
    }
    async function snapshot(name) {
        await send('HeapProfiler.collectGarbage');
        const dom = await send('Memory.getDOMCounters');
        const heap = await send('Runtime.getHeapUsage');
        data.memory[name] = {...dom,bytes:heap.usedSize};
        save();
    }
    for (const type of ['search','scramble','mixed']) { await measure('init-'+type, "measureInit('"+type+"')"); }
    await evaluate('mountProfile(null)');
    await snapshot('empty');
    await evaluate("mountProfile('search')");
    const run = (key,action,n=10) => measure(key+'-'+action, 'measure('+JSON.stringify(key)+',"'+action+'",'+n+')');
    for (const key of ['one','ten','sample','15x15','5x20','20x5','long','full']) { await run(key,'create'); }
    await snapshot('full');
    await run('full','shuffle',25);
    await snapshot('shuffled');
    for (const action of ['theme','case','title','resize','ready']) { await run('full',action,20); }
    await run('sample','sample',20);
    await snapshot('samples');
    await evaluate("mountProfile('scramble')");
    await run('vocabulary','create');
    for (const action of ['theme','case','title','resize']) { await run('vocabulary',action); }
    await measure('scramble-sample', "measure('sample','sample',10)");
    await evaluate('mountProfile(null)');
    await snapshot('removed');
    for (let i=1;i<=2;i++) {
        data['churn'+i] = await evaluate('churn()');
        await snapshot('churn'+i);
    }
    console.log('Profile saved',Object.keys(data.summary).length,'workloads');
}
