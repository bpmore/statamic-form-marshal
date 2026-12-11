<?php

return [
    // Pro can load shared names, Composer packages or trusted local policy files in order.
    'rule_packs' => ['default'],

    'enforcement' => [
        // Close forms classified as health information in both editions.
        'block_phi' => true,
        // Pro requires an editor acknowledgement before high-risk personal information can be collected.
        'require_ack_pii_high' => true,
        // Pro scans submitted values. Choose reject or redact before storage and delivery.
        'value_scan' => 'reject',
        // Maximum recent finalized submissions checked for value hits on the report.
        'value_scan_window' => 200,
        // Check proposed edits on the Statamic Forms 2 builder route.
        'block_on_blueprint_save' => true,
    ],

    'messages' => [
        // Optional plain-text overrides. Omit an override to use the translated default.
        'blocked_form' => null,
        'value_rejected' => null,
        'cp_alert' => null,
    ],

    'exceptions' => [
        // A form closes at midnight on the selected expiry date in the application time zone.
        'max_days' => 365,
        // Optional additional recipients for expiry notices.
        'notify' => [],
    ],

    'retention' => [
        // Null inherits the policy pack. The bundled policy leaves retention off.
        'enabled' => null,
        // A default applies to flagged forms only, unless a form and site set their own schedule.
        'default_days' => null,
    ],

    'incidents' => [
        // Null uses a private SQLite database. Otherwise use a named Laravel database connection.
        'connection' => null,
        // Retain metadata-only records for this many days.
        'keep_days' => 365,
    ],

    // Static page URLs to invalidate when form fields or approval change, keyed by form handle.
    'static_urls' => [],
];
