<?php
session_start();

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

require __DIR__ . '/vendor/autoload.php';
$config = file_exists(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [
    'smtp_host'     => 'smtp.office365.com',
    'smtp_port'     => 587,
    'smtp_secure'   => 'tls',
    'smtp_auth'     => true,
    'smtp_username' => '',
    'smtp_password' => '',
    'from_email'    => '',
    'from_name'     => 'SMTP Tester',
];

$leftAlertMessage  = '';
$leftAlertType     = ''; // 'success' or 'error'
$rightAlertMessage = '';
$rightAlertType    = ''; // 'success' or 'error'
$smtpDebugLog      = '';

/**
 * Create a configured PHPMailer instance from credentials array.
 */
function createMailer(array $creds, string &$debugLog): PHPMailer
{
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = $creds['smtp_host'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $creds['smtp_username'];
    $mail->Password   = str_replace(['-', ' '], '', $creds['smtp_password']);
    $mail->SMTPSecure = ($creds['smtp_secure'] === 'ssl') ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = (int) $creds['smtp_port'];
    $mail->Timeout    = 15;

    $mail->SMTPDebug   = SMTP::DEBUG_SERVER;
    $mail->Debugoutput = static function (string $str, int $level) use (&$debugLog): void {
        $debugLog .= $str . "\n";
    };

    return $mail;
}

/**
 * Format an SMTP error with helpful Microsoft 365 diagnostics.
 */
function formatSmtpError(string $errorInfo, string $username): string
{
    $errorDetail = htmlspecialchars($errorInfo);
    $safeUser    = htmlspecialchars($username);

    if (stristr($errorDetail, '5.7.139') || stristr($errorDetail, 'SmtpClientAuthentication')) {
        return '<strong class="text-rose-800">Error 535 5.7.139: SmtpClientAuthentication is disabled for your Microsoft 365 Tenant.</strong>' .
               '<div class="mt-2 text-xs space-y-1.5 text-slate-700">' .
               '<p>Microsoft 365 requires SMTP AUTH to be explicitly enabled for <code>' . $safeUser . '</code> or your tenant.</p>' .
               '<div class="bg-white/80 p-2.5 rounded border border-rose-200 font-mono text-[11px] leading-relaxed">' .
               '<strong>Option 1 (M365 Admin Center):</strong><br>' .
               '1. Open <a href="https://admin.microsoft.com" target="_blank" class="text-sky-600 underline font-sans">admin.microsoft.com</a><br>' .
               '2. Go to <em>Users &gt; Active Users &gt; ' . $safeUser . ' &gt; Mail tab</em><br>' .
               '3. Click <em>Manage email apps</em> &gt; Check <strong>Authenticated SMTP</strong> &gt; Save.<br><br>' .
               '<strong>Option 2 (Exchange Online PowerShell):</strong><br>' .
               'Set-CASMailbox -Identity "' . $safeUser . '" -SmtpClientAuthenticationDisabled $false<br>' .
               'Set-TransportConfig -SmtpClientAuthenticationDisabled $false' .
               '</div>' .
               '</div>';
    }

    if (stristr($errorDetail, 'Could not authenticate') || stristr($errorDetail, '535')) {
        return '<strong>SMTP Authentication Failed.</strong>' .
               '<div class="mt-1 text-xs text-slate-700 space-y-1">' .
               '<p>Could not authenticate as <code>' . $safeUser . '</code>. Check your Mail ID, App Password, or whether MFA/SMTP AUTH is enabled.</p>' .
               '<p class="font-mono text-[11px] text-rose-700">' . $errorDetail . '</p>' .
               '</div>';
    }

    return '<strong>SMTP Error:</strong> ' . $errorDetail;
}

$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'reset_smtp') {
        unset($_SESSION['smtp_verified']);
        $leftAlertMessage = 'SMTP session cleared. Enter credentials to verify again.';
        $leftAlertType    = 'success';
    } elseif ($action === 'verify_smtp') {
        $smtpUsername = trim($_POST['smtp_username'] ?? '');
        $smtpPassword = $_POST['smtp_password'] ?? '';
        $smtpHost     = trim($_POST['smtp_host'] ?? $config['smtp_host']);
        $smtpPort     = (int) ($_POST['smtp_port'] ?? $config['smtp_port']);
        $smtpSecure   = ($_POST['smtp_secure'] ?? $config['smtp_secure']) === 'ssl' ? 'ssl' : 'tls';

        if (!filter_var($smtpUsername, FILTER_VALIDATE_EMAIL)) {
            unset($_SESSION['smtp_verified']);
            $leftAlertMessage = 'Please enter a valid Mail ID (email address).';
            $leftAlertType    = 'error';
        } elseif (trim($smtpPassword) === '') {
            unset($_SESSION['smtp_verified']);
            $leftAlertMessage = 'Please enter your App Password.';
            $leftAlertType    = 'error';
        } else {
            $creds = [
                'smtp_host'     => $smtpHost ?: 'smtp.office365.com',
                'smtp_port'     => $smtpPort ?: 587,
                'smtp_secure'   => $smtpSecure,
                'smtp_username' => $smtpUsername,
                'smtp_password' => $smtpPassword,
            ];

            try {
                $mail = createMailer($creds, $smtpDebugLog);
                // Connect and authenticate without sending an email yet
                if ($mail->smtpConnect()) {
                    $mail->smtpClose();
                    $_SESSION['smtp_verified'] = $creds;
                    $leftAlertMessage = 'SMTP verified successfully for <strong>' . htmlspecialchars($smtpUsername) . '</strong>. The test email form on the right is now unlocked.';
                    $leftAlertType    = 'success';
                } else {
                    unset($_SESSION['smtp_verified']);
                    $leftAlertMessage = formatSmtpError($mail->ErrorInfo ?: 'Unable to connect to SMTP server.', $smtpUsername);
                    $leftAlertType    = 'error';
                }
            } catch (Exception $e) {
                unset($_SESSION['smtp_verified']);
                $leftAlertMessage = formatSmtpError($mail->ErrorInfo ?: $e->getMessage(), $smtpUsername);
                $leftAlertType    = 'error';
            }
        }
    } elseif ($action === 'send_test_mail') {
        if (empty($_SESSION['smtp_verified'])) {
            $rightAlertMessage = 'Please verify your Mail ID and App Password on the left first.';
            $rightAlertType    = 'error';
        } else {
            $creds          = $_SESSION['smtp_verified'];
            $recipientEmail = filter_input(INPUT_POST, 'recipient_email', FILTER_VALIDATE_EMAIL);
            $subject        = trim($_POST['subject'] ?? 'SMTP Test Message');
            $messageContent = trim($_POST['message'] ?? '');

            if (!$recipientEmail) {
                $rightAlertMessage = 'Please enter a valid recipient email address.';
                $rightAlertType    = 'error';
            } elseif ($messageContent === '') {
                $rightAlertMessage = 'Please enter a test message.';
                $rightAlertType    = 'error';
            } else {
                try {
                    $mail = createMailer($creds, $smtpDebugLog);

                    $mail->setFrom($creds['smtp_username'], $config['from_name'] ?? 'SMTP Tester');
                    $mail->addAddress($recipientEmail);
                    $mail->addReplyTo($creds['smtp_username']);

                    $mail->isHTML(true);
                    $mail->Subject = $subject !== '' ? $subject : 'SMTP Test Message';
                    $mail->Body    = '
                    <!DOCTYPE html>
                    <html>
                    <head><meta charset="UTF-8"></head>
                    <body style="font-family: Arial, sans-serif; background-color: #f4f6f9; color: #333; padding: 20px;">
                        <div style="max-width: 600px; margin: 0 auto; background: #ffffff; padding: 24px; border-radius: 8px; border: 1px solid #e2e8f0;">
                            <h2 style="color: #0284c7; margin-top: 0;">SMTP Test Email</h2>
                            <p style="font-size: 15px; line-height: 1.6; color: #334155;">' . nl2br(htmlspecialchars($messageContent)) . '</p>
                            <hr style="border: none; border-top: 1px solid #e2e8f0; margin: 20px 0;">
                            <p style="font-size: 12px; color: #64748b; margin: 0;">Verified &amp; sent via <strong>' . htmlspecialchars($creds['smtp_username']) . '</strong> (' . htmlspecialchars($creds['smtp_host']) . ':' . (int) $creds['smtp_port'] . ')</p>
                        </div>
                    </body>
                    </html>';
                    $mail->AltBody = $messageContent . "\n\n-- Sent via " . $creds['smtp_username'];

                    $mail->send();
                    $rightAlertMessage = 'Test email sent successfully from <strong>' . htmlspecialchars($creds['smtp_username']) . '</strong> to <strong>' . htmlspecialchars($recipientEmail) . '</strong>!';
                    $rightAlertType    = 'success';
                } catch (Exception $e) {
                    $rightAlertMessage = formatSmtpError($mail->ErrorInfo ?: $e->getMessage(), $creds['smtp_username']);
                    $rightAlertType    = 'error';
                }
            }
        }
    }
}

$isUnlocked      = !empty($_SESSION['smtp_verified']);
$verifiedCreds   = $_SESSION['smtp_verified'] ?? null;
$formUsername    = $_POST['smtp_username'] ?? ($verifiedCreds['smtp_username'] ?? ($config['smtp_username'] ?? ''));
$formHost        = $_POST['smtp_host'] ?? ($verifiedCreds['smtp_host'] ?? ($config['smtp_host'] ?? 'smtp.office365.com'));
$formPort        = $_POST['smtp_port'] ?? ($verifiedCreds['smtp_port'] ?? ($config['smtp_port'] ?? 587));
$formSecure      = $_POST['smtp_secure'] ?? ($verifiedCreds['smtp_secure'] ?? ($config['smtp_secure'] ?? 'tls'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SMTP Verifier &amp; Test Mailer</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-slate-100 min-h-screen py-10 px-4 flex flex-col items-center justify-center">

    <div class="max-w-5xl w-full space-y-6">
        <!-- Top Banner -->
        <div class="bg-sky-700 text-white rounded-xl shadow-md px-8 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center space-x-3">
                <i class="fa-solid fa-envelope-circle-check text-3xl text-sky-200"></i>
                <div>
                    <h1 class="text-2xl font-bold">SMTP Verification &amp; Test Mailer</h1>
                    <p class="text-sky-100 text-sm">Step 1: Verify your Mail ID &amp; App Password &rarr; Step 2: Send a test email</p>
                </div>
            </div>
            <div>
                <?php if ($isUnlocked): ?>
                    <span class="inline-flex items-center gap-2 bg-emerald-500/20 border border-emerald-300/40 text-emerald-100 px-3 py-1.5 rounded-full text-xs font-semibold">
                        <i class="fa-solid fa-lock-open"></i>
                        SMTP Verified: <?php echo htmlspecialchars($verifiedCreds['smtp_username']); ?>
                    </span>
                <?php else: ?>
                    <span class="inline-flex items-center gap-2 bg-slate-900/30 border border-sky-400/30 text-sky-100 px-3 py-1.5 rounded-full text-xs font-semibold">
                        <i class="fa-solid fa-lock"></i>
                        Send Form Locked
                    </span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Side-by-Side Forms -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">

            <!-- LEFT FORM: Verify Mail ID & App Password -->
            <div class="bg-white rounded-xl shadow-md border border-slate-200 overflow-hidden">
                <div class="bg-slate-50 border-b border-slate-200 px-6 py-4 flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="w-7 h-7 rounded-full bg-sky-700 text-white text-xs font-bold flex items-center justify-center">1</span>
                        <h2 class="text-lg font-semibold text-slate-800">Verify SMTP Credentials</h2>
                    </div>
                    <?php if ($isUnlocked): ?>
                        <form action="index.php" method="POST">
                            <input type="hidden" name="action" value="reset_smtp">
                            <button type="submit" class="text-xs text-slate-500 hover:text-rose-600 font-medium flex items-center gap-1">
                                <i class="fa-solid fa-rotate-left"></i> Reset
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <div class="p-6 space-y-5">
                    <?php if ($leftAlertMessage !== ''): ?>
                        <div class="p-4 rounded-lg flex items-start gap-3 <?php echo $leftAlertType === 'success' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200'; ?>">
                            <i class="fa-solid <?php echo $leftAlertType === 'success' ? 'fa-circle-check text-emerald-500' : 'fa-circle-exclamation text-rose-500'; ?> text-lg mt-0.5"></i>
                            <div class="text-sm flex-1"><?php echo $leftAlertMessage; ?></div>
                        </div>
                    <?php endif; ?>

                    <form id="verify-smtp-form" action="index.php" method="POST" class="space-y-4">
                        <input type="hidden" name="action" value="verify_smtp">

                        <div>
                            <label for="smtp_username" class="block text-sm font-medium text-slate-700 mb-1">
                                Mail ID (Email Address) <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400">
                                    <i class="fa-regular fa-envelope"></i>
                                </span>
                                <input type="email" id="smtp_username" name="smtp_username" required
                                    placeholder="helpdesk@samtech.ae"
                                    value="<?php echo htmlspecialchars($formUsername); ?>"
                                    class="w-full pl-10 pr-3 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:bg-white text-sm">
                            </div>
                        </div>

                        <div>
                            <label for="smtp_password" class="block text-sm font-medium text-slate-700 mb-1">
                                App Password <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400">
                                    <i class="fa-solid fa-key"></i>
                                </span>
                                <input type="password" id="smtp_password" name="smtp_password" required
                                    placeholder="xxxx-xxxx-xxxx-xxxx"
                                    class="w-full pl-10 pr-3 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-500 focus:bg-white text-sm">
                            </div>
                            <p class="text-xs text-slate-400 mt-1">Hyphens/spaces are automatically stripped during authentication.</p>
                        </div>

                        <!-- Optional SMTP Server Settings -->
                        <details class="bg-slate-50 rounded-lg border border-slate-200 p-3">
                            <summary class="text-xs font-medium text-slate-600 cursor-pointer select-none">
                                SMTP Server Settings (<?php echo htmlspecialchars($formHost); ?> : <?php echo (int) $formPort; ?> / <?php echo strtoupper(htmlspecialchars($formSecure)); ?>)
                            </summary>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-3">
                                <div class="sm:col-span-3">
                                    <label for="smtp_host" class="block text-xs font-medium text-slate-600 mb-1">SMTP Host</label>
                                    <input type="text" id="smtp_host" name="smtp_host"
                                        value="<?php echo htmlspecialchars($formHost); ?>"
                                        class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded text-xs text-slate-800">
                                </div>
                                <div>
                                    <label for="smtp_port" class="block text-xs font-medium text-slate-600 mb-1">Port</label>
                                    <input type="number" id="smtp_port" name="smtp_port"
                                        value="<?php echo (int) $formPort; ?>"
                                        class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded text-xs text-slate-800">
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="smtp_secure" class="block text-xs font-medium text-slate-600 mb-1">Encryption</label>
                                    <select id="smtp_secure" name="smtp_secure"
                                        class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded text-xs text-slate-800">
                                        <option value="tls" <?php echo $formSecure === 'tls' ? 'selected' : ''; ?>>TLS (STARTTLS - Port 587)</option>
                                        <option value="ssl" <?php echo $formSecure === 'ssl' ? 'selected' : ''; ?>>SSL (SMTPS - Port 465)</option>
                                    </select>
                                </div>
                            </div>
                        </details>

                        <button type="submit" id="verify-smtp-btn"
                            class="w-full bg-sky-700 hover:bg-sky-800 disabled:opacity-75 disabled:cursor-wait text-white font-medium py-2.5 px-4 rounded-lg shadow-sm transition duration-150 flex items-center justify-center gap-2 text-sm">
                            <i class="fa-solid fa-shield-check" data-default-icon></i>
                            <i class="fa-solid fa-spinner fa-spin hidden" data-loader-icon></i>
                            <span data-btn-label>Verify SMTP &amp; Unlock Send Form</span>
                        </button>
                    </form>
                </div>
            </div>

            <!-- RIGHT FORM: Send Test Email (Unlocked only after Left Form succeeds) -->
            <div class="bg-white rounded-xl shadow-md border border-slate-200 overflow-hidden relative <?php echo !$isUnlocked ? 'opacity-75' : ''; ?>">
                <div class="bg-slate-50 border-b border-slate-200 px-6 py-4 flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="w-7 h-7 rounded-full <?php echo $isUnlocked ? 'bg-emerald-600' : 'bg-slate-400'; ?> text-white text-xs font-bold flex items-center justify-center">2</span>
                        <h2 class="text-lg font-semibold text-slate-800">Send Test Email</h2>
                    </div>
                    <?php if ($isUnlocked): ?>
                        <span class="text-xs font-semibold text-emerald-700 bg-emerald-100 px-2.5 py-1 rounded-full flex items-center gap-1">
                            <i class="fa-solid fa-lock-open"></i> Unlocked
                        </span>
                    <?php else: ?>
                        <span class="text-xs font-semibold text-slate-600 bg-slate-200 px-2.5 py-1 rounded-full flex items-center gap-1">
                            <i class="fa-solid fa-lock"></i> Locked
                        </span>
                    <?php endif; ?>
                </div>

                <div class="p-6 space-y-5">
                    <?php if (!$isUnlocked): ?>
                        <div class="p-3.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs flex items-center gap-2.5">
                            <i class="fa-solid fa-circle-info text-amber-500 text-base"></i>
                            <span>Submit valid Mail ID &amp; App Password on the left to unlock this form.</span>
                        </div>
                    <?php endif; ?>

                    <?php if ($rightAlertMessage !== ''): ?>
                        <div class="p-4 rounded-lg flex items-start gap-3 <?php echo $rightAlertType === 'success' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200'; ?>">
                            <i class="fa-solid <?php echo $rightAlertType === 'success' ? 'fa-circle-check text-emerald-500' : 'fa-circle-exclamation text-rose-500'; ?> text-lg mt-0.5"></i>
                            <div class="text-sm flex-1"><?php echo $rightAlertMessage; ?></div>
                        </div>
                    <?php endif; ?>

                    <form id="send-mail-form" action="index.php" method="POST" class="space-y-4">
                        <input type="hidden" name="action" value="send_test_mail">

                        <div>
                            <label for="recipient_email" class="block text-sm font-medium text-slate-700 mb-1">
                                Recipient Mail ID <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400">
                                    <i class="fa-regular fa-paper-plane"></i>
                                </span>
                                <input type="email" id="recipient_email" name="recipient_email" required
                                    <?php echo !$isUnlocked ? 'disabled' : ''; ?>
                                    placeholder="recipient@example.com"
                                    value="<?php echo htmlspecialchars($_POST['recipient_email'] ?? ''); ?>"
                                    class="w-full pl-10 pr-3 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:bg-white text-sm disabled:cursor-not-allowed disabled:bg-slate-100">
                            </div>
                        </div>

                        <div>
                            <label for="subject" class="block text-sm font-medium text-slate-700 mb-1">
                                Subject
                            </label>
                            <input type="text" id="subject" name="subject"
                                <?php echo !$isUnlocked ? 'disabled' : ''; ?>
                                placeholder="SMTP Test Message"
                                value="<?php echo htmlspecialchars($_POST['subject'] ?? 'SMTP Test Message'); ?>"
                                class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:bg-white text-sm disabled:cursor-not-allowed disabled:bg-slate-100">
                        </div>

                        <div>
                            <label for="message" class="block text-sm font-medium text-slate-700 mb-1">
                                Test Message <span class="text-rose-500">*</span>
                            </label>
                            <textarea id="message" name="message" rows="4" required
                                <?php echo !$isUnlocked ? 'disabled' : ''; ?>
                                placeholder="Enter your test message here..."
                                class="w-full px-3 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:bg-white text-sm disabled:cursor-not-allowed disabled:bg-slate-100"><?php echo htmlspecialchars($_POST['message'] ?? 'Hello, this is a test email to verify SMTP delivery.'); ?></textarea>
                        </div>

                        <button type="submit" id="send-mail-btn" <?php echo !$isUnlocked ? 'disabled' : ''; ?>
                            class="w-full bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 disabled:cursor-not-allowed text-white font-medium py-2.5 px-4 rounded-lg shadow-sm transition duration-150 flex items-center justify-center gap-2 text-sm">
                            <i class="fa-solid fa-paper-plane" data-default-icon></i>
                            <i class="fa-solid fa-spinner fa-spin hidden" data-loader-icon></i>
                            <span data-btn-label>Send Test Email</span>
                        </button>
                    </form>
                </div>
            </div>

        </div>

        <!-- Collapsible SMTP Debug Log (shown when a connection or send attempt ran) -->
        <?php if ($smtpDebugLog !== ''): ?>
            <details class="bg-white rounded-xl shadow-sm border border-slate-200 p-5" <?php echo ($leftAlertType === 'error' || $rightAlertType === 'error') ? 'open' : ''; ?>>
                <summary class="text-sm font-semibold text-slate-700 cursor-pointer flex items-center gap-2">
                    <i class="fa-solid fa-terminal text-sky-600"></i>
                    SMTP Connection Debug Log
                </summary>
                <pre class="mt-3 p-4 bg-slate-900 text-slate-100 rounded-lg text-xs overflow-x-auto leading-relaxed"><?php echo htmlspecialchars($smtpDebugLog); ?></pre>
            </details>
        <?php endif; ?>

    </div>

    <script>
        function attachFormLoader(formId, btnId, loadingText) {
            const form = document.getElementById(formId);
            const btn = document.getElementById(btnId);
            if (!form || !btn) return;

            form.addEventListener('submit', function () {
                if (!form.checkValidity()) return;
                const defaultIcon = btn.querySelector('[data-default-icon]');
                const loaderIcon = btn.querySelector('[data-loader-icon]');
                const label = btn.querySelector('[data-btn-label]');

                if (defaultIcon) defaultIcon.classList.add('hidden');
                if (loaderIcon) loaderIcon.classList.remove('hidden');
                if (label) label.textContent = loadingText;

                btn.disabled = true;
                btn.classList.add('opacity-80', 'cursor-wait');
            });
        }

        attachFormLoader('verify-smtp-form', 'verify-smtp-btn', 'Verifying SMTP...');
        attachFormLoader('send-mail-form', 'send-mail-btn', 'Sending Email...');
    </script>
</body>
</html>
