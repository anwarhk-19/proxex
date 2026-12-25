export interface SharedProps {
    appName: string;
    user: { name: string; email: string; role: 'master_admin' | 'shop_owner' | 'shop_employee' } | null;
    notice: string | null;
    /** Only on pages without documents. See OfferGoogleAds. */
    google?: { publisher: string; slot: string };
    errors?: Record<string, string>;
    /** Master Admin only: files that should be gone and are not. */
    deletionProblems?: number | null;
    /** Present only inside a shop. */
    shop?: { id: string; name: string };
    /** What the page should offer. The server checks every request again. */
    permissions?: string[];
    isOwner?: boolean;
    /** How shops reach the platform. */
    support?: { email: string | null; phone: string | null };
    /** Orders nobody has accepted yet. */
    newOrders?: number;
    live?: Live | null;
    [key: string]: unknown;
}

/** How to reach the live update server. Null when it is switched off. */
export interface Live {
    key: string;
    host: string;
    port: number;
    secure: boolean;
    channel: string;
    authUrl: string;
}

export interface Retention {
    afterPrint: number;
    unprinted: number;
}

/** What anyone holding a shop's QR code may see. */
export interface ShopCard {
    name: string;
    logo: string | null;
    brandColor: string | null;
    phone: string | null;
    address: string | null;
}

export interface ShopProfile {
    name: string;
    email: string | null;
    phone: string | null;
    address_line1: string | null;
    address_line2: string | null;
    city: string | null;
    state: string | null;
    postal_code: string | null;
    tax_number: string | null;
    timezone: string;
    brand_color: string | null;
}

export type Options = {
    paper_size: string;
    color_mode: string;
    orientation: string;
    sides: string;
    copies: number;
    page_selection: string | null;
};

export interface Choice {
    paper_size: string;
    color_mode: string;
    sides: string;
    price: number;
}

export interface OrderItem {
    key: string;
    /** Null once the file is deleted or past its deadline. */
    fileId: string | null;
    name: string | null;
    /** False while a file nobody can open is still waiting to be removed from the disk. */
    isErased: boolean;
    format: 'pdf' | 'jpg' | 'png';
    pageCount: number;
    expiresAt: string | null;
    amount: number;
    options: Options;
}

export interface CustomerOrder {
    reference: string;
    status: 'uploaded' | 'pending' | 'accepted' | 'printing' | 'completed' | 'failed' | 'cancelled' | 'expired' | 'deleted';
    subtotal: number;
    fee: number;
    tax: number;
    total: number;
    payment: 'free' | 'unpaid' | 'paid' | 'partially_refunded' | 'refunded';
    isPayable: boolean;
    deadline: string | null;
    items: OrderItem[];
}

export interface ShopOrder extends CustomerOrder {
    id: string;
    branch: string | null;
    sessionReference: string;
    submittedAt: string;
}

export interface Plan {
    id: string;
    name: string;
    interval: 'monthly' | 'yearly';
    price: number;
    currency: string;
    maxBranches: number | null;
    maxEmployees: number | null;
    maxOrders: number | null;
}

export interface Subscription {
    plan: string;
    planId: string;
    interval: 'monthly' | 'yearly';
    status: 'trialing' | 'active' | 'past_due';
    price: number;
    currency: string;
    endsAt: string;
}

export interface Usage {
    label: string;
    used: number;
    limit: number | null;
}

export interface Ad {
    id: string;
    kind: 'banner' | 'network';
    image: string | null;
    alt: string | null;
    width: number;
    height: number;
}

export interface OrderPayment {
    id: string;
    method: 'cash' | 'upi' | 'online';
    amount: number;
    refunded: number;
    paidAt: string;
    by: string | null;
    refunds: { id: string; amount: number; reason: string | null; at: string; by: string | null }[];
}
