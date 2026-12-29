<?php

return [
    'api_key' => env('TELNYX_API_KEY', ''),
    'connection_id' => env('TELNYX_CONNECTION_ID', ''),
    'from_number' => env('TELNYX_FROM_NUMBER', ''),
    'webhook_url' => env('TELNYX_WEBHOOK_URL', ''),
];
