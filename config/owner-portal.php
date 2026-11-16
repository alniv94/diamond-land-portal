<?php

return [
    'agreement_version' => '1.0',
    'session_idle_minutes' => 30,
    'session_absolute_hours' => 8,
    'queue' => 'owner-portal',
    'admin_url' => env('OWNER_PORTAL_ADMIN_URL'),
    'shared_storage_root' => env('OWNER_PORTAL_SHARED_STORAGE_ROOT'),
    'open_ticket_status' => 'Open',
    'default_priority' => 'Medium',
    'default_ticket_service' => 'General Inquiry',
    'invitation_hours' => 48,
];
