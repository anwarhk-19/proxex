import type { PDFDocumentProxy } from 'pdfjs-dist';

/** Asks for a short-lived address, then reads the document with it at once. Nothing is cached. */
export async function readDocument(openUrl: string, signal?: AbortSignal): Promise<Blob> {
    const permission = await fetch(openUrl, { headers: { Accept: 'application/json' }, signal });
    if (!permission.ok) throw new Error('refused');
    const response = await fetch((await permission.json()).url, { signal });
    if (!response.ok) throw new Error('refused');
    return response.blob();
}

export async function openPdf(blob: Blob): Promise<{ pdf: PDFDocumentProxy; close: () => void }> {
    const [pdfjs, worker, data] = await Promise.all([
        import('pdfjs-dist/legacy/build/pdf.min.mjs'),
        import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url'),
        blob.arrayBuffer(),
    ]);
    pdfjs.GlobalWorkerOptions.workerSrc = worker.default;
    const task = pdfjs.getDocument({
        data,
        cMapUrl: '/pdfjs/cmaps/',
        standardFontDataUrl: '/pdfjs/standard_fonts/',
        wasmUrl: '/pdfjs/wasm/',
        iccUrl: '/pdfjs/iccs/',
        enableXfa: false,
    });
    return { pdf: await task.promise, close: () => void task.destroy() };
}
