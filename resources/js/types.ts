export interface SharedProps {
    appName: string;
    user: { name: string; email: string; role: 'master_admin' | 'shop_owner' | 'shop_employee' } | null;
    notice: string | null;
    /** Present only inside a shop. */
    shop?: { id: string; name: string };
    /** What the page should offer. The server checks every request again. */
    permissions?: string[];
    [key: string]: unknown;
}

export interface Retention {
    afterPrint: number;
    unprinted: number;
}
