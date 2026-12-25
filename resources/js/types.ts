export interface SharedProps {
    appName: string;
    user: { name: string; email: string; role: 'master_admin' | 'shop_owner' | 'shop_employee' } | null;
    notice: string | null;
    /** Present only inside a shop. */
    shop?: { id: string; name: string };
    /** What the page should offer. The server checks every request again. */
    permissions?: string[];
    isOwner?: boolean;
    [key: string]: unknown;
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
