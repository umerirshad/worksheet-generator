(function () {
    'use strict';

    const selector = '.wsg-generator[data-wsg-generator]';
    const initialized = new WeakSet();

    const twoGuideMinimumLetters = 16;
    const layoutUpdates = new WeakMap();
    const guestCsrf = { proof: '', expiresAt: 0, pending: null };

    async function guestProof(root, refresh = false) {
        if (refresh) {
            guestCsrf.proof = '';
            guestCsrf.expiresAt = 0;
        }
        if (guestCsrf.proof && Date.now() < guestCsrf.expiresAt - 60000) {
            return guestCsrf.proof;
        }
        if (guestCsrf.pending) { return guestCsrf.pending; }
        guestCsrf.pending = (async () => {
            const response = await window.fetch(root.dataset.wsgOwnerContextEndpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: '{}'
            });
            if (!response.ok) { throw new Error('owner-context'); }
            const body = await response.json();
            const proof = response.headers.get('X-WSG-CSRF-Proof');
            if (typeof proof !== 'string' || !/^[A-Za-z0-9_-]{102}$/.test(proof) ||
                !Number.isInteger(body.expires_in) || body.expires_in < 1 || body.expires_in > 1800) {
                throw new Error('owner-context');
            }
            guestCsrf.proof = proof;
            guestCsrf.expiresAt = Date.now() + body.expires_in * 1000;
            return proof;
        })().finally(() => { guestCsrf.pending = null; });
        return guestCsrf.pending;
    }

    async function postV2(root, endpoint, body, signal) {
        const nonce = root.dataset.wsgRestNonce;
        const guest = !nonce;
        async function send(proof) {
            const headers = { 'Content-Type': 'application/json' };
            if (guest) { headers['X-WSG-CSRF-Proof'] = proof; }
            else { headers['X-WP-Nonce'] = nonce; }
            return window.fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers,
                body: JSON.stringify(body),
                signal: signal || undefined
            });
        }
        let proof = guest ? await guestProof(root) : '';
        let response = await send(proof);
        if (guest && response.status === 403) {
            proof = await guestProof(root, true);
            response = await send(proof);
        }
        return response;
    }

    function refreshLayouts(event) {
        document.querySelectorAll(selector).forEach(root => layoutUpdates.get(root)?.(event.type === 'loadingdone'));
    }

    // Validate the entire student response before replacing a compatible result.
    function validScramble(body, words) {
        const next = body.layout?.rows;
        if (body.generator_id !== 'word-scramble' || body.schema_version !== 1 ||
            typeof body.message !== 'string' || Object.keys(body).length !== 5 ||
            body.layout?.type !== 'word-scramble' || Object.keys(body.layout).length !== 2 ||
            !Array.isArray(next) || !next.length || next.length > 20 ||
            next.length !== words.length || next.length !== body.item_count) {
            return false;
        }
        return next.every((row, i) => {
            const token = row?.scrambled;
            const source = words[i].replace(/ /g, '').toUpperCase();
            return typeof token === 'string' && /^[A-Z]{2,30}$/.test(token) &&
                row.number === i + 1 && Object.keys(row).length === 2 &&
                token !== source && token.length === source.length &&
                token.split('').sort().join('') === source.split('').sort().join('');
        });
    }

    function questionRow(row) {
        const item = document.createElement('li');
        item.className = 'wsg-paper__scramble-row';
        item.value = row.number;
        const index = document.createElement('span');
        index.textContent = row.number + '.';
        index.setAttribute('aria-hidden', 'true');
        const token = document.createElement('strong');
        token.dataset.wsgCaseText = '';
        token.textContent = row.scrambled;
        const guides = document.createElement('span');
        guides.className = 'wsg-paper__guides';
        guides.setAttribute('aria-hidden', 'true');
        guides.append(document.createElement('i'));
        if (row.scrambled.length >= twoGuideMinimumLetters) {
            item.classList.add('wsg-paper__row--long');
            guides.append(document.createElement('i'));
        }
        item.append(index, token, guides);
        return item;
    }

    function init(root) {
        // Extension placeholders do not provide a built-in form.
        if (!['word-search', 'word-scramble'].includes(root.dataset.wsgGenerator)) { return; }
        const form = root.querySelector('[data-wsg-form]');
        if (!form) { throw new Error('Missing worksheet form: ' + root.id); }
        if (initialized.has(form)) { return; }

        const fields = form.elements;
        const words = fields.namedItem('words');
        const title = fields.namedItem('title');
        const count = root.querySelector('[data-wsg-count]');
        const error = root.querySelector('[data-wsg-error]');
        const status = root.querySelector('[data-wsg-status]');
        const summary = root.querySelector('[data-wsg-summary]');
        const paper = root.querySelector('[data-wsg-paper]');
        const guide = root.querySelector('[data-wsg-guide]');
        const content = root.querySelector('[data-wsg-content]');
        const template = root.querySelector('[data-wsg-fixture]');
        const sample = JSON.parse(root.dataset.wsgInput);
        const submit = form.querySelector('[type="submit"]');
        const scramble = root.dataset.wsgGenerator === 'word-scramble';
        const search = root.dataset.wsgGenerator === 'word-search';
        const shuffle = root.querySelector('[data-wsg-action="shuffle"]');
        const worksheetPdf = root.querySelector('[data-wsg-action="worksheet-pdf"]');
        const answerKeyPdf = root.querySelector('[data-wsg-action="answer-key-pdf"]');
        const pdfButtons = [worksheetPdf, answerKeyPdf];
        const shuffleLabel = shuffle.textContent;
        const submitLabel = submit.querySelector('[data-wsg-submit-label]');
        const idleLabel = submitLabel.textContent;
        if ((scramble && !template) || (search && (!sample.config || !fields.rows || !fields.columns || !fields.diagonals)) ||
            !Array.isArray(sample.words) || !fields.case_mode || !fields.theme_id || !count || !status || !error || !summary ||
            !root.dataset.wsgEndpoint || !root.dataset.wsgSnapshotEndpoint || !root.dataset.wsgOwnerContextEndpoint ||
            !root.dataset.wsgWorksheetPdfEndpoint || !root.dataset.wsgAnswerKeyPdfEndpoint ||
            !worksheetPdf || !answerKeyPdf || !words || !title || !guide || !content || !paper ||
            !root.querySelector('[data-wsg-reset]') || root.querySelectorAll('[data-wsg-sample]').length !== 2) {
            throw new Error('Incomplete worksheet markup: ' + root.id);
        }
        initialized.add(form);
        let rows = [];
        let searchResult = null;
        let validation = 'idle';
        let activeAction = null;
        let revision = 0;
        let controller = null;
        let pdfReference = '';
        let pdfExpiresAt = 0;
        let pdfSnapshotPromise = null;
        let scrambleReceipt = '';
        let pdfController = null;
        let pdfRevision = 0;
        let pdfBusy = false;
        let pdfExpired = false;
        const downloadUrls = new Set();

        function updatePdfButtons() {
            const enabled = root.dataset.wsgPdfSecure === '1' && validation === 'valid' &&
                !pdfBusy && !pdfExpired && !title.dataset.wsgErrorId && root.isConnected;
            pdfButtons.forEach(button => { button.disabled = !enabled; });
        }

        function invalidatePdfState() {
            pdfRevision++;
            pdfReference = '';
            pdfExpiresAt = 0;
            pdfSnapshotPromise = null;
            pdfExpired = false;
            pdfBusy = false;
            if (pdfController) { pdfController.abort(); }
            pdfController = null;
            downloadUrls.forEach(url => window.URL.revokeObjectURL(url));
            downloadUrls.clear();
            updatePdfButtons();
        }

        async function errorCode(response) {
            try {
                const body = await response.json();
                return typeof body.code === 'string' ? body.code : '';
            } catch {
                return '';
            }
        }

        async function createPdfSnapshot(epoch, signal) {
            if (pdfReference && Date.now() < pdfExpiresAt) { return pdfReference; }
            if (pdfReference && Date.now() >= pdfExpiresAt) {
                pdfReference = '';
                pdfExpiresAt = 0;
                pdfExpired = true;
                throw new Error('wsg_export_unavailable');
            }
            if (!pdfSnapshotPromise) {
                const submitted = {
                    generator_id: root.dataset.wsgGenerator,
                    title: title.value,
                    source_lines: words.value.split('\n'),
                    case_mode: fields.case_mode.value,
                    theme_id: fields.theme_id.value,
                    generator_config: configuration()
                };
                if (scramble) {
                    if (!scrambleReceipt) { throw new Error('wsg_scramble_receipt_unavailable'); }
                    submitted.generation_receipt = scrambleReceipt;
                }
                const pending = (async () => {
                    const response = await postV2(root, root.dataset.wsgSnapshotEndpoint, submitted, signal);
                    if (!response.ok) { throw new Error(await errorCode(response) || 'wsg_snapshot_failed'); }
                    const body = await response.json();
                    const keys = Object.keys(body).sort().join(',');
                    const expectedKeys = ['expires_at', 'generator_id', 'schema_version', 'snapshot_reference'].sort().join(',');
                    const expiry = Date.parse(body.expires_at);
                    if (keys !== expectedKeys || body.generator_id !== root.dataset.wsgGenerator ||
                        body.schema_version !== 1 || typeof body.snapshot_reference !== 'string' ||
                        !/^[A-Za-z0-9_-]{43}$/.test(body.snapshot_reference) ||
                        !Number.isFinite(expiry) || expiry <= Date.now()) {
                        throw new Error('wsg_snapshot_failed');
                    }
                    return { reference: body.snapshot_reference, expiresAt: expiry };
                })();
                pdfSnapshotPromise = pending;
            }
            const pending = pdfSnapshotPromise;
            try {
                const created = await pending;
                if (epoch !== pdfRevision) { throw new DOMException('Stale PDF request.', 'AbortError'); }
                pdfReference = created.reference;
                pdfExpiresAt = created.expiresAt;
                return pdfReference;
            } finally {
                if (pdfSnapshotPromise === pending) { pdfSnapshotPromise = null; }
            }
        }

        function downloadPdfFile(blob, filename) {
            const url = window.URL.createObjectURL(blob);
            downloadUrls.add(url);
            const link = document.createElement('a');
            link.href = url;
            link.download = filename;
            link.hidden = true;
            document.body.append(link);
            link.click();
            link.remove();
            window.setTimeout(() => {
                window.URL.revokeObjectURL(url);
                downloadUrls.delete(url);
            }, 60000);
        }

        async function downloadPdf(answerKey) {
            if (pdfBusy || root.dataset.wsgPdfSecure !== '1' || validation !== 'valid' ||
                title.dataset.wsgErrorId || pdfExpired) {
                if (root.dataset.wsgPdfSecure !== '1') { status.textContent = root.dataset.wsgPdfInsecure; }
                return;
            }
            const epoch = pdfRevision;
            pdfBusy = true;
            pdfController = window.AbortController ? new AbortController() : null;
            const signal = pdfController ? pdfController.signal : undefined;
            const endpoint = answerKey ? root.dataset.wsgAnswerKeyPdfEndpoint : root.dataset.wsgWorksheetPdfEndpoint;
            pendingRemoval.observe(document, {childList: true, subtree: true});
            status.textContent = root.dataset.wsgPdfPreparing;
            error.textContent = '';
            updatePdfButtons();
            try {
                const reference = await createPdfSnapshot(epoch, signal);
                if (epoch !== pdfRevision) { return; }
                const response = await postV2(root, endpoint, {
                    generator_id: root.dataset.wsgGenerator,
                    snapshot_reference: reference
                }, signal);
                if (epoch !== pdfRevision) { return; }
                if (response.status === 410) {
                    pdfReference = '';
                    pdfExpiresAt = 0;
                    pdfExpired = true;
                    status.textContent = root.dataset.wsgPdfExpired;
                    return;
                }
                if (!response.ok) {
                    const code = await errorCode(response);
                    if ('wsg_export_unavailable' === code) {
                        pdfReference = '';
                        pdfExpiresAt = 0;
                        pdfExpired = true;
                        status.textContent = root.dataset.wsgPdfExpired;
                    } else if (response.status === 403) {
                        status.textContent = root.dataset.wsgPdfUnavailable;
                    } else {
                        throw new Error(code || 'wsg_pdf_render_failed');
                    }
                    return;
                }
                const contentType = response.headers.get('Content-Type') || '';
                const disposition = response.headers.get('Content-Disposition') || '';
                const filename = disposition.match(/\bfilename="([a-z0-9-]+\.pdf)"/i)?.[1];
                if (!/^application\/pdf(?:\s*;|$)/i.test(contentType) || !filename) {
                    throw new Error('wsg_pdf_render_failed');
                }
                const blob = await response.blob();
                if (await blob.slice(0, 5).text() !== '%PDF-') { throw new Error('wsg_pdf_render_failed'); }
                if (epoch !== pdfRevision) { return; }
                downloadPdfFile(blob, filename);
                status.textContent = root.dataset.wsgPdfReady;
            } catch (failure) {
                if (epoch === pdfRevision && failure.name !== 'AbortError') {
                    status.textContent = failure.message === 'wsg_export_unavailable'
                        ? root.dataset.wsgPdfExpired
                        : failure.message === 'wsg_pdf_download_unavailable'
                            ? root.dataset.wsgPdfUnavailable
                            : root.dataset.wsgPdfFailed;
                }
            } finally {
                if (epoch === pdfRevision) {
                    pdfBusy = false;
                    pdfController = null;
                    pendingRemoval.disconnect();
                    updatePdfButtons();
                }
            }
        }

        function displayLines() {
            return words.value.split(/\r?\n/).map(line => line.replace(/^ +| +$/g, '').replace(/ +/g, ' ')).filter(Boolean);
        }

        function configuration() {
            return fields.rows ? {
                rows: Number(fields.rows.value),
                columns: Number(fields.columns.value),
                diagonals: fields.diagonals.checked
            } : {};
        }

        const themes = Array.from(fields.theme_id.options, option => option.value);
        function syncPaper() {
            const theme = themes.includes(fields.theme_id.value) ? fields.theme_id.value : themes[0];
            const mode = fields.case_mode.value;
            themes.forEach(id => {
                paper.classList.toggle('wsg-generator__paper--theme-' + id, id === theme);
            });
            ['upper', 'lower'].forEach(id => {
                paper.classList.toggle('wsg-generator__paper--case-' + id, id === mode);
            });
            // Preserve the last compatible heading while the raw draft is invalid.
            const heading = paper.querySelector('[data-wsg-title]');
            const raw = title.value;
            const punctuation = root.dataset.wsgTitlePunctuation;
            let unsupported = false;
            for (const character of raw) {
                if (!/[A-Za-z0-9 ]/.test(character) && !punctuation.includes(character)) {
                    unsupported = true;
                    break;
                }
            }
            const draft = unsupported ? '' : raw.trim().replace(/ +/g, ' ');
            const message = unsupported ? root.dataset.wsgTitleUnsupported :
                draft.length > 48 ? root.dataset.wsgTitleLimit : '';
            if (message) {
                if (!title.dataset.wsgErrorId || title.nextElementSibling.querySelector('li')?.textContent !== message) {
                    showErrors([{field: 'title', message}], '', false);
                }
            } else {
                clearFieldError(title);
                if (heading.textContent !== draft) { heading.textContent = draft; }
            }
            count.textContent = displayLines().length + ' / ' + count.dataset.wsgMax;
        }

        function clearPages() {
            paper.parentNode.querySelectorAll('[data-wsg-extra-page]').forEach(page => page.remove());
            paper.classList.remove('wsg-generator__paper--generated', 'wsg-generator__paper--oversize');
            paper.classList.remove('wsg-generator__paper--short-list', 'wsg-generator__paper--compact');
            paper.querySelector('.wsg-paper__page-number')?.remove();
        }

        // All sheets share the same header, footer and column widths. Measure one
        // set of rows together, then distribute the existing nodes in input order.
        function paginate() {
            if (searchResult) {
                fitSearchWorksheet();
                return;
            }
            if (!rows.length || !paper.clientWidth) { return; }
            clearPages();
            content.hidden = false;
            guide.hidden = true;
            paper.classList.add('wsg-generator__paper--generated');
            paper.classList.toggle('wsg-generator__paper--short-list', rows.length <= 10);
            content.replaceChildren(template.content.cloneNode(true));
            const footer = paper.querySelector('.wsg-paper__footer');
            const label = document.createElement('small');
            label.className = 'wsg-paper__page-number';
            const pageLabel = (current, total) => root.dataset.wsgPage.replace('%1$d', current).replace('%2$d', total);
            label.textContent = pageLabel(rows.length, rows.length);
            footer.insertBefore(label, footer.lastElementChild);
            const continuation = paper.cloneNode(true);
            continuation.dataset.wsgExtraPage = '';
            continuation.querySelector('[data-wsg-guide]').remove();
            continuation.querySelector('template').remove();

            let page = paper;
            let list = content.querySelector('ol');
            const items = rows.map(questionRow);
            list.append(...items);
            const capacity = paper.getBoundingClientRect().bottom - parseFloat(getComputedStyle(paper).paddingBottom)
                - footer.getBoundingClientRect().height - parseFloat(getComputedStyle(content).paddingBottom)
                - list.getBoundingClientRect().top;
            const wrapped = items.filter(item => {
                const token = item.children[1];
                return token.offsetHeight > parseFloat(getComputedStyle(token).lineHeight) + 1;
            });
            wrapped.forEach(item => item.classList.add('wsg-paper__row--wrapped'));
            const heights = items.map(item => item.getBoundingClientRect().height);
            const pages = [paper];
            let used = 0;
            items.forEach((item, i) => {
                if (used && used + heights[i] > capacity + 0.25) {
                    page = continuation.cloneNode(true);
                    pages.push(page);
                    paper.parentNode.append(page);
                    list = page.querySelector('ol');
                    list.start = item.value;
                    used = 0;
                }
                if (page !== paper) { list.append(item); }
                // Under extreme font overrides even one question can exceed the
                // nominal sheet. Grow that sheet once and keep the question intact.
                if (heights[i] > capacity) { page.classList.add('wsg-generator__paper--oversize'); }
                used += heights[i];
            });
            pages.forEach((sheet, i) => {
                sheet.querySelector('.wsg-paper__page-number').textContent = pageLabel(i + 1, pages.length);
            });
        }

        function numberSearchPage(sheet, current, total) {
            const footer = sheet.querySelector('.wsg-paper__footer');
            let label = footer.querySelector('.wsg-paper__page-number');
            if (!label) {
                label = document.createElement('small');
                label.className = 'wsg-paper__page-number';
                footer.insertBefore(label, footer.lastElementChild);
            }
            label.textContent = root.dataset.wsgPage.replace('%1$d', current).replace('%2$d', total);
        }

        function contentBottom(sheet) {
            return sheet.getBoundingClientRect().bottom - parseFloat(getComputedStyle(sheet).paddingBottom)
                - sheet.querySelector('.wsg-paper__footer').getBoundingClientRect().height
                - parseFloat(getComputedStyle(content).paddingBottom);
        }

        function bankHeading() {
            const heading = document.createElement('h5');
            heading.className = 'wsg-paper__bank-title';
            heading.textContent = root.dataset.wsgBankLabel;
            return heading;
        }

        // Copy only the paper shell. Keep the original table and scroll position intact.
        function bankPage(bank) {
            const sheet = paper.cloneNode(false);
            sheet.dataset.wsgExtraPage = '';
            sheet.classList.remove('wsg-generator__paper--oversize');
            const body = content.cloneNode(false);
            body.append(bankHeading(), bank.cloneNode(false));
            for (const child of paper.children) {
                if (child === content) { sheet.append(body); }
                else if (child !== guide) { sheet.append(child.cloneNode(true)); }
            }
            paper.parentNode.append(sheet);
            return sheet;
        }

        function fitSearchWorksheet() {
            if (!searchResult || !paper.clientWidth) { return; }
            const grid = content.querySelector('table');
            const viewport = content.querySelector('.wsg-paper__viewport');
            const cue = content.querySelector('.wsg-paper__scroll-help');
            const bank = content.querySelector('.wsg-paper__bank');
            const desk = paper.parentNode;
            const items = [...desk.querySelectorAll('.wsg-paper__bank li')];
            // Only move entries that were actually placed on later sheets.
            if (items.length > bank.children.length) {
                bank.append(...items.slice(bank.children.length));
            }
            desk.querySelectorAll('[data-wsg-extra-page]').forEach(page => page.remove());
            paper.classList.remove('wsg-generator__paper--oversize', 'wsg-generator__paper--compact');
            numberSearchPage(paper, items.length, items.length);
            const heading = content.querySelector('.wsg-paper__bank-title');
            heading.hidden = false;
            bank.hidden = false;

            // Measure actual text, presentation case and markers before wrapping.
            bank.classList.add('wsg-paper__bank--measure');
            const widest = Math.max(...items.map(item => item.getBoundingClientRect().width));
            const gap = parseFloat(getComputedStyle(bank).columnGap);
            const width = Math.floor(content.getBoundingClientRect().width);
            const columns = Math.max(1, Math.min(3, items.length, Math.floor((width + gap) / (widest + gap))));
            bank.style.setProperty('--wsg-bank-columns', columns);
            bank.classList.remove('wsg-paper__bank--measure');

            const {height, width: across} = searchResult;
            const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);
            const minimum = Math.ceil(rem);
            const scroll = across * minimum + 2 > width;
            cue.hidden = !scroll;
            if (scroll) {
                viewport.tabIndex = 0;
                viewport.setAttribute('role', 'region');
                viewport.setAttribute('aria-label', root.dataset.wsgGridLabel + '. ' + cue.textContent);
            } else {
                viewport.removeAttribute('tabindex');
                viewport.removeAttribute('role');
                viewport.removeAttribute('aria-label');
            }
            const maxPitch = Math.min(2.25 * rem, (width - 2) / across, Math.max(width * .68 / across, 1.5 * rem));
            const space = () => contentBottom(paper) - viewport.getBoundingClientRect().top
                - (bank.getBoundingClientRect().top - viewport.getBoundingClientRect().bottom)
                - bank.getBoundingClientRect().height - 2;
            let available = space();
            if (available < height * minimum) {
                paper.classList.add('wsg-generator__paper--compact');
                available = space();
            }
            const pitch = Math.max(minimum, Math.floor(Math.min(maxPitch, available / height)));
            // Show only whole cells at the initial and final scroll positions.
            viewport.style.width = scroll ? (Math.floor((width - 1) / pitch) * pitch + 1) + 'px' : '';
            grid.style.width = (pitch * across + 2) + 'px';
            grid.style.setProperty('--wsg-pitch', pitch + 'px');
            grid.setAttribute('aria-rowcount', height);
            grid.setAttribute('aria-colcount', across);

            // Break only between complete visual rows. A grid or a bank row
            // exceeding a whole sheet at enlarged text grows that sheet once.
            const pages = [paper];
            let sheet = paper;
            let list = bank;
            let bottom = contentBottom(sheet);
            if ((scroll ? cue : viewport).getBoundingClientRect().bottom > bottom) {
                sheet.classList.add('wsg-generator__paper--oversize');
            }
            // Measure each settled page in its own coordinate space. Moving
            // entries can shorten a growing first sheet and shift every later one.
            while (list.children.length) {
                const remaining = [...list.children];
                // A tall grid may grow its sheet, but the bank still uses
                // the nominal cutoff so growth cannot absorb a partial bank.
                if (sheet !== paper) {
                    // Leave one line of clearance for wrapped labels and the
                    // final numbered footer after distributing the bank.
                    bottom = contentBottom(sheet) - parseFloat(getComputedStyle(list).lineHeight);
                }
                let split = remaining.findIndex(item => item.getBoundingClientRect().bottom > bottom);
                if (split === -1) { break; }
                split -= split % columns;
                if (split === 0 && sheet !== paper) {
                    sheet.classList.add('wsg-generator__paper--oversize');
                    split = columns;
                }
                if (split >= remaining.length) { break; }
                if (split === 0) {
                    heading.hidden = true;
                    list.hidden = true;
                }
                sheet = bankPage(bank);
                pages.push(sheet);
                list = sheet.querySelector('.wsg-paper__bank');
                list.hidden = false;
                list.append(...remaining.slice(split));
            }
            pages.forEach((page, i) => numberSearchPage(page, i + 1, pages.length));
            // A continuation can still wrap after the remaining entries move
            // and the final footer labels replace the provisional counts.
            const overflowing = pages.slice(1).filter(page => {
                const edge = page.getBoundingClientRect().bottom - parseFloat(getComputedStyle(page).paddingBottom);
                return page.querySelector('.wsg-paper__footer').getBoundingClientRect().bottom > edge + 0.5;
            });
            overflowing.forEach(page => page.classList.add('wsg-generator__paper--oversize'));
        }

        let layoutFrame = 0;
        function schedulePagination() {
            if (!paper.isConnected || layoutFrame || (search ? !searchResult : !rows.length)) { return; }
            layoutFrame = requestAnimationFrame(() => {
                layoutFrame = 0;
                if (paper.isConnected) { paginate(); }
            });
        }

        function showPreview(next) {
            rows = [];
            searchResult = null;
            shuffle.disabled = true;
            clearPages();
            content.replaceChildren();
            content.hidden = true;
            guide.hidden = false;
            guide.querySelector('[data-wsg-initial]').hidden = next !== 'empty';
            guide.querySelector('[data-wsg-pending]').hidden = next !== 'pending';
            summary.textContent = '';
            updatePdfButtons();
        }

        function renderSearch() {
            if (!searchResult) { return; }
            clearPages();
            content.hidden = false;
            guide.hidden = true;
            paper.classList.add('wsg-generator__paper--generated');
            content.replaceChildren();
            const instructions = document.createElement('p');
            instructions.className = 'wsg-paper__instructions';
            instructions.textContent = root.dataset.wsgSearchHelp;
            const grid = document.createElement('table');
            grid.className = 'wsg-paper__grid';
            grid.setAttribute('aria-label', root.dataset.wsgGridLabel);
            const body = document.createElement('tbody');
            searchResult.grid.forEach(line => {
                const row = document.createElement('tr');
                for (const letter of line) {
                    const cell = document.createElement('td');
                    cell.dataset.wsgCaseText = '';
                    cell.textContent = letter;
                    row.append(cell);
                }
                body.append(row);
            });
            grid.append(body);
            const bank = document.createElement('ul');
            bank.className = 'wsg-paper__bank';
            bank.dataset.wsgCaseText = '';
            searchResult.wordBank.forEach(word => {
                const item = document.createElement('li');
                const marker = document.createElement('span');
                marker.className = 'wsg-paper__bank-marker';
                marker.setAttribute('aria-hidden', 'true');
                item.append(marker, document.createTextNode(word));
                bank.append(item);
            });
            bank.setAttribute('aria-label', root.dataset.wsgBankLabel);
            bank.setAttribute('role', 'list');
            const viewport = document.createElement('div');
            viewport.className = 'wsg-paper__viewport';
            const matrix = document.createElement('div');
            matrix.className = 'wsg-paper__matrix';
            matrix.append(grid);
            viewport.append(matrix);
            const cue = document.createElement('p');
            cue.className = 'wsg-paper__scroll-help';
            cue.textContent = root.dataset.wsgScrollHelp;
            cue.hidden = true;
            content.append(instructions, viewport, cue, bankHeading(), bank);
            schedulePagination();
        }

        function clearFieldError(field) {
            const id = field.dataset.wsgErrorId;
            if (!id) { return; }
            form.querySelector('#' + CSS.escape(id))?.remove();
            field.removeAttribute('aria-invalid');
            const described = field.getAttribute('aria-describedby').split(' ').filter(value => value !== id).join(' ');
            if (described) { field.setAttribute('aria-describedby', described); }
            else { field.removeAttribute('aria-describedby'); }
            delete field.dataset.wsgErrorId;
        }

        // Observe removal only while transport can retain this widget. A synchronous
        // move within the page leaves the form connected and the request intact.
        const pendingRemoval = new MutationObserver(() => {
            if (!form.isConnected || !root.contains(form)) { invalidate('idle'); }
        });

        function invalidate(next) {
            pendingRemoval.disconnect();
            invalidatePdfState();
            scrambleReceipt = '';
            activeAction = null;
            revision++;
            if (controller) { controller.abort(); }
            controller = null;
            validation = next;
            submit.disabled = false;
            submitLabel.textContent = idleLabel;
            shuffle.textContent = shuffleLabel;
            shuffle.disabled = scramble ? !rows.length : !searchResult;
            form.removeAttribute('aria-busy');
            // The editable title can outlive a request, including widget removal.
            form.querySelectorAll('[data-wsg-error-id]').forEach(field => {
                if (field !== title) { clearFieldError(field); }
            });
            error.textContent = '';
            status.textContent = '';
            updatePdfButtons();
        }

        function showErrors(errors, fallback, focus = true) {
            const groups = new Map();
            for (const item of errors) {
                const name = String(item.field || '').replace(/^generator_config\./, '')
                    .replace(/^source_lines(?:\[\d+\])?$/, 'words');
                const field = fields.namedItem(name);
                if (!field) {
                    error.textContent = item.message || fallback;
                    continue;
                }
                if (!groups.has(field)) {
                    // A local title warning can appear while the server is validating.
                    clearFieldError(field);
                    const group = document.createElement('div');
                    group.className = 'wsg-generator__error';
                    group.dataset.wsgFieldErrors = '';
                    group.id = root.id + '-error-' + name;
                    const label = document.createElement('strong');
                    label.textContent = root.dataset.wsgErrorsLabel;
                    const list = document.createElement('ul');
                    group.append(label, list);
                    field.after(group);
                    field.dataset.wsgErrorId = group.id;
                    field.setAttribute('aria-invalid', 'true');
                    field.setAttribute('aria-describedby', [field.getAttribute('aria-describedby'), group.id].filter(Boolean).join(' '));
                    groups.set(field, list);
                }
                const entry = document.createElement('li');
                entry.textContent = item.message;
                groups.get(field).append(entry);
            }
            if (!errors.length) { error.textContent = fallback; }
            if (!focus) { return; }
            const first = form.querySelector('[aria-invalid="true"]');
            if (first && document.activeElement === first) {
                status.textContent = root.dataset.wsgErrorsLabel;
            } else if (first) {
                first.focus();
            }
        }

        // Text controls also emit change on blur, potentially when focusing an error.
        let editedValues = new WeakMap();
        function edit(event) {
            const field = event.target;
            const value = field.type === 'checkbox' ? field.checked : field.value;
            if (event.type === 'change' && editedValues.get(field) === value) {
                editedValues.delete(field);
                return;
            }
            if (event.type === 'input') { editedValues.set(field, value); }
            if (['title', 'theme_id', 'case_mode'].includes(field.name)) {
                if (field !== title) { clearFieldError(field); }
                syncPaper();
                invalidatePdfState();
                if (field === title && title.dataset.wsgErrorId) { return; }
                schedulePagination();
                return;
            }
            invalidate('dirty');
            showPreview(displayLines().length ? 'pending' : 'empty');
            syncPaper();
        }

        form.addEventListener('input', edit);
        // Some controls or integrations dispatch change without an input event.
        form.addEventListener('change', edit);
        root.querySelector('[data-wsg-reset]').addEventListener('click', function () {
            invalidate('idle');
            editedValues = new WeakMap();
            form.reset();
            showPreview('empty');
            syncPaper();
            title.focus();
        });

        function loadSample() {
            if (activeAction === 'sample') { return; }
            invalidate('dirty');
            editedValues = new WeakMap();
            words.value = sample.words.join('\n');
            title.value = sample.title;
            if (search) {
                fields.theme_id.value = sample.theme_id;
                fields.case_mode.value = sample.case_mode;
                fields.rows.value = sample.config.rows;
                fields.columns.value = sample.config.columns;
                fields.diagonals.checked = sample.config.diagonals;
            }
            showPreview('pending');
            syncPaper();
            requestWorksheet('sample');
            if (guide.contains(this)) { title.focus(); }
        }

        root.querySelectorAll('[data-wsg-sample]').forEach(button => button.addEventListener('click', loadSample));

        form.addEventListener('submit', event => {
            event.preventDefault();
            requestWorksheet('create');
        });
        if (scramble || search) {
            shuffle.addEventListener('click', () => requestWorksheet('shuffle'));
            const panel = root.querySelector('.wsg-generator__settings');
            function checkPanelFit() {
                const inset = parseFloat(getComputedStyle(panel).top);
                panel.toggleAttribute('data-wsg-sticky-fit',
                    panel.getBoundingClientRect().height + inset + 16 <= document.documentElement.clientHeight);
            }
            let lastWidth = paper.getBoundingClientRect().width;
            // Text enlargement can change a wrapped footer without resizing the paper.
            const footer = paper.querySelector('.wsg-paper__footer');
            let lastFooterHeight = footer.offsetHeight;
            const narrowColumns = window.matchMedia('(max-width: 480px)');
            let wasNarrow = narrowColumns.matches;
            function checkPaperSize(fontChanged = false) {
                const width = paper.getBoundingClientRect().width;
                const footerHeight = footer.offsetHeight;
                if (fontChanged || width !== lastWidth || footerHeight !== lastFooterHeight || wasNarrow !== narrowColumns.matches) {
                    lastFooterHeight = footerHeight;
                    lastWidth = width;
                    wasNarrow = narrowColumns.matches;
                    schedulePagination();
                }
            }
            const sizeObserver = new ResizeObserver(() => checkPaperSize());
            sizeObserver.observe(paper);
            sizeObserver.observe(footer);
            new ResizeObserver(checkPanelFit).observe(panel);
            if (search) {
                const observer = new ResizeObserver(() => schedulePagination());
                observer.observe(paper.querySelector('.wsg-paper__meta'));
                new MutationObserver(schedulePagination).observe(paper, {attributes:true, attributeFilter:['data-wsg-paper-size']});
            }
            layoutUpdates.set(root, fontChanged => {
                checkPanelFit();
                checkPaperSize(fontChanged);
            });
            checkPanelFit();
        }

        async function requestWorksheet(action) {
            if (!form.isConnected || validation === 'validating') { return; }
            invalidate('validating');
            pendingRemoval.observe(document, {childList: true, subtree: true});
            activeAction = action;
            const current = revision;
            const submittedTitle = title.value;
            const submittedWords = displayLines();
            const submittedConfiguration = configuration();
            controller = window.AbortController ? new AbortController() : null;
            submit.disabled = true;
            form.setAttribute('aria-busy', 'true');
            const loading = action === 'shuffle' ? root.dataset.wsgShuffling : root.dataset.wsgCreating;
            status.textContent = loading;
            shuffle.disabled = true;
            submitLabel.textContent = scramble && action === 'shuffle' ? root.dataset.wsgShuffling : root.dataset.wsgCreating;
            if (action === 'shuffle') { shuffle.textContent = loading; }
            try {
                const response = await window.fetch(root.dataset.wsgEndpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    signal: controller ? controller.signal : undefined,
                    body: JSON.stringify({
                        generator_id: root.dataset.wsgGenerator,
                        title: submittedTitle,
                        source_lines: words.value.split('\n'),
                        case_mode: fields.case_mode.value,
                        theme_id: fields.theme_id.value,
                        generator_config: submittedConfiguration,
                        ...(action === 'shuffle' && scramble ? { previous_student_tokens: rows.map(row => row.scrambled) } : {})
                    })
                });
                if (current !== revision) { return; }
                const body = await response.json();
                if (current !== revision) { return; }
                if (response.ok && scramble) {
                    if (!validScramble(body, submittedWords)) { throw new Error(); }
                    rows = body.layout.rows;
                    const receipt = response.headers?.get('X-WSG-Scramble-Receipt') || '';
                    scrambleReceipt = /^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]{43}$/.test(receipt) ? receipt : '';
                    summary.textContent = action === 'sample' ? root.dataset.wsgSampleLabel : '';
                    validation = 'valid';
                    updatePdfButtons();
                    paginate();
                    status.textContent = body.message;
                } else if (response.ok && search) {
                    const expectedWords = submittedWords;
                    const layout = body.layout;
                    if (body.generator_id !== 'word-search' || body.schema_version !== 1 ||
                        !expectedWords.length || expectedWords.length > 17 || body.item_count !== expectedWords.length ||
                        layout?.type !== 'word-search' || Object.keys(body).length !== 5 || Object.keys(layout).length !== 5 ||
                        layout.height < 5 || layout.height > 20 || layout.width < 5 || layout.width > 20 ||
                        layout.height !== submittedConfiguration.rows || layout.width !== submittedConfiguration.columns ||
                        !Array.isArray(layout.grid) || layout.grid.length !== layout.height ||
                        !layout.grid.every(row => typeof row === 'string' && row.length === layout.width && /^[A-Z]+$/.test(row)) ||
                        !Array.isArray(layout.word_bank) || layout.word_bank.length !== body.item_count ||
                        !layout.word_bank.every((word, i) => word === expectedWords[i]) || typeof body.message !== 'string') {
                        throw new Error();
                    }
                    searchResult = { grid: layout.grid.slice(), wordBank: layout.word_bank.slice(), height: layout.height, width: layout.width };
                    summary.textContent = action === 'sample' ? root.dataset.wsgSampleLabel : '';
                    validation = 'valid';
                    updatePdfButtons();
                    renderSearch();
                    status.textContent = body.message;
                } else {
                    const errors = body.data && body.data.errors;
                    validation = 'invalid';
                    status.textContent = '';
                    const submittedErrors = Array.isArray(errors) ? errors : [];
                    const currentErrors = title.value !== submittedTitle
                        ? submittedErrors.filter(issue => issue.field !== 'title') : submittedErrors;
                    if (response.status === 422 && search) {
                        error.textContent = body.code === 'wsg_search_no_fit' ? root.dataset.wsgNoFit :
                            body.code === 'wsg_search_budget_exhausted' ? root.dataset.wsgSearchExhausted : root.dataset.wsgUnavailable;
                    } else if (response.status && response.status !== 400) {
                        error.textContent = root.dataset.wsgUnavailable;
                    } else if (submittedErrors.length && !currentErrors.length) {
                        status.textContent = guide.querySelector('[data-wsg-pending]').textContent;
                    } else {
                        showErrors(currentErrors, body.message || root.dataset.wsgUnavailable);
                    }
                }
            } catch {
                if (current === revision) {
                    validation = 'network-error';
                    status.textContent = '';
                    error.textContent = root.dataset.wsgUnavailable;
                }
            } finally {
                if (current === revision) {
                    pendingRemoval.disconnect();
                    activeAction = null;
                    controller = null;
                    submitLabel.textContent = idleLabel;
                    shuffle.textContent = shuffleLabel;
                    shuffle.disabled = scramble ? !rows.length : !searchResult;
                    submit.disabled = false;
                    form.removeAttribute('aria-busy');
                    updatePdfButtons();
                }
            }
        }

        worksheetPdf.addEventListener('click', () => downloadPdf(false));
        answerKeyPdf.addEventListener('click', () => downloadPdf(true));
        window.addEventListener('pagehide', invalidatePdfState);

        submit.disabled = false;
        syncPaper();
        updatePdfButtons();
        if (displayLines().length) { showPreview('pending'); }
    }

    function initialize(root) {
        try {
            init(root);
        } catch (error) {
            // Report malformed widgets without interrupting adjacent instances.
            if (window.reportError) { window.reportError(error); }
            else { setTimeout(() => { throw error; }, 0); }
        }
    }

    document.querySelectorAll(selector).forEach(initialize);
    window.addEventListener('resize', refreshLayouts);
    document.fonts?.addEventListener('loadingdone', refreshLayouts);

    function attachElementor() {
        const hooks = window.elementorFrontend && window.elementorFrontend.hooks;
        if (!hooks) { return; }
        hooks.addAction('frontend/element_ready/widget', scope => {
            scope[0].querySelectorAll(selector).forEach(initialize);
        });
        window.removeEventListener('elementor/frontend/init', attachElementor);
    }

    window.addEventListener('elementor/frontend/init', attachElementor);
    attachElementor();
}());
