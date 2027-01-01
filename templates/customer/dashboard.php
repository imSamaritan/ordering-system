<?php
/**
 * @var string $basePath
 */
$base = $basePath ?? '';
?>
<div x-data="customerDashboardPage" @open-email-reports-tab.window="setTab('email-reports')" @open-saved-lists-tab.window="setTab('templates')" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-8 space-y-5 sm:space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl sm:text-2xl font-bold text-stone-900 dark:text-stone-100 tracking-tight">Customer Order Dashboard</h1>
                <div
                    data-live-sync-badge="customer"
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
                        aria-label="Refresh orders now"
                    >&#x21bb;</button>
                </div>
            </div>
            <p class="text-sm text-stone-600 dark:text-stone-400 mt-1">
                Track your fresh produce orders, calculate total spend across selected invoices, and export PDF statements.
            </p>
        </div>

        <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2.5">
            <a
                href="<?= htmlspecialchars($base . '/api/v1/customer/reports/pdf', ENT_QUOTES, 'UTF-8') ?>"
                :href="statementPdfUrl('statement')"
                target="_blank"
                rel="noopener"
                class="inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-4 py-2.5 sm:py-2 text-sm font-semibold shadow-sm transition-colors"
            >
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <span>PDF Statement (Delivered &amp; Declined)</span>
            </a>

            <a
                x-show="selectedCount > 0"
                href="<?= htmlspecialchars($base . '/api/v1/customer/reports/pdf', ENT_QUOTES, 'UTF-8') ?>"
                :href="statementPdfUrl('selected')"
                target="_blank"
                rel="noopener"
                class="inline-flex items-center justify-center gap-2 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-50 dark:hover:bg-stone-800 text-stone-800 dark:text-stone-200 px-3.5 py-2.5 sm:py-2 text-sm font-medium shadow-sm transition-colors"
            >
                <span>PDF Selected (<span x-text="selectedCount"></span>)</span>
            </a>

            <a
                href="<?= htmlspecialchars($base . '/api/v1/customer/reports/csv', ENT_QUOTES, 'UTF-8') ?>"
                :href="statementCsvUrl('summary', 'filtered')"
                data-export-csv="summary"
                class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-50 dark:hover:bg-stone-800 text-stone-800 dark:text-stone-200 px-3.5 py-2.5 sm:py-2 text-sm font-medium shadow-sm transition-colors"
            >
                <svg class="w-4 h-4 shrink-0 text-emerald-700 dark:text-emerald-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span>Export CSV</span>
            </a>

            <a
                href="<?= htmlspecialchars($base . '/api/v1/customer/reports/csv', ENT_QUOTES, 'UTF-8') ?>"
                :href="statementCsvUrl('items', 'filtered')"
                data-export-csv="items"
                class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-50 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3.5 py-2.5 sm:py-2 text-sm font-medium shadow-sm transition-colors"
                title="Download line-item CSV breakdown for active filters"
            >
                <span>CSV (Line Items)</span>
            </a>

            <a
                href="<?= htmlspecialchars($base . '/', ENT_QUOTES, 'UTF-8') ?>"
                class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3.5 py-2.5 sm:py-2 text-sm font-medium transition-colors"
            >
                <span>+ New Order</span>
            </a>
        </div>
    </div>

    <!-- Dashboard Section Tabs -->
    <div class="border-b border-stone-200 dark:border-stone-800 flex items-center gap-2 overflow-x-auto" role="tablist" aria-label="Dashboard sections">
        <button
            type="button"
            role="tab"
            :aria-selected="(activeTab === 'orders').toString()"
            @click="setTab('orders')"
            data-dashboard-tab="orders"
            :class="activeTab === 'orders'
                ? 'border-emerald-700 dark:border-emerald-400 text-emerald-900 dark:text-emerald-300'
                : 'border-transparent text-stone-500 dark:text-stone-400 hover:text-stone-800 dark:hover:text-stone-200'"
            class="inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-semibold whitespace-nowrap transition-colors cursor-pointer"
        >
            <span>Order History</span>
            <span
                class="inline-flex items-center justify-center rounded-full px-2 py-0.5 text-[11px] font-bold"
                :class="activeTab === 'orders'
                    ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/80 dark:text-emerald-300'
                    : 'bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-400'"
                x-text="pagination.total"
            ></span>
        </button>

        <button
            type="button"
            role="tab"
            :aria-selected="(activeTab === 'templates').toString()"
            @click="setTab('templates')"
            data-dashboard-tab="templates"
            :class="activeTab === 'templates'
                ? 'border-emerald-700 dark:border-emerald-400 text-emerald-900 dark:text-emerald-300'
                : 'border-transparent text-stone-500 dark:text-stone-400 hover:text-stone-800 dark:hover:text-stone-200'"
            class="inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-semibold whitespace-nowrap transition-colors cursor-pointer"
        >
            <span>Saved Lists</span>
            <span
                class="inline-flex items-center justify-center rounded-full px-2 py-0.5 text-[11px] font-bold"
                :class="activeTab === 'templates'
                    ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/80 dark:text-emerald-300'
                    : 'bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-400'"
                x-text="templates.length"
            ></span>
        </button>

        <button
            type="button"
            role="tab"
            :aria-selected="(activeTab === 'insights').toString()"
            @click="setTab('insights')"
            data-dashboard-tab="insights"
            :class="activeTab === 'insights'
                ? 'border-emerald-700 dark:border-emerald-400 text-emerald-900 dark:text-emerald-300'
                : 'border-transparent text-stone-500 dark:text-stone-400 hover:text-stone-800 dark:hover:text-stone-200'"
            class="inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-semibold whitespace-nowrap transition-colors cursor-pointer"
        >
            <span>Insights</span>
        </button>

        <button
            type="button"
            role="tab"
            :aria-selected="(activeTab === 'email-reports').toString()"
            @click="setTab('email-reports')"
            data-dashboard-tab="email-reports"
            :class="activeTab === 'email-reports'
                ? 'border-emerald-700 dark:border-emerald-400 text-emerald-900 dark:text-emerald-300'
                : 'border-transparent text-stone-500 dark:text-stone-400 hover:text-stone-800 dark:hover:text-stone-200'"
            class="inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-semibold whitespace-nowrap transition-colors cursor-pointer"
        >
            <span>Email Reports</span>
        </button>

        <button
            type="button"
            role="tab"
            :aria-selected="(activeTab === 'profile').toString()"
            @click="setTab('profile')"
            data-dashboard-tab="profile"
            :class="activeTab === 'profile'
                ? 'border-emerald-700 dark:border-emerald-400 text-emerald-900 dark:text-emerald-300'
                : 'border-transparent text-stone-500 dark:text-stone-400 hover:text-stone-800 dark:hover:text-stone-200'"
            class="inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-semibold whitespace-nowrap transition-colors cursor-pointer"
        >
            <span>Profile &amp; Settings</span>
        </button>
    </div>

    <!-- Orders Tab Panel -->
    <div x-show="activeTab === 'orders'" class="space-y-5 sm:space-y-6">
    <!-- Summary Metric Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="rounded-xl border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/80 dark:bg-emerald-950/40 p-4 sm:p-5 shadow-xs">
            <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-emerald-800 dark:text-emerald-300">Total Spend (Selected)</div>
            <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-emerald-950 dark:text-emerald-100 truncate" x-text="formatPrice(selectedTotalSpend)"></div>
            <div class="mt-1 text-[11px] sm:text-xs text-emerald-700 dark:text-emerald-400">
                <span x-text="selectedCount"></span> of <span x-text="orders.length"></span> on this page<span x-show="pagination.total > orders.length" x-text="' (' + pagination.total + ' matched)'"></span>
            </div>
        </div>

        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
            <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Delivered Spend</div>
            <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100 truncate" x-text="formatPrice(summary.delivered_spend)"></div>
            <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">
                <span x-text="summary.delivered_count"></span> completed order(s)
            </div>
        </div>

        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
            <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Declined Orders</div>
            <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-red-700 dark:text-red-400 truncate" x-text="formatPrice(summary.declined_total)"></div>
            <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">
                <span x-text="summary.declined_count"></span> declined order(s)
            </div>
        </div>

        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
            <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Open Orders</div>
            <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100" x-text="activePipelineCount"></div>
            <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400 leading-relaxed">
                Pending: <span x-text="summary.pending_count"></span> &middot;
                Received: <span x-text="summary.received_count"></span> &middot;
                Picking: <span x-text="summary.in_progress_count"></span> &middot;
                Shipping: <span x-text="summary.shipping_count"></span>
            </div>
        </div>
    </div>

    <!-- Filters Form -->
    <form
        @submit.prevent="applyFilters()"
        class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs space-y-4"
    >
        <!-- Quick Status Pills & Date Presets -->
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter orders by status">
                <span class="text-xs font-semibold text-stone-500 dark:text-stone-400 mr-1">Status:</span>
                <template x-for="pill in statusPills" :key="pill.id">
                    <button
                        type="button"
                        @click="selectStatusFilter(pill.id)"
                        :data-status-pill="pill.id"
                        :aria-pressed="(statusFilter === pill.id).toString()"
                        :class="statusPillClass(pill.id)"
                        class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        <span x-text="pill.label"></span>
                        <span
                            class="inline-flex items-center justify-center min-w-[1.25rem] px-1.5 py-0.2 rounded-full text-[11px]"
                            :class="statusFilter === pill.id
                                ? 'bg-white/20 text-white'
                                : 'bg-stone-200/80 dark:bg-stone-800 text-stone-700 dark:text-stone-300'"
                            x-text="statusPillCount(pill.id)"
                        ></span>
                    </button>
                </template>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <span class="text-xs font-semibold text-stone-500 dark:text-stone-400 mr-1">Quick Range:</span>
                <template x-for="preset in datePresets" :key="preset.id">
                    <button
                        type="button"
                        @click="applyDatePreset(preset.id)"
                        :data-date-preset="preset.id"
                        :class="activeDatePreset === preset.id
                            ? 'bg-emerald-700 text-white border-emerald-700 dark:bg-emerald-600 dark:border-emerald-600'
                            : 'bg-stone-50 dark:bg-stone-950 text-stone-700 dark:text-stone-300 border-stone-200 dark:border-stone-700 hover:bg-stone-100 dark:hover:bg-stone-800'"
                        class="rounded-full border px-3 py-1 text-xs font-semibold transition-colors cursor-pointer"
                        x-text="preset.label"
                    ></button>
                </template>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3 items-end pt-3 border-t border-stone-100 dark:border-stone-800">
            <div>
                <label for="filter-date-from" class="block text-xs font-semibold text-stone-600 dark:text-stone-400 mb-1">Date From</label>
                <input
                    id="filter-date-from"
                    type="date"
                    x-model="dateFrom"
                    @change="applyFilters()"
                    class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                >
            </div>

            <div>
                <label for="filter-date-to" class="block text-xs font-semibold text-stone-600 dark:text-stone-400 mb-1">Date To</label>
                <input
                    id="filter-date-to"
                    type="date"
                    x-model="dateTo"
                    @change="applyFilters()"
                    class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                >
            </div>

            <div>
                <label for="filter-order-number" class="block text-xs font-semibold text-stone-600 dark:text-stone-400 mb-1">Order Number</label>
                <input
                    id="filter-order-number"
                    type="text"
                    x-model="orderNumberFilter"
                    @input="scheduleFilterSearch()"
                    placeholder="e.g. ORD-2026-"
                    class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                >
            </div>

            <div>
                <label for="filter-po-number" class="block text-xs font-semibold text-stone-600 dark:text-stone-400 mb-1">PO / Reference #</label>
                <input
                    id="filter-po-number"
                    type="text"
                    x-model="poNumberFilter"
                    @input="scheduleFilterSearch()"
                    placeholder="e.g. PO-2026-"
                    class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                >
            </div>

            <div>
                <label for="filter-product-search" class="block text-xs font-semibold text-stone-600 dark:text-stone-400 mb-1">Product Item</label>
                <input
                    id="filter-product-search"
                    type="text"
                    x-model="productSearchFilter"
                    @input="scheduleFilterSearch()"
                    placeholder="e.g. Apples, Basil"
                    class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                >
            </div>

            <div>
                <label for="filter-status" class="block text-xs font-semibold text-stone-600 dark:text-stone-400 mb-1">Order Status</label>
                <select
                    id="filter-status"
                    x-model="statusFilter"
                    @change="applyFilters()"
                    class="w-full rounded-lg border border-stone-300 dark:border-stone-700 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 bg-white dark:bg-stone-950 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                >
                    <option value="all">All Statuses</option>
                    <option value="open">Open (Pending / Received / Processing)</option>
                    <option value="complete_and_declined">Delivered &amp; Declined</option>
                    <option value="pending">Pending</option>
                    <option value="received">Received</option>
                    <option value="in_progress">Picking</option>
                    <option value="shipping">Shipping</option>
                    <option value="delivered">Delivered (Complete)</option>
                    <option value="declined">Declined</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </div>

            <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-1">
                <button
                    type="submit"
                    class="flex-1 min-h-10 rounded-lg bg-stone-900 hover:bg-stone-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-4 py-2 text-sm font-semibold transition-colors cursor-pointer"
                >
                    Filter
                </button>
                <button
                    type="button"
                    @click="resetFilters()"
                    class="min-h-10 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-50 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3.5 py-2 text-sm font-medium transition-colors cursor-pointer"
                >
                    Reset
                </button>
            </div>
        </div>

        <!-- Active Filter Chips -->
        <div
            x-show="activeFilterChips.length > 0"
            x-cloak
            data-active-filter-chips="true"
            class="flex flex-wrap items-center gap-2 pt-2 border-t border-stone-100 dark:border-stone-800"
        >
            <span class="text-xs font-medium text-stone-500 dark:text-stone-400">Active filters:</span>
            <template x-for="chip in activeFilterChips" :key="chip.key">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 px-2.5 py-0.5 text-xs font-medium text-emerald-900 dark:text-emerald-200">
                    <span x-text="chip.label"></span>
                    <button
                        type="button"
                        @click="clearFilterChip(chip.key)"
                        :aria-label="'Remove ' + chip.label"
                        class="text-emerald-700 dark:text-emerald-400 hover:text-emerald-950 dark:hover:text-emerald-100 font-bold leading-none cursor-pointer"
                    >&times;</button>
                </span>
            </template>
            <button
                type="button"
                @click="resetFilters()"
                class="text-xs font-semibold text-stone-500 dark:text-stone-400 hover:text-stone-800 dark:hover:text-stone-200 underline cursor-pointer ml-1"
            >
                Clear all
            </button>
        </div>
    </form>

    <!-- Error Alert -->
    <template x-if="loadError !== ''">
        <div class="rounded-xl border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300" x-text="loadError"></div>
    </template>

    <!-- Orders Table / Mobile Cards -->
    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 shadow-xs overflow-hidden">
        <div class="px-4 sm:px-5 py-3.5 border-b border-stone-200 dark:border-stone-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 bg-stone-50/70 dark:bg-stone-900/80">
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                <h2 class="text-sm font-semibold text-stone-800 dark:text-stone-200">
                    Order Invoices (<span x-text="pagination.total"></span>)
                </h2>
                <span x-show="pagination.total > 0" class="text-xs text-stone-500 dark:text-stone-400">
                    Showing <span x-text="pageStartIndex"></span>&ndash;<span x-text="pageEndIndex"></span> of <span x-text="pagination.total"></span>
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <div class="md:hidden flex items-center gap-1.5">
                    <label for="mobile-order-sort" class="text-xs font-medium text-stone-500 dark:text-stone-400">Sort:</label>
                    <select
                        id="mobile-order-sort"
                        :value="mobileSortValue"
                        @change="setMobileSort($event.target.value)"
                        class="rounded-md border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-2 py-1 text-xs text-stone-800 dark:text-stone-200 outline-none"
                    >
                        <option value="ordered_at:desc">Newest First</option>
                        <option value="ordered_at:asc">Oldest First</option>
                        <option value="total_amount:desc">Highest Total</option>
                        <option value="total_amount:asc">Lowest Total</option>
                        <option value="status:asc">Status (A&ndash;Z)</option>
                        <option value="status:desc">Status (Z&ndash;A)</option>
                    </select>
                </div>
                <span class="hidden sm:inline text-xs text-stone-500 dark:text-stone-400">
                    Check or uncheck invoices to update Total Spend
                </span>
            </div>
        </div>

        <!-- Loading state -->
        <template x-if="loading">
            <div class="p-8 sm:p-10 text-center text-sm text-stone-500 dark:text-stone-400">Loading your order history...</div>
        </template>

        <!-- Empty state -->
        <template x-if="!loading && orders.length === 0 && loadError === ''">
            <div class="p-8 sm:p-10 text-center space-y-2">
                <p class="text-sm font-medium text-stone-700 dark:text-stone-300">No orders found for the selected filters.</p>
                <p class="text-xs text-stone-500 dark:text-stone-400">Try clearing your filters or place a new produce order from the storefront.</p>
            </div>
        </template>

        <!-- Mobile Card List -->
        <template x-if="!loading && orders.length > 0">
            <div class="md:hidden divide-y divide-stone-200 dark:divide-stone-800">
                <div class="px-4 py-2.5 bg-stone-50 dark:bg-stone-950/60 flex items-center justify-between text-xs text-stone-600 dark:text-stone-400">
                    <label class="inline-flex items-center gap-2 font-medium cursor-pointer">
                        <input
                            type="checkbox"
                            :checked="allSelected"
                            @change="toggleSelectAll()"
                            aria-label="Select all orders"
                            class="w-4 h-4 rounded border-stone-300 dark:border-stone-600 text-emerald-600 focus:ring-emerald-500 cursor-pointer"
                        >
                        <span>Select all invoices</span>
                    </label>
                    <span class="font-semibold text-emerald-900 dark:text-emerald-400" x-text="formatPrice(selectedTotalSpend)"></span>
                </div>

                <template x-for="order in orders" :key="order.id">
                    <div
                        class="p-4 space-y-3 transition-colors duration-500"
                        :class="isOrderHighlighted(order.id) ? 'bg-amber-50/80 dark:bg-amber-950/35' : (isSelected(order.id) ? 'bg-emerald-50/30 dark:bg-emerald-950/25' : 'bg-white dark:bg-stone-900')"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <label class="inline-flex items-start gap-2.5 min-w-0 cursor-pointer">
                                <input
                                    type="checkbox"
                                    :checked="isSelected(order.id)"
                                    @change="toggleSelection(order.id)"
                                    :aria-label="'Select order ' + order.order_number"
                                    class="mt-0.5 w-4 h-4 rounded border-stone-300 dark:border-stone-600 text-emerald-600 focus:ring-emerald-500 cursor-pointer shrink-0"
                                >
                                <div class="min-w-0">
                                    <div class="font-mono text-sm font-bold text-stone-900 dark:text-stone-100 truncate" x-text="order.order_number"></div>
                                    <div class="text-xs text-stone-500 dark:text-stone-400 mt-0.5" x-text="order.ordered_at"></div>
                                    <div x-show="order.po_number || order.requested_delivery_date" class="flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-1 text-[11px] text-emerald-800 dark:text-emerald-300">
                                        <span x-show="order.po_number" class="font-mono font-semibold" x-text="'PO: ' + order.po_number"></span>
                                        <span x-show="order.requested_delivery_date" x-text="'Delivery: ' + order.requested_delivery_date"></span>
                                    </div>
                                </div>
                            </label>
                            <span
                                class="shrink-0 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border"
                                :class="statusBadgeClass(order.status)"
                                x-text="statusLabel(order.status)"
                            ></span>
                        </div>

                        <div class="flex items-center justify-between text-xs text-stone-600 dark:text-stone-400 pt-1">
                            <span><strong class="text-stone-900 dark:text-stone-100" x-text="order.item_count ?? 0"></strong> item(s)</span>
                            <span class="text-sm font-bold text-stone-900 dark:text-stone-100 font-mono" x-text="formatPrice(order.total_amount)"></span>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                @click="openOrderDetail(order.id)"
                                class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-50 dark:hover:bg-stone-800 text-stone-800 dark:text-stone-200 py-2 text-xs font-semibold transition-colors cursor-pointer"
                            >
                                View Invoice
                            </button>
                            <button
                                type="button"
                                @click="reorderOrder(order.id)"
                                :disabled="reorderingOrderId !== null"
                                class="w-full inline-flex items-center justify-center gap-1.5 rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                            >
                                <span x-text="reorderingOrderId === order.id ? 'Checking...' : 'Reorder'"></span>
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </template>

        <!-- Desktop Table content -->
        <template x-if="!loading && orders.length > 0">
            <div class="hidden md:block overflow-x-auto">
                <table class="min-w-full divide-y divide-stone-200 dark:divide-stone-800 text-sm">
                    <thead class="bg-stone-50 dark:bg-stone-950/60 text-xs uppercase tracking-wider text-stone-500 dark:text-stone-400">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left w-10">
                                <input
                                    type="checkbox"
                                    :checked="allSelected"
                                    @change="toggleSelectAll()"
                                    aria-label="Select all orders"
                                    class="rounded border-stone-300 dark:border-stone-600 text-emerald-600 focus:ring-emerald-500 cursor-pointer"
                                >
                            </th>
                            <th scope="col" class="px-4 py-3 text-left font-semibold">Order #</th>
                            <th scope="col" class="px-4 py-3 text-left font-semibold">
                                <button
                                    type="button"
                                    @click="toggleSort('ordered_at')"
                                    data-sort-col="ordered_at"
                                    class="inline-flex items-center gap-1 uppercase tracking-wider hover:text-stone-900 dark:hover:text-stone-100 transition-colors cursor-pointer"
                                >
                                    <span>Ordered Date</span>
                                    <span x-show="sortBy === 'ordered_at'" x-text="sortDir === 'asc' ? '↑' : '↓'" class="text-emerald-700 dark:text-emerald-400"></span>
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3 text-left font-semibold">
                                <button
                                    type="button"
                                    @click="toggleSort('status')"
                                    data-sort-col="status"
                                    class="inline-flex items-center gap-1 uppercase tracking-wider hover:text-stone-900 dark:hover:text-stone-100 transition-colors cursor-pointer"
                                >
                                    <span>Status</span>
                                    <span x-show="sortBy === 'status'" x-text="sortDir === 'asc' ? '↑' : '↓'" class="text-emerald-700 dark:text-emerald-400"></span>
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3 text-right font-semibold">Items</th>
                            <th scope="col" class="px-4 py-3 text-right font-semibold">
                                <button
                                    type="button"
                                    @click="toggleSort('total_amount')"
                                    data-sort-col="total_amount"
                                    class="inline-flex items-center justify-end gap-1 uppercase tracking-wider hover:text-stone-900 dark:hover:text-stone-100 transition-colors cursor-pointer ml-auto"
                                >
                                    <span>Total</span>
                                    <span x-show="sortBy === 'total_amount'" x-text="sortDir === 'asc' ? '↑' : '↓'" class="text-emerald-700 dark:text-emerald-400"></span>
                                </button>
                            </th>
                            <th scope="col" class="px-4 py-3 text-right font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100 dark:divide-stone-800 bg-white dark:bg-stone-900">
                        <template x-for="order in orders" :key="order.id">
                            <tr
                                class="hover:bg-stone-50/80 dark:hover:bg-stone-800/60 transition-colors duration-500"
                                :class="isOrderHighlighted(order.id) ? 'bg-amber-50/80 dark:bg-amber-950/35' : (isSelected(order.id) ? 'bg-emerald-50/30 dark:bg-emerald-950/25' : '')"
                            >
                                <td class="px-4 py-3.5">
                                    <input
                                        type="checkbox"
                                        :checked="isSelected(order.id)"
                                        @change="toggleSelection(order.id)"
                                        :aria-label="'Select order ' + order.order_number"
                                        class="rounded border-stone-300 dark:border-stone-600 text-emerald-600 focus:ring-emerald-500 cursor-pointer"
                                    >
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-mono font-semibold text-stone-900 dark:text-stone-100" x-text="order.order_number"></div>
                                    <div x-show="order.po_number" class="text-[11px] font-mono text-emerald-800 dark:text-emerald-300 mt-0.5" x-text="'PO: ' + order.po_number"></div>
                                </td>
                                <td class="px-4 py-3.5 text-stone-600 dark:text-stone-400 whitespace-nowrap">
                                    <div x-text="order.ordered_at"></div>
                                    <div x-show="order.requested_delivery_date" class="text-[11px] font-medium text-emerald-800 dark:text-emerald-300 mt-0.5" x-text="'Delivery: ' + order.requested_delivery_date"></div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border"
                                        :class="statusBadgeClass(order.status)"
                                        x-text="statusLabel(order.status)"
                                    ></span>
                                </td>
                                <td class="px-4 py-3.5 text-right text-stone-600 dark:text-stone-400" x-text="order.item_count ?? 0"></td>
                                <td class="px-4 py-3.5 text-right font-semibold text-stone-900 dark:text-stone-100 whitespace-nowrap" x-text="formatPrice(order.total_amount)"></td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-3">
                                        <button
                                            type="button"
                                            @click="reorderOrder(order.id)"
                                            :disabled="reorderingOrderId !== null"
                                            class="inline-flex items-center gap-1 rounded-md border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-800 dark:text-emerald-300 px-2.5 py-1 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                                        >
                                            <span x-text="reorderingOrderId === order.id ? 'Checking...' : 'Reorder'"></span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="openOrderDetail(order.id)"
                                            class="text-emerald-700 dark:text-emerald-400 hover:text-emerald-900 dark:hover:text-emerald-300 font-semibold text-xs cursor-pointer"
                                        >
                                            View Invoice
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </template>

        <!-- Pagination Footer -->
        <template x-if="!loading && pagination.total > 0">
            <div class="px-4 sm:px-5 py-3 border-t border-stone-200 dark:border-stone-800 bg-stone-50/70 dark:bg-stone-900/80 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3" data-orders-pagination="true">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-stone-600 dark:text-stone-400">
                    <span>
                        Showing <strong class="text-stone-900 dark:text-stone-100" x-text="pageStartIndex"></strong>&ndash;<strong class="text-stone-900 dark:text-stone-100" x-text="pageEndIndex"></strong>
                        of <strong class="text-stone-900 dark:text-stone-100" x-text="pagination.total"></strong> invoices
                    </span>
                    <div class="inline-flex items-center gap-1.5">
                        <label for="customer-orders-per-page" class="text-xs text-stone-500 dark:text-stone-400">Rows per page:</label>
                        <select
                            id="customer-orders-per-page"
                            data-orders-per-page="true"
                            :value="perPage"
                            @change="setPerPage($event.target.value)"
                            class="rounded-md border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-2 py-1 text-xs font-semibold text-stone-800 dark:text-stone-200 outline-none focus:border-emerald-500"
                        >
                            <template x-for="size in perPageOptions" :key="size">
                                <option :value="size" :selected="perPage === size" x-text="size"></option>
                            </template>
                        </select>
                    </div>
                </div>
                <div class="flex items-center justify-between sm:justify-end gap-1.5" x-show="pagination.total_pages > 1">
                    <button
                        type="button"
                        @click="goToPage(pagination.page - 1)"
                        :disabled="pagination.page <= 1"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-50 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        Previous
                    </button>
                    <span class="sm:hidden text-xs text-stone-600 dark:text-stone-400 px-2">
                        Page <strong class="text-stone-900 dark:text-stone-100" x-text="pagination.page"></strong>
                        / <strong class="text-stone-900 dark:text-stone-100" x-text="pagination.total_pages"></strong>
                    </span>
                    <div class="hidden sm:inline-flex items-center gap-1" role="navigation" aria-label="Order history pages">
                        <template x-for="item in visiblePageItems" :key="item.key">
                            <span class="inline-flex">
                                <button
                                    x-show="item.type === 'page'"
                                    type="button"
                                    @click="item.type === 'page' && goToPage(item.page)"
                                    :aria-current="item.type === 'page' && pagination.page === item.page ? 'page' : false"
                                    :class="item.type === 'page' && pagination.page === item.page
                                        ? 'bg-emerald-700 text-white border-emerald-700 dark:bg-emerald-600 dark:border-emerald-600'
                                        : 'bg-white dark:bg-stone-900 text-stone-700 dark:text-stone-200 border-stone-300 dark:border-stone-700 hover:bg-stone-50 dark:hover:bg-stone-800'"
                                    class="min-w-[2rem] rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                                    x-text="item.type === 'page' ? item.page : ''"
                                ></button>
                                <span
                                    x-show="item.type === 'ellipsis'"
                                    class="px-1.5 py-1.5 text-xs text-stone-400 dark:text-stone-500 select-none"
                                    aria-hidden="true"
                                >&hellip;</span>
                            </span>
                        </template>
                    </div>
                    <button
                        type="button"
                        @click="goToPage(pagination.page + 1)"
                        :disabled="pagination.page >= pagination.total_pages"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-50 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        Next
                    </button>
                </div>
            </div>
        </template>
    </div>
    </div>

    <!-- Insights Tab Panel -->
    <div x-show="activeTab === 'insights'" x-cloak class="space-y-5 sm:space-y-6" data-insights-panel="true">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-stone-900 dark:text-stone-100">Spend Insights &amp; Top Produce</h2>
                <p class="text-xs sm:text-sm text-stone-600 dark:text-stone-400">
                    Active spend excludes declined and cancelled orders. Click any top product to add it straight to your cart.
                </p>
            </div>
            <div class="inline-flex items-center rounded-lg border border-stone-200 dark:border-stone-700 bg-white dark:bg-stone-900 p-1 self-start sm:self-auto" role="group" aria-label="Analytics timeframe">
                <button
                    type="button"
                    @click="setAnalyticsTimeframe('6m')"
                    data-analytics-timeframe="6m"
                    :class="analyticsTimeframe === '6m'
                        ? 'bg-emerald-700 text-white dark:bg-emerald-600'
                        : 'text-stone-600 dark:text-stone-300 hover:bg-stone-100 dark:hover:bg-stone-800'"
                    class="rounded-md px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                >
                    Last 6 Months
                </button>
                <button
                    type="button"
                    @click="setAnalyticsTimeframe('12m')"
                    data-analytics-timeframe="12m"
                    :class="analyticsTimeframe === '12m'
                        ? 'bg-emerald-700 text-white dark:bg-emerald-600'
                        : 'text-stone-600 dark:text-stone-300 hover:bg-stone-100 dark:hover:bg-stone-800'"
                    class="rounded-md px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                >
                    Last 12 Months
                </button>
                <button
                    type="button"
                    @click="setAnalyticsTimeframe('all')"
                    data-analytics-timeframe="all"
                    :class="analyticsTimeframe === 'all'
                        ? 'bg-emerald-700 text-white dark:bg-emerald-600'
                        : 'text-stone-600 dark:text-stone-300 hover:bg-stone-100 dark:hover:bg-stone-800'"
                    class="rounded-md px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                >
                    All Time
                </button>
            </div>
        </div>

        <template x-if="analyticsLoading">
            <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-10 text-center text-sm text-stone-500 dark:text-stone-400">
                Loading your spend analytics...
            </div>
        </template>

        <template x-if="!analyticsLoading && analyticsError !== ''">
            <div class="rounded-xl border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300" x-text="analyticsError"></div>
        </template>

        <template x-if="!analyticsLoading && analyticsError === '' && analytics !== null">
            <div class="space-y-5 sm:space-y-6">
                <!-- Analytics KPI Row -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                    <div class="rounded-xl border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/80 dark:bg-emerald-950/40 p-4 sm:p-5 shadow-xs">
                        <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-emerald-800 dark:text-emerald-300">Active Spend</div>
                        <div class="mt-1.5 text-lg sm:text-2xl font-bold text-emerald-950 dark:text-emerald-100 truncate" x-text="formatPrice(analytics.totals.total_spend)"></div>
                        <div class="mt-1 text-[11px] sm:text-xs text-emerald-700 dark:text-emerald-400">
                            <span x-text="analytics.totals.order_count"></span> active order(s)
                        </div>
                    </div>

                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                        <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Delivered Spend</div>
                        <div class="mt-1.5 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100 truncate" x-text="formatPrice(analytics.totals.delivered_spend)"></div>
                        <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">Completed orders</div>
                    </div>

                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                        <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Open Pipeline</div>
                        <div class="mt-1.5 text-lg sm:text-2xl font-bold text-amber-700 dark:text-amber-400 truncate" x-text="formatPrice(analytics.totals.open_spend)"></div>
                        <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">Pending, received &amp; packing</div>
                    </div>

                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                        <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Avg Order Value</div>
                        <div class="mt-1.5 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100 truncate" x-text="formatPrice(analytics.totals.average_order_value)"></div>
                        <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">Per active order</div>
                    </div>
                </div>

                <!-- Charts Grid -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                    <!-- Monthly Spend Trend -->
                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-sm font-bold text-stone-900 dark:text-stone-100">Monthly Spend Trend</h3>
                            <div class="flex items-center gap-3 text-[11px] text-stone-600 dark:text-stone-400">
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-xs bg-emerald-600 dark:bg-emerald-500"></span>
                                    Delivered
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-xs bg-amber-400 dark:bg-amber-500"></span>
                                    Open
                                </span>
                            </div>
                        </div>

                        <template x-if="analytics.monthly_trend.length === 0">
                            <p class="text-xs text-stone-500 dark:text-stone-400 py-6 text-center">No active orders in this timeframe yet.</p>
                        </template>

                        <template x-if="analytics.monthly_trend.length > 0">
                            <div class="space-y-3">
                                <template x-for="point in analytics.monthly_trend" :key="point.month">
                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between text-xs">
                                            <span class="font-semibold text-stone-700 dark:text-stone-300" x-text="point.label"></span>
                                            <span class="font-mono font-semibold text-stone-900 dark:text-stone-100">
                                                <span x-text="formatPrice(point.total_spend)"></span>
                                                <span class="text-[11px] font-sans font-normal text-stone-500 dark:text-stone-400" x-text="' (' + point.order_count + ')'"></span>
                                            </span>
                                        </div>
                                        <div class="w-full h-3 rounded-full bg-stone-100 dark:bg-stone-800 overflow-hidden flex">
                                            <div
                                                class="h-full bg-emerald-600 dark:bg-emerald-500 transition-all duration-300"
                                                :style="{ width: monthlyBarWidth(point.delivered_spend) }"
                                                :title="'Delivered: ' + formatPrice(point.delivered_spend)"
                                            ></div>
                                            <div
                                                class="h-full bg-amber-400 dark:bg-amber-500 transition-all duration-300"
                                                :style="{ width: monthlyBarWidth(point.open_spend) }"
                                                :title="'Open: ' + formatPrice(point.open_spend)"
                                            ></div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>

                    <!-- Category Spend Breakdown -->
                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs space-y-4">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-sm font-bold text-stone-900 dark:text-stone-100">Category Spend Breakdown</h3>
                            <span class="text-[11px] text-stone-500 dark:text-stone-400">Share of active spend</span>
                        </div>

                        <template x-if="analytics.category_breakdown.length === 0">
                            <p class="text-xs text-stone-500 dark:text-stone-400 py-6 text-center">No category spend recorded in this timeframe.</p>
                        </template>

                        <template x-if="analytics.category_breakdown.length > 0">
                            <div class="space-y-3.5">
                                <template x-for="cat in analytics.category_breakdown" :key="cat.category_slug">
                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between gap-2 text-xs">
                                            <span class="font-semibold text-stone-800 dark:text-stone-200" x-text="cat.category_name"></span>
                                            <span class="font-mono font-semibold text-stone-900 dark:text-stone-100">
                                                <span x-text="formatPrice(cat.total_spend)"></span>
                                                <span class="text-[11px] font-sans font-normal text-stone-500 dark:text-stone-400" x-text="' (' + cat.share_percent.toFixed(1) + '%)'"></span>
                                            </span>
                                        </div>
                                        <div class="w-full h-2.5 rounded-full bg-stone-100 dark:bg-stone-800 overflow-hidden">
                                            <div
                                                class="h-full rounded-full bg-emerald-600 dark:bg-emerald-500 transition-all duration-300"
                                                :style="{ width: categoryBarWidth(cat.share_percent) }"
                                            ></div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Top 5 Most-Ordered Products -->
                <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 shadow-xs overflow-hidden">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-stone-200 dark:border-stone-800 bg-stone-50/70 dark:bg-stone-900/80 flex items-center justify-between">
                        <h3 class="text-sm font-bold text-stone-900 dark:text-stone-100">Top 5 Most-Ordered Produce Items</h3>
                        <span class="text-xs text-stone-500 dark:text-stone-400">Ranked by total ZAR spend</span>
                    </div>

                    <template x-if="analytics.top_products.length === 0">
                        <div class="p-8 text-center text-xs text-stone-500 dark:text-stone-400">
                            Place an order to see your most-ordered produce items here.
                        </div>
                    </template>

                    <template x-if="analytics.top_products.length > 0">
                        <div class="divide-y divide-stone-100 dark:divide-stone-800">
                            <template x-for="(item, idx) in analytics.top_products" :key="item.product_id">
                                <div class="p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-stone-50/70 dark:hover:bg-stone-800/40 transition-colors">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <span class="w-6 text-center text-xs font-bold text-stone-400 dark:text-stone-500 shrink-0" x-text="'#' + (idx + 1)"></span>
                                        <div class="w-11 h-11 rounded-lg border border-stone-200 dark:border-stone-700 bg-stone-100 dark:bg-stone-800 overflow-hidden shrink-0 flex items-center justify-center">
                                            <template x-if="item.image_path">
                                                <img
                                                    :src="resolveProductImage(item.image_path)"
                                                    :alt="item.description"
                                                    class="w-full h-full object-cover"
                                                    loading="lazy"
                                                >
                                            </template>
                                            <template x-if="!item.image_path">
                                                <span class="text-[10px] font-bold text-stone-400 dark:text-stone-500">IMG</span>
                                            </template>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-sm font-semibold text-stone-900 dark:text-stone-100 truncate" x-text="item.description"></div>
                                            <div class="text-xs text-stone-500 dark:text-stone-400 flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-0.5">
                                                <span x-text="formatAnalyticsQty(item) + ' total'"></span>
                                                <span>&middot;</span>
                                                <span x-text="item.order_count + ' order(s)'"></span>
                                                <template x-if="item.current_unit_price !== null">
                                                    <span>&middot; <span class="font-mono" x-text="formatPrice(item.current_unit_price) + '/' + item.unit_name"></span></span>
                                                </template>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0 pl-9 sm:pl-0">
                                        <div class="text-right">
                                            <div class="text-sm font-bold font-mono text-stone-900 dark:text-stone-100" x-text="formatPrice(item.total_spend)"></div>
                                            <div class="text-[11px] text-stone-500 dark:text-stone-400">Total spend</div>
                                        </div>
                                        <button
                                            type="button"
                                            @click="addTopProductToCart(item)"
                                            :disabled="!item.can_add_to_cart"
                                            class="inline-flex items-center justify-center rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                                        >
                                            <span x-text="item.can_add_to_cart ? '+ Add to Cart' : 'Unavailable'"></span>
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </div>
        </template>
    </div>

    <!-- Email Reports Tab Panel -->
    <div x-show="activeTab === 'email-reports'" x-cloak>
        <?php
        $emailReportsInitialStatus = 'all';
        $emailReportsAutoLoad = false;
        $emailReportsSyncUrl = false;
        require dirname(__DIR__) . '/partials/email_reports.php';
        ?>
    </div>

    <!-- Profile & Settings Tab Panel -->
    <div x-show="activeTab === 'profile'" x-cloak>
        <?php require dirname(__DIR__) . '/partials/profile_settings.php'; ?>
    </div>

    <!-- Saved Lists Tab Panel -->
    <div x-show="activeTab === 'templates'" x-cloak class="space-y-5" data-saved-lists-panel="true">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-stone-900 dark:text-stone-100">Saved Order Templates</h2>
                <p class="text-xs sm:text-sm text-stone-600 dark:text-stone-400">
                    Standing lists automatically use live catalog pricing and stock levels when loaded into your cart.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                <button
                    type="button"
                    data-new-saved-list-btn="true"
                    @click="openCreateTemplateModal()"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer"
                >
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 5v14M5 12h14"/>
                    </svg>
                    <span>New Saved List</span>
                </button>
                <a
                    href="<?= htmlspecialchars($base . '/', ENT_QUOTES, 'UTF-8') ?>"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3.5 py-2 text-xs font-semibold transition-colors"
                >
                    <span>Build on Storefront</span>
                </a>
            </div>
        </div>

        <template x-if="templatesLoading">
            <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-10 text-center text-sm text-stone-500 dark:text-stone-400">
                Loading your saved lists...
            </div>
        </template>

        <template x-if="!templatesLoading && templatesError !== ''">
            <div class="rounded-xl border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300" x-text="templatesError"></div>
        </template>

        <template x-if="!templatesLoading && templatesError === '' && templates.length === 0">
            <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-8 sm:p-10 text-center space-y-3">
                <p class="text-sm font-semibold text-stone-800 dark:text-stone-200">No saved lists yet</p>
                <p class="text-xs sm:text-sm text-stone-500 dark:text-stone-400 max-w-md mx-auto">
                    Create a standing list directly here, save your cart with <strong>Save Cart as Template</strong>, or open any past order and click <strong>Save as Template</strong> to build reusable weekly baskets.
                </p>
                <div class="flex flex-wrap items-center justify-center gap-2">
                    <button
                        type="button"
                        @click="openCreateTemplateModal()"
                        class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-4 py-2 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        <span>+ New Saved List</span>
                    </button>
                    <a
                        href="<?= htmlspecialchars($base . '/', ENT_QUOTES, 'UTF-8') ?>"
                        class="inline-flex items-center justify-center rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-4 py-2 text-xs font-semibold transition-colors"
                    >
                        Browse Storefront
                    </a>
                </div>
            </div>
        </template>

        <template x-if="!templatesLoading && templatesError === '' && templates.length > 0">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <template x-for="tpl in templates" :key="tpl.id">
                    <article
                        data-template-card="true"
                        class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 shadow-xs flex flex-col justify-between overflow-hidden"
                    >
                        <div class="p-4 sm:p-5 space-y-3.5">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h3 class="text-base font-bold text-stone-900 dark:text-stone-100 break-words" x-text="tpl.name"></h3>
                                    <p class="text-[11px] text-stone-500 dark:text-stone-400 mt-0.5">
                                        <span x-text="tpl.item_count"></span> item(s)
                                        <span x-show="tpl.updated_at" x-text="' · Updated ' + tpl.updated_at"></span>
                                    </p>
                                </div>
                                <div class="text-right shrink-0">
                                    <div class="text-base font-bold font-mono text-emerald-900 dark:text-emerald-400" x-text="formatPrice(tpl.estimated_total)"></div>
                                    <div class="text-[10px] uppercase tracking-wider font-semibold text-stone-400 dark:text-stone-500">Live estimate</div>
                                </div>
                            </div>

                            <!-- Live Stock Badges -->
                            <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-semibold">
                                <template x-if="tpl.availability.adjusted_count === 0 && tpl.availability.unavailable_count === 0">
                                    <span class="inline-flex items-center rounded-full border border-emerald-200 dark:border-emerald-800/80 bg-emerald-50 dark:bg-emerald-950/60 px-2.5 py-0.5 text-emerald-800 dark:text-emerald-300">
                                        All items in stock
                                    </span>
                                </template>
                                <template x-if="tpl.availability.adjusted_count > 0">
                                    <span class="inline-flex items-center rounded-full border border-amber-200 dark:border-amber-800/80 bg-amber-50 dark:bg-amber-950/50 px-2.5 py-0.5 text-amber-800 dark:text-amber-300">
                                        <span x-text="tpl.availability.adjusted_count"></span>&nbsp;low stock (will adjust)
                                    </span>
                                </template>
                                <template x-if="tpl.availability.unavailable_count > 0">
                                    <span class="inline-flex items-center rounded-full border border-red-200 dark:border-red-800/80 bg-red-50 dark:bg-red-950/50 px-2.5 py-0.5 text-red-700 dark:text-red-300">
                                        <span x-text="tpl.availability.unavailable_count"></span>&nbsp;unavailable
                                    </span>
                                </template>
                            </div>

                            <!-- Default Delivery Notes -->
                            <template x-if="tpl.default_notes">
                                <div class="rounded-lg bg-stone-50 dark:bg-stone-800/70 border border-stone-200/80 dark:border-stone-700/80 px-3 py-2 text-xs text-stone-600 dark:text-stone-300">
                                    <span class="font-semibold text-stone-800 dark:text-stone-200">Default note:</span>
                                    <span x-text="tpl.default_notes"></span>
                                </div>
                            </template>

                            <!-- Item Preview List -->
                            <ul class="divide-y divide-stone-100 dark:divide-stone-800 border-t border-stone-100 dark:border-stone-800 pt-1 text-xs">
                                <template x-for="item in tpl.items.slice(0, 5)" :key="item.product_id">
                                    <li class="py-1.5 flex items-center justify-between gap-2">
                                        <div class="min-w-0 flex items-center gap-1.5">
                                            <span
                                                class="truncate font-medium"
                                                :class="item.status === 'unavailable' ? 'line-through text-stone-400 dark:text-stone-500' : 'text-stone-800 dark:text-stone-200'"
                                                x-text="item.description"
                                            ></span>
                                            <span class="text-stone-400 dark:text-stone-500 shrink-0" x-text="'× ' + formatTemplateItemQty(item)"></span>
                                        </div>
                                        <span
                                            class="font-mono text-stone-600 dark:text-stone-400 shrink-0"
                                            x-text="item.status === 'unavailable' ? 'Out of stock' : formatPrice(item.line_total)"
                                        ></span>
                                    </li>
                                </template>
                                <template x-if="tpl.items.length > 5">
                                    <li class="pt-1.5 text-[11px] font-medium text-stone-500 dark:text-stone-400">
                                        +<span x-text="tpl.items.length - 5"></span> more item(s)
                                    </li>
                                </template>
                            </ul>
                        </div>

                        <!-- Card Actions -->
                        <div class="px-4 sm:px-5 py-3 border-t border-stone-200 dark:border-stone-800 bg-stone-50/80 dark:bg-stone-950/60 flex flex-wrap items-center justify-between gap-2">
                            <button
                                type="button"
                                @click="loadTemplateIntoCart(tpl.id)"
                                :disabled="loadingTemplateId !== null || !tpl.availability.can_load"
                                class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 disabled:opacity-50 disabled:cursor-not-allowed text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer"
                            >
                                <span x-text="loadingTemplateId === tpl.id ? 'Loading...' : 'Load into Cart'"></span>
                            </button>

                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    @click="openEditTemplateModal(tpl)"
                                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-3 py-2 text-xs font-semibold transition-colors cursor-pointer"
                                >
                                    Edit
                                </button>
                                <button
                                    type="button"
                                    @click="openDeleteTemplateModal(tpl)"
                                    class="rounded-lg border border-red-200 dark:border-red-900/80 bg-red-50/70 dark:bg-red-950/40 hover:bg-red-100 dark:hover:bg-red-900/60 text-red-700 dark:text-red-300 px-3 py-2 text-xs font-semibold transition-colors cursor-pointer"
                                >
                                    Delete
                                </button>
                            </div>
                        </div>
                    </article>
                </template>
            </div>
        </template>
    </div>

    <!-- Order Detail Modal -->
    <div
        x-show="detailModalOpen"
        x-cloak
        role="dialog"
        aria-modal="true"
        aria-label="Order Invoice Details"
        class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4 bg-stone-900/60 dark:bg-black/75"
        @keydown.escape.window="detailModalOpen && !cancelModalOpen && !reorderChoiceModalOpen && !saveOrderTemplateModalOpen && closeOrderDetail()"
    >
        <div
            @click.away="!cancelModalOpen && !reorderChoiceModalOpen && !saveOrderTemplateModalOpen && closeOrderDetail()"
            class="bg-white dark:bg-stone-900 rounded-2xl shadow-xl border border-stone-200 dark:border-stone-800 max-w-2xl w-full max-h-[92dvh] sm:max-h-[90vh] flex flex-col overflow-hidden"
        >
            <div class="px-4 sm:px-6 py-3.5 sm:py-4 border-b border-stone-200 dark:border-stone-800 flex items-center justify-between gap-2 bg-stone-50 dark:bg-stone-950/60 shrink-0">
                <div class="min-w-0">
                    <h3 class="text-base font-bold text-stone-900 dark:text-stone-100 truncate" x-text="activeOrder ? activeOrder.order_number : 'Order Invoice'"></h3>
                    <p class="text-xs text-stone-500 dark:text-stone-400" x-show="activeOrder" x-text="activeOrder ? 'Ordered: ' + activeOrder.ordered_at : ''"></p>
                </div>
                <button
                    type="button"
                    @click="closeOrderDetail()"
                    class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-stone-400 hover:text-stone-700 dark:hover:text-stone-200 hover:bg-stone-200/60 dark:hover:bg-stone-800 text-xl leading-none cursor-pointer shrink-0"
                    aria-label="Close modal"
                >&times;</button>
            </div>

            <div class="p-4 sm:p-6 overflow-y-auto space-y-5 flex-1">
                <template x-if="detailLoading">
                    <div class="py-10 text-center text-sm text-stone-500 dark:text-stone-400">Loading invoice details...</div>
                </template>

                <template x-if="!detailLoading && detailError !== ''">
                    <div class="rounded-lg border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300" x-text="detailError"></div>
                </template>

                <template x-if="!detailLoading && activeOrder">
                    <div class="space-y-5">
                        <template x-if="detailModalStale">
                            <div class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/60 px-3.5 py-2.5 text-xs text-amber-900 dark:text-amber-200 flex items-center justify-between gap-3">
                                <span>This order was updated while you were editing.</span>
                                <button
                                    type="button"
                                    @click="reloadActiveOrder()"
                                    class="rounded-md bg-amber-700 hover:bg-amber-600 text-white px-2.5 py-1 text-xs font-semibold cursor-pointer shrink-0"
                                >
                                    Reload Order
                                </button>
                            </div>
                        </template>

                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border"
                                    :class="statusBadgeClass(activeOrder.status)"
                                    x-text="statusLabel(activeOrder.status)"
                                ></span>
                                <span
                                    x-show="activeOrder.cancelled_at"
                                    class="text-xs text-stone-500 dark:text-stone-400"
                                    x-text="activeOrder.cancelled_at ? 'Cancelled: ' + activeOrder.cancelled_at : ''"
                                ></span>
                            </div>
                            <div class="text-lg font-bold text-emerald-900 dark:text-emerald-400" x-text="formatPrice(activeOrder.total_amount)"></div>
                        </div>

                        <!-- 4-Step Visual Fulfillment Progress Stepper -->
                        <template x-if="activeOrderProgress">
                            <div
                                data-order-progress-stepper="true"
                                class="rounded-xl border border-stone-200 dark:border-stone-800 bg-stone-50/70 dark:bg-stone-950/50 p-3.5 sm:p-4 space-y-3"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <h4 class="text-[11px] font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">
                                        Fulfillment Progress
                                    </h4>
                                    <span
                                        x-show="activeOrderProgress.terminalStatus"
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold border"
                                        :class="activeOrderProgress.terminalStatus === 'declined'
                                            ? 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/60 dark:text-red-300 dark:border-red-800/80'
                                            : 'bg-slate-100 text-slate-700 border-slate-300 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'"
                                        x-text="activeOrderProgress.terminalLabel"
                                    ></span>
                                </div>

                                <ol class="grid grid-cols-2 sm:grid-cols-5 gap-3 relative" aria-label="Order fulfillment progress">
                                    <template x-for="(step, idx) in activeOrderProgress.steps" :key="step.key">
                                        <li class="relative flex flex-col items-start sm:items-center sm:text-center gap-1.5">
                                            <!-- Horizontal connector on desktop -->
                                            <div
                                                x-show="idx < activeOrderProgress.steps.length - 1"
                                                aria-hidden="true"
                                                class="hidden sm:block absolute top-3.5 left-[calc(50%+1rem)] right-[calc(-50%+1rem)] h-0.5 rounded-full transition-colors"
                                                :class="idx < activeOrderProgress.completedConnectors
                                                    ? 'bg-emerald-600 dark:bg-emerald-500'
                                                    : 'bg-stone-200 dark:bg-stone-700'"
                                            ></div>

                                            <div class="flex items-center gap-2 sm:flex-col sm:gap-1.5">
                                                <span
                                                    class="relative z-10 w-7 h-7 rounded-full inline-flex items-center justify-center text-xs font-bold border-2 transition-colors shrink-0"
                                                    :class="{
                                                        'bg-emerald-600 border-emerald-600 text-white dark:bg-emerald-500 dark:border-emerald-500': step.state === 'completed',
                                                        'bg-white dark:bg-stone-900 border-emerald-600 dark:border-emerald-400 text-emerald-700 dark:text-emerald-300 ring-4 ring-emerald-500/15': step.state === 'current',
                                                        'bg-white dark:bg-stone-900 border-stone-300 dark:border-stone-700 text-stone-400 dark:text-stone-500': step.state === 'upcoming'
                                                    }"
                                                >
                                                    <template x-if="step.state === 'completed'">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                    </template>
                                                    <template x-if="step.state !== 'completed'">
                                                        <span x-text="idx + 1"></span>
                                                    </template>
                                                </span>
                                                <div class="min-w-0">
                                                    <div
                                                        class="text-xs font-semibold leading-tight"
                                                        :class="{
                                                            'text-emerald-900 dark:text-emerald-300': step.state === 'completed' || step.state === 'current',
                                                            'text-stone-400 dark:text-stone-500': step.state === 'upcoming'
                                                        }"
                                                        x-text="step.label"
                                                    ></div>
                                                    <div
                                                        x-show="step.timestamp"
                                                        class="text-[10px] font-mono text-stone-500 dark:text-stone-400 mt-0.5 leading-tight"
                                                        x-text="step.timestamp"
                                                    ></div>
                                                </div>
                                            </div>
                                        </li>
                                    </template>
                                </ol>

                                <!-- Terminal Callout (Declined / Cancelled) -->
                                <template x-if="activeOrderProgress.terminalStatus">
                                    <div
                                        data-order-terminal-banner="true"
                                        class="rounded-lg border px-3 py-2 text-xs space-y-0.5"
                                        :class="activeOrderProgress.terminalStatus === 'declined'
                                            ? 'bg-red-50/80 border-red-200 text-red-800 dark:bg-red-950/50 dark:border-red-900/80 dark:text-red-200'
                                            : 'bg-slate-100/80 border-slate-300 text-slate-800 dark:bg-slate-800/70 dark:border-slate-700 dark:text-slate-200'"
                                    >
                                        <div class="flex flex-wrap items-center justify-between gap-2 font-semibold">
                                            <span x-text="activeOrderProgress.terminalLabel"></span>
                                            <span
                                                x-show="activeOrderProgress.terminalTimestamp"
                                                class="font-mono text-[11px] font-normal opacity-80"
                                                x-text="activeOrderProgress.terminalTimestamp"
                                            ></span>
                                        </div>
                                        <p
                                            x-show="activeOrderProgress.terminalNote"
                                            class="text-[11px] opacity-90"
                                            x-text="activeOrderProgress.terminalNote"
                                        ></p>
                                    </div>
                                </template>
                            </div>
                        </template>

                        <!-- Order Details: PO #, Requested Delivery Date & Notes (Editable strictly while Pending) -->
                        <template x-if="activeOrder.status === 'pending'">
                            <div class="rounded-lg bg-stone-50 dark:bg-stone-800/70 border border-stone-200 dark:border-stone-700 p-3.5 space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-semibold text-stone-900 dark:text-stone-100">Order Reference, Delivery Schedule &amp; Notes</span>
                                    <button
                                        x-show="!editingNotes"
                                        type="button"
                                        @click="startEditingNotes()"
                                        data-edit-order-details="true"
                                        class="text-xs font-semibold text-emerald-700 dark:text-emerald-400 hover:text-emerald-900 dark:hover:text-emerald-300 cursor-pointer"
                                    >
                                        <span x-text="(activeOrder.notes || activeOrder.po_number || activeOrder.requested_delivery_date) ? 'Edit Details' : '+ Add Details'"></span>
                                    </button>
                                </div>

                                <template x-if="!editingNotes">
                                    <div class="space-y-2 text-xs">
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                            <div class="rounded-md bg-white dark:bg-stone-900/80 border border-stone-200/80 dark:border-stone-700/80 px-2.5 py-1.5">
                                                <div class="text-[10px] uppercase tracking-wider font-semibold text-stone-400 dark:text-stone-500">PO / Reference #</div>
                                                <div
                                                    class="mt-0.5 font-mono"
                                                    :class="activeOrder.po_number ? 'text-stone-900 dark:text-stone-100 font-semibold' : 'text-stone-400 dark:text-stone-500 italic'"
                                                    x-text="activeOrder.po_number || 'Not specified'"
                                                ></div>
                                            </div>
                                            <div class="rounded-md bg-white dark:bg-stone-900/80 border border-stone-200/80 dark:border-stone-700/80 px-2.5 py-1.5">
                                                <div class="text-[10px] uppercase tracking-wider font-semibold text-stone-400 dark:text-stone-500">Requested Delivery Date</div>
                                                <div
                                                    class="mt-0.5"
                                                    :class="activeOrder.requested_delivery_date ? 'text-stone-900 dark:text-stone-100 font-semibold' : 'text-stone-400 dark:text-stone-500 italic'"
                                                    x-text="activeOrder.requested_delivery_date || 'Not specified'"
                                                ></div>
                                            </div>
                                        </div>
                                        <p
                                            class="leading-relaxed"
                                            :class="activeOrder.notes ? 'text-stone-700 dark:text-stone-300' : 'text-stone-400 dark:text-stone-500 italic'"
                                            x-text="activeOrder.notes || 'No delivery notes added yet. You can edit PO #, delivery date, and gate instructions while this order is pending.'"
                                        ></p>
                                    </div>
                                </template>

                                <template x-if="editingNotes">
                                    <form @submit.prevent="saveOrderNotes()" class="space-y-2.5">
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                            <div>
                                                <label for="edit-order-po-number" class="block text-[11px] font-semibold text-stone-600 dark:text-stone-400 mb-1">PO / Reference #</label>
                                                <input
                                                    id="edit-order-po-number"
                                                    type="text"
                                                    maxlength="64"
                                                    x-model="poNumberDraft"
                                                    placeholder="e.g. PO-2026-0042"
                                                    class="w-full rounded-lg border border-stone-300 dark:border-stone-600 bg-white dark:bg-stone-900 px-3 py-1.5 text-xs text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                                                >
                                            </div>
                                            <div>
                                                <label for="edit-order-delivery-date" class="block text-[11px] font-semibold text-stone-600 dark:text-stone-400 mb-1">Requested Delivery Date</label>
                                                <input
                                                    id="edit-order-delivery-date"
                                                    type="date"
                                                    :min="minDeliveryDate"
                                                    x-model="requestedDeliveryDateDraft"
                                                    class="w-full rounded-lg border border-stone-300 dark:border-stone-600 bg-white dark:bg-stone-900 px-3 py-1.5 text-xs text-stone-900 dark:text-stone-100 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                                                >
                                            </div>
                                        </div>
                                        <div>
                                            <label for="edit-order-notes" class="block text-[11px] font-semibold text-stone-600 dark:text-stone-400 mb-1">Delivery Notes</label>
                                            <textarea
                                                id="edit-order-notes"
                                                x-model="notesDraft"
                                                rows="3"
                                                maxlength="1000"
                                                placeholder="Add delivery gate code, preferred drop-off instructions, or packing notes..."
                                                class="w-full rounded-lg border border-stone-300 dark:border-stone-600 bg-white dark:bg-stone-900 px-3 py-2 text-xs text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                                            ></textarea>
                                        </div>
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="text-[11px] text-stone-400 dark:text-stone-500">
                                                <span x-text="notesDraft.length"></span>/1000 characters
                                            </span>
                                            <div class="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    @click="cancelEditingNotes()"
                                                    :disabled="savingNotes"
                                                    class="rounded-lg border border-stone-300 dark:border-stone-600 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                                                >
                                                    Cancel
                                                </button>
                                                <button
                                                    type="submit"
                                                    :disabled="savingNotes"
                                                    class="rounded-lg bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-3.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                                                >
                                                    <span x-text="savingNotes ? 'Saving...' : 'Save Details'"></span>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </template>
                            </div>
                        </template>

                        <template x-if="activeOrder.status !== 'pending' && (activeOrder.po_number || activeOrder.requested_delivery_date || activeOrder.notes)">
                            <div class="rounded-lg bg-stone-50 dark:bg-stone-800/70 border border-stone-200 dark:border-stone-700 px-3.5 py-2.5 text-xs text-stone-700 dark:text-stone-300 space-y-1.5">
                                <div x-show="activeOrder.po_number || activeOrder.requested_delivery_date" class="flex flex-wrap items-center gap-x-5 gap-y-1">
                                    <div x-show="activeOrder.po_number">
                                        <span class="font-semibold text-stone-900 dark:text-stone-100">PO / Reference #:</span>
                                        <span class="font-mono" x-text="activeOrder.po_number"></span>
                                    </div>
                                    <div x-show="activeOrder.requested_delivery_date">
                                        <span class="font-semibold text-stone-900 dark:text-stone-100">Requested Delivery Date:</span>
                                        <span x-text="activeOrder.requested_delivery_date"></span>
                                    </div>
                                </div>
                                <div x-show="activeOrder.notes">
                                    <span class="font-semibold text-stone-900 dark:text-stone-100">Order Notes:</span>
                                    <span x-text="activeOrder.notes"></span>
                                </div>
                            </div>
                        </template>

                        <!-- Line Items -->
                        <div>
                            <h4 class="text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400 mb-2">Line Items</h4>
                            <div class="border border-stone-200 dark:border-stone-800 rounded-lg overflow-x-auto">
                                <table class="min-w-full divide-y divide-stone-200 dark:divide-stone-800 text-xs">
                                    <thead class="bg-stone-50 dark:bg-stone-950/60 text-stone-500 dark:text-stone-400">
                                        <tr>
                                            <th class="px-3 py-2 text-left font-semibold">Product</th>
                                            <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Qty</th>
                                            <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Unit Price</th>
                                            <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Line Total</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-stone-100 dark:divide-stone-800">
                                        <template x-for="item in (activeOrder.items ?? [])" :key="item.id">
                                            <tr>
                                                <td class="px-3 py-2 text-stone-900 dark:text-stone-100 font-medium" x-text="item.product_name_snapshot"></td>
                                                <td class="px-3 py-2 text-right text-stone-600 dark:text-stone-400 whitespace-nowrap" x-text="formatQty(item)"></td>
                                                <td class="px-3 py-2 text-right text-stone-600 dark:text-stone-400 whitespace-nowrap" x-text="formatPrice(item.unit_price_snapshot)"></td>
                                                <td class="px-3 py-2 text-right font-semibold text-stone-900 dark:text-stone-100 whitespace-nowrap" x-text="formatPrice(item.line_total)"></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Status History -->
                        <template x-if="activeOrder.status_history && activeOrder.status_history.length > 0">
                            <div>
                                <h4 class="text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400 mb-2">Status Timeline</h4>
                                <ul class="space-y-2 text-xs">
                                    <template x-for="entry in activeOrder.status_history" :key="entry.id">
                                        <li class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-1 sm:gap-3 rounded-lg bg-stone-50 dark:bg-stone-800/70 border border-stone-200 dark:border-stone-700 px-3 py-2">
                                            <div>
                                                <span class="font-semibold text-stone-900 dark:text-stone-100" x-text="statusLabel(entry.new_status)"></span>
                                                <span class="text-stone-500 dark:text-stone-400" x-show="entry.note" x-text="' — ' + entry.note"></span>
                                            </div>
                                            <span class="text-stone-400 dark:text-stone-500 shrink-0" x-text="entry.changed_at"></span>
                                        </li>
                                    </template>
                                </ul>
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            <div class="px-4 sm:px-6 py-3.5 border-t border-stone-200 dark:border-stone-800 bg-stone-50 dark:bg-stone-950/60 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2 shrink-0">
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                    <a
                        x-show="activeOrder"
                        href="<?= htmlspecialchars($base . '/api/v1/customer/reports/pdf', ENT_QUOTES, 'UTF-8') ?>"
                        :href="activeOrder ? statementPdfUrl('single', activeOrder.id) : '#'"
                        target="_blank"
                        rel="noopener"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-3.5 py-2.5 sm:py-2 text-xs font-semibold transition-colors"
                    >
                        Download Invoice PDF
                    </a>
                    <button
                        x-show="activeOrder"
                        type="button"
                        @click="activeOrder && reorderOrder(activeOrder.id)"
                        :disabled="reorderingOrderId !== null"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-lg border border-emerald-300 dark:border-emerald-700 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3.5 py-2.5 sm:py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                    >
                        <span x-text="activeOrder && reorderingOrderId === activeOrder.id ? 'Checking Stock...' : 'Reorder Items'"></span>
                    </button>
                    <button
                        x-show="activeOrder"
                        type="button"
                        @click="openSaveOrderTemplateModal()"
                        data-save-order-template="true"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-800 dark:text-stone-200 px-3.5 py-2.5 sm:py-2 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        <span>Save as Template</span>
                    </button>
                    <button
                        x-show="activeOrder && activeOrder.status === 'pending'"
                        type="button"
                        @click="openCancelModal()"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-lg border border-red-200 dark:border-red-800/80 bg-red-50 dark:bg-red-950/50 hover:bg-red-100 dark:hover:bg-red-900/60 text-red-700 dark:text-red-300 px-3.5 py-2.5 sm:py-2 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        Cancel Order
                    </button>
                </div>
                <button
                    type="button"
                    @click="closeOrderDetail()"
                    class="w-full sm:w-auto sm:ml-auto rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3.5 py-2.5 sm:py-2 text-xs font-semibold transition-colors cursor-pointer"
                >
                    Close
                </button>
            </div>
        </div>
    </div>

    <!-- Reorder Cart Choice Modal (shown when cart already has items) -->
    <div
        x-show="reorderChoiceModalOpen"
        x-cloak
        role="dialog"
        aria-modal="true"
        aria-label="Your Cart Already Has Items"
        class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-stone-900/60 dark:bg-black/75"
        @keydown.escape.window="reorderChoiceModalOpen && cancelReorderChoice()"
    >
        <div
            @click.away="cancelReorderChoice()"
            class="bg-white dark:bg-stone-900 rounded-2xl shadow-xl border border-stone-200 dark:border-stone-800 max-w-md w-full overflow-hidden"
        >
            <div class="px-5 py-4 border-b border-stone-200 dark:border-stone-800 bg-stone-50 dark:bg-stone-950/60 flex items-center justify-between gap-2">
                <h3 class="text-base font-bold text-stone-900 dark:text-stone-100">Your Cart Already Has Items</h3>
                <button
                    type="button"
                    @click="cancelReorderChoice()"
                    class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-stone-400 hover:text-stone-700 dark:hover:text-stone-200 hover:bg-stone-200/60 dark:hover:bg-stone-800 text-lg leading-none cursor-pointer"
                    aria-label="Close reorder choice modal"
                >&times;</button>
            </div>

            <div class="p-5 space-y-3 text-sm text-stone-600 dark:text-stone-300" x-show="pendingReorderPreview">
                <p>
                    You currently have <strong class="text-stone-900 dark:text-stone-100" x-text="$store.cart.totalItems"></strong> item(s) in your cart.
                    How would you like to add <strong class="text-stone-900 dark:text-stone-100" x-text="pendingReorderPreview ? (pendingReorderPreview.available.length + pendingReorderPreview.adjusted.length) : 0"></strong> available item(s) from
                    <span class="font-mono font-semibold text-stone-900 dark:text-stone-100" x-text="pendingReorderPreview ? pendingReorderPreview.order_number : ''"></span>?
                </p>

                <template x-if="pendingReorderPreview && (pendingReorderPreview.summary.adjusted_count > 0 || pendingReorderPreview.summary.unavailable_count > 0 || pendingReorderPreview.summary.price_changed_count > 0)">
                    <ul class="rounded-lg border border-amber-200 dark:border-amber-800/70 bg-amber-50 dark:bg-amber-950/40 px-3.5 py-2.5 text-xs text-amber-900 dark:text-amber-200 space-y-1">
                        <li x-show="pendingReorderPreview.summary.adjusted_count > 0">
                            &bull; <span x-text="pendingReorderPreview.summary.adjusted_count"></span> item(s) adjusted to match current stock.
                        </li>
                        <li x-show="pendingReorderPreview.summary.unavailable_count > 0">
                            &bull; <span x-text="pendingReorderPreview.summary.unavailable_count"></span> item(s) unavailable and will be skipped.
                        </li>
                        <li x-show="pendingReorderPreview.summary.price_changed_count > 0">
                            &bull; <span x-text="pendingReorderPreview.summary.price_changed_count"></span> item(s) reflect updated catalog pricing.
                        </li>
                    </ul>
                </template>
            </div>

            <div class="px-5 py-3.5 border-t border-stone-200 dark:border-stone-800 bg-stone-50 dark:bg-stone-950/60 flex flex-col sm:flex-row items-stretch sm:items-center justify-end gap-2">
                <button
                    type="button"
                    @click="cancelReorderChoice()"
                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    @click="confirmReorder('replace')"
                    class="rounded-lg border border-red-200 dark:border-red-800/80 bg-red-50 dark:bg-red-950/50 hover:bg-red-100 dark:hover:bg-red-900/60 text-red-800 dark:text-red-300 px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer"
                >
                    Replace Cart
                </button>
                <button
                    type="button"
                    @click="confirmReorder('merge')"
                    class="rounded-lg bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-4 py-2 text-xs font-semibold transition-colors cursor-pointer"
                >
                    Merge with Cart
                </button>
            </div>
        </div>
    </div>

    <!-- Cancel Pending Order Confirmation Modal -->
    <div
        x-show="cancelModalOpen"
        x-cloak
        role="dialog"
        aria-modal="true"
        aria-label="Cancel Pending Order"
        class="fixed inset-0 z-[60] flex items-center justify-center p-3 sm:p-4 bg-stone-900/65 dark:bg-black/80"
        @keydown.escape.window="cancelModalOpen && closeCancelModal()"
    >
        <div
            @click.away="closeCancelModal()"
            class="bg-white dark:bg-stone-900 rounded-2xl shadow-xl border border-stone-200 dark:border-stone-800 max-w-md w-full overflow-hidden"
        >
            <div class="px-5 py-4 border-b border-stone-200 dark:border-stone-800 bg-red-50/70 dark:bg-red-950/40 flex items-center justify-between gap-2">
                <h3 class="text-base font-bold text-red-900 dark:text-red-200">Cancel Pending Order</h3>
                <button
                    type="button"
                    @click="closeCancelModal()"
                    :disabled="cancellingOrder"
                    class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-stone-400 hover:text-stone-700 dark:hover:text-stone-200 hover:bg-stone-200/60 dark:hover:bg-stone-800 text-lg leading-none cursor-pointer disabled:opacity-50"
                    aria-label="Close cancel order modal"
                >&times;</button>
            </div>

            <form @submit.prevent="confirmCancelOrder()" class="p-5 space-y-4">
                <p class="text-sm text-stone-600 dark:text-stone-300">
                    Are you sure you want to cancel order
                    <span class="font-mono font-semibold text-stone-900 dark:text-stone-100" x-text="activeOrder ? activeOrder.order_number : ''"></span>?
                    Reserved stock will be restored automatically and the supplier will be notified.
                </p>

                <div>
                    <label for="cancel-order-reason" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1.5">
                        Cancellation Reason <span class="font-normal text-stone-400 dark:text-stone-500">(optional)</span>
                    </label>
                    <textarea
                        id="cancel-order-reason"
                        x-model="cancelReason"
                        rows="3"
                        maxlength="1000"
                        placeholder="e.g. Placed duplicate order or need to adjust delivery date..."
                        class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-xs text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-red-500 focus:ring-2 focus:ring-red-500/20 outline-none"
                    ></textarea>
                </div>

                <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        @click="closeCancelModal()"
                        :disabled="cancellingOrder"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        Keep Order
                    </button>
                    <button
                        type="submit"
                        :disabled="cancellingOrder"
                        class="rounded-lg bg-red-600 hover:bg-red-700 dark:bg-red-600 dark:hover:bg-red-500 text-white px-4 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <span x-text="cancellingOrder ? 'Cancelling...' : 'Confirm Cancellation'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Save Past Order as Template Modal -->
    <div
        x-show="saveOrderTemplateModalOpen"
        x-cloak
        role="dialog"
        aria-modal="true"
        aria-label="Save Order as Template"
        class="fixed inset-0 z-[60] flex items-center justify-center p-3 sm:p-4 bg-stone-900/65 dark:bg-black/80"
        @keydown.escape.window="saveOrderTemplateModalOpen && closeSaveOrderTemplateModal()"
    >
        <div
            @click.away="closeSaveOrderTemplateModal()"
            class="bg-white dark:bg-stone-900 rounded-2xl shadow-xl border border-stone-200 dark:border-stone-800 max-w-md w-full overflow-hidden"
        >
            <div class="px-5 py-4 border-b border-stone-200 dark:border-stone-800 bg-stone-50 dark:bg-stone-950/60 flex items-center justify-between gap-2">
                <h3 class="text-base font-bold text-stone-900 dark:text-stone-100">Save Order as Standing List</h3>
                <button
                    type="button"
                    @click="closeSaveOrderTemplateModal()"
                    :disabled="savingOrderTemplate"
                    class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-stone-400 hover:text-stone-700 dark:hover:text-stone-200 hover:bg-stone-200/60 dark:hover:bg-stone-800 text-lg leading-none cursor-pointer disabled:opacity-50"
                    aria-label="Close save template modal"
                >&times;</button>
            </div>

            <form @submit.prevent="submitSaveOrderTemplate()" class="p-5 space-y-4">
                <p class="text-xs text-stone-600 dark:text-stone-400">
                    Create a reusable template from
                    <span class="font-mono font-semibold text-stone-900 dark:text-stone-100" x-text="activeOrder ? activeOrder.order_number : ''"></span>.
                    Prices will automatically stay aligned with live catalog pricing.
                </p>

                <div>
                    <label for="save-order-tpl-name" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1">List Name</label>
                    <input
                        id="save-order-tpl-name"
                        type="text"
                        maxlength="120"
                        required
                        x-model="saveOrderTemplateName"
                        placeholder="e.g. Monday Prep Basket"
                        class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                    >
                </div>

                <div>
                    <label for="save-order-tpl-notes" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1">
                        Default Delivery Notes <span class="font-normal text-stone-400 dark:text-stone-500">(optional)</span>
                    </label>
                    <textarea
                        id="save-order-tpl-notes"
                        rows="3"
                        maxlength="1000"
                        x-model="saveOrderTemplateNotes"
                        placeholder="e.g. Deliver before 08:00 at back kitchen entrance"
                        class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-xs text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                    ></textarea>
                </div>

                <p
                    x-show="saveOrderTemplateError"
                    x-text="saveOrderTemplateError"
                    class="text-xs text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-900/80 rounded-lg px-3 py-2"
                ></p>

                <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        @click="closeSaveOrderTemplateModal()"
                        :disabled="savingOrderTemplate"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="savingOrderTemplate"
                        class="rounded-lg bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-4 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <span x-text="savingOrderTemplate ? 'Saving...' : 'Save List'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Saved List Modal -->
    <div
        x-show="editTemplateModalOpen"
        x-cloak
        role="dialog"
        aria-modal="true"
        :aria-label="templateModalMode === 'create' ? 'New Saved List' : 'Edit Saved List'"
        class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4 bg-stone-900/60 dark:bg-black/75"
        @keydown.escape.window="editTemplateModalOpen && closeEditTemplateModal()"
    >
        <div
            @click.away="closeEditTemplateModal()"
            class="bg-white dark:bg-stone-900 rounded-2xl shadow-xl border border-stone-200 dark:border-stone-800 max-w-2xl w-full max-h-[92dvh] flex flex-col overflow-hidden"
        >
            <div class="px-4 sm:px-6 py-4 border-b border-stone-200 dark:border-stone-800 bg-stone-50 dark:bg-stone-950/60 flex items-center justify-between gap-2 shrink-0">
                <div>
                    <h3
                        class="text-base font-bold text-stone-900 dark:text-stone-100"
                        x-text="templateModalMode === 'create' ? 'New Saved List' : 'Edit Saved List'"
                    ></h3>
                    <p class="text-xs text-stone-500 dark:text-stone-400">
                        Live Estimate: <span class="font-mono font-semibold text-emerald-800 dark:text-emerald-400" x-text="formatPrice(editTemplateEstimatedTotal)"></span>
                    </p>
                </div>
                <button
                    type="button"
                    @click="closeEditTemplateModal()"
                    :disabled="savingTemplateEdit"
                    class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-stone-400 hover:text-stone-700 dark:hover:text-stone-200 hover:bg-stone-200/60 dark:hover:bg-stone-800 text-lg leading-none cursor-pointer disabled:opacity-50"
                    aria-label="Close saved list modal"
                >&times;</button>
            </div>

            <form @submit.prevent="saveEditedTemplate()" class="flex-1 flex flex-col overflow-hidden">
                <div class="p-4 sm:p-6 overflow-y-auto space-y-4 flex-1">
                    <div>
                        <label for="edit-tpl-name" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1">List Name</label>
                        <input
                            id="edit-tpl-name"
                            type="text"
                            maxlength="120"
                            required
                            x-model="editTemplateName"
                            placeholder="e.g. Weekly Kitchen Produce"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                        >
                    </div>

                    <div>
                        <label for="edit-tpl-notes" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1">
                            Default Delivery Notes <span class="font-normal text-stone-400 dark:text-stone-500">(optional)</span>
                        </label>
                        <textarea
                            id="edit-tpl-notes"
                            rows="2"
                            maxlength="1000"
                            x-model="editTemplateNotes"
                            placeholder="Optional default notes applied when loading this list"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-xs text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                        ></textarea>
                    </div>

                    <!-- Collapsible Inline Catalog Product Picker (Phase 21) -->
                    <div
                        class="rounded-xl border border-emerald-200/80 dark:border-emerald-900/70 bg-emerald-50/40 dark:bg-emerald-950/20 overflow-hidden"
                        data-template-product-picker="true"
                    >
                        <button
                            type="button"
                            @click="togglePickerPanel()"
                            :aria-expanded="pickerOpen.toString()"
                            aria-controls="template-product-picker-panel"
                            class="w-full px-3.5 py-2.5 flex items-center justify-between gap-2 text-left hover:bg-emerald-100/50 dark:hover:bg-emerald-950/40 transition-colors cursor-pointer"
                        >
                            <span class="inline-flex items-center gap-2 min-w-0">
                                <svg
                                    class="w-4 h-4 text-emerald-700 dark:text-emerald-400 shrink-0 transition-transform duration-150"
                                    :class="pickerOpen ? 'rotate-90' : ''"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2.2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <path d="M9 18l6-6-6-6"/>
                                </svg>
                                <span class="text-xs font-bold text-emerald-900 dark:text-emerald-200">+ Add Items from Catalog</span>
                                <span
                                    x-show="pickerLoaded"
                                    class="text-[11px] font-medium px-1.5 py-0.5 rounded-full bg-emerald-100 dark:bg-emerald-900/70 text-emerald-800 dark:text-emerald-300"
                                    x-text="pickerProducts.length + ' active'"
                                ></span>
                            </span>
                            <span
                                class="text-[11px] font-semibold text-emerald-700 dark:text-emerald-400 shrink-0"
                                x-text="pickerOpen ? 'Hide' : 'Browse'"
                            ></span>
                        </button>

                        <div
                            id="template-product-picker-panel"
                            x-show="pickerOpen"
                            class="border-t border-emerald-200/70 dark:border-emerald-900/60 bg-white dark:bg-stone-900/90 p-3 space-y-2.5"
                        >
                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                                <div class="relative sm:col-span-7">
                                    <label for="template-picker-search" class="sr-only">Search catalog products</label>
                                    <input
                                        id="template-picker-search"
                                        type="text"
                                        x-model="pickerSearch"
                                        placeholder="Search produce by name, SKU, or category..."
                                        class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 pl-3 pr-8 py-1.5 text-xs text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                                    >
                                    <button
                                        type="button"
                                        x-show="pickerSearch.trim() !== ''"
                                        @click="pickerSearch = ''"
                                        aria-label="Clear product search"
                                        class="absolute right-2 top-1/2 -translate-y-1/2 text-stone-400 hover:text-stone-700 dark:hover:text-stone-200 text-sm leading-none cursor-pointer"
                                    >&times;</button>
                                </div>
                                <div class="sm:col-span-5">
                                    <label for="template-picker-category" class="sr-only">Filter by category</label>
                                    <select
                                        id="template-picker-category"
                                        x-model="pickerCategory"
                                        class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-2.5 py-1.5 text-xs text-stone-900 dark:text-stone-100 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                                    >
                                        <option value="">All Categories</option>
                                        <template x-for="cat in pickerCategories" :key="cat.id">
                                            <option :value="cat.slug" x-text="cat.name"></option>
                                        </template>
                                    </select>
                                </div>
                            </div>

                            <template x-if="pickerLoading">
                                <div class="py-6 text-center text-xs text-stone-500 dark:text-stone-400">
                                    Loading catalog products...
                                </div>
                            </template>

                            <template x-if="!pickerLoading && pickerError !== ''">
                                <div class="rounded-lg border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/50 px-3 py-2 flex items-center justify-between gap-2 text-xs text-red-700 dark:text-red-300">
                                    <span x-text="pickerError"></span>
                                    <button
                                        type="button"
                                        @click="loadPickerCatalog(true)"
                                        class="font-semibold underline hover:no-underline shrink-0 cursor-pointer"
                                    >Retry</button>
                                </div>
                            </template>

                            <template x-if="!pickerLoading && pickerError === ''">
                                <div class="space-y-2">
                                    <div class="flex items-center justify-between text-[11px] text-stone-500 dark:text-stone-400">
                                        <span>
                                            Showing <strong class="text-stone-700 dark:text-stone-200" x-text="filteredPickerProducts.length"></strong>
                                            of <span x-text="pickerProducts.length"></span> products
                                        </span>
                                        <button
                                            type="button"
                                            x-show="pickerSearch.trim() !== '' || pickerCategory !== ''"
                                            @click="pickerSearch = ''; pickerCategory = ''"
                                            class="text-emerald-700 dark:text-emerald-400 font-semibold hover:underline cursor-pointer"
                                        >Reset filter</button>
                                    </div>

                                    <template x-if="filteredPickerProducts.length === 0">
                                        <div class="py-5 text-center text-xs text-stone-500 dark:text-stone-400 border border-dashed border-stone-200 dark:border-stone-800 rounded-lg">
                                            No matching produce found. Try another search term or category.
                                        </div>
                                    </template>

                                    <div
                                        x-show="filteredPickerProducts.length > 0"
                                        class="max-h-56 overflow-y-auto divide-y divide-stone-100 dark:divide-stone-800/80 rounded-lg border border-stone-200 dark:border-stone-800 bg-stone-50/40 dark:bg-stone-950/40"
                                    >
                                        <template x-for="product in filteredPickerProducts" :key="product.id">
                                            <div class="px-2.5 py-2 flex flex-col sm:flex-row sm:items-center justify-between gap-2 hover:bg-stone-50 dark:hover:bg-stone-800/40 transition-colors">
                                                <div class="flex items-center gap-2.5 min-w-0">
                                                    <img
                                                        x-show="product.image_path"
                                                        :src="resolveProductImage(product.image_path)"
                                                        :alt="product.description"
                                                        loading="lazy"
                                                        class="w-8 h-8 rounded-md object-cover border border-stone-200 dark:border-stone-700 shrink-0 bg-white dark:bg-stone-900"
                                                    >
                                                    <div class="min-w-0">
                                                        <div class="flex flex-wrap items-center gap-1.5">
                                                            <p class="text-xs font-semibold text-stone-900 dark:text-stone-100 truncate" x-text="product.description"></p>
                                                            <span
                                                                x-show="product.stock_quantity <= 0"
                                                                class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-100 dark:bg-amber-950/70 text-amber-800 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/70"
                                                            >Out of stock</span>
                                                        </div>
                                                        <p class="text-[11px] text-stone-500 dark:text-stone-400 truncate">
                                                            <span x-text="formatPrice(product.unit_price)"></span> / <span x-text="product.unit_name || 'Unit'"></span>
                                                            <span x-show="product.category_name" x-text="' · ' + product.category_name"></span>
                                                        </p>
                                                    </div>
                                                </div>

                                                <div class="flex items-center justify-end gap-1.5 shrink-0">
                                                    <template x-if="!isProductInEditTemplate(product.id)">
                                                        <button
                                                            type="button"
                                                            @click="addProductToEditTemplate(product)"
                                                            class="inline-flex items-center gap-1 rounded-md bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-2.5 py-1 text-[11px] font-semibold transition-colors cursor-pointer"
                                                        >
                                                            <span>+ Add</span>
                                                        </button>
                                                    </template>

                                                    <template x-if="isProductInEditTemplate(product.id)">
                                                        <div class="inline-flex items-center gap-1.5">
                                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 dark:bg-emerald-950/80 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/80">
                                                                In List
                                                            </span>
                                                            <button
                                                                type="button"
                                                                @click="decrementEditTemplateItem(product.id)"
                                                                class="w-6 h-6 rounded border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-800 dark:text-stone-200 font-bold text-xs cursor-pointer"
                                                                aria-label="Decrease quantity in list"
                                                            >&minus;</button>
                                                            <input
                                                                type="text"
                                                                data-template-picker-qty-input="true"
                                                                :inputmode="product.allow_decimal ? 'decimal' : 'numeric'"
                                                                :aria-label="'Quantity in list for ' + product.description"
                                                                :value="formatPickerItemQtyValue(product.id)"
                                                                @focus="$event.target.select()"
                                                                @change="commitEditTemplateItemQuantity(product.id, $event)"
                                                                @keydown.enter.prevent="$event.target.blur()"
                                                                class="w-14 rounded border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-1 py-0.5 text-center text-[11px] font-mono font-semibold text-stone-900 dark:text-stone-100 focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                                            >
                                                            <span class="text-[10px] font-medium text-stone-500 dark:text-stone-400" x-text="product.unit_name || 'Unit'"></span>
                                                            <button
                                                                type="button"
                                                                @click="incrementEditTemplateItem(product.id)"
                                                                class="w-6 h-6 rounded bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white font-bold text-xs cursor-pointer"
                                                                aria-label="Increase quantity in list"
                                                            >+</button>
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">
                                Items (<span x-text="editTemplateItems.length"></span>)
                            </span>
                        </div>
                        <template x-if="editTemplateItems.length === 0">
                            <div class="rounded-lg border border-dashed border-stone-300 dark:border-stone-700 bg-stone-50/60 dark:bg-stone-950/40 px-4 py-6 text-center text-xs text-stone-500 dark:text-stone-400">
                                No items in this list yet. Use <strong>+ Add Items from Catalog</strong> above to add produce.
                            </div>
                        </template>
                        <div x-show="editTemplateItems.length > 0" class="space-y-2">
                            <template x-for="item in editTemplateItems" :key="item.product_id">
                                <div class="rounded-lg border border-stone-200 dark:border-stone-800 bg-stone-50/70 dark:bg-stone-800/50 p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <p class="text-xs sm:text-sm font-semibold text-stone-900 dark:text-stone-100 truncate" x-text="item.description"></p>
                                            <span
                                                x-show="item.is_active && item.stock_quantity <= 0"
                                                class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-100 dark:bg-amber-950/70 text-amber-800 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/70"
                                            >Out of stock</span>
                                        </div>
                                        <p class="text-[11px] text-stone-500 dark:text-stone-400">
                                            <span x-text="formatPrice(item.unit_price)"></span> / <span x-text="item.unit_name"></span>
                                            <span x-show="!item.is_active" class="text-red-600 dark:text-red-400 font-semibold"> · Inactive</span>
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap items-center justify-between sm:justify-end gap-2 shrink-0">
                                        <div
                                            x-show="item.allow_decimal"
                                            class="inline-flex items-center gap-1"
                                        >
                                            <label
                                                :for="'template-step-' + item.product_id"
                                                class="sr-only"
                                            >
                                                Step size
                                            </label>
                                            <select
                                                :id="'template-step-' + item.product_id"
                                                data-template-step-select="true"
                                                :aria-label="'Step size for ' + item.description"
                                                :value="String(item.stepSize)"
                                                @change="setEditTemplateItemStep(item.product_id, $event.target.value)"
                                                class="rounded-md border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-1.5 py-1 text-[11px] font-semibold text-stone-800 dark:text-stone-200 focus:outline-none focus:ring-2 focus:ring-emerald-500 cursor-pointer"
                                            >
                                                <template x-for="opt in decimalStepOptions" :key="opt">
                                                    <option
                                                        :value="String(opt)"
                                                        :selected="item.stepSize === opt"
                                                        x-text="formatStepLabel(opt, item.unit_name)"
                                                    ></option>
                                                </template>
                                            </select>
                                        </div>

                                        <div class="inline-flex items-center gap-1.5">
                                            <button
                                                type="button"
                                                @click="decrementEditTemplateItem(item.product_id)"
                                                class="w-7 h-7 rounded-md border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-800 dark:text-stone-200 font-bold text-xs cursor-pointer"
                                                aria-label="Decrease quantity"
                                            >&minus;</button>
                                            <div class="inline-flex items-center gap-1">
                                                <input
                                                    type="text"
                                                    data-template-qty-input="true"
                                                    :inputmode="item.allow_decimal ? 'decimal' : 'numeric'"
                                                    :aria-label="'Quantity for ' + item.description + ' in ' + item.unit_name"
                                                    :value="formatEditableQtyValue(item)"
                                                    @focus="$event.target.select()"
                                                    @change="commitEditTemplateItemQuantity(item.product_id, $event)"
                                                    @keydown.enter.prevent="$event.target.blur()"
                                                    class="w-16 rounded-md border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-1.5 py-1 text-center text-xs font-mono font-semibold text-stone-900 dark:text-stone-100 focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                                >
                                                <span class="text-[11px] font-medium text-stone-600 dark:text-stone-400" x-text="item.unit_name"></span>
                                            </div>
                                            <button
                                                type="button"
                                                @click="incrementEditTemplateItem(item.product_id)"
                                                class="w-7 h-7 rounded-md bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white font-bold text-xs cursor-pointer"
                                                aria-label="Increase quantity"
                                            >+</button>
                                        </div>

                                        <button
                                            type="button"
                                            @click="removeEditTemplateItem(item.product_id)"
                                            class="text-xs font-medium text-stone-500 dark:text-stone-400 hover:text-red-600 dark:hover:text-red-400 px-1.5 py-1 cursor-pointer"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <p
                        x-show="editTemplateError"
                        x-text="editTemplateError"
                        class="text-xs text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-950/50 border border-red-200 dark:border-red-900/80 rounded-lg px-3 py-2"
                    ></p>
                </div>

                <div class="px-4 sm:px-6 py-3.5 border-t border-stone-200 dark:border-stone-800 bg-stone-50 dark:bg-stone-950/60 flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2 shrink-0">
                    <button
                        type="button"
                        @click="closeEditTemplateModal()"
                        :disabled="savingTemplateEdit"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="savingTemplateEdit"
                        class="rounded-lg bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-4 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <span x-text="savingTemplateEdit ? 'Saving...' : (templateModalMode === 'create' ? 'Create Saved List' : 'Save Changes')"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Saved List Confirmation Modal -->
    <div
        x-show="deleteTemplateModalOpen"
        x-cloak
        role="dialog"
        aria-modal="true"
        aria-label="Delete Saved List"
        class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-stone-900/65 dark:bg-black/80"
        @keydown.escape.window="deleteTemplateModalOpen && closeDeleteTemplateModal()"
    >
        <div
            @click.away="closeDeleteTemplateModal()"
            class="bg-white dark:bg-stone-900 rounded-2xl shadow-xl border border-stone-200 dark:border-stone-800 max-w-md w-full overflow-hidden"
        >
            <div class="px-5 py-4 border-b border-stone-200 dark:border-stone-800 bg-red-50/70 dark:bg-red-950/40 flex items-center justify-between gap-2">
                <h3 class="text-base font-bold text-red-900 dark:text-red-200">Delete Saved List</h3>
                <button
                    type="button"
                    @click="closeDeleteTemplateModal()"
                    :disabled="deletingTemplateBusy"
                    class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-stone-400 hover:text-stone-700 dark:hover:text-stone-200 hover:bg-stone-200/60 dark:hover:bg-stone-800 text-lg leading-none cursor-pointer disabled:opacity-50"
                    aria-label="Close delete modal"
                >&times;</button>
            </div>

            <div class="p-5 space-y-4">
                <p class="text-sm text-stone-600 dark:text-stone-300">
                    Are you sure you want to delete
                    <strong class="text-stone-900 dark:text-stone-100" x-text="deletingTemplate ? deletingTemplate.name : ''"></strong>?
                    This action cannot be undone.
                </p>

                <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2">
                    <button
                        type="button"
                        @click="closeDeleteTemplateModal()"
                        :disabled="deletingTemplateBusy"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        Keep List
                    </button>
                    <button
                        type="button"
                        @click="confirmDeleteTemplate()"
                        :disabled="deletingTemplateBusy"
                        class="rounded-lg bg-red-600 hover:bg-red-700 dark:bg-red-600 dark:hover:bg-red-500 text-white px-4 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <span x-text="deletingTemplateBusy ? 'Deleting...' : 'Delete List'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
