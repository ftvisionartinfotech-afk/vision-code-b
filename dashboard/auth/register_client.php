<?php
/**
 * Register New Client (Admin/Staff Only).
 */

require_once __DIR__ . '/../includes/role_check.php'; // Ensures logged-in staff/admin
$pdo = require_once __DIR__ . '/../db/connection.php';
require_once __DIR__ . '/../includes/hub_client.php';

$error = '';
$success = '';
$setupLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $websiteUrl = trim($_POST['website_url'] ?? '');
    $localDevUrl = trim($_POST['local_dev_url'] ?? '');
    $email = trim($_POST['email'] ?? '');

    if (empty($name) || empty($websiteUrl) || empty($localDevUrl) || empty($email)) {
        $error = 'All fields are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        try {
            // 1. Register client and user on the Hub via Central HTTP API
            $hubRes = hubRegisterClient($name, $websiteUrl, $localDevUrl, $email);
            if (empty($hubRes['success']) || empty($hubRes['client_id'])) {
                $hubError = $hubRes['error'] ?? 'Unknown Hub registration error.';
                throw new Exception("Hub Registration Failed: " . $hubError);
            }

            $clientId   = (int)$hubRes['client_id'];
            $hubApiKey  = $hubRes['api_key'] ?? '';
            $setupToken = $hubRes['setup_token'] ?? '';
            $setupLink  = $hubRes['setup_link'] ?? '';

            if (empty($setupLink) && !empty($setupToken)) {
                $dashBaseUrl = !empty($localDevUrl) ? $localDevUrl : $websiteUrl;
                $setupLink = rtrim($dashBaseUrl, '/') . '/auth/reset_password.php?token=' . urlencode($setupToken);
            }

            // 2. Optionally sync with local Dashboard DB (if available)
            if (!empty($hubApiKey)) {
                try {
                    $pdo = require __DIR__ . '/../db/connection.php';
                    $stmt = $pdo->prepare("
                        INSERT INTO client_hub_keys (client_id, hub_api_key)
                        VALUES (:client_id, :api_key)
                        ON DUPLICATE KEY UPDATE hub_api_key = :api_key_upd
                    ");
                    $stmt->execute([
                        'client_id'   => $clientId,
                        'api_key'     => $hubApiKey,
                        'api_key_upd' => $hubApiKey
                    ]);
                } catch (Exception $dbEx) {
                    // Best effort local cache sync
                }
            }

            $mailNotice = !empty($hubRes['mail_sent']) ? ' Welcome email dispatched to client.' : '';
            $success = "Client '{$name}' registered successfully!{$mailNotice}";

        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <title>Onboard Client | Social Hub</title>
    <?php include __DIR__ . '/../includes/head_inc.php'; ?>
</head>
<body class="bg-surface-bright text-on-surface font-body-md antialiased">
    <!-- Sidebar Navigation -->
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <!-- Top App Bar -->
    <?php include __DIR__ . '/../includes/top_bar.php'; ?>

    <!-- Main Content Area -->
    <main class="ml-0 lg:ml-[240px] pt-16 min-h-screen">
        <div class="p-lg max-w-[1440px] mx-auto space-y-lg">
            <!-- Header -->
            <div class="flex items-center justify-between mb-lg">
                <div>
                    <h1 class="font-display-lg text-display-lg text-on-surface">Onboard New Client</h1>
                    <p class="font-body-md text-on-surface-variant">Register a new client profile and generate password setup credentials.</p>
                </div>
                <a href="<?php echo DASHBOARD_BASE_URL; ?>/admin/clients_overview.php" 
                   class="flex items-center gap-xs px-md py-sm bg-surface-container-lowest text-on-surface border border-surface-variant rounded-lg font-body-sm hover:bg-surface-container-low active:scale-95 transition-all shadow-sm">
                    <span class="material-symbols-outlined text-sm">arrow_back</span>
                    <span>Back to Clients</span>
                </a>
            </div>

            <!-- Notifications -->
            <?php if (!empty($error)): ?>
                <div class="bg-error-container text-on-error-container p-md rounded-lg flex items-center gap-md border border-error/20 max-w-[600px] animate-in fade-in">
                    <span class="material-symbols-outlined text-xl">error</span>
                    <span class="font-body-md font-semibold"><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="bg-error-container text-on-error-container p-md rounded-lg flex items-center gap-md border border-error/20 max-w-[600px] animate-in fade-in" style="background-color: #E4F6EE; color: #1F9D6B; border-color: #c2eedc;">
                    <span class="material-symbols-outlined text-xl">check_circle</span>
                    <span class="font-body-md font-semibold"><?php echo htmlspecialchars($success); ?></span>
                </div>
            <?php endif; ?>

            <!-- Main Panel Card -->
            <div class="max-w-[600px] bg-surface-container-lowest border border-surface-variant rounded-xl p-lg shadow-sm space-y-lg">
                <?php if (!empty($setupLink)): ?>
                    <div class="space-y-md">
                        <div class="bg-primary/10 border border-primary/20 rounded-lg p-md space-y-sm">
                            <h3 class="font-headline-sm text-headline-sm font-bold text-primary flex items-center gap-xs">
                                <span class="material-symbols-outlined">vpn_key</span>
                                <span>Password Setup Required</span>
                            </h3>
                            <p class="font-body-md text-on-surface-variant">
                                Since this is a manual onboarding flow, share this link with the client to let them set up their account password:
                            </p>
                            <div class="bg-surface-container-low border border-surface-variant p-sm rounded-lg break-all select-all font-mono text-xs text-primary">
                                <?php echo htmlspecialchars($setupLink); ?>
                            </div>
                        </div>
                        <div class="flex gap-sm">
                            <a href="<?php echo htmlspecialchars($setupLink); ?>" target="_blank"
                               class="flex-1 h-10 bg-primary text-on-primary font-bold rounded-lg shadow-sm hover:opacity-90 active:scale-95 transition-all text-xs flex items-center justify-center gap-xs">
                                <span class="material-symbols-outlined text-sm">open_in_new</span>
                                <span>Open Password Setup</span>
                            </a>
                            <a href="<?php echo DASHBOARD_BASE_URL; ?>/admin/clients_overview.php"
                               class="flex-1 h-10 bg-surface-container-low text-on-surface border border-surface-variant font-bold rounded-lg shadow-sm hover:bg-surface-container-high active:scale-95 transition-all text-xs flex items-center justify-center gap-xs">
                                <span class="material-symbols-outlined text-sm">done</span>
                                <span>Return to Overview</span>
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <div>
                        <h3 class="font-headline-sm text-headline-sm font-bold text-on-surface">Client Details</h3>
                        <p class="text-on-surface-variant text-xs mt-xs">Provide client business metadata and initial login contact email.</p>
                    </div>

                    <form method="POST" action="" class="space-y-md">
                        <div class="space-y-xs">
                            <label for="name" class="font-data-label text-data-label text-on-surface-variant block">CLIENT COMPANY / BUSINESS NAME</label>
                            <input type="text" id="name" name="name" class="w-full h-10 px-md bg-surface-container-low border border-surface-variant rounded-lg font-body-sm focus:outline-none focus:ring-1 focus:ring-primary focus:border-primary" required placeholder="e.g. Acme Corp">
                        </div>

                        <div class="space-y-xs">
                            <label for="website_url" class="font-data-label text-data-label text-on-surface-variant block">CLIENT WEBSITE URL</label>
                            <input type="url" id="website_url" name="website_url" class="w-full h-10 px-md bg-surface-container-low border border-surface-variant rounded-lg font-body-sm focus:outline-none focus:ring-1 focus:ring-primary focus:border-primary" required placeholder="https://example.com">
                        </div>

                        <div class="space-y-xs">
                            <label for="local_dev_url" class="font-data-label text-data-label text-on-surface-variant block">CLIENT DASHBOARD URL</label>
                            <input type="url" id="local_dev_url" name="local_dev_url" class="w-full h-10 px-md bg-surface-container-low border border-surface-variant rounded-lg font-body-sm focus:outline-none focus:ring-1 focus:ring-primary focus:border-primary" required placeholder="https://example.com/dashboard">
                        </div>

                        <div class="space-y-xs">
                            <label for="email" class="font-data-label text-data-label text-on-surface-variant block">USER EMAIL (CLIENT LOGIN)</label>
                            <input type="email" id="email" name="email" class="w-full h-10 px-md bg-surface-container-low border border-surface-variant rounded-lg font-body-sm focus:outline-none focus:ring-1 focus:ring-primary focus:border-primary" required placeholder="client@acme.com">
                        </div>

                        <div class="pt-sm flex gap-sm">
                            <button type="submit" class="flex-1 h-10 bg-primary text-on-primary font-bold rounded-lg shadow-sm hover:opacity-90 active:scale-95 transition-all text-xs flex items-center justify-center gap-xs">
                                <span class="material-symbols-outlined text-sm">person_add</span>
                                <span>Onboard Client</span>
                            </button>
                            <a href="<?php echo DASHBOARD_BASE_URL; ?>/admin/clients_overview.php"
                               class="flex-1 h-10 bg-surface-container-low text-on-surface border border-surface-variant font-bold rounded-lg shadow-sm hover:bg-surface-container-high active:scale-95 transition-all text-xs flex items-center justify-center gap-xs">
                                <span>Cancel</span>
                            </a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>
