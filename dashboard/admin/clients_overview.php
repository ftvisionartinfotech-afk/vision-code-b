<?php
/** Admin Clients Overview (Tailwind & Stitch Design System). */
require_once __DIR__ . '/../includes/role_check.php';  // Ensures logged-in staff/admin
require_once __DIR__ . '/../includes/hub_client.php';

$error = '';
$success_msg = '';
$clients = [];

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!verifyCsrfToken($csrfToken)) {
        $error = 'Security check failed: Invalid or missing CSRF token. Action rejected.';
    } else {
        $action = $_POST['action'] ?? '';
        $clientId = isset($_POST['client_id']) ? (int)$_POST['client_id'] : 0;

        if ($clientId > 0) {
            if ($action === 'delete') {
                $hubRes = hubDeleteClient($clientId);
                if (!empty($hubRes['success'])) {
                    // Also purge all dashboard DB records belonging to this client
                    try {
                        $pdo = require __DIR__ . '/../db/connection.php';

                        // Delete client user accounts (login records)
                        $stmt = $pdo->prepare("DELETE FROM users WHERE client_id = :cid");
                        $stmt->execute(['cid' => $clientId]);

                        // Delete Hub API key mapping
                        $stmt = $pdo->prepare("DELETE FROM client_hub_keys WHERE client_id = :cid");
                        $stmt->execute(['cid' => $clientId]);

                        // Delete any cached posts for this client
                        $stmt = $pdo->prepare("DELETE FROM posts_cache WHERE client_id = :cid");
                        $stmt->execute(['cid' => $clientId]);

                        // Delete any pending password resets for orphaned users
                        $pdo->prepare("
                            DELETE pr FROM password_resets pr
                            LEFT JOIN users u ON u.id = pr.user_id
                            WHERE u.id IS NULL
                        ")->execute();

                    } catch (Exception $e) {
                        error_log('[clients_overview] Dashboard DB cleanup error after delete: ' . $e->getMessage());
                    }
                    $success_msg = 'Client account and all associated data deleted successfully.';
                } else {
                    $error = 'Failed to delete client from Hub: ' . ($hubRes['error'] ?? 'Unknown Error');
                }
            } elseif ($action === 'extend') {
                $hubRes = hubExtendClient($clientId);
                if (!empty($hubRes['success'])) {
                    $success_msg = 'Subscription plan extended by 1 year successfully.';
                } else {
                    $error = 'Failed to extend subscription: ' . ($hubRes['error'] ?? 'Unknown Error');
                }
            } elseif ($action === 'resend_setup') {
                $hubRes = hubResendClientSetupLink($clientId);
                if (!empty($hubRes['success'])) {
                    $setupLinkStr = !empty($hubRes['setup_link']) ? ' Link: ' . $hubRes['setup_link'] : '';
                    $success_msg = 'Password setup link generated and dispatched to client successfully.' . $setupLinkStr;
                } else {
                    $error = 'Failed to generate setup link: ' . ($hubRes['error'] ?? 'Unknown Error');
                }
            } elseif ($action === 'status') {
                $newStatus = $_POST['status'] ?? '';
                if (in_array($newStatus, ['active', 'inactive'], true)) {
                    $hubRes = hubToggleClientStatus($clientId, $newStatus);
                    if (!empty($hubRes['success'])) {
                        $success_msg = 'Client status updated to ' . $newStatus . ' successfully.';
                    } else {
                        $error = 'Failed to update client status: ' . ($hubRes['error'] ?? 'Unknown Error');
                    }
                }
            }
        }
    }
}

    // Fetch list of clients from the Hub
    $hubRes = hubListClients();
    if (!empty($hubRes['success']) && is_array($hubRes['clients'])) {
        $clients = $hubRes['clients'];
    } else {
    $error = 'Failed to load clients list from the Hub: ' . ($hubRes['error'] ?? 'Unknown Connection Error');
}

// Retrieve search query and status filter
$searchQuery = isset($_GET['search']) ? trim($_GET['search']) : '';
$filterStatus = isset($_GET['filter']) ? trim($_GET['filter']) : 'all';

// Process client statuses and populate plan status
$now = time();
$thirtyDaysFromNow = strtotime('+30 days');

$processedClients = [];
if (!empty($clients) && is_array($clients)) {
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
        
        $client['plan_status'] = $planStatus;
        $processedClients[] = $client;
    }
}
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <title>Client Accounts | Social Hub</title>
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
                    <h1 class="font-display-lg text-display-lg text-on-surface">Client Accounts</h1>
                    <p class="font-body-md text-on-surface-variant">Overview of all agency onboarded client profiles.</p>
                </div>
                <a href="<?php echo DASHBOARD_BASE_URL; ?>/auth/register_client.php" 
                   class="flex items-center gap-xs px-md py-sm bg-primary text-on-primary rounded-lg font-body-sm font-bold hover:opacity-90 active:scale-95 transition-all shadow-sm">
                    <span class="material-symbols-outlined text-sm">add</span>
                    <span>Onboard New Client</span>
                </a>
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

            <!-- Search & Filters -->
            <div class="flex flex-col md:flex-row gap-md items-center justify-between bg-surface-container-lowest border border-surface-variant p-md rounded-xl shadow-xs">
                <form onsubmit="return false;" class="w-full md:w-96 flex items-center relative">
                    <span class="material-symbols-outlined absolute left-sm text-on-surface-variant text-md">search</span>
                    <input type="text" id="search-input" value="<?php echo htmlspecialchars($searchQuery); ?>" 
                           placeholder="Search client name or ID..." 
                           class="w-full h-10 pl-10 pr-md bg-surface-container-low border border-surface-variant rounded-lg font-body-sm focus:outline-none focus:ring-1 focus:ring-primary focus:border-primary">
                </form>
                
                <div class="flex items-center gap-xs overflow-x-auto w-full md:w-auto">
                    <?php
                    $filterOptions = [
                        'all' => 'All Clients',
                        'active' => 'Active',
                        'inactive' => 'Inactive',
                        'expiring' => 'Expiring Soon',
                        'expired' => 'Expired'
                    ];
                    foreach ($filterOptions as $val => $label):
                        $isActive = ($filterStatus === $val);
                        $btnClass = $isActive 
                            ? 'bg-primary text-on-primary font-bold shadow-xs' 
                            : 'bg-surface-container-low hover:bg-surface-container-high text-on-surface-variant hover:text-on-surface';
                    ?>
                        <button type="button" data-filter-btn="<?php echo $val; ?>" onclick="setFilter('<?php echo $val; ?>')"
                                class="px-md h-10 flex items-center justify-center rounded-lg font-body-sm transition-all whitespace-nowrap active:scale-95 <?php echo $btnClass; ?>">
                            <?php echo $label; ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Table Card -->
            <div class="bg-surface-container-lowest border border-surface-variant rounded-xl shadow-sm overflow-hidden">
                <?php if (empty($clients)): ?>
                    <div class="p-xl text-center text-on-surface-variant font-body-md">
                        No client profiles found. Start by onboarding your first client account.
                    </div>
                <?php else: ?>
                    <!-- Hidden when no results found via JS -->
                    <div id="table-card-container" class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-surface-container-low border-b border-surface-variant">
                                    <th class="px-lg py-md font-data-label text-data-label text-on-surface-variant uppercase tracking-wider w-[100px]">CLIENT ID</th>
                                    <th class="px-lg py-md font-data-label text-data-label text-on-surface-variant uppercase tracking-wider min-w-[200px]">COMPANY NAME</th>
                                    <th class="px-lg py-md font-data-label text-data-label text-on-surface-variant uppercase tracking-wider w-[110px]">STATUS</th>
                                    <th class="px-lg py-md font-data-label text-data-label text-on-surface-variant uppercase tracking-wider w-[130px]">EXPIRY DATE</th>
                                    <th class="px-lg py-md font-data-label text-data-label text-on-surface-variant uppercase tracking-wider text-right w-[200px]">ACTIONS</th>
                                </tr>
                            </thead>
                            <tbody id="clients-table-body" class="divide-y divide-surface-variant">
                                <?php foreach ($processedClients as $client): ?>
                                    <tr class="group hover:bg-secondary-container/10 transition-colors" 
                                        data-client-name="<?php echo htmlspecialchars($client['name']); ?>" 
                                        data-client-id="<?php echo (int)$client['id']; ?>" 
                                        data-plan-status="<?php echo $client['plan_status']; ?>"
                                        data-account-status="<?php echo htmlspecialchars($client['status'] ?? 'active'); ?>">
                                        <td class="px-lg py-md font-data-label text-data-label text-on-surface-variant">
                                            #<?php echo (int) $client['id']; ?>
                                        </td>
                                        <td class="px-lg py-md font-body-md text-on-surface font-bold">
                                            <?php echo htmlspecialchars($client['name']); ?>
                                        </td>
                                        <td class="px-lg py-md">
                                            <?php if (strtolower(trim($client['status'] ?? 'active')) === 'inactive'): ?>
                                                <span class="inline-flex items-center px-sm py-[2px] rounded-full text-[10px] font-bold uppercase bg-surface-container-high text-on-surface-variant border border-surface-variant">Inactive</span>
                                            <?php elseif ($client['plan_status'] === 'active'): ?>
                                                <span class="inline-flex items-center px-sm py-[2px] rounded-full text-[10px] font-bold uppercase bg-[#E4F6EE] text-[#1F9D6B] border border-green-200">Active</span>
                                            <?php elseif ($client['plan_status'] === 'expiring'): ?>
                                                <span class="inline-flex items-center px-sm py-[2px] rounded-full text-[10px] font-bold uppercase bg-amber-100 text-amber-800 border border-amber-200">Expiring Soon</span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center px-sm py-[2px] rounded-full text-[10px] font-bold uppercase bg-error-container text-error border border-error/20">Expired</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-lg py-md font-data-label text-data-label text-on-surface-variant">
                                            <?php echo !empty($client['expiry_date']) ? date('Y-m-d', strtotime($client['expiry_date'])) : 'n/a'; ?>
                                        </td>
                                        <td class="px-lg py-md text-right">
                                            <div class="flex items-center justify-end gap-sm flex-wrap">
                                                 
                                                 <a href="<?php echo DASHBOARD_BASE_URL; ?>/admin/client_detail.php?sso_client_id=<?php echo $client['id']; ?>" 
                                                    class="w-8 h-8 bg-primary/10 hover:bg-primary/20 text-primary rounded-lg transition-all inline-flex items-center justify-center" 
                                                    title="Login to Client Website (SSO)">
                                                     <span class="material-symbols-outlined text-[18px]">open_in_new</span>
                                                 </a>

                                                 <a href="<?php echo DASHBOARD_BASE_URL; ?>/admin/client_edit.php?client_id=<?php echo $client['id']; ?>" 
                                                     class="w-8 h-8 bg-surface-container-high hover:bg-surface-variant text-on-surface rounded-lg transition-all inline-flex items-center justify-center" 
                                                     title="Edit Client Information">
                                                     <span class="material-symbols-outlined text-[18px]">edit</span>
                                                 </a>
                                                
                                                <?php if ($client['plan_status'] === 'expiring' || $client['plan_status'] === 'expired'): ?>
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                                                        <input type="hidden" name="client_id" value="<?php echo $client['id']; ?>">
                                                        <input type="hidden" name="action" value="extend">
                                                        <button type="submit" class="w-8 h-8 bg-primary/10 hover:bg-primary/20 text-primary rounded-lg transition-all inline-flex items-center justify-center" title="Continue Plan (Renew 1 Year)">
                                                            <span class="material-symbols-outlined text-[18px]">autorenew</span>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <form method="POST" class="inline" onsubmit="return confirm('Resend password setup link to this client?');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                                                    <input type="hidden" name="client_id" value="<?php echo $client['id']; ?>">
                                                    <input type="hidden" name="action" value="resend_setup">
                                                    <button type="submit" class="w-8 h-8 bg-amber-500/10 hover:bg-amber-500/20 text-amber-600 rounded-lg transition-all inline-flex items-center justify-center" title="Resend Password Setup Link">
                                                        <span class="material-symbols-outlined text-[18px]">lock_reset</span>
                                                    </button>
                                                </form>

                                                <form method="POST" class="inline" onsubmit="return confirm('Are you sure you want to permanently delete this client and all associated data? This action CANNOT be undone.');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>">
                                                    <input type="hidden" name="client_id" value="<?php echo $client['id']; ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <button type="submit" class="w-8 h-8 bg-error-container hover:bg-error-container-high text-error rounded-lg transition-all inline-flex items-center justify-center" title="Delete Client Account">
                                                        <span class="material-symbols-outlined text-[18px]">delete</span>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <!-- Visible when no results match search/filter -->
                    <div id="no-results-msg" class="p-xl text-center text-on-surface-variant font-body-md hidden">
                        No clients match your search query or status filter.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script>
    let currentFilter = '<?php echo $filterStatus; ?>';

    function setFilter(filterVal) {
        currentFilter = filterVal;
        
        // Update active classes on filter buttons dynamically
        const buttons = document.querySelectorAll('[data-filter-btn]');
        buttons.forEach(btn => {
            const val = btn.getAttribute('data-filter-btn');
            if (val === filterVal) {
                btn.className = 'px-md h-10 flex items-center justify-center rounded-lg font-body-sm transition-all whitespace-nowrap active:scale-95 bg-primary text-on-primary font-bold shadow-xs';
            } else {
                btn.className = 'px-md h-10 flex items-center justify-center rounded-lg font-body-sm transition-all whitespace-nowrap active:scale-95 bg-surface-container-low hover:bg-surface-container-high text-on-surface-variant hover:text-on-surface';
            }
        });

        // Update query string in the browser URL smoothly without reloading
        const url = new URL(window.location);
        if (filterVal === 'all') {
            url.searchParams.delete('filter');
        } else {
            url.searchParams.set('filter', filterVal);
        }
        window.history.replaceState({}, '', url);
        
        filterClients();
    }

    function filterClients() {
        const searchInput = document.getElementById('search-input');
        if (!searchInput) return;

        const query = searchInput.value.toLowerCase().trim();
        const rows = document.querySelectorAll('#clients-table-body tr');
        let visibleCount = 0;
        
        rows.forEach(row => {
            const name = row.getAttribute('data-client-name').toLowerCase();
            const id = row.getAttribute('data-client-id');
            const planStatus = row.getAttribute('data-plan-status');
            const accountStatus = row.getAttribute('data-account-status');
            
            const matchesSearch = query === '' || name.includes(query) || id.includes(query);
            const matchesStatus = currentFilter === 'all' 
                || (currentFilter === 'inactive' ? (accountStatus || '').toLowerCase().trim() === 'inactive' : (currentFilter === 'active' ? (accountStatus || '').toLowerCase().trim() === 'active' : planStatus === currentFilter));
            
            if (matchesSearch && matchesStatus) {
                row.classList.remove('hidden');
                visibleCount++;
            } else {
                row.classList.add('hidden');
            }
        });
        
        // Toggle table / no-results message
        const tableContainer = document.getElementById('table-card-container');
        const noResultsMsg = document.getElementById('no-results-msg');
        
        if (visibleCount === 0) {
            if (tableContainer) tableContainer.classList.add('hidden');
            if (noResultsMsg) noResultsMsg.classList.remove('hidden');
        } else {
            if (tableContainer) tableContainer.classList.remove('hidden');
            if (noResultsMsg) noResultsMsg.classList.add('hidden');
        }
    }

    // Bind real-time input event typing
    document.addEventListener('DOMContentLoaded', () => {
        const searchInput = document.getElementById('search-input');
        if (searchInput) {
            searchInput.addEventListener('input', () => {
                const url = new URL(window.location);
                const query = searchInput.value.trim();
                if (query === '') {
                    url.searchParams.delete('search');
                } else {
                    url.searchParams.set('search', query);
                }
                window.history.replaceState({}, '', url);

                filterClients();
            });
        }
        
        // Initial run to apply any starting query parameters
        filterClients();
    });
    </script>
</body>
</html>
