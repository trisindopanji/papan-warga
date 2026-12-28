<svg class="menu-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
@switch($icon)
@case('home') <path d="M3 11 12 3l9 8v9H3zM9 20v-6h6v6"/> @break
@case('family') <circle cx="8" cy="7" r="3"/><circle cx="17" cy="8" r="2.5"/><path d="M2 21v-3a6 6 0 0 1 12 0v3M15 14a5 5 0 0 1 7 5v2"/> @break
@case('verify') <circle cx="10" cy="7" r="4"/><path d="M3 21v-3a7 7 0 0 1 12-5M15 18l2 2 5-6"/> @break
@case('news') <path d="m3 9 13-5v16L3 15zM16 12h4M5 16l2 5h4l-3-5"/> @break
@case('calendar') <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v5M17 3v5M3 10h18M7 14h3M14 14h3M7 17h3"/> @break
@case('chat') <path d="M3 4h18v13H9l-6 4zM7 8h10M7 12h7"/> @break
@case('receipt') <path d="M5 3h14v18l-3-2-4 2-4-2-3 2zM8 8h8M8 12h8M8 16h4"/> @break
@case('wallet') <rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18M15 14h3"/> @break
@case('check') <rect x="4" y="5" width="16" height="16" rx="2"/><path d="M9 5V3h6v2M8 13l3 3 5-6"/> @break
@case('camera') <rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/> @break
@case('settings') <circle cx="12" cy="12" r="4"/><path d="m9 3-1 3-3 0-2 4 2 2-2 2 2 4 3 0 1 3h5l1-3h3l2-4-2-2 2-2-2-4h-3l-1-3z"/> @break
@case('shield') <path d="M12 3 3 7v6c0 5 9 9 9 9s9-4 9-9V7zM8 12l3 3 5-6"/> @break
@case('update') <path d="M20 8a8 8 0 1 0 0 8M20 3v5h-5M4 21v-5h5"/> @break
@case('alert') <path d="M12 3 2 21h20zM12 9v5M12 17v1"/> @break
@endswitch
</svg>
