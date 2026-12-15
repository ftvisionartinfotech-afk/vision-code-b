<?php
/**
 * Admin Client Information Editor (Tailwind & Stitch Design System)
 * Path: /dashboard/admin/client_edit.php
 */

require_once __DIR__ . '/../includes/role_check.php';
require_once __DIR__ . '/../includes/hub_client.php';

$clientId = isset($_GET['client_id']) ? (int)$_GET['client_id'] : (isset($_POST['client_id']) ? (int)$_POST['client_id'] : 0);
if ($clientId <= 0) {
    header('Location: ' . DASHBOARD_BASE_URL . '/admin/clients_overview.php');
    exit();
}

$error = '';
$success = '';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!verifyCsrfToken($csrfToken)) {
        $error = 'Security check failed: Invalid or missing CSRF token.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'update_client') {
            $name = trim($_POST['name'] ?? '');
            $websiteUrl = trim($_POST['website_url'] ?? '');
            $localDevUrl = trim($_POST['local_dev_url'] ?? '');
            $status = $_POST['status'] ?? 'active';

            if (empty($name) || empty($websiteUrl)) {
                $error = 'Company Name and Website URL are required.';
            } else {
                $updateRes = hubUpdateClient($clientId, $name, $websiteUrl, $localDevUrl, $status);
                if (!empty($updateRes['success'])) {
                    if (in_array($status, ['active', 'inactive'], true)) {
                        hubToggleClientStatus($clientId, $status);
                    }
                    $success = 'Client profile updated successfully!';
                } else {
                    $error = 'Failed to update client: ' . ($updateRes['error'] ?? 'Unknown Error');
                }
            }
        }
    }
}

// Fetch Current Client Data
$clientRes = hubGetClient($clientId);
if (empty($clientRes['success']) || empty($clientRes['client'])) {
    $error = 'Failed to load client from Hub: ' . ($clientRes['error'] ?? 'Client not found');
    $client = [
        'id' => $clientId,
        'name' => '',
        'website_url' => '',
        'local_dev_url' => '',
        'status' => 'active'
    ];
} else {
    $client = $clientRes['client'];
}
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <title>Edit Client #<?php echo $clientId; ?> | Admin Console</title>
    <?php include __DIR__ . '/../includes/head_inc.php'; ?>
</head>
<body class="bg-surface-bright text-on-surface font-body-md antialiased">
    <!-- Sidebar Navigation -->
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>

    <!-- Top App Bar -->
    <?php include __DIR__ . '/../includes/top_bar.php'; ?>

    <!-- Main Content -->
    <main class="ml-0 lg:ml-[240px] pt-16 min-h-screen">
        <div class="p-lg max-w-[960px] mx-auto space-y-lg">
            <!-- Breadcrumbs / Header -->
            <div class="flex items-center justify-between">
                <div>
                    <div class="flex items-center gap-xs text-xs text-on-surface-variant mb-xs">
                        <a href="clients_overview.php" class="hover:underline flex items-center gap-1">
                            <span class="material-symbols-outlined text-[14px]">arrow_back</span>
                            <span>Clients Overview</span>
                        </a>
                        <span>/</span>
                        <span class="font-bold text-on-surface">Edit Client #<?php echo $clientId; ?></span>
                    </div>
                    <h1 class="font-display-lg text-display-lg text-on-surface">Edit Client Information</h1>
                    <p class="font-body-md text-on-surface-variant">Update registered domains, dashboard paths, and account status.</p>
                </div>
            </div>

            <!-- Notifications -->
            <?php if (!empty($error)): ?>
                <div class="bg-error-container text-on-error-container p-md rounded-lg flex items-center gap-md border border-error/20 animate-in fade-in slide-in-from-top-2">
                    <span class="material-symbols-outlined text-xl">error</span>
                    <span class="font-body-md font-semibold"><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="bg-green-100 text-green-800 p-md rounded-lg flex items-center gap-md border border-green-200 animate-in fade-in slide-in-from-top-2">
                    <span class="material-symbols-outlined text-xl">check_circle</span>
                    <span class="font-body-md font-semibold"><?php echo htmlspecialchars($success); ?></span>
                </div>
            <?php endif; ?>

            <!-- Form Card -->
            <div class="bg-surface-container-lowest border border-surface-variant rounded-xl p-xl shadow-sm space-y-lg">
                <form method="POST" action="" class="space-y-lg">
                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                    <input type="hidden" name="action" value="update_client">
                    <input type="hidden" name="client_id" value="<?php echo $clientId; ?>">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter">
                        <div class="space-y-xs">
                            <label for="name" class="font-data-label text-data-label text-on-surface-variant block uppercase">COMPANY / BUSINESS NAME</label>
                            <input type="text" id="name" name="name" 
                                   class="w-full h-10 px-md bg-surface-container-low border border-surface-variant rounded-lg font-body-sm focus:outline-none focus:ring-1 focus:ring-primary focus:border-primary" 
                                   required value="<?php echo htmlspecialchars($client['name'] ?? ''); ?>" placeholder="e.g. Acme Corporation">
                        </div>

                        <div class="space-y-xs">
                            <label for="status" class="font-data-label text-data-label text-on-surface-variant block uppercase">ACCOUNT STATUS</label>
                            <select id="status" name="status" 
                                    class="w-full h-10 px-md bg-surface-container-low border border-surface-variant rounded-lg font-body-sm focus:outline-none focus:ring-1 focus:ring-primary focus:border-primary">
                                <option value="active" <?php echo ($client['status'] ?? '') === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo ($client['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="space-y-xs">
                        <label for="website_url" class="font-data-label text-data-label text-on-surface-variant block uppercase">CLIENT WEBSITE URL (PRODUCTION ROOT DOMAIN)</label>
                        <input type="url" id="website_url" name="website_url" 
                               class="w-full h-10 px-md bg-surface-container-low border border-surface-variant rounded-lg font-body-sm focus:outline-none focus:ring-1 focus:ring-primary focus:border-primary font-mono text-xs" 
                               required value="<?php echo htmlspecialchars($client['website_url'] ?? ''); ?>" placeholder="https://clientwebsite.com">
                        <p class="text-[11px] text-on-surface-variant">The main website domain used for origin validation and CORS security.</p>
                    </div>

                    <div class="space-y-xs">
                        <label for="local_dev_url" class="font-data-label text-data-label text-on-surface-variant block uppercase">CLIENT DASHBOARD URL (SSO & PLUGIN PATH)</label>
                        <input type="url" id="local_dev_url" name="local_dev_url" 
                               class="w-full h-10 px-md bg-surface-container-low border border-surface-variant rounded-lg font-body-sm focus:outline-none focus:ring-1 focus:ring-primary focus:border-primary font-mono text-xs" 
                               value="<?php echo htmlspecialchars($client['local_dev_url'] ?? ''); ?>" placeholder="https://clientwebsite.com/dashboard or http://localhost/.../dashboard">
                        <p class="text-[11px] text-on-surface-variant">Destination URL where the client plugin is installed. Used for Single Sign-On (SSO) impersonation.</p>
                    </div>

                    <div class="pt-md border-t border-surface-variant flex items-center justify-between">
                        <a href="clients_overview.php" class="px-lg py-sm bg-surface-container-low hover:bg-surface-container-high text-on-surface font-bold rounded-lg text-xs transition-all">
                            Cancel
                        </a>
                        <div class="flex items-center gap-sm">
                            <a href="client_detail.php?sso_client_id=<?php echo $clientId; ?>" 
                               class="px-md py-sm bg-primary/10 hover:bg-primary/20 text-primary font-bold rounded-lg text-xs transition-all flex items-center gap-xs"
                               title="Test SSO Login">
                                <span class="material-symbols-outlined text-[16px]">open_in_new</span>
                                <span>Test SSO Login</span>
                            </a>
                            <button type="submit" class="px-xl py-sm bg-primary text-on-primary font-bold rounded-lg shadow-sm hover:opacity-90 active:scale-95 transition-all text-xs flex items-center gap-xs">
                                <span class="material-symbols-outlined text-sm">save</span>
                                <span>Save Changes</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </main>
</body>
</html>
