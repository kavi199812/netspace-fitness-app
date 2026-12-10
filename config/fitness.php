<?php

return [

    // Where "new access request" notifications are sent.
    'admin_email' => env('ADMIN_NOTIFY_EMAIL'),

    // false = anyone who signs up gets in at once with the free credits below.
    // true  = they must send their Etsy order ID and wait for approval.
    // The switch in Admin > Settings overrides this.
    'require_order_id' => (bool) env('REQUIRE_ORDER_ID', false),

    // How many accounts one internet address may create in a day.
    'signups_per_ip_per_day' => (int) env('SIGNUPS_PER_IP_PER_DAY', 10),

    // Scan credits a new customer gets (on sign-up in free mode, otherwise on approval).
    'initial_credits' => (int) env('INITIAL_SCAN_CREDITS', 50),

    'scan' => [
        // "claude" = real Claude vision call. "mock" = canned sample plates for local
        // development without an API key (refused when APP_ENV=production).
        'driver' => env('SCAN_DRIVER', 'claude'),

        // Credits one successful plate scan costs.
        'cost' => (int) env('SCAN_CREDIT_COST', 1),
    ],

    'assistant' => [
        // Questions one customer can ask the fitness assistant per day. It costs no scan credits,
        // so this is what keeps the AI bill bounded.
        'daily_limit' => (int) env('ASSISTANT_DAILY_LIMIT', 40),
    ],

    'supplements' => [
        // Supplement guides one customer can generate per day (free of scan credits).
        'daily_limit' => (int) env('SUPPLEMENT_DAILY_LIMIT', 10),
    ],

    'anthropic' => [
        // Server-side only. Never sent to the browser.
        'key' => env('ANTHROPIC_API_KEY'),

        // Haiku is plenty for "what food is on this plate" and is the cheapest current model.
        // Set ANTHROPIC_MODEL=claude-sonnet-5-5 for better portion estimates at a higher price.
        'model' => env('ANTHROPIC_MODEL', 'claude-haiku-5-5'),
    ],

];
