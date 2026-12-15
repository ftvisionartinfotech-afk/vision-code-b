<?php
/**
 * Shared Top App Bar (Tailwind & Stitch Design System).
 */
require_once __DIR__ . '/session_check.php';
require_once __DIR__ . '/hub_client.php';

$topBarClientName = 'Workspace';
if (isset($client_id) && $client_id !== null) {
    if (!isset($_SESSION['client_name'])) {
        $clientRes = hubGetClient($client_id);
        if (!empty($clientRes['success']) && !empty($clientRes['client']['name'])) {
            $_SESSION['client_name'] = $clientRes['client']['name'];
        }
    }
    $topBarClientName = $_SESSION['client_name'] ?? 'Client #' . $client_id;
}
?>
<header class="h-16 fixed top-0 right-0 left-0 lg:left-[240px] bg-surface-container-lowest border-b border-surface-variant flex justify-between items-center px-md md:px-lg z-40">
    <!-- Left: Client Context -->
    <div class="flex items-center gap-md">
        <!-- Hamburger Menu Button -->
        <button type="button" onclick="toggleMobileSidebar()" class="lg:hidden p-xs text-on-surface-variant hover:bg-surface-container-high rounded-lg flex items-center justify-center" title="Open Menu">
            <span class="material-symbols-outlined text-2xl">menu</span>
        </button>

        <div class="flex items-center gap-sm">
            <span class="text-on-surface-variant font-body-sm hidden sm:inline">Account:</span>
            <div class="flex items-center gap-sm px-sm py-xs bg-surface-container-low border border-surface-variant rounded-lg cursor-pointer hover:bg-surface-container-high transition-colors">
                <span class="font-headline-sm text-headline-sm text-primary text-sm sm:text-base whitespace-nowrap"><?php echo htmlspecialchars($topBarClientName); ?></span>
            </div>
        </div>
        
        <?php if (isset($_SESSION['sso_return_url']) || (isset($_SESSION['access_mode']) && $_SESSION['access_mode'] === 'admin_impersonation')): ?>
            <a href="<?php echo DASHBOARD_BASE_URL; ?>/auth/sso_logout.php" class="inline-flex items-center gap-1.5 px-sm py-1.5 bg-primary/10 hover:bg-primary/20 border border-primary/30 rounded-lg text-primary text-xs font-bold transition-all">
                <span class="material-symbols-outlined text-[16px]">arrow_back</span>
                <span>Return to Dashboard</span>
            </a>
        <?php endif; ?>
    </div>

    <!-- Right: Search & Actions -->
    <div class="flex items-center gap-xl">
       
    </div>
</header>
