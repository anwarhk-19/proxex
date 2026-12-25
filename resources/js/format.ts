export const money = (minor: number, currency: string) =>
    new Intl.NumberFormat(undefined, { style: 'currency', currency }).format(minor / 100);

export const clock = (iso: string) => new Date(iso).toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });

export const plural = (count: number, word: string) => `${count} ${word}${count === 1 ? '' : 's'}`;

export const labels: Record<string, string> = {
    a4: 'A4',
    a3: 'A3',
    letter: 'Letter',
    bw: 'Black & white',
    color: 'Colour',
    portrait: 'Portrait',
    landscape: 'Landscape',
    single: 'One side',
    double: 'Both sides',
};
