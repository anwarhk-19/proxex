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

/**
 * Opens a PDF on the customer's own device before it is sent. The server never opens one.
 * Throws an Error whose message can be shown.
 */
export async function inspectPdf(file: File): Promise<{ pages: number; landscape: boolean }> {
    let opened;
    try {
        opened = await openPdf(file);
    } catch (error) {
        throw new Error(
            (error as Error).name === 'PasswordException'
                ? 'This PDF has a password. Remove it and try again.'
                : 'This PDF could not be opened. It may be damaged.',
            { cause: error },
        );
    }
    try {
        // Null means that everything is allowed. 4 is the PDF format's own number for printing.
        const allowed = await opened.pdf.getPermissions();
        if (allowed && !allowed.has(4)) throw new Error('This PDF doesn’t allow printing. Remove that restriction and try again.');
        const { width, height } = (await opened.pdf.getPage(1)).getViewport({ scale: 1 });
        return { pages: opened.pdf.numPages, landscape: width > height };
    } finally {
        opened.close();
    }
}
