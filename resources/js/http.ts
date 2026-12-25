import { router } from '@inertiajs/vue3';

/** Laravel's protection against forged requests. */
export const xsrfToken = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

/**
 * Sends a change without navigating. Inertia visits cancel each other, which
 * would stop an upload when the customer changes an option. Resolves to the
 * validation messages, which are empty when the change was accepted.
 */
export function send(
    method: 'POST' | 'PUT',
    url: string,
    body: FormData | object,
    onProgress?: (percent: number) => void,
): Promise<Record<string, string>> {
    return new Promise((resolve) => {
        const request = new XMLHttpRequest();
        request.open(method, url);
        request.responseType = 'json';
        request.setRequestHeader('Accept', 'application/json');
        request.setRequestHeader('X-XSRF-TOKEN', xsrfToken());
        request.upload.onprogress = (event) => onProgress?.(Math.round((event.loaded / event.total) * 100));
        request.onerror = () => resolve({ request: 'The connection was lost. Try again.' });
        request.onload = () => {
            if (request.status < 300) return resolve({});
            const errors = (request.response?.errors ?? {}) as Record<string, string[]>;
            const messages = Object.fromEntries(Object.entries(errors).map(([field, text]) => [field, text[0]]));
            resolve(Object.keys(messages).length ? messages : { request: explain(request.status) });
        };
        if (body instanceof FormData) return request.send(body);
        request.setRequestHeader('Content-Type', 'application/json');
        request.send(JSON.stringify(body));
    });
}

function explain(status: number): string {
    if (status === 410) return 'This file or session has ended. Scan the QR code again.';
    if (status === 409) return 'This order was already sent, so it can’t be changed.';
    if (status === 413) return 'This file is too large.';
    if (status === 419) return 'This page is out of date. Reload it and try again.';
    if (status === 429) return 'Too many requests. Wait a minute and try again.';
    return 'Something went wrong on our side. Try again.';
}

/** Fetches parts of the current page again and resolves when they are in place. */
export const refresh = (only: string[]) => new Promise<void>((resolve) => router.reload({ only, onFinish: () => resolve() }));
