<?php
/**
 * Example SMTP Configuration for Microsoft 365 / Outlook
 * Copy this file to config.php and fill in your credentials.
 */

return [
    // Microsoft 365 SMTP Server
    'smtp_host'     => 'smtp.office365.com',
    'smtp_port'     => 587,
    'smtp_secure'   => 'tls', // Options: 'tls' (STARTTLS) or 'ssl'
    'smtp_auth'     => true,

    // Credentials
    'smtp_username' => 'helpdesk@samtech.ae',
    'smtp_password' => 'YOUR_APP_PASSWORD_HERE',

    // Sender Details
    'from_email'    => 'helpdesk@samtech.ae',
    'from_name'     => 'SAM Tech Helpdesk',
];
