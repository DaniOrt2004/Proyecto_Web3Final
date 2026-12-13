<?php

return [
    'stun_urls' => array_values(array_filter(array_map('trim', explode(',', (string) env('WEBRTC_STUN_URLS', 'stun:stun.l.google.com:19302'))), fn ($url) => preg_match('/^stuns?:/i', $url))),
    'turn_urls' => array_values(array_filter(array_map('trim', explode(',', (string) env('WEBRTC_TURN_URLS', ''))), fn ($url) => preg_match('/^turns?:/i', $url))),
    'turn_shared_secret' => env('WEBRTC_TURN_SHARED_SECRET'),
    'turn_credential_ttl' => (int) env('WEBRTC_TURN_CREDENTIAL_TTL', 3600),
    'ring_timeout_seconds' => (int) env('WEBRTC_RING_TIMEOUT_SECONDS', 45),
    'heartbeat_timeout_seconds' => (int) env('WEBRTC_HEARTBEAT_TIMEOUT_SECONDS', 45),
    'signal_ttl_minutes' => (int) env('WEBRTC_SIGNAL_TTL_MINUTES', 10),
];
