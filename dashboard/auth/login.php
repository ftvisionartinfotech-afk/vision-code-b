<?php
/**
 * Dashboard User Login (Tailwind & Stitch Design System).
 */

require_once __DIR__ . '/../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Pre-generate CSRF token before any output headers are sent
getCsrfToken();

// If session is already active, redirect home
if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? 'client';
    
    if ($role === 'admin' || $role === 'staff') {
        header('Location: ' . DASHBOARD_BASE_URL . '/admin/clients_overview.php');
    } else {
        $_SESSION = [];
        session_destroy();
        header('Location: ' . DASHBOARD_BASE_URL . '/auth/login.php');
    }
    exit();
}

$error = '';
$email = '';
$pdo = null;

// Decoupled from direct database access. Uses Hub API for client authentication.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Please enter your email and password.';
        if ($isAjax) {
            header('Content-Type: application/json', true, 400);
            echo json_encode(['success' => false, 'error' => $error]);
            exit();
        }
    } else {
            require_once __DIR__ . '/../includes/hub_client.php';
            
            $loginRes = executeCurl(HUB_BASE_URL . '/api/v1/client/auth/login', 'POST', [
                'email' => $email,
                'password' => $password
            ]);
            
            // If Apache rewrite rule fails with 404, fallback directly to physical PHP handler
            if (!empty($loginRes['code']) && (int)$loginRes['code'] === 404) {
                $loginRes = executeCurl(HUB_BASE_URL . '/api/v1/client/auth.php?action=login', 'POST', [
                    'email' => $email,
                    'password' => $password
                ]);
            }
            
            if (!empty($loginRes['success'])) {
                $userRole = $loginRes['role'] ?? 'client';
                $userClientId = $loginRes['client_id'] ?? null;
                $userId = $loginRes['user_id'] ?? null;
                $hubSessionKey = $loginRes['hub_session_key'] ?? '';

                // Central Agency Dashboard Security Enforcement:
                // Client accounts MUST NOT log into the Central Agency Console directly.
                // Clients must log in only from their designated client website plugin URL.
                if ($userRole === 'client') {
                    $_SESSION = [];
                    session_destroy();
                    $error = 'Access Denied: Client accounts cannot log into the Central Agency Console. Please log in from your designated website dashboard.';
                    if ($isAjax) {
                        header('Content-Type: application/json', true, 403);
                        echo json_encode(['success' => false, 'error' => $error]);
                        exit();
                    }
                }

                if (empty($error)) {
                    // Prevent session fixation attacks
                    session_regenerate_id(true);

                    // Populate session
                    $_SESSION['user_id'] = (int)$userId;
                    $_SESSION['role'] = $userRole;
                    $_SESSION['client_id'] = $userClientId !== null ? (int)$userClientId : null;
                    $_SESSION['hub_session_key'] = $hubSessionKey;
                    $_SESSION['client_url_verified'] = true;
                
                    // Establish matching Hub admin session if user is staff or admin
                    if ($userRole === 'staff' || $userRole === 'admin') {
                        $ch = curl_init(HUB_BASE_URL . '/auth/admin_session_bridge.php');
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch, CURLOPT_POST, true);
                        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['admin_user_id' => $userId]));
                        curl_setopt($ch, CURLOPT_HTTPHEADER, [
                            'X-Internal-Secret: ' . (defined('INTERNAL_SHARED_SECRET') ? INTERNAL_SHARED_SECRET : 'internal_bridge_secret_key_12345!')
                        ]);
                        curl_setopt($ch, CURLOPT_HEADER, true);
                        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

                        $response = curl_exec($ch);
                        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
                    $headerPart = substr($response, 0, $headerSize);
                    curl_close($ch);

                    if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]+)/mi', $headerPart, $matches)) {
                        $_SESSION['hub_session_name'] = trim($matches[1]);
                        $_SESSION['hub_session_id'] = trim($matches[2]);
                    }
                }

                session_write_close();

                $baseUrl = DASHBOARD_BASE_URL;
                if ($userRole === 'client' && $userClientId !== null) {
                    $redirectUrl = $baseUrl . '/pages/dashboard_home.php';
                } else {
                    $redirectUrl = $baseUrl . '/admin/clients_overview.php';
                }

                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true, 'redirect' => $redirectUrl]);
                    exit();
                } else {
                    header('Location: ' . $redirectUrl);
                    exit();
                }
            }
        } else {
            $error = $loginRes['error'] ?? 'Incorrect email or password.';
        }
    }

    if ($isAjax && !empty($error)) {
        header('Content-Type: application/json', true, 400);
        echo json_encode(['success' => false, 'error' => $error]);
        exit();
    }
}
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <title>Login | Vision CODE-B</title>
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
            <img src="../assets/vision_code_b1_white.webp"style="
    height: 60px;
" alt="">
            
            
        </div>

        <!-- Login Card -->
        <div class="w-full bg-surface-container-lowest border border-surface-variant rounded-xl p-lg login-card">
            <div class="mb-lg">
                <h2 class="font-headline-sm text-headline-sm text-on-surface">Welcome back</h2>
            </div>

            <!-- Fetching Data / Network Progress Banner -->
            <div id="login-status-banner" class="hidden mb-lg p-md rounded-lg text-body-sm flex items-center gap-sm bg-blue-50 border border-blue-200 text-blue-800 transition-all duration-300">
                <span id="status-icon" class="material-symbols-outlined text-xl animate-spin">sync</span>
                <span id="status-message">Establishing secure connection...</span>
            </div>

            <div id="login-error-container">
                <?php if (!empty($error)): ?>
                    <div class="bg-error-container text-on-error-container border border-error/20 p-md rounded-lg mb-lg text-body-sm flex items-center gap-sm">
                        <span class="material-symbols-outlined text-xl">warning</span>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <form id="login-form" class="space-y-md" method="POST" action="">
                <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                <!-- Email Field -->
                <div class="space-y-sm">
                    <label class="font-data-label text-data-label text-on-surface-variant block" for="email">EMAIL ADDRESS</label>
                    <div class="relative">
                        <input class="w-full h-10 px-md rounded-lg border border-outline-variant bg-surface-bright text-on-surface font-body-md focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary-fixed transition-all" 
                               id="email" name="email" placeholder="name@agency.com" type="email" required value="<?php echo htmlspecialchars($email); ?>"/>
                    </div>
                </div>

                <!-- Password Field -->
                <div class="space-y-sm">
                    <div class="flex justify-between items-center">
                        <label class="font-data-label text-data-label text-on-surface-variant block" for="password">PASSWORD</label>
                        <a class="font-data-label text-data-label text-primary hover:underline transition-colors" href="<?php echo DASHBOARD_BASE_URL; ?>/auth/forgot_password.php">FORGOT PASSWORD?</a>
                    </div>
                    <div class="relative flex items-center">
                        <input class="w-full h-10 pl-md pr-10 rounded-lg border border-outline-variant bg-surface-bright text-on-surface font-body-md focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary-fixed transition-all" 
                               id="password" name="password" placeholder="••••••••" type="password" required/>
                        <button type="button" id="toggle-password-btn" class="absolute right-3 flex items-center text-on-surface-variant hover:text-primary transition-colors focus:outline-none">
                            <span id="toggle-password-icon" class="material-symbols-outlined text-xl">visibility</span>
                        </button>
                    </div>
                </div>

                <!-- Login Button -->
                <button id="login-submit-btn" class="w-full h-12 bg-primary text-on-primary font-body-lg rounded-lg hover:opacity-90 active:scale-[0.98] transition-all flex items-center justify-center gap-sm mt-lg shadow-sm" type="submit">
                    <span id="btn-text">Login</span>
                    <span id="btn-icon" class="material-symbols-outlined text-xl">login</span>
                </button>
            </form>
        </div>

        <!-- Footer / Utility -->
        <footer class="mt-xl flex gap-lg opacity-60">
            <a class="font-data-label text-data-label text-on-surface-variant hover:text-primary transition-colors" href="#">PRIVACY POLICY</a>
            <a class="font-data-label text-data-label text-on-surface-variant hover:text-primary transition-colors" href="#">TERMS OF SERVICE</a>
        </footer>
    </main>

    <!-- Micro-interaction Script -->
    <script>
        document.addEventListener('DOMContentLoaded', () => {
             // Toggle password visibility
            const togglePasswordBtn = document.getElementById('toggle-password-btn');
            const passwordInput = document.getElementById('password');
            const togglePasswordIcon = document.getElementById('toggle-password-icon');

            if (togglePasswordBtn && passwordInput) {
                togglePasswordBtn.addEventListener('click', () => {
                    const isPassword = passwordInput.type === 'password';
                    passwordInput.type = isPassword ? 'text' : 'password';
                    togglePasswordIcon.textContent = isPassword ? 'visibility_off' : 'visibility';
                });
            }

            const inputs = document.querySelectorAll('input');
            
            inputs.forEach(input => {
                input.addEventListener('focus', () => {
                    input.parentElement.previousElementSibling?.classList.add('text-primary');
                });
                
                input.addEventListener('blur', () => {
                    input.parentElement.previousElementSibling?.classList.remove('text-primary');
                });
            });

            // Lightweight atmospheric interaction: subtle mouse-tracking movement on the card
            const card = document.querySelector('.login-card');
            document.addEventListener('mousemove', (e) => {
                const xAxis = (window.innerWidth / 2 - e.pageX) / 100;
                const yAxis = (window.innerHeight / 2 - e.pageY) / 100;
                card.style.transform = `translate(${xAxis}px, ${yAxis}px)`;
            });

            // Clear winking session storage flags
            sessionStorage.removeItem('session_active');

            // Prevent form submit cancellation & handle submission with dynamic status indicators
            const loginForm = document.getElementById('login-form');
            const submitBtn = document.getElementById('login-submit-btn');
            const btnText = document.getElementById('btn-text');
            const btnIcon = document.getElementById('btn-icon');
            const errorContainer = document.getElementById('login-error-container');
            const statusBanner = document.getElementById('login-status-banner');
            const statusMessage = document.getElementById('status-message');
            const statusIcon = document.getElementById('status-icon');

            if (loginForm) {
                loginForm.addEventListener('submit', function(e) {
                    e.preventDefault(); // Prevent standard page reload that cancels fetch requests

                    // Lock button & show animated loader
                    submitBtn.disabled = true;
                    submitBtn.classList.add('opacity-70', 'cursor-not-allowed');
                    btnText.textContent = 'Authenticating...';
                    btnIcon.textContent = 'sync';
                    btnIcon.classList.add('animate-spin');

                    // Reset error container & show progress status banner
                    errorContainer.innerHTML = '';
                    statusBanner.classList.remove('hidden');
                    statusMessage.textContent = 'Connecting...';

                    const formData = new FormData(loginForm);

                    fetch(window.location.href, {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: formData
                    })
                    .then(async (response) => {
                        const data = await response.json().catch(() => ({}));
                        if (response.ok && data.success) {
                            // Enable session storage indicator for closed window checks
                            sessionStorage.setItem('session_active', 'true');

                            statusMessage.textContent = 'Welcome to the Dashboard...';
                            statusBanner.className = 'mb-lg p-md rounded-lg text-body-sm flex items-center gap-sm bg-emerald-50 border border-emerald-200 text-emerald-800 transition-all duration-300';
                            statusIcon.textContent = 'check_circle';
                            statusIcon.classList.remove('animate-spin');

                            btnText.textContent = 'Redirecting...';
                            btnIcon.textContent = 'arrow_forward';

                            setTimeout(() => {
                                let target = data.redirect || '<?php echo DASHBOARD_BASE_URL; ?>/pages/dashboard_home.php';
                                window.location.replace(target);
                            }, 200);
                        } else {
                            throw new Error(data.error || 'Authentication failed. Please check your credentials.');
                        }
                    })
                    .catch((err) => {
                        statusBanner.classList.add('hidden');

                        errorContainer.innerHTML = `
                            <div class="bg-error-container text-on-error-container border border-error/20 p-md rounded-lg mb-lg text-body-sm flex items-center gap-sm">
                                <span class="material-symbols-outlined text-xl">warning</span>
                                <span>${err.message || 'Connection error. Please try again.'}</span>
                            </div>
                        `;
                        submitBtn.disabled = false;
                        submitBtn.classList.remove('opacity-70', 'cursor-not-allowed');
                        btnText.textContent = 'Login';
                        btnIcon.textContent = 'login';
                        btnIcon.classList.remove('animate-spin');
                    });
                });
            }
        });
    </script>
</body>
</html>
