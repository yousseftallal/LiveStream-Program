<span class="{{ $class ?? 'nav-icon' }}" aria-hidden="true">
    <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
        @if($name === 'overview')
            <rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>
        @elseif($name === 'users' || $name === 'total-users')
            <path d="M16 20v-1.5a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4V20"/><circle cx="9.5" cy="7.5" r="3.5"/><path d="M17 11a3.5 3.5 0 1 0-1.2-6.8M17 14.5h.5a4 4 0 0 1 4 4V20"/>
        @elseif($name === 'live-rooms' || $name === 'radio')
            <rect x="3.5" y="7" width="12" height="10" rx="2"/><path d="m15.5 10 5-3v10l-5-3M8 4c1.5-1.2 3.5-1.2 5 0M6 2c2.7-2 6.3-2 9 0"/>
        @elseif($name === 'group-rooms')
            <circle cx="9" cy="8" r="3"/><path d="M3 20v-1a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v1M16 5.2a3 3 0 0 1 0 5.6M18 15h.5a3.5 3.5 0 0 1 3.5 3.5v1"/>
        @elseif($name === 'pk-battles')
            <path d="m5 4 15 15M19 4 4 19M4 4l4 1-3 3-1-4ZM20 4l-4 1 3 3 1-4ZM4 20l1-4 3 3-4 1ZM20 20l-4-1 3-3 1 4Z"/>
        @elseif($name === 'rankings')
            <path d="M8 4h8v4a4 4 0 0 1-8 0V4ZM8 6H4v2a4 4 0 0 0 4 4M16 6h4v2a4 4 0 0 1-4 4M12 12v5M8 20h8M9 17h6"/>
        @elseif($name === 'gift' || $name === 'gifts')
            <rect x="3" y="10" width="18" height="11" rx="2"/><path d="M12 10v11M2.5 7h19v3h-19zM12 7H8.5a2.5 2.5 0 1 1 2.4-3.2L12 7ZM12 7h3.5a2.5 2.5 0 1 0-2.4-3.2L12 7Z"/>
        @elseif($name === 'finance')
            <rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 9h18M7 15h3M16 12v4"/>
        @elseif($name === 'analytics')
            <path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/><path d="m3 7 5-3 5 4 7-5"/>
        @elseif($name === 'withdrawals')
            <path d="M7 17 17 7M8 7h9v9M4 20h16"/>
        @elseif($name === 'payout-methods')
            <rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M3 9h18M7 15h4"/>
        @elseif($name === 'hosts' || $name === 'active-hosts')
            <circle cx="10" cy="7" r="3.5"/><path d="M3 20v-1a4.5 4.5 0 0 1 4.5-4.5h5A4.5 4.5 0 0 1 17 19v1M16 7l2 2 4-4"/>
        @elseif($name === 'agencies')
            <path d="M3 21h18M5 21V7l7-4 7 4v14M9 10h.01M15 10h.01M9 14h.01M15 14h.01M10 21v-3h4v3"/>
        @elseif($name === 'startup-advertisements')
            <path d="M3 10v4l13 5V5L3 10ZM16 9a3 3 0 0 1 0 6M6 15l1.5 5h3L9 16M19 8l2-2M19 16l2 2"/>
        @elseif($name === 'home-banners')
            <rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9" r="1.5"/><path d="m4 17 5-5 3.5 3 2.5-2 5 5"/>
        @elseif($name === 'reports')
            <path d="M5 21V4M5 5c5-3 8 3 14 0v10c-6 3-9-3-14 0"/>
        @elseif($name === 'videos')
            <rect x="3" y="5" width="18" height="14" rx="2"/><path d="m10 9 5 3-5 3V9Z"/>
        @elseif($name === 'settings')
            <path d="M12 8.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7Z"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.7a8 8 0 0 1-1.5.9L16 20.5h-2.8l-.3-1.8a8 8 0 0 1-1.7 0l-.8 1.5-2.7-1 .4-1.8a8 8 0 0 1-1.2-1.3l-1.8.3-1-2.7 1.5-.9a8 8 0 0 1 0-1.7l-1.5-.8 1-2.7 1.8.4a8 8 0 0 1 1.3-1.2l-.3-1.8 2.7-1 .9 1.5a8 8 0 0 1 1.7 0l.8-1.5 2.7 1-.4 1.8a8 8 0 0 1 1.2 1.3l1.8-.3 1 2.7-1.5.9a8 8 0 0 1 0 1.7Z"/>
        @elseif($name === 'notifications')
            <path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
        @elseif($name === 'audit-logs')
            <path d="M3 12a9 9 0 1 0 2.6-6.4L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>
        @elseif($name === 'access-control')
            <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><circle cx="12" cy="11" r="2"/><path d="M12 13v3"/>
        @elseif($name === 'active-accounts')
            <circle cx="9" cy="8" r="3.5"/><path d="M3 20v-1a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v1M16 11l2 2 4-4"/>
        @elseif($name === 'new-today')
            <circle cx="9" cy="8" r="3.5"/><path d="M3 20v-1a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v1M19 8v6M16 11h6"/>
        @elseif($name === 'host-applications')
            <rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h3M9 16l2 2 4-4"/>
        @elseif($name === 'mic')
            <rect x="9" y="2.5" width="6" height="12" rx="3"/><path d="M5 11.5a7 7 0 0 0 14 0M12 18.5v3M9 21.5h6"/>
        @else
            <circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/>
        @endif
    </svg>
</span>
