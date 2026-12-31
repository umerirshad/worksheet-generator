// Same-origin PDF flow; references stay per widget while guest proof is shared in memory.
async function testDownloads(roots, requests, check, tick) {
    const clicked = [];
    const originalClick = HTMLAnchorElement.prototype.click;
    const scrambleReceipt = 'eyJzY2hlbWEiOjF9.' + 'P'.repeat(43);
    HTMLAnchorElement.prototype.click = function () {
        clicked.push({ href: this.href, filename: this.download });
    };

    async function waitForRequest(index) {
        for (let attempt = 0; attempt < 20; attempt++) {
            await tick();
            if (requests.length > index) { return requests[index]; }
        }
        throw new Error('Expected PDF transport request was not made');
    }

    async function waitForDownload(root, expectedCount) {
        for (let attempt = 0; attempt < 30; attempt++) {
            if (clicked.length >= expectedCount ||
                root.querySelector('[data-wsg-status]').textContent === root.dataset.wsgPdfFailed) {
                return;
            }
            await tick();
        }
    }

    async function createPreview(root, fixture, sourceWords) {
        const form = root.querySelector('[data-wsg-form]');
        const fields = form.elements;
        fields.namedItem('words').value = sourceWords.join('\n');
        fields.namedItem('title').value = 'Phase Seven';
        if (fields.namedItem('rows')) {
            fields.namedItem('rows').value = fixture.layout.height;
            fields.namedItem('columns').value = fixture.layout.width;
            fields.namedItem('diagonals').checked = fixture.layout.diagonals;
        }
        const before = requests.length;
        form.dispatchEvent(new Event('submit', {cancelable:true}));
        const request = await waitForRequest(before);
        check(request.url === root.dataset.wsgEndpoint && request.method === 'POST', 'Preview remains on v1 generation');
        request.resolve({
            ok:true, status:200,
            headers:responseHeaders(root.dataset.wsgGenerator === 'word-scramble'
                ? {'x-wsg-scramble-receipt':scrambleReceipt} : {}),
            json:async()=>fixture
        });
        await tick();
        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        check(!root.querySelector('[data-wsg-action="worksheet-pdf"]').disabled, 'PDF action enabled');
    }

    function responseHeaders(values) {
        return { get: name => values[name.toLowerCase()] || '' };
    }

    async function resolveSnapshot(root, start, ref) {
        const request = await waitForRequest(start);
        if (request.url === root.dataset.wsgOwnerContextEndpoint) {
            check(request.body && Object.keys(request.body).length === 0 && request.credentials === 'same-origin',
                'Guest owner context is same-origin and contains no identity');
            request.resolve({
                ok:true, status:200,
                headers:responseHeaders({'x-wsg-csrf-proof':'P'.repeat(102)}),
                json:async()=>({expires_in:1800})
            });
        } else {
            check(request.url === root.dataset.wsgSnapshotEndpoint, 'Create one v2 snapshot for the download pair');
        }
        let next = request.url === root.dataset.wsgOwnerContextEndpoint ? start + 1 : start;
        const snapshot = request.url === root.dataset.wsgOwnerContextEndpoint
            ? await waitForRequest(next)
            : request;
        check(snapshot.url === root.dataset.wsgSnapshotEndpoint &&
            snapshot.body.generator_id === root.dataset.wsgGenerator &&
            !Object.prototype.hasOwnProperty.call(snapshot.body, 'owner_id') &&
            !Object.prototype.hasOwnProperty.call(snapshot.body, 'solutions'),
            'Snapshot request contains settings only, never owner or solution claims');
        check(root.dataset.wsgGenerator !== 'word-scramble' ||
            snapshot.body.generation_receipt === scrambleReceipt,
            'Scramble snapshot carries the v1 server-signed generated permutation');
        snapshot.resolve({
            ok:true, status:201,
            json:async()=>({
                snapshot_reference:ref,
                expires_at:new Date(Date.now() + 1200000).toISOString(),
                generator_id:root.dataset.wsgGenerator,
                schema_version:1
            })
        });
        return snapshot;
    }

    try {
        const [scramble, search] = roots;
        await createPreview(scramble, window.wsgCases.sample.create, window.wsgCases.sample.words);
        const studentStart = requests.length;
        scramble.querySelector('[data-wsg-action="worksheet-pdf"]').click();
        await resolveSnapshot(scramble, studentStart, 'S'.repeat(43));
        const studentRequest = await waitForRequest(studentStart + (requests[studentStart].url === scramble.dataset.wsgOwnerContextEndpoint ? 2 : 1));
        check(studentRequest.url === scramble.dataset.wsgWorksheetPdfEndpoint &&
            studentRequest.body.snapshot_reference === 'S'.repeat(43) &&
            studentRequest.credentials === 'same-origin' &&
            studentRequest.headers['X-WSG-CSRF-Proof'] === 'P'.repeat(102),
            'Student PDF POST keeps reference in JSON and sends the guest proof');
        studentRequest.resolve({
            ok:true, status:200,
            headers:responseHeaders({
                'content-type':'application/pdf',
                'content-disposition':'attachment; filename="phase-seven-word-scramble-worksheet.pdf"'
            }),
            blob:async()=>new Blob(['%PDF-fake'])
        });
        await waitForDownload(scramble, 1);
        check(clicked.length === 1 && clicked[0].filename === 'phase-seven-word-scramble-worksheet.pdf',
            'Student PDF download completes (' + scramble.querySelector('[data-wsg-status]').textContent + ')');

        const teacherStart = requests.length;
        scramble.querySelector('[data-wsg-action="answer-key-pdf"]').click();
        const teacherRequest = await waitForRequest(teacherStart);
        check(teacherRequest.url === scramble.dataset.wsgAnswerKeyPdfEndpoint &&
            teacherRequest.body.snapshot_reference === 'S'.repeat(43),
            'Teacher download reuses the same widget snapshot');
        teacherRequest.resolve({
            ok:true, status:200,
            headers:responseHeaders({
                'content-type':'application/pdf',
                'content-disposition':'attachment; filename="phase-seven-word-scramble-answer-key.pdf"'
            }),
            blob:async()=>new Blob(['%PDF-teacher'])
        });
        await waitForDownload(scramble, 2);
        check(clicked.length === 2 && clicked[1].filename === 'phase-seven-word-scramble-answer-key.pdf',
            'Teacher PDF is independently downloaded');

        await createPreview(search, window.wsgSearchCases.sample, window.wsgSearchCases.sample.layout.word_bank);
        const expiredStart = requests.length;
        search.querySelector('[data-wsg-action="worksheet-pdf"]').click();
        await resolveSnapshot(search, expiredStart, 'T'.repeat(43));
        const expiredPdf = await waitForRequest(expiredStart + (requests[expiredStart].url === search.dataset.wsgOwnerContextEndpoint ? 2 : 1));
        check(expiredPdf.url === search.dataset.wsgWorksheetPdfEndpoint &&
            expiredPdf.body.snapshot_reference === 'T'.repeat(43),
            'Second shortcode uses its own snapshot reference');
        expiredPdf.resolve({
            ok:false, status:410,
            json:async()=>({code:'wsg_export_unavailable'})
        });
        await tick();
        await tick();
        check(search.querySelector('[data-wsg-status]').textContent === search.dataset.wsgPdfExpired &&
            search.querySelector('[data-wsg-action="worksheet-pdf"]').disabled,
            'Expired snapshot shows a clear error and requires a new worksheet');
    } finally {
        HTMLAnchorElement.prototype.click = originalClick;
    }
}
