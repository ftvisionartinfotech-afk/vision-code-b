<?php
/**
 * Forgot Password request handler (Tailwind & Stitch Design System).
 * Routes through Hub API — dispatches email to registered address.
 */

require_once __DIR__ . '/../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Pre-generate CSRF token before any output headers are sent
getCsrfToken();

$error = '';
$success = '';
$resetLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!verifyCsrfToken($csrfToken)) {
        $error = 'Security check failed: Invalid or missing CSRF token.';
    } else {
        $email = trim($_POST['email'] ?? '');

        if (empty($email)) {
            $error = 'Please enter your email address.';
        } else {
        // Construct absolute dashboard base URL for reset link
        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        $httpHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $resetBaseUrl = DASHBOARD_BASE_URL;
        if (!preg_match('#^https?://#i', $resetBaseUrl)) {
            $resetBaseUrl = $scheme . '://' . $httpHost . '/' . ltrim($resetBaseUrl, '/');
        }

        // Call Hub API to generate reset token and send email
        $ch = curl_init(HUB_BASE_URL . '/api/v1/client/auth/forgot-password');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode([
                'action'         => 'forgot_password',
                'email'          => $email,
                'reset_base_url' => $resetBaseUrl
            ]),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT        => 15,
        ]);
        $raw = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $res = json_decode($raw, true);

        // Resilient fallback to physical handler if rewrite rule encounters 404
        if ($httpCode === 404 || empty($res)) {
            $ch = curl_init(HUB_BASE_URL . '/api/v1/client/auth.php?action=forgot_password');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode([
                    'action'         => 'forgot_password',
                    'email'          => $email,
                    'reset_base_url' => $resetBaseUrl
                ]),
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_TIMEOUT        => 15,
            ]);
            $raw = curl_exec($ch);
            curl_close($ch);
            $res = json_decode($raw, true);
        }

        if (!empty($res['success'])) {
            $success = 'If that email address is registered, a password reset link has been sent to your inbox. Please check your email.';
            if (!empty($res['token']) && ($isLocalhost ?? false)) {
                $resetLink = rtrim($resetBaseUrl, '/') . '/auth/reset_password.php?token=' . urlencode($res['token']);
            }
        } else {
            $error = $res['error'] ?? 'Unable to process your request. Please try again.';
        }
    }
    }
}
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <title>Forgot Password | Command Center</title>
    <?php include __DIR__ . '/../includes/head_inc.php'; ?>
    <style>
        body {
            background-color: #f8f9fc; /* bg-background */
        }
        .login-card {
            box-shadow: 0px 4px 12px rgba(19, 26, 44, 0.08);
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-md">
    <main class="w-full max-w-[420px] flex flex-col items-center">
        <!-- Logo Section -->
        <div class="mb-xl flex flex-col items-center gap-sm">
            <div class="w-12 h-12 bg-primary rounded-lg flex items-center justify-center text-on-primary">
                <span class="material-symbols-outlined text-3xl">terminal</span>
            </div>
            <h1 class="font-display-md text-display-md text-primary tracking-tight">Command Center</h1>
        </div>

        <!-- Login Card -->
        <div class="w-full bg-surface-container-lowest border border-surface-variant rounded-xl p-lg login-card">
            <div class="mb-lg">
                <h2 class="font-headline-sm text-headline-sm text-on-surface">Reset Password</h2>
                <p class="font-body-md text-body-md text-on-surface-variant mt-xs">Enter your email to request a secure password change token.</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="bg-error-container text-on-error-container border border-error/20 p-md rounded-lg mb-lg text-body-sm flex items-center gap-sm">
                    <span class="material-symbols-outlined text-xl">warning</span>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="bg-secondary-container text-on-secondary-container border border-primary/20 p-md rounded-lg mb-lg text-body-sm flex items-center gap-sm">
                    <span class="material-symbols-outlined text-xl">check_circle</span>
                    <span><?php echo htmlspecialchars($success); ?></span>
                </div>
            <?php endif; ?>

            <form class="space-y-md" method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                <!-- Email Field -->
                <div class="space-y-sm">
                    <label class="font-data-label text-data-label text-on-surface-variant block" for="email">EMAIL ADDRESS</label>
                    <div class="relative">
                        <input class="w-full h-10 px-md rounded-lg border border-outline-variant bg-surface-bright text-on-surface font-body-md focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary-fixed transition-all" 
                               id="email" name="email" placeholder="name@agency.com" type="email" required/>
                    </div>
                </div>

                <!-- Submit Button -->
                <button class="w-full h-12 bg-primary text-on-primary font-body-lg rounded-lg hover:opacity-90 active:scale-[0.98] transition-all flex items-center justify-center gap-sm mt-lg" type="submit">
                    <span>Request Reset</span>
                    <span class="material-symbols-outlined text-xl">key</span>
                </button>
            </form>

            <div class="mt-xl pt-lg border-t border-surface-variant flex flex-col gap-md">
                <p class="font-body-sm text-body-sm text-on-surface-variant text-center">
                    Remember your credentials? <a class="text-primary font-semibold hover:underline" href="<?php echo DASHBOARD_BASE_URL; ?>/auth/login.php">Back to login</a>
                </p>
            </div>
        </div>

        <!-- Footer / Utility -->
        <footer class="mt-xl flex gap-lg opacity-60">
            <a class="font-data-label text-data-label text-on-surface-variant hover:text-primary transition-colors" href="#">PRIVACY POLICY</a>
            <a class="font-data-label text-data-label text-on-surface-variant hover:text-primary transition-colors" href="#">TERMS OF SERVICE</a>
            <a class="font-data-label text-data-label text-on-surface-variant hover:text-primary transition-colors" href="#">HELP CENTER</a>
        </footer>
    </main>
</body>
</html>
