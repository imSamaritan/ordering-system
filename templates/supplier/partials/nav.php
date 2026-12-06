<?php
/**
 * Shared Supplier Operations Portal header & tab navigation bar.
 *
 * Expected variables:
 * @var string $basePath
 * @var string $supplierNavMode 'dashboard' | 'invoices' | 'email_reports'
 * @var string $supplierSubtitle Subtitle text shown under the portal heading
 */
$allowedNavModes = ['dashboard', 'invoices', 'email_reports'];
$navMode = in_array($supplierNavMode ?? 'dashboard', $allowedNavModes, true)
    ? (string) ($supplierNavMode ?? 'dashboard')
    : 'dashboard';
$subtitle = $supplierSubtitle
    ?? 'Fulfill incoming orders, track scheduled deliveries, manage buyer accounts, and maintain your fresh produce catalog.';
$activeClasses = 'bg-emerald-800 dark:bg-emerald-600 text-white shadow-xs';
$inactiveClasses = 'text-stone-600 dark:text-stone-400 hover:text-stone-900 dark:hover:text-stone-100';
?>
<!-- Page Header & Tab Switcher -->
<div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
    <div>
        <div class="flex flex-wrap items-center gap-2.5">
            <h1 class="text-xl sm:text-2xl font-bold text-stone-900 dark:text-stone-100 tracking-tight">Supplier Operations Portal</h1>
            <div
                data-live-sync-badge="supplier"
                class="inline-flex items-center gap-1.5 rounded-full border border-stone-200 dark:border-stone-700 bg-white dark:bg-stone-900 px-2.5 py-1 text-[11px] font-semibold text-stone-700 dark:text-stone-300 shadow-2xs"
            >
                <span
                    class="w-2 h-2 rounded-full shrink-0"
                    :class="{
                        'bg-emerald-500 animate-pulse': syncStatus === 'live' || syncStatus === 'syncing',
                        'bg-amber-400': syncStatus === 'paused' || syncStatus === 'idle',
                        'bg-red-500': syncStatus === 'error' || syncStatus === 'stopped'
                    }"
                ></span>
                <span x-text="syncPaused ? 'Auto-sync paused' : (syncStatus === 'error' ? 'Reconnecting...' : 'Live')"></span>
                <span x-show="lastSyncedLabel !== ''" class="text-stone-400 dark:text-stone-500 font-normal" x-text="'· ' + lastSyncedLabel"></span>
                <button
                    type="button"
                    @click="toggleLiveSync()"
                    class="ml-1 text-emerald-700 dark:text-emerald-400 hover:underline cursor-pointer"
                    x-text="syncPaused ? 'Resume' : 'Pause'"
                ></button>
                <button
                    type="button"
                    @click="manualRefresh()"
                    class="ml-0.5 text-stone-500 dark:text-stone-400 hover:text-stone-800 dark:hover:text-stone-200 cursor-pointer"
                    title="Refresh now"
                    aria-label="Refresh dashboard now"
                >&#x21bb;</button>
            </div>
        </div>
        <p class="text-sm text-stone-600 dark:text-stone-400 mt-1">
            <?= htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') ?>
        </p>
    </div>

    <nav aria-label="Supplier Portal Sections" class="grid grid-cols-2 sm:inline-flex sm:flex-wrap w-full sm:w-auto rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-1 shadow-xs sm:self-start gap-1">
        <?php if ($navMode === 'dashboard'): ?>
            <button
                type="button"
                @click="switchTab('orders')"
                data-supplier-tab="orders"
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors cursor-pointer text-center"
                :class="activeTab === 'orders' ? '<?= $activeClasses ?>' : '<?= $inactiveClasses ?>'"
            >
                Orders Queue
            </button>
            <a
                href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/supplier/orders/invoices"
                data-supplier-tab="invoices"
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors text-center <?= $inactiveClasses ?>"
            >
                Orders Invoices
            </a>
            <button
                type="button"
                @click="switchTab('companies')"
                data-supplier-tab="companies"
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors cursor-pointer text-center"
                :class="activeTab === 'companies' ? '<?= $activeClasses ?>' : '<?= $inactiveClasses ?>'"
            >
                Companies &amp; Orders
            </button>
            <button
                type="button"
                @click="switchTab('insights')"
                data-supplier-tab="insights"
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors cursor-pointer text-center"
                :class="activeTab === 'insights' ? '<?= $activeClasses ?>' : '<?= $inactiveClasses ?>'"
            >
                Insights
            </button>
            <button
                type="button"
                @click="switchTab('inventory')"
                data-supplier-tab="inventory"
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors cursor-pointer text-center"
                :class="activeTab === 'inventory' ? '<?= $activeClasses ?>' : '<?= $inactiveClasses ?>'"
            >
                Inventory &amp; Pricing
            </button>
            <a
                href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/supplier/email-reports"
                data-supplier-tab="email-reports"
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors text-center <?= $inactiveClasses ?>"
            >
                Email Reports
            </a>
            <button
                type="button"
                @click="switchTab('profile')"
                data-supplier-tab="profile"
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors cursor-pointer text-center"
                :class="activeTab === 'profile' ? '<?= $activeClasses ?>' : '<?= $inactiveClasses ?>'"
            >
                Profile &amp; Settings
            </button>
        <?php else: ?>
            <a
                href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/supplier"
                data-supplier-tab="orders"
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors text-center <?= $inactiveClasses ?>"
            >
                Orders Queue
            </a>
            <a
                href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/supplier/orders/invoices"
                data-supplier-tab="invoices"
                <?= $navMode === 'invoices' ? 'aria-current="page"' : '' ?>
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors text-center <?= $navMode === 'invoices' ? $activeClasses : $inactiveClasses ?>"
            >
                Orders Invoices
            </a>
            <a
                href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/supplier?tab=companies"
                data-supplier-tab="companies"
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors text-center <?= $inactiveClasses ?>"
            >
                Companies &amp; Orders
            </a>
            <a
                href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/supplier?tab=insights"
                data-supplier-tab="insights"
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors text-center <?= $inactiveClasses ?>"
            >
                Insights
            </a>
            <a
                href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/supplier/inventory"
                data-supplier-tab="inventory"
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors text-center <?= $inactiveClasses ?>"
            >
                Inventory &amp; Pricing
            </a>
            <a
                href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/supplier/email-reports"
                data-supplier-tab="email-reports"
                <?= $navMode === 'email_reports' ? 'aria-current="page"' : '' ?>
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors text-center <?= $navMode === 'email_reports' ? $activeClasses : $inactiveClasses ?>"
            >
                Email Reports
            </a>
            <a
                href="<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/supplier?tab=profile"
                data-supplier-tab="profile"
                class="px-2.5 sm:px-3.5 py-2 rounded-lg text-xs sm:text-sm font-semibold transition-colors text-center <?= $inactiveClasses ?>"
            >
                Profile &amp; Settings
            </a>
        <?php endif; ?>
    </nav>
</div>
