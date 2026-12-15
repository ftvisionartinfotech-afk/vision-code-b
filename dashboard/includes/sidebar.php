<?php
/** Shared Sidebar Layout (Central Agency Command Center). */
require_once __DIR__ . '/session_check.php';

$current_script = basename($_SERVER['SCRIPT_NAME']);
$isAdminSection = strpos($_SERVER['SCRIPT_NAME'], '/admin/') !== false;

function getLinkClass($pageName, $currentScript, $isAdminSec = false, $checkAdmin = false)
{
    $isActive = ($currentScript === $pageName);
    return $isActive
        ? 'bg-secondary-container text-on-secondary-container font-bold scale-95 shadow-xs'
        : 'text-on-surface-variant hover:bg-surface-container-high hover:text-on-surface';
}
?>
<div id="sidebar-backdrop" class="fixed inset-0 bg-black/50 z-40 hidden lg:hidden" onclick="toggleMobileSidebar()"></div>

<aside id="sidebar-container" class="w-[240px] h-screen fixed left-0 top-0 bg-surface-container-lowest border-r border-surface-variant flex flex-col py-lg px-md z-50 transform -translate-x-full lg:translate-x-0 transition-transform duration-300 ease-in-out">
    <!-- Brand / Logo -->
    <div class="mb-xl px-sm flex items-center justify-between">
        <img src="../assets/vision_code_b1_white.webp" alt="Logo" class="max-h-8">
        <button onclick="toggleMobileSidebar()" class="lg:hidden p-xs text-on-surface-variant hover:bg-surface-container-high rounded-lg flex items-center justify-center">
            <span class="material-symbols-outlined">close</span>
        </button>
    </div>

    <!-- Admin Navigation Links -->
    <nav class="flex-grow space-y-1 overflow-y-auto pr-xs">
        <div class="pt-xs mb-sm">
            <span class="font-data-label text-data-label text-on-surface-variant/70 block px-sm py-xs uppercase tracking-wider text-[11px]">Agency Console</span>
        </div>

        <!-- Client Accounts Overview -->
        <a class="flex items-center gap-3 px-sm py-2 rounded-lg transition-all duration-200 <?php echo getLinkClass('clients_overview.php', $current_script); ?>" 
           href="<?php echo DASHBOARD_BASE_URL; ?>/admin/clients_overview.php">
            <span class="material-symbols-outlined text-xl">group</span>
            <span class="font-body-md text-body-md">Client Accounts</span>
        </a>

        <!-- Admin Overview Dashboard -->
        <a class="flex items-center gap-3 px-sm py-2 rounded-lg transition-all duration-200 <?php echo getLinkClass('dashboard.php', $current_script); ?>" 
           href="<?php echo DASHBOARD_BASE_URL; ?>/admin/dashboard.php">
            <span class="material-symbols-outlined text-xl">dashboard</span>
            <span class="font-body-md text-body-md">Admin Dashboard</span>
        </a>

        <!-- System Health & Platform Status -->
        <a class="flex items-center gap-3 px-sm py-2 rounded-lg transition-all duration-200 <?php echo getLinkClass('system_health.php', $current_script); ?>" 
           href="<?php echo DASHBOARD_BASE_URL; ?>/admin/system_health.php">
            <span class="material-symbols-outlined text-xl">health_metrics</span>
            <span class="font-body-md text-body-md">System Status</span>
        </a>

        <!-- Queue & Scheduler Monitoring -->
        <a class="flex items-center gap-3 px-sm py-2 rounded-lg transition-all duration-200 <?php echo getLinkClass('scheduler_monitoring.php', $current_script); ?>" 
           href="<?php echo DASHBOARD_BASE_URL; ?>/admin/scheduler_monitoring.php">
            <span class="material-symbols-outlined text-xl">schedule</span>
            <span class="font-body-md text-body-md">Queue Monitoring</span>
        </a>

        <!-- Storage Cleanup -->
        <a class="flex items-center gap-3 px-sm py-2 rounded-lg transition-all duration-200 <?php echo getLinkClass('cleanup_storage.php', $current_script); ?>" 
           href="<?php echo DASHBOARD_BASE_URL; ?>/admin/cleanup_storage.php">
            <span class="material-symbols-outlined text-xl">cleaning_services</span>
            <span class="font-body-md text-body-md">Storage Cleanup</span>
        </a>
    </nav>

    <!-- Bottom Footer (User Identity & Log Out) -->
    <div class="mt-auto border-t border-surface-variant/50 pt-md space-y-md">
        <div class="flex flex-col px-sm gap-xs">
            <span class="font-body-md font-bold text-on-surface">
                <?php echo $user_role === 'admin' ? 'Administrator' : 'Staff Admin'; ?>
            </span>
            <span class="font-data-label text-data-label text-on-surface-variant/70 overflow-hidden text-ellipsis whitespace-nowrap max-w-[200px]">
                Account #<?php echo $user_id; ?>
            </span>
        </div>
        <a class="w-full flex items-center justify-center gap-sm bg-primary text-on-primary py-sm rounded-lg font-bold hover:opacity-90 transition-all active:scale-95" 
           href="<?php echo DASHBOARD_BASE_URL; ?>/auth/logout.php">
            <span class="material-symbols-outlined" data-icon="logout">logout</span>
            <span>Log Out</span>
        </a>
    </div>
</aside>

<script>
function toggleMobileSidebar() {
    const sidebar = document.getElementById('sidebar-container');
    const backdrop = document.getElementById('sidebar-backdrop');
    if (sidebar && backdrop) {
        const isHidden = sidebar.classList.contains('-translate-x-full');
        if (isHidden) {
            sidebar.classList.remove('-translate-x-full');
            backdrop.classList.remove('hidden');
        } else {
            sidebar.classList.add('-translate-x-full');
            backdrop.classList.add('hidden');
        }
    }
}
</script>
