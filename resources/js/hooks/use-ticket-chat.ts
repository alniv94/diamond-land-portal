import { useEffect, useRef } from 'react';
import { usePage } from '@inertiajs/react';
import Pusher from 'pusher-js';
import type { Shared } from '@/types/portal';

export function useTicketChat(ticketId: number, refresh: () => void) {
    const { realtime } = usePage<Shared>().props;
    const refreshRef = useRef(refresh);

    useEffect(() => {
        refreshRef.current = refresh;
    }, [refresh]);

    useEffect(() => {
        if (!realtime.key) return;

        const client = new Pusher(realtime.key, {
            cluster: realtime.cluster,
            forceTLS: true,
            enabledTransports: ['ws', 'wss'],
            channelAuthorization: {
                endpoint: '/broadcasting/auth',
                transport: 'ajax',
                headersProvider: () => ({
                    'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '',
                    Accept: 'application/json',
                }),
            },
        });
        const channelName = `private-ticket.${ticketId}.public`;
        const channel = client.subscribe(channelName);
        const refreshReplies = () => refreshRef.current();
        channel.bind('new-reply', refreshReplies);
        channel.bind('pusher:subscription_succeeded', refreshReplies);

        return () => {
            channel.unbind('new-reply', refreshReplies);
            channel.unbind('pusher:subscription_succeeded', refreshReplies);
            client.unsubscribe(channelName);
            client.disconnect();
        };
    }, [ticketId, realtime.key, realtime.cluster]);
}
