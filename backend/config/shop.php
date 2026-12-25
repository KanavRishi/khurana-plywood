<?php

return [
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:3000'), '/'),
    'api_per_minute' => (int) env('API_PER_MINUTE', 300), // per visitor
    'media_disk' => env('MEDIA_DISK', 'public'),
    'locales' => ['en', 'hi', 'pa'],
    'units' => ['piece', 'sheet', 'bundle', 'box', 'packet', 'kg', 'sqft', 'sqm'],
    'razorpay' => ['key_id' => env('RAZORPAY_KEY_ID'), 'key_secret' => env('RAZORPAY_KEY_SECRET'), 'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'), 'base_url' => 'https://api.razorpay.com/v1'],
    'whatsapp' => ['token' => env('WHATSAPP_TOKEN'), 'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'), 'order_template' => env('WHATSAPP_ORDER_TEMPLATE', 'order_update'), 'base_url' => 'https://graph.facebook.com/v23.0'],
];
