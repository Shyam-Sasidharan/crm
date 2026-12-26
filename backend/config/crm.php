<?php

return [
    'default_organization_name' => env('CRM_DEFAULT_ORGANIZATION_NAME', 'Axentriq Info Solutions'),
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    'auth' => [
        'public_registration' => (bool) env('AUTH_PUBLIC_REGISTRATION', false),
        'login_max_attempts' => (int) env('AUTH_LOGIN_MAX_ATTEMPTS', 5),
        'login_decay_seconds' => (int) env('AUTH_LOGIN_DECAY_SECONDS', 60),
        'password_reset_expire' => (int) env('AUTH_PASSWORD_RESET_EXPIRE', 60),
        'invitation_expire_hours' => (int) env('AUTH_INVITATION_EXPIRE_HOURS', 48),
    ],

    'mail' => [
        // Seconds to wait for the mail server before a send counts as failed.
        'timeout' => (int) env('CRM_MAIL_TIMEOUT', 15),
    ],

    'defaults' => [
        'country' => env('CRM_DEFAULT_COUNTRY', 'IN'),
        'state' => env('CRM_DEFAULT_STATE', 'Karnataka'),
        'timezone' => env('CRM_DEFAULT_TIMEZONE', 'Asia/Kolkata'),
        'currency' => env('CRM_DEFAULT_CURRENCY', 'INR'),
        'date_format' => env('CRM_DEFAULT_DATE_FORMAT', 'd/m/Y'),
        'time_format' => env('CRM_DEFAULT_TIME_FORMAT', 'h:i A'),
        'financial_year_start_month' => (int) env('CRM_DEFAULT_FY_START_MONTH', 4),
        'pagination_size' => (int) env('CRM_DEFAULT_PAGINATION_SIZE', 20),
        'app_display_name' => env('APP_NAME', 'Enterprise CRM'),
        'theme' => 'light',
    ],

    'seed' => [
        'dev_org' => (bool) env('CRM_SEED_DEV_ORG', false),
        'dev_org_name' => env('CRM_DEV_ORG_NAME', 'Acme CRM Workspace'),
        'dev_admin_email' => env('CRM_DEV_ADMIN_EMAIL'),
        'dev_admin_name' => env('CRM_DEV_ADMIN_NAME', 'Platform Admin'),
        'dev_admin_password' => env('CRM_DEV_ADMIN_PASSWORD'),
    ],

    'uploads' => [
        'max_kb' => 5120,
        'allowed_mimes' => ['jpg', 'jpeg', 'png', 'webp'],
        'disk' => env('CRM_MEDIA_DISK', 'public'),
    ],
];
