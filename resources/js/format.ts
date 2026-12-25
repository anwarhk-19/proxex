import type { CustomerOrder, OrderItem, OrderPayment, Plan, Subscription } from '@/types';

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

export const copies = (count: number) => (count === 1 ? '1 copy' : `${count} copies`);

export const describe = ({ options }: OrderItem) =>
    [
        labels[options.paper_size],
        labels[options.color_mode],
        labels[options.sides],
        copies(options.copies),
        options.page_selection && `pages ${options.page_selection}`,
    ]
        .filter(Boolean)
        .join(', ');

export const orderStatus: Record<CustomerOrder['status'], string> = {
    uploaded: 'Draft',
    pending: 'New',
    accepted: 'Accepted',
    printing: 'Printing',
    completed: 'Printed',
    failed: 'Failed',
    cancelled: 'Cancelled',
    expired: 'Expired',
    deleted: 'Deleted by customer',
};

export const moment = (iso: string) =>
    new Date(iso).toLocaleString(undefined, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

export const calendarDay = (iso: string) => new Date(iso).toLocaleDateString(undefined, { dateStyle: 'medium' });

export const planPrice = ({ price, currency, interval }: Pick<Plan, 'price' | 'currency' | 'interval'>) =>
    price ? `${money(price, currency)} per ${interval === 'yearly' ? 'year' : 'month'}` : 'free';

export const subscriptionStatus: Record<Subscription['status'], string> = {
    trialing: 'Free trial',
    active: 'Active',
    past_due: 'Payment due',
};

export const paymentState: Record<CustomerOrder['payment'], string> = {
    free: '',
    unpaid: 'Not paid',
    paid: 'Paid',
    partially_refunded: 'Partly refunded',
    refunded: 'Refunded',
};

export const methods: Record<OrderPayment['method'], string> = { cash: 'cash', upi: 'UPI', online: 'online payment' };
