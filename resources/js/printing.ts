/**
 * Prints a document through the browser's own print dialog.
 *
 * Each page is drawn as a picture at print resolution on a sheet of the ordered
 * size. The original file is never handed to the browser's PDF viewer, because
 * that viewer has a download button.
 */
import { openPdf, readDocument } from '@/documents';
import type { OrderItem } from '@/types';

/** Long documents are printed in parts, so the browser does not run out of memory. An even number keeps both-sided pages paired. */
export const PAGES_PER_PART = 40;

const DOTS_PER_MM = 300 / 25.4;
const PAPER: Record<string, { css: string; width: number; height: number }> = {
    a4: { css: 'A4', width: 210, height: 297 },
    a3: { css: 'A3', width: 297, height: 420 },
    letter: { css: 'letter', width: 215.9, height: 279.4 },
};
/** Printers can't reach the very edge of the paper. PDFs normally have margins of their own; photos don't. */
const PHOTO_MARGIN_MM = 5;

interface Sheet {
    css: string;
    width: number;
    height: number;
}

function sheetFor(item: OrderItem): Sheet {
    const paper = PAPER[item.options.paper_size];
    return item.options.orientation === 'landscape'
        ? { css: `${paper.css} landscape`, width: paper.height, height: paper.width }
        : { css: `${paper.css} portrait`, width: paper.width, height: paper.height };
}

/** Resolves when the print dialog closes. That says nothing about whether anything was printed. */
export async function printItem(
    item: OrderItem,
    pages: number[],
    openUrl: string,
    signal: AbortSignal,
    onProgress: (page: number) => void,
): Promise<void> {
    const sheet = sheetFor(item);
    const pictures: string[] = [];

    try {
        const document = await readDocument(openUrl, signal);
        if (item.format === 'pdf') await drawPages(document, pages, sheet, item, signal, pictures, onProgress);
        else pictures.push(await drawPhoto(document, sheet, item));
        signal.throwIfAborted();
        await showDialog(pictures, sheet, item.format !== 'pdf', signal);
    } finally {
        pictures.forEach((url) => URL.revokeObjectURL(url));
    }
}

async function drawPages(
    blob: Blob,
    pages: number[],
    sheet: Sheet,
    item: OrderItem,
    signal: AbortSignal,
    pictures: string[],
    onProgress: (page: number) => void,
) {
    const { pdf, close } = await openPdf(blob);
    try {
        for (const [index, number] of pages.entries()) {
            signal.throwIfAborted();
            onProgress(index + 1);
            const page = await pdf.getPage(number);
            const natural = page.getViewport({ scale: 1 });
            const scale = Math.min((sheet.width * DOTS_PER_MM) / natural.width, (sheet.height * DOTS_PER_MM) / natural.height);
            const viewport = page.getViewport({ scale });
            const canvas = blank(viewport.width, viewport.height);
            await page.render({ canvas, viewport, intent: 'print' }).promise;
            page.cleanup();
            pictures.push(await toPicture(canvas, item));
        }
    } finally {
        close();
    }
}

async function drawPhoto(blob: Blob, sheet: Sheet, item: OrderItem) {
    const image = await createImageBitmap(blob);
    const width = (sheet.width - 2 * PHOTO_MARGIN_MM) * DOTS_PER_MM;
    const height = (sheet.height - 2 * PHOTO_MARGIN_MM) * DOTS_PER_MM;
    // Never enlarged here: the browser scales it on paper without inventing detail.
    const scale = Math.min(1, width / image.width, height / image.height);
    const canvas = blank(image.width * scale, image.height * scale);
    canvas.getContext('2d')!.drawImage(image, 0, 0, canvas.width, canvas.height);
    image.close();
    return toPicture(canvas, item);
}

function blank(width: number, height: number) {
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(width));
    canvas.height = Math.max(1, Math.round(height));
    const context = canvas.getContext('2d')!;
    // Transparent areas would turn black in a JPEG.
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    return canvas;
}

async function toPicture(canvas: HTMLCanvasElement, item: OrderItem) {
    if (item.options.color_mode === 'bw') {
        // Removes colour even if the operator forgets to choose black and white in the dialog.
        const context = canvas.getContext('2d')!;
        context.globalCompositeOperation = 'saturation';
        context.fillStyle = '#000';
        context.fillRect(0, 0, canvas.width, canvas.height);
    }
    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.95));
    // Frees the memory now and not when the browser gets round to it.
    canvas.width = canvas.height = 0;
    if (!blob) throw new Error('The page could not be drawn.');
    return URL.createObjectURL(blob);
}

async function showDialog(pictures: string[], sheet: Sheet, isPhoto: boolean, signal: AbortSignal) {
    const style = document.createElement('style');
    const root = document.createElement('div');
    root.id = 'print-root';
    root.classList.toggle('photo', isPhoto);
    style.textContent = `
        @page { size: ${sheet.css}; margin: 0; }
        #print-root { display: none; }
        @media print {
            html, body { margin: 0 !important; background: #fff !important; }
            body > *:not(#print-root) { display: none !important; }
            #print-root { display: block; }
            #print-root > div {
                display: flex; align-items: center; justify-content: center; overflow: hidden; box-sizing: border-box;
                width: ${sheet.width}mm; height: ${sheet.height - 0.2}mm; break-after: page; break-inside: avoid;
            }
            #print-root > div:last-child { break-after: auto; }
            #print-root img { width: 100%; height: 100%; object-fit: contain; }
            #print-root.photo > div { padding: ${PHOTO_MARGIN_MM}mm; }
        }`;

    try {
        const images = pictures.map((url) => {
            const image = new Image();
            const page = document.createElement('div');
            image.src = url;
            page.append(image);
            root.append(page);
            return image;
        });
        document.head.append(style);
        document.body.append(root);
        await Promise.all(images.map((image) => image.decode()));
        signal.throwIfAborted();
        await new Promise<void>((resolve) => {
            window.addEventListener('afterprint', () => resolve(), { once: true });
            window.print();
        });
    } finally {
        root.remove();
        style.remove();
    }
}
