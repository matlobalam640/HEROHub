<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Digital membership card
    |--------------------------------------------------------------------------
    |
    | Shown on the customer portal and on downloadable PDFs.
    |
    */

    'membership_card' => [
        'company_name' => env('HERO_CARD_COMPANY_NAME', 'HERO Client Rescue S.A.'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mail branding
    |--------------------------------------------------------------------------
    |
    | Optional absolute logo URL for email templates. Use this when the app
    | is behind private hosts or APP_URL is not publicly reachable.
    |
    */

    'mail_brand_logo_url' => env('HERO_MAIL_BRAND_LOGO_URL'),

    /*
    |--------------------------------------------------------------------------
    | Newsletter campaign image URLs
    |--------------------------------------------------------------------------
    |
    | Absolute HTTPS URLs preferred for email clients (many strip data: URIs).
    | Defaults fall back to public/brand assets served from APP_URL.
    |
    */

    'newsletter_hero_logo_url' => env('HERO_NEWSLETTER_HERO_LOGO_URL'),
    'newsletter_halo_logo_url' => env('HERO_NEWSLETTER_HALO_LOGO_URL'),

    /*
    |--------------------------------------------------------------------------
    | Optional customer billing portal URL
    |--------------------------------------------------------------------------
    |
    | Shown on membership plan-change checkout so members can cancel an old
    | subscription when replacing it (no direct cancel API is wired in this app).
    |
    */

    'billing_customer_portal_url' => env('BILLING_CUSTOMER_PORTAL_URL'),

    /*
    |--------------------------------------------------------------------------
    | Public membership signup (non-portal)
    |--------------------------------------------------------------------------
    |
    | Self-service account creation is disabled in the portal. Direct prospects
    | to the public marketing site to subscribe before signing in here.
    |
    */

    'membership_subscribe_url' => env('HERO_MEMBERSHIP_SUBSCRIBE_URL', 'https://www.heroclientrescue.com/'),

    /*
    |--------------------------------------------------------------------------
    | 24/7 dispatch + member WhatsApp
    |--------------------------------------------------------------------------
    |
    | Sent in enrollment / activation welcome emails so members can save
    | emergency contacts and join security alert groups.
    |
    */
    'dispatch' => [
        'short_code' => env('HERO_DISPATCH_SHORT_CODE', '*476'),
        'natcom' => env('HERO_DISPATCH_NATCOM', '+509 3333 4376'),
        'digicel' => env('HERO_DISPATCH_DIGICEL', '+509 4922 4376'),
    ],
    'member_whatsapp_group_url' => env(
        'HERO_MEMBER_WHATSAPP_GROUP_URL',
        'https://chat.whatsapp.com/LtPRBI18bOk9psbITDy4u3'
    ),

    /*
    |--------------------------------------------------------------------------
    | HR employee enrollment links
    |--------------------------------------------------------------------------
    |
    | Private guest form links issued by HR. A new link revokes the previous one.
    |
    */
    'employee_enrollment_link_ttl_days' => (int) env('HERO_EMPLOYEE_ENROLLMENT_LINK_TTL_DAYS', 14),

    /*
    |--------------------------------------------------------------------------
    | Website/payment-gateway → portal webhook
    |--------------------------------------------------------------------------
    |
    | POST JSON subscription payloads to /api/v1/webhooks/subscription with
    | header X-Hero-Webhook-Secret (or Authorization: Bearer <secret>).
    |
    */
    'webhook_secret' => env('HERO_WEBHOOK_SECRET'),
    'webhook_auto_create_users' => (bool) env('HERO_WEBHOOK_AUTO_CREATE_USERS', false),
    'webhook_new_membership_mail' => (bool) env('HERO_WEBHOOK_NEW_MEMBERSHIP_MAIL', true),

];
