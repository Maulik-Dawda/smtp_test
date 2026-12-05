# PHP SMTP Mailer (Microsoft 365 / Outlook)

A simple, modern PHP application to add messages and send email notifications to any recipient via Microsoft 365 SMTP authentication.

## 🚀 Quick Setup Instructions

### 1. Update SMTP Credentials
Open `config.php` and set your password or App Password:

```php
return [
    'smtp_host'     => 'smtp.office365.com',
    'smtp_port'     => 587,
    'smtp_secure'   => 'tls',
    'smtp_auth'     => true,
    'smtp_username' => 'helpdesk@samtech.ae',
    'smtp_password' => 'YOUR_MICROSOFT_PASSWORD_HERE', // <-- Put password here
    'from_email'    => 'helpdesk@samtech.ae',
    'from_name'     => 'SAM Tech Helpdesk',
];
```

---

### 2. Run the PHP Local Server
Open your terminal in this directory and start PHP's built-in web server:

```bash
php -S localhost:8000
```

Then open your browser and navigate to:
[http://localhost:8000](http://localhost:8000)

---

## ⚙️ Microsoft 365 SMTP Requirements & Troubleshooting

When sending emails via `smtp.office365.com`, ensure the following:

1. **Enable Authenticated SMTP in M365 Admin Center**:
   - Go to **Microsoft 365 Admin Center** > **Users** > **Active Users**.
   - Click on **helpdesk@samtech.ae**.
   - Go to the **Mail** tab and click **Manage email apps**.
   - Ensure **Authenticated SMTP** is checked / enabled.

2. **If 2-Step Verification (MFA) is Enabled**:
   - Standard password authentication will fail if MFA is enabled.
   - Go to your Microsoft Account Security settings (`https://mysignins.microsoft.com/` or `https://account.live.com/proofs/AppPassword`).
   - Create an **App Password** and use that password in `config.php`.

3. **SMTP Settings**:
   - **Host:** `smtp.office365.com`
   - **Port:** `587`
   - **Encryption:** `TLS` (STARTTLS)
   - **Auth:** `Enabled`
