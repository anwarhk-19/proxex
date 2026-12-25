export interface SharedProps {
    appName: string;
    user: { email: string } | null;
    notice: string | null;
    /** Only on pages without documents. See OfferGoogleAds. */
    google?: { publisher: string; slot: string };
    errors?: Record<string, string>;
    /** Files that should be gone and are not. Null when nobody is signed in. */
    deletionProblems?: number | null;
    /** Present on the shop's own pages. */
    shop?: { name: string };
    /** Orders that still have to be printed. */
    waiting?: number;
    [key: string]: unknown;
}

export interface Retention {
    afterPrint: number;
    unprinted: number;
}

/** What anyone holding the shop's QR code may see. */
export interface ShopCard {
    name: string;
    phone: string | null;
    address: string | null;
}

export type Options = {
    paper_size: string;
    color_mode: string;
    orientation: string;
    sides: string;
    copies: number;
    page_selection: string | null;
};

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
    options: Options;
}

export interface CustomerOrder {
    reference: string;
    status: 'uploaded' | 'pending' | 'printing' | 'completed' | 'cancelled' | 'expired' | 'deleted';
    deadline: string | null;
    items: OrderItem[];
}

export interface ShopOrder extends CustomerOrder {
    id: string;
    submittedAt: string;
}

export interface Ad {
    id: string;
    kind: 'banner' | 'network';
    image: string | null;
    alt: string | null;
    width: number;
    height: number;
}
