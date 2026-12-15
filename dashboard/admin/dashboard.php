<?php
/** Admin Dashboard Landing (Tailwind & Stitch Design System). */
require_once __DIR__ . '/../includes/role_check.php';  // Ensures logged-in staff/admin
require_once __DIR__ . '/../includes/hub_client.php';

$error = '';
$success_msg = '';
$clients = [];

// Handle POST actions (Renewal / Plan extension)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $clientId = isset($_POST['client_id']) ? (int)$_POST['client_id'] : 0;

    if ($clientId > 0) {
        if ($action === 'extend') {
            $hubRes = hubExtendClient($clientId);
            if (!empty($hubRes['success'])) {
                $success_msg = 'Subscription plan extended by 1 year successfully.';
            } else {
                $error = 'Failed to extend subscription: ' . ($hubRes['error'] ?? 'Unknown Error');
            }
        }
    }
}

// Fetch list of clients from the Hub to calculate dashboard metrics
$hubRes = hubListClients();
if (!empty($hubRes['success']) && is_array($hubRes['clients'])) {
    $clients = $hubRes['clients'];
} else {
    $error = 'Failed to load clients list from the Hub: ' . ($hubRes['error'] ?? 'Unknown Connection Error');
}

// Calculations for metrics
$totalConnected = count($clients);
$activeCount = 0;
$expiringCount = 0;
$expiredCount = 0;
$expiringClients = [];

$now = time();
$thirtyDaysFromNow = strtotime('+30 days');

foreach ($clients as $client) {
    $expiryTime = !empty($client['expiry_date']) ? strtotime($client['expiry_date']) : null;
    
    if ($expiryTime === null) {
        $planStatus = 'active';
    } elseif ($expiryTime < $now) {
        $planStatus = 'expired';
    } elseif ($expiryTime <= $thirtyDaysFromNow) {
        $planStatus = 'expiring';
    } else {
        $planStatus = 'active';
    }
    
    if ($planStatus === 'active') {
        $activeCount++;
    } elseif ($planStatus === 'expired') {
        $expiredCount++;
    } elseif ($planStatus === 'expiring') {
        $expiringCount++;
        // Calculate remaining days for expiring list
        $remainingSecs = $expiryTime - $now;
        $client['remaining_days'] = max(0, ceil($remainingSecs / 86400));
        $expiringClients[] = $client;
    }
}

// Sort expiring clients by remaining days ascending
usort($expiringClients, function($a, $b) {
    return $a['remaining_days'] <=> $b['remaining_days'];
});
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <title>Admin Dashboard | Social Hub</title>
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
            <div>
                <h1 class="font-display-lg text-display-lg text-on-surface">Admin Dashboard</h1>
                <p class="font-body-md text-on-surface-variant">Real-time subscription statuses, client counts, and renewal monitoring.</p>
            </div>

            <!-- Notifications -->
            <?php if ($error): ?>
                <div class="bg-error-container text-on-error-container p-md rounded-lg flex items-center gap-md border border-error/20">
                    <span class="material-symbols-outlined text-xl">error</span>
                    <span class="font-body-md font-semibold"><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>
            <?php if ($success_msg): ?>
                <div class="bg-[#E4F6EE] text-[#1F9D6B] p-md rounded-lg flex items-center gap-md border border-green-200">
                    <span class="material-symbols-outlined text-xl">check_circle</span>
                    <span class="font-body-md font-semibold"><?php echo htmlspecialchars($success_msg); ?></span>
                </div>
            <?php endif; ?>

            <!-- Metrics Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-md">
                <!-- Connected Card -->
                <div class="bg-surface-container-lowest border border-surface-variant p-lg rounded-xl shadow-sm flex items-center justify-between">
                    <div class="space-y-xs">
                        <span class="font-data-label text-data-label text-on-surface-variant block uppercase tracking-wider text-[11px]">Total Connected</span>
                        <h2 class="text-3xl font-bold font-display-md text-primary"><?php echo $totalConnected; ?></h2>
                    </div>
                    <div class="w-12 h-12 bg-primary/10 rounded-full flex items-center justify-center text-primary">
                        <span class="material-symbols-outlined text-2xl">sync_alt</span>
                    </div>
                </div>

                <!-- Active Card -->
                <div class="bg-surface-container-lowest border border-surface-variant p-lg rounded-xl shadow-sm flex items-center justify-between">
                    <div class="space-y-xs">
                        <span class="font-data-label text-data-label text-on-surface-variant block uppercase tracking-wider text-[11px]">Active Plans</span>
                        <h2 class="text-3xl font-bold font-display-md text-[#1F9D6B]"><?php echo $activeCount; ?></h2>
                    </div>
                    <div class="w-12 h-12 bg-green-500/10 rounded-full flex items-center justify-center text-[#1F9D6B]">
                        <span class="material-symbols-outlined text-2xl">check_circle</span>
                    </div>
                </div>

                <!-- Expiring Card -->
                <div class="bg-surface-container-lowest border border-surface-variant p-lg rounded-xl shadow-sm flex items-center justify-between">
                    <div class="space-y-xs">
                        <span class="font-data-label text-data-label text-on-surface-variant block uppercase tracking-wider text-[11px]">Expiring Plans</span>
                        <h2 class="text-3xl font-bold font-display-md text-amber-600"><?php echo $expiringCount; ?></h2>
                    </div>
                    <div class="w-12 h-12 bg-amber-500/10 rounded-full flex items-center justify-center text-amber-600">
                        <span class="material-symbols-outlined text-2xl">warning</span>
                    </div>
                </div>

                <!-- Expired Card -->
                <div class="bg-surface-container-lowest border border-surface-variant p-lg rounded-xl shadow-sm flex items-center justify-between">
                    <div class="space-y-xs">
                        <span class="font-data-label text-data-label text-on-surface-variant block uppercase tracking-wider text-[11px]">Expired Plans</span>
                        <h2 class="text-3xl font-bold font-display-md text-error"><?php echo $expiredCount; ?></h2>
                    </div>
                    <div class="w-12 h-12 bg-error/10 rounded-full flex items-center justify-center text-error">
                        <span class="material-symbols-outlined text-2xl">cancel</span>
                    </div>
                </div>
            </div>

            <!-- Expiring Clients Detail Card -->
            <div class="bg-surface-container-lowest border border-surface-variant rounded-xl shadow-sm overflow-hidden p-lg space-y-md">
                <div>
                    <h3 class="font-headline-sm text-headline-sm font-bold text-on-surface">Expiring Clients (Next 30 Days)</h3>
                    <p class="text-on-surface-variant text-xs mt-xs">Clients requiring subscription extension or contact.</p>
                </div>

                <?php if (empty($expiringClients)): ?>
                    <div class="p-xl text-center text-on-surface-variant font-body-md border border-dashed border-surface-variant rounded-lg">
                        <span class="material-symbols-outlined text-3xl text-on-surface-variant/50 block mb-sm">task_alt</span>
                        No clients are currently expiring in the next 30 days.
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-md">
                        <?php foreach ($expiringClients as $client): ?>
                            <div class="bg-surface-container-low border border-surface-variant rounded-xl p-md flex flex-col justify-between space-y-md">
                                <div class="space-y-xs">
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-mono text-on-surface-variant font-medium">#<?php echo $client['id']; ?></span>
                                        <span class="inline-flex items-center px-sm py-[2px] rounded-full text-[10px] font-bold uppercase bg-amber-100 text-amber-800 border border-amber-200">
                                            Expires in <?php echo $client['remaining_days']; ?> days
                                        </span>
                                    </div>
                                    <h4 class="font-headline-xs text-headline-xs font-bold text-on-surface"><?php echo htmlspecialchars($client['name']); ?></h4>
                                    <p class="text-xs text-on-surface-variant">Expiry Date: <span class="font-mono"><?php echo date('Y-m-d', strtotime($client['expiry_date'])); ?></span></p>
                                </div>

                                <div class="pt-sm border-t border-surface-variant flex items-center justify-between gap-sm">
                                    <!-- SSO Action -->
                                    <a href="<?php echo DASHBOARD_BASE_URL; ?>/admin/client_detail.php?sso_client_id=<?php echo $client['id']; ?>" 
                                       class="flex-1 h-9 bg-primary/10 hover:bg-primary/20 text-primary rounded-lg transition-all text-xs flex items-center justify-center gap-xs font-bold" 
                                       title="Login to Client Website (SSO)">
                                        <span class="material-symbols-outlined text-sm">open_in_new</span>
                                        <span>SSO Login</span>
                                    </a>

                                    <!-- Renewal Action -->
                                    <form method="POST" class="flex-1 inline">
                                        <input type="hidden" name="client_id" value="<?php echo $client['id']; ?>">
                                        <input type="hidden" name="action" value="extend">
                                        <button type="submit" 
                                                class="w-full h-9 bg-primary text-on-primary rounded-lg transition-all hover:opacity-90 active:scale-95 text-xs flex items-center justify-center gap-xs font-bold"
                                                title="Renew 1 Year">
                                            <span class="material-symbols-outlined text-sm">autorenew</span>
                                            <span>Renew 1 Yr</span>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>
