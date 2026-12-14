export const printPixelsPerInch = 300;

export async function previewQuoteCardPdf(createModal, file, download, returnTo) {
    const canvas = document.createElement('canvas');
    canvas.className = 'quote-card-pdf-page';
    canvas.hidden = true;
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', 'Printed quote card, page 1 of 1');
    const content = document.createElement('div');
    content.append(canvas);
    let closed = false;
    let loading;
    let rendering;
    const modal = createModal({
        title: 'PDF preview', content, size: 'lg', draggable: false, workspaceBridge: false,
        busy: true, busyMessage: 'Preparing PDF preview…', closeWhileBusy: true,
        escapeCloseWhileBusy: true, cancelBusy: false,
        actions: [{ id: 'download', label: 'Download PDF', variant: 'primary', closeOnClick: false, onClick: download }],
        onClose() {
            closed = true;
            rendering?.cancel();
            void loading?.destroy().catch(() => {});
            modal.destroy();
            returnTo.focus({ preventScroll: true });
        },
    });
    if (!modal.open()) {
        modal.destroy();
        throw new Error('The PDF preview couldn’t open.');
    }
    try {
        const assets = new URL('./pdfjs/6.5.438/', import.meta.url);
        const { getDocument, GlobalWorkerOptions } = await import(new URL('pdf.min.mjs', assets));
        const data = await file.arrayBuffer();
        if (closed) return;
        GlobalWorkerOptions.workerSrc = new URL('pdf.worker.min.mjs', assets).href;
        loading = getDocument({ data, useWasm: false, stopAtErrors: true });
        const pdf = await loading.promise;
        const page = await pdf.getPage(1);
        if (closed) return;
        const viewport = page.getViewport({ scale: 1 });
        const scale = Math.min(2, 1800 / Math.max(viewport.width, viewport.height));
        const pixels = page.getViewport({ scale });
        canvas.width = Math.ceil(pixels.width);
        canvas.height = Math.ceil(pixels.height);
        rendering = page.render({ canvas, viewport: pixels });
        await rendering.promise;
        canvas.hidden = false;
    } catch (error) {
        if (closed) return;
        const message = document.createElement('p');
        message.setAttribute('role', 'alert');
        message.textContent = 'The PDF preview couldn’t be displayed. You can still download the generated PDF.';
        content.replaceChildren(message);
        console.error('Quote Card PDF preview:', error);
    } finally {
        rendering = undefined;
        const finished = loading;
        loading = undefined;
        if (!closed) {
            void finished?.destroy().catch(() => {});
            modal.setBusy(false);
        }
    }
}

export async function quoteCardPdf(canvas, quoteId, widthInches, heightInches) {
    const image = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.98));
    if (image?.type !== 'image/jpeg') throw new Error('The PDF image could not be created.');

    const width = (widthInches * 72).toFixed(4);
    const height = (heightInches * 72).toFixed(4);
    const drawing = `q\n${width} 0 0 ${height} 0 0 cm\n/Card Do\nQ\n`;
    const header = new Uint8Array([0x25, 0xE2, 0xE3, 0xCF, 0xD3, 0x0A]);
    const chunks = ['%PDF-1.4\n', header];
    const offsets = [];
    let length = chunks[0].length + header.byteLength;

    // PDF object offsets count bytes. Every text fragment here is ASCII.
    function appendObject(...parts) {
        offsets.push(length);
        const object = [`${offsets.length} 0 obj\n`, ...parts, '\nendobj\n'];
        chunks.push(...object);
        for (const part of object) length += typeof part === 'string' ? part.length : part.size;
    }

    appendObject('<< /Type /Catalog /Pages 2 0 R >>');
    appendObject('<< /Type /Pages /Kids [3 0 R] /Count 1 >>');
    appendObject(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${width} ${height}] /Resources << /XObject << /Card 4 0 R >> >> /Contents 5 0 R >>`);
    appendObject(`<< /Type /XObject /Subtype /Image /Width ${canvas.width} /Height ${canvas.height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${image.size} >>\nstream\n`,
        image, '\nendstream');
    appendObject(`<< /Length ${drawing.length} >>\nstream\n${drawing}endstream`);
    const entries = offsets.map(offset => `${String(offset).padStart(10, '0')} 00000 n \n`).join('');
    const count = offsets.length + 1;
    chunks.push(`xref\n0 ${count}\n0000000000 65535 f \n${entries}trailer\n<< /Size ${count} /Root 1 0 R >>\nstartxref\n${length}\n%%EOF\n`);
    return new File(chunks, `quote-${quoteId}-${canvas.width}x${canvas.height}.pdf`, { type: 'application/pdf' });
}
