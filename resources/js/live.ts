/**
 * Live updates. A message only says which order changed, and the page then asks
 * the server for the current state in the usual way.
 *
 * Messages can be lost, for example when a laptop sleeps, so pages also refresh
 * on a timer: often without a connection, and as a safety net with one.
 */
import { xsrfToken } from '@/http';
import type { Live } from '@/types';
import type Echo from 'laravel-echo';
import { onBeforeUnmount, onMounted } from 'vue';

export interface OrderChange {
    id: string;
    reference: string;
    status: string;
    isNew: boolean;
}

const SAFETY_NET_SECONDS = 20;
const EVENT = '.order.changed';

let echo: Echo<'reverb'> | undefined;
let channel = '';
let closing: ReturnType<typeof setTimeout> | undefined;

async function connect(live: Live) {
    clearTimeout(closing);
    if (echo && channel === live.channel) return echo;
    disconnect();
    channel = live.channel;

    const [{ default: EchoClient }, { default: Pusher }] = await Promise.all([import('laravel-echo'), import('pusher-js')]);
    if (echo || channel !== live.channel) return echo;

    echo = new EchoClient({
        broadcaster: 'reverb',
        Pusher,
        key: live.key,
        wsHost: live.host,
        wsPort: live.port,
        wssPort: live.port,
        forceTLS: live.secure,
        enabledTransports: ['ws', 'wss'],
        channelAuthorization: {
            transport: 'ajax',
            endpoint: live.authUrl,
            headersProvider: () => ({ 'X-XSRF-TOKEN': xsrfToken(), Accept: 'application/json' }),
        },
    });
    return echo;
}

function disconnect() {
    echo?.disconnect();
    echo = undefined;
    channel = '';
}

/** Calls `refresh` when something may have changed, with the change when it is known. */
export function useLive(live: Live | null | undefined, refresh: (changes: OrderChange[]) => void, fallbackSeconds: number) {
    let last = Date.now();
    let changes: OrderChange[] = [];
    let soon: ReturnType<typeof setTimeout> | undefined;
    let timer: ReturnType<typeof setInterval> | undefined;
    let isMounted = true;

    const isConnected = () => echo?.connector.pusher.connection.state === 'connected';

    function run() {
        last = Date.now();
        soon = undefined;
        refresh(changes.splice(0));
    }

    function onChange(change: OrderChange) {
        changes.push(change);
        // Several changes often arrive together. One refresh covers them all.
        soon ??= setTimeout(run, 150);
    }

    onMounted(async () => {
        timer = setInterval(() => {
            const wait = isConnected() ? Math.max(SAFETY_NET_SECONDS, fallbackSeconds) : fallbackSeconds;
            if (Date.now() - last >= wait * 1000) run();
        }, 1000);

        if (!live) return;
        const client = await connect(live).catch(() => undefined);
        if (isMounted) client?.private(live.channel).listen(EVENT, onChange);
    });

    onBeforeUnmount(() => {
        isMounted = false;
        clearInterval(timer);
        clearTimeout(soon);
        if (!live) return;
        if (channel === live.channel) echo?.private(live.channel).stopListening(EVENT, onChange);
        // Moving between pages keeps the connection. Signing out or leaving closes it.
        clearTimeout(closing);
        closing = setTimeout(disconnect, 3000);
    });
}
