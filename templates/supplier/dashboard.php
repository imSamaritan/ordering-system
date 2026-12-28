<?php
/**
 * @var string $basePath
 * @var string|null $initialTab
 */
$allowedTabs = ['orders', 'companies', 'insights', 'inventory', 'profile'];
$tab = in_array($initialTab ?? 'orders', $allowedTabs, true) ? (string) ($initialTab ?? 'orders') : 'orders';
$supplierNavMode = 'dashboard';
$supplierSubtitle = 'Fulfill active incoming orders, track scheduled deliveries, manage buyer accounts, and maintain your fresh produce catalog.';
?>
<div x-data="supplierDashboardPage('<?= $tab ?>')" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-8 space-y-5 sm:space-y-6">
    <?php require __DIR__ . '/partials/nav.php'; ?>

    <!-- ===================== TAB 0: UNIFIED INCOMING ORDERS QUEUE ===================== -->
    <div x-show="activeTab === 'orders'" class="space-y-5 sm:space-y-6">
        <!-- Queue KPI Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <div class="rounded-xl border border-amber-200 dark:border-amber-800/70 bg-amber-50/70 dark:bg-amber-950/35 p-4 sm:p-5 shadow-xs">
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-amber-800 dark:text-amber-300">Pending Review</div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-amber-950 dark:text-amber-100" x-text="queueSummary.pending_count"></div>
                <div class="mt-1 text-[11px] sm:text-xs text-amber-800 dark:text-amber-300">
                    In pipeline: <span x-text="queueSummary.received_count + queueSummary.in_progress_count + queueSummary.shipping_count"></span>
                </div>
            </div>

            <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Due Today</div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100" x-text="queueSummary.due_today_count"></div>
                <div class="mt-1 text-[11px] sm:text-xs" :class="queueSummary.overdue_count > 0 ? 'text-red-700 dark:text-red-400 font-semibold' : 'text-stone-500 dark:text-stone-400'">
                    <span x-text="queueSummary.overdue_count"></span> overdue &middot; <span x-text="queueSummary.due_tomorrow_count"></span> tomorrow
                </div>
            </div>

            <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Open Queue Orders</div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100" x-text="queueSummary.count"></div>
                <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">
                    <span x-text="queueSummary.received_count"></span> received &middot; <span x-text="queueSummary.in_progress_count"></span> picking &middot; <span x-text="queueSummary.shipping_count"></span> shipping
                </div>
            </div>

            <div class="rounded-xl border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/80 dark:bg-emerald-950/40 p-4 sm:p-5 shadow-xs">
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-emerald-800 dark:text-emerald-300" x-text="selectedQueueOrderIds.length > 0 ? 'Selected Active Revenue' : 'Active Queue Revenue'"></div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-emerald-950 dark:text-emerald-100 truncate" x-text="formatPrice(selectedQueueActiveRevenue())"></div>
                <div class="mt-1 text-[11px] sm:text-xs text-emerald-700 dark:text-emerald-400" x-text="selectedQueueOrderIds.length > 0 ? (selectedQueueOrderIds.length + ' selected on page') : 'Open fulfillment pipeline'"></div>
            </div>
        </div>

        <!-- Status Queue Pills + Delivery Schedule & Search Filters -->
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 shadow-xs space-y-4">
            <!-- Status Queue Pills -->
            <div class="flex items-center gap-1.5 overflow-x-auto pb-1">
                <template x-for="pill in queueStatusPills" :key="pill.id">
                    <button
                        type="button"
                        @click="selectQueueStatus(pill.id)"
                        class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold border transition-colors cursor-pointer"
                        :class="queueStatusFilter === pill.id
                            ? 'bg-emerald-800 dark:bg-emerald-600 text-white border-emerald-800 dark:border-emerald-600'
                            : 'bg-stone-50 dark:bg-stone-950 text-stone-700 dark:text-stone-300 border-stone-200 dark:border-stone-700 hover:bg-stone-100 dark:hover:bg-stone-800'"
                    >
                        <span x-text="pill.label"></span>
                        <span
                            class="inline-flex items-center justify-center min-w-[1.25rem] px-1.5 py-0.2 rounded-full text-[11px]"
                            :class="queueStatusFilter === pill.id
                                ? 'bg-white/20 text-white'
                                : 'bg-stone-200/80 dark:bg-stone-800 text-stone-700 dark:text-stone-300'"
                            x-text="queueStatusCount(pill.id)"
                        ></span>
                    </button>
                </template>
            </div>

            <!-- Delivery Schedule & Order Date Quick Presets -->
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2.5 pt-2 border-t border-stone-100 dark:border-stone-800">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400 mr-1">Delivery:</span>
                    <template x-for="sched in deliveryScheduleOptions" :key="sched.id">
                        <button
                            type="button"
                            @click="selectDeliverySchedule(sched.id)"
                            class="px-2.5 py-1 rounded-lg text-xs font-semibold border transition-colors cursor-pointer"
                            :class="queueDeliverySchedule === sched.id
                                ? 'bg-stone-900 dark:bg-emerald-600 text-white border-stone-900 dark:border-emerald-600'
                                : 'bg-white dark:bg-stone-950 text-stone-700 dark:text-stone-300 border-stone-200 dark:border-stone-700 hover:bg-stone-100 dark:hover:bg-stone-800'"
                            x-text="sched.label"
                        ></button>
                    </template>
                </div>

                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400 mr-1">Ordered:</span>
                    <template x-for="preset in datePresetOptions" :key="preset.id">
                        <button
                            type="button"
                            @click="applyQueueDatePreset(preset.id)"
                            class="px-2.5 py-1 rounded-lg text-xs font-medium border transition-colors cursor-pointer"
                            :class="isQueueDatePresetActive(preset.id)
                                ? 'bg-emerald-100 dark:bg-emerald-950/70 text-emerald-900 dark:text-emerald-200 border-emerald-300 dark:border-emerald-700 font-semibold'
                                : 'bg-white dark:bg-stone-950 text-stone-600 dark:text-stone-400 border-stone-200 dark:border-stone-700 hover:bg-stone-100 dark:hover:bg-stone-800'"
                            x-text="preset.label"
                        ></button>
                    </template>
                </div>
            </div>

            <!-- Search & Date Range Filter Form -->
            <form @submit.prevent="loadOrdersQueue(true)" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 pt-2 border-t border-stone-100 dark:border-stone-800">
                <input
                    type="text"
                    x-model="queueBuyerSearch"
                    placeholder="Buyer, contact, or email..."
                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
                >
                <input
                    type="text"
                    x-model="queueOrderNumber"
                    placeholder="Order #..."
                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
                >
                <input
                    type="text"
                    x-model="queuePoNumber"
                    placeholder="PO / Ref #..."
                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
                >
                <input
                    type="text"
                    x-model="queueProductSearch"
                    placeholder="Product name..."
                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
                >
                <div class="grid grid-cols-2 gap-1.5">
                    <input
                        type="date"
                        x-model="queueDateFrom"
                        aria-label="Order date from"
                        class="w-full min-w-0 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-2 py-2 text-xs text-stone-900 dark:text-stone-100 outline-none focus:border-emerald-500"
                    >
                    <input
                        type="date"
                        x-model="queueDateTo"
                        aria-label="Order date to"
                        class="w-full min-w-0 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-2 py-2 text-xs text-stone-900 dark:text-stone-100 outline-none focus:border-emerald-500"
                    >
                </div>
                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="flex-1 rounded-lg bg-stone-900 hover:bg-stone-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        Apply
                    </button>
                    <button
                        type="button"
                        @click="clearQueueFilters()"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3 py-2 text-xs font-medium transition-colors cursor-pointer"
                    >
                        Reset
                    </button>
                </div>
            </form>

            <!-- Phase 28: Supplier Queue Export Controls (CSV & PDF) -->
            <div class="pt-3 border-t border-stone-200 dark:border-stone-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                <div class="text-[11px] font-medium text-stone-500 dark:text-stone-400">
                    <span class="font-semibold uppercase tracking-wider text-stone-600 dark:text-stone-300">Exports &amp; Pick Lists:</span>
                    <span
                        class="ml-1"
                        x-text="selectedQueueOrderIds.length > 0
                            ? ('Scoped to ' + selectedQueueOrderIds.length + (selectedQueueOrderIds.length === 1 ? ' selected order' : ' selected orders'))
                            : 'Scoped to current queue filters'"
                    ></span>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        type="button"
                        @click="downloadQueueCsv('summary')"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-2.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        CSV Summary
                    </button>
                    <button
                        type="button"
                        @click="downloadQueueCsv('items')"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-2.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        CSV Line Items
                    </button>
                    <button
                        type="button"
                        @click="downloadQueueCsv('picklist')"
                        class="rounded-lg border border-amber-300 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/50 hover:bg-amber-100 dark:hover:bg-amber-900/60 text-amber-900 dark:text-amber-200 px-2.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        Picking List CSV
                    </button>
                    <button
                        type="button"
                        @click="downloadQueuePdf('picklist')"
                        class="rounded-lg border border-emerald-300 dark:border-emerald-700 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-2.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        Picking Sheet PDF
                    </button>
                    <button
                        type="button"
                        @click="downloadQueuePdf('statement')"
                        class="rounded-lg bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-2.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        Statement PDF
                    </button>
                </div>
            </div>
        </div>

        <!-- Bulk Fulfillment Action Bar (visible when orders are selected) -->
        <template x-if="selectedQueueOrderIds.length > 0">
            <div data-bulk-action-bar class="rounded-xl border border-emerald-300 dark:border-emerald-700 bg-emerald-50/90 dark:bg-emerald-950/50 p-3.5 sm:p-4 shadow-xs flex flex-col lg:flex-row lg:items-center gap-3">
                <div class="flex items-center justify-between lg:justify-start gap-3 shrink-0">
                    <div class="text-xs sm:text-sm font-bold text-emerald-950 dark:text-emerald-100">
                        <span x-text="selectedQueueOrderIds.length"></span>
                        <span x-text="selectedQueueOrderIds.length === 1 ? 'order selected' : 'orders selected'"></span>
                    </div>
                    <button
                        type="button"
                        @click="clearQueueSelection()"
                        class="text-xs font-semibold text-emerald-800 dark:text-emerald-300 hover:underline cursor-pointer"
                    >
                        Clear
                    </button>
                </div>

                <template x-if="bulkStatusContext().actions.length > 0">
                    <input
                        type="text"
                        x-model="bulkNote"
                        placeholder="Optional shared note for buyers (e.g. Dispatched on morning route)..."
                        class="flex-1 min-w-0 rounded-lg border border-emerald-200 dark:border-emerald-800 bg-white dark:bg-stone-900 px-3 py-2 text-xs text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
                    >
                </template>

                <template x-if="bulkStatusContext().allTerminal">
                    <div data-bulk-status-hint class="flex-1 text-xs font-medium text-stone-600 dark:text-stone-300" x-text="bulkStatusContext().hint"></div>
                </template>

                <template x-if="bulkStatusContext().actions.length > 0">
                    <div class="flex flex-wrap gap-2 shrink-0">
                        <template x-for="action in bulkStatusContext().actions" :key="action.status">
                            <button
                                type="button"
                                :data-bulk-status="action.status"
                                :disabled="bulkUpdating"
                                @click="applyBulkStatus(action.status)"
                                :class="action.buttonClass"
                                x-text="action.label"
                            ></button>
                        </template>
                    </div>
                </template>
            </div>
        </template>

        <template x-if="queueError !== ''">
            <div class="rounded-xl border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300" x-text="queueError"></div>
        </template>

        <!-- Orders Queue Table / Mobile Cards -->
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 shadow-xs overflow-hidden">
            <template x-if="queueLoading">
                <div class="p-8 sm:p-10 text-center text-sm text-stone-500 dark:text-stone-400">
                    Loading incoming orders queue...
                </div>
            </template>

            <template x-if="!queueLoading && queueOrders.length === 0 && queueError === ''">
                <div class="p-8 sm:p-10 text-center text-sm text-stone-500 dark:text-stone-400">
                    No orders matched your current queue filters.
                </div>
            </template>

            <!-- Mobile Orders Queue Cards -->
            <template x-if="!queueLoading && queueOrders.length > 0">
                <div class="md:hidden divide-y divide-stone-200 dark:divide-stone-800">
                    <div class="px-4 py-2.5 bg-stone-50 dark:bg-stone-950/60 flex items-center justify-between text-xs">
                        <label class="inline-flex items-center gap-2 font-semibold text-stone-700 dark:text-stone-300 cursor-pointer">
                            <input
                                type="checkbox"
                                :checked="allQueuePageSelected()"
                                @change="toggleSelectAllQueuePage()"
                                class="rounded border-stone-300 dark:border-stone-600 text-emerald-600 focus:ring-emerald-500"
                            >
                            <span>Select all on page</span>
                        </label>
                        <span class="text-stone-500 dark:text-stone-400" x-text="queuePagination.total + ' matched'"></span>
                    </div>

                    <template x-for="order in queueOrders" :key="order.id">
                        <div class="p-4 space-y-2.5 transition-colors duration-500" :class="isOrderHighlighted(order.id) ? 'bg-amber-50/80 dark:bg-amber-950/35' : (isQueueOrderSelected(order.id) ? 'bg-emerald-50/40 dark:bg-emerald-950/20' : '')">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex items-start gap-2.5 min-w-0">
                                    <input
                                        type="checkbox"
                                        :checked="isQueueOrderSelected(order.id)"
                                        @change="toggleQueueOrderSelection(order.id)"
                                        class="mt-1 rounded border-stone-300 dark:border-stone-600 text-emerald-600 focus:ring-emerald-500"
                                    >
                                    <div class="min-w-0">
                                        <div class="font-mono text-sm font-bold text-stone-900 dark:text-stone-100 truncate" x-text="order.order_number"></div>
                                        <div class="text-xs font-semibold text-stone-700 dark:text-stone-300 truncate" x-text="order.customer ? (order.customer.company_name || order.customer.contact_name) : 'Buyer'"></div>
                                        <div class="text-[11px] text-stone-500 dark:text-stone-400 mt-0.5" x-text="'Ordered: ' + order.ordered_at"></div>
                                        <div x-show="order.po_number || order.requested_delivery_date" class="flex flex-wrap items-center gap-x-2 gap-y-1 mt-1 text-[11px] text-emerald-800 dark:text-emerald-300">
                                            <span x-show="order.po_number" class="font-mono font-semibold" x-text="'PO: ' + order.po_number"></span>
                                            <span x-show="order.requested_delivery_date" x-text="'Delivery: ' + order.requested_delivery_date"></span>
                                            <span
                                                x-show="deliveryUrgency(order)"
                                                data-delivery-urgency-badge="true"
                                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                                :class="deliveryUrgencyBadgeClass(order)"
                                                x-text="deliveryUrgencyLabel(order)"
                                            ></span>
                                        </div>
                                    </div>
                                </div>
                                <span
                                    class="shrink-0 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border"
                                    :class="statusBadgeClass(order.status)"
                                    x-text="statusLabel(order.status)"
                                ></span>
                            </div>

                            <div class="flex items-center justify-between text-xs text-stone-600 dark:text-stone-400 pl-6">
                                <span><strong class="text-stone-900 dark:text-stone-100" x-text="order.item_count ?? 0"></strong> item(s)</span>
                                <span class="text-sm font-bold text-stone-900 dark:text-stone-100 font-mono" x-text="formatPrice(order.total_amount)"></span>
                            </div>

                            <div class="pl-6 flex items-center gap-2">
                                <button
                                    type="button"
                                    @click="openOrderModal(order.id)"
                                    class="flex-1 rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3 py-2 text-xs font-semibold transition-colors cursor-pointer"
                                >
                                    Manage Order
                                </button>
                                <button
                                    x-show="canDownloadPackingSlip(order)"
                                    type="button"
                                    @click="downloadPackingSlip(order)"
                                    data-packing-slip-shortcut="true"
                                    title="Download Packing Slip (PDF)"
                                    :aria-label="'Download Packing Slip for ' + order.order_number"
                                    class="shrink-0 inline-flex items-center justify-center rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-2.5 py-2 transition-colors cursor-pointer"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </template>

            <!-- Desktop Orders Queue Table -->
            <template x-if="!queueLoading && queueOrders.length > 0">
                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-stone-200 dark:divide-stone-800 text-sm">
                        <thead class="bg-stone-50 dark:bg-stone-950/60 text-xs uppercase tracking-wider text-stone-500 dark:text-stone-400">
                            <tr>
                                <th class="px-4 py-3 text-left w-10">
                                    <input
                                        type="checkbox"
                                        :checked="allQueuePageSelected()"
                                        @change="toggleSelectAllQueuePage()"
                                        aria-label="Select all orders on page"
                                        class="rounded border-stone-300 dark:border-stone-600 text-emerald-600 focus:ring-emerald-500"
                                    >
                                </th>
                                <th class="px-4 py-3 text-left font-semibold">Order # / PO</th>
                                <th class="px-4 py-3 text-left font-semibold">Buyer</th>
                                <th class="px-4 py-3 text-left font-semibold">
                                    <button type="button" @click="toggleQueueSort('ordered_at')" class="inline-flex items-center gap-1 hover:text-stone-900 dark:hover:text-stone-100 cursor-pointer uppercase">
                                        <span>Ordered</span>
                                        <span x-text="queueSortIndicator('ordered_at')"></span>
                                    </button>
                                </th>
                                <th class="px-4 py-3 text-left font-semibold">
                                    <button type="button" @click="toggleQueueSort('requested_delivery_date')" class="inline-flex items-center gap-1 hover:text-stone-900 dark:hover:text-stone-100 cursor-pointer uppercase">
                                        <span>Delivery</span>
                                        <span x-text="queueSortIndicator('requested_delivery_date')"></span>
                                    </button>
                                </th>
                                <th class="px-4 py-3 text-left font-semibold">
                                    <button type="button" @click="toggleQueueSort('status')" class="inline-flex items-center gap-1 hover:text-stone-900 dark:hover:text-stone-100 cursor-pointer uppercase">
                                        <span>Status</span>
                                        <span x-text="queueSortIndicator('status')"></span>
                                    </button>
                                </th>
                                <th class="px-4 py-3 text-right font-semibold">Items</th>
                                <th class="px-4 py-3 text-right font-semibold">
                                    <button type="button" @click="toggleQueueSort('total_amount')" class="inline-flex items-center gap-1 hover:text-stone-900 dark:hover:text-stone-100 cursor-pointer uppercase">
                                        <span>Total</span>
                                        <span x-text="queueSortIndicator('total_amount')"></span>
                                    </button>
                                </th>
                                <th class="px-4 py-3 text-right font-semibold">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100 dark:divide-stone-800">
                            <template x-for="order in queueOrders" :key="order.id">
                                <tr
                                    class="hover:bg-stone-50/80 dark:hover:bg-stone-800/60 transition-colors duration-500"
                                    :class="isOrderHighlighted(order.id) ? 'bg-amber-50/80 dark:bg-amber-950/35' : (isQueueOrderSelected(order.id) ? 'bg-emerald-50/40 dark:bg-emerald-950/20' : '')"
                                >
                                    <td class="px-4 py-3">
                                        <input
                                            type="checkbox"
                                            :checked="isQueueOrderSelected(order.id)"
                                            @change="toggleQueueOrderSelection(order.id)"
                                            :aria-label="'Select order ' + order.order_number"
                                            class="rounded border-stone-300 dark:border-stone-600 text-emerald-600 focus:ring-emerald-500"
                                        >
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="font-mono font-semibold text-stone-900 dark:text-stone-100" x-text="order.order_number"></div>
                                        <div x-show="order.po_number" class="text-[11px] font-mono text-emerald-800 dark:text-emerald-300 mt-0.5" x-text="'PO: ' + order.po_number"></div>
                                    </td>
                                    <td class="px-4 py-3 max-w-[220px]">
                                        <div class="font-semibold text-stone-900 dark:text-stone-100 truncate" x-text="order.customer ? (order.customer.company_name || order.customer.contact_name) : 'Buyer'"></div>
                                        <div class="text-xs text-stone-500 dark:text-stone-400 truncate" x-text="order.customer ? order.customer.email : ''"></div>
                                    </td>
                                    <td class="px-4 py-3 text-stone-600 dark:text-stone-400 whitespace-nowrap text-xs" x-text="order.ordered_at"></td>
                                    <td class="px-4 py-3 whitespace-nowrap text-xs">
                                        <div class="flex flex-col items-start gap-1">
                                            <span x-show="order.requested_delivery_date" class="font-medium text-emerald-800 dark:text-emerald-300" x-text="order.requested_delivery_date"></span>
                                            <span x-show="!order.requested_delivery_date" class="text-stone-400 dark:text-stone-500">&mdash;</span>
                                            <span
                                                x-show="deliveryUrgency(order)"
                                                data-delivery-urgency-badge="true"
                                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                                :class="deliveryUrgencyBadgeClass(order)"
                                                x-text="deliveryUrgencyLabel(order)"
                                            ></span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border"
                                            :class="statusBadgeClass(order.status)"
                                            x-text="statusLabel(order.status)"
                                        ></span>
                                    </td>
                                    <td class="px-4 py-3 text-right text-stone-600 dark:text-stone-400" x-text="order.item_count ?? 0"></td>
                                    <td class="px-4 py-3 text-right font-semibold text-stone-900 dark:text-stone-100 whitespace-nowrap font-mono" x-text="formatPrice(order.total_amount)"></td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            <button
                                                x-show="canDownloadPackingSlip(order)"
                                                type="button"
                                                @click="downloadPackingSlip(order)"
                                                data-packing-slip-shortcut="true"
                                                title="Download Packing Slip (PDF)"
                                                :aria-label="'Download Packing Slip for ' + order.order_number"
                                                class="inline-flex items-center justify-center rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 p-1.5 transition-colors cursor-pointer"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                                                </svg>
                                            </button>
                                            <button
                                                type="button"
                                                @click="openOrderModal(order.id)"
                                                class="rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3 py-1 text-xs font-semibold transition-colors cursor-pointer"
                                            >
                                                Manage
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
            <template x-if="!queueLoading && queuePagination.total > 0">
                <div class="px-4 py-3 border-t border-stone-200 dark:border-stone-800 bg-stone-50 dark:bg-stone-950/60 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs text-stone-600 dark:text-stone-400">
                    <div>
                        Showing <strong class="text-stone-900 dark:text-stone-100" x-text="queuePageStart()"></strong>&ndash;<strong class="text-stone-900 dark:text-stone-100" x-text="queuePageEnd()"></strong>
                        of <strong class="text-stone-900 dark:text-stone-100" x-text="queuePagination.total"></strong> orders
                    </div>
                    <div class="flex items-center gap-2" x-show="queuePagination.total_pages > 1">
                        <button
                            type="button"
                            :disabled="queuePagination.page <= 1"
                            @click="goToQueuePage(queuePagination.page - 1)"
                            class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 px-3 py-1.5 font-semibold text-stone-700 dark:text-stone-300 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                            Previous
                        </button>
                        <span>
                            Page <strong class="text-stone-900 dark:text-stone-100" x-text="queuePagination.page"></strong>
                            of <strong class="text-stone-900 dark:text-stone-100" x-text="queuePagination.total_pages"></strong>
                        </span>
                        <button
                            type="button"
                            :disabled="queuePagination.page >= queuePagination.total_pages"
                            @click="goToQueuePage(queuePagination.page + 1)"
                            class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 px-3 py-1.5 font-semibold text-stone-700 dark:text-stone-300 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                            Next
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- ===================== TAB 1: COMPANIES & ORDERS ===================== -->
    <div x-show="activeTab === 'companies'" x-cloak class="space-y-5 sm:space-y-6">
        <!-- Supplier KPI Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Buyer Accounts</div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100" x-text="companiesSummary.total_companies"></div>
                <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">Customers &amp; companies</div>
            </div>

            <div class="rounded-xl border border-amber-200 dark:border-amber-800/70 bg-amber-50/70 dark:bg-amber-950/35 p-4 sm:p-5 shadow-xs">
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-amber-800 dark:text-amber-300">Pending Review</div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-amber-950 dark:text-amber-100" x-text="companiesSummary.pending_orders"></div>
                <div class="mt-1 text-[11px] sm:text-xs text-amber-800 dark:text-amber-300">
                    In pipeline: <span x-text="companiesSummary.in_progress_orders"></span>
                </div>
            </div>

            <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Total Orders</div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100" x-text="companiesSummary.total_orders"></div>
                <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">
                    <span x-text="companiesSummary.delivered_orders"></span> delivered
                </div>
            </div>

            <div class="rounded-xl border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/80 dark:bg-emerald-950/40 p-4 sm:p-5 shadow-xs">
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-emerald-800 dark:text-emerald-300">Active Revenue</div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-emerald-950 dark:text-emerald-100 truncate" x-text="formatPrice(companiesSummary.total_revenue)"></div>
                <div class="mt-1 text-[11px] sm:text-xs text-emerald-700 dark:text-emerald-400">Excluding declined &amp; cancelled</div>
            </div>
        </div>

        <!-- Company Search, Role, Activity & Sort Bar -->
        <form @submit.prevent="loadCompanies()" class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 shadow-xs grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
            <input
                type="text"
                x-model="companySearch"
                placeholder="Search name, contact, email, phone, or location..."
                class="sm:col-span-2 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 outline-none"
            >
            <select
                x-model="companyRoleFilter"
                @change="loadCompanies()"
                aria-label="Filter buyers by role"
                class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-800 dark:text-stone-200 outline-none focus:border-emerald-500"
            >
                <option value="all">All Roles</option>
                <option value="company">Companies</option>
                <option value="customer">Retail Customers</option>
            </select>
            <select
                x-model="companyActivityFilter"
                @change="loadCompanies()"
                aria-label="Filter buyers by activity"
                class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-800 dark:text-stone-200 outline-none focus:border-emerald-500"
            >
                <option value="all">All Accounts</option>
                <option value="pending">Has Pending Orders</option>
                <option value="active">Active Accounts</option>
                <option value="inactive">Suspended Accounts</option>
            </select>
            <select
                x-model="companySortBy"
                @change="loadCompanies()"
                aria-label="Sort buyers"
                class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-800 dark:text-stone-200 outline-none focus:border-emerald-500"
            >
                <option value="orders">Sort: Most Orders</option>
                <option value="spend">Sort: Highest Spend</option>
                <option value="pending">Sort: Most Pending</option>
                <option value="last_ordered">Sort: Recent Activity</option>
                <option value="name">Sort: Name (A–Z)</option>
            </select>
            <div class="flex gap-2">
                <button
                    type="submit"
                    class="flex-1 rounded-lg bg-stone-900 hover:bg-stone-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-4 py-2 text-xs font-semibold transition-colors cursor-pointer"
                >
                    Apply
                </button>
                <button
                    type="button"
                    x-show="companySearch !== '' || companyRoleFilter !== 'all' || companyActivityFilter !== 'all' || companySortBy !== 'orders'"
                    @click="clearCompanyFilters()"
                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3 py-2 text-xs font-medium transition-colors cursor-pointer"
                >
                    Reset
                </button>
            </div>
        </form>

        <template x-if="companiesError !== ''">
            <div class="rounded-xl border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300" x-text="companiesError"></div>
        </template>

        <template x-if="companiesLoading">
            <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-8 sm:p-10 text-center text-sm text-stone-500 dark:text-stone-400">
                Loading company accounts...
            </div>
        </template>

        <template x-if="!companiesLoading && companies.length === 0 && companiesError === ''">
            <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-8 sm:p-10 text-center text-sm text-stone-500 dark:text-stone-400">
                No customer or company accounts matched your search.
            </div>
        </template>

        <!-- Company Cards Grid -->
        <div x-show="!companiesLoading && companies.length > 0" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <template x-for="company in companies" :key="company.id">
                <div
                    class="rounded-xl border bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs flex flex-col justify-between gap-4 transition-all"
                    :class="[
                        selectedCompany && selectedCompany.id === company.id ? 'border-emerald-500 ring-2 ring-emerald-500/20' : 'border-stone-200 dark:border-stone-800 hover:border-stone-300 dark:hover:border-stone-700',
                        !company.is_active ? 'opacity-75 bg-stone-50/70 dark:bg-stone-950/60' : ''
                    ]"
                >
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h2 class="text-base font-bold text-stone-900 dark:text-stone-100 leading-snug break-words" x-text="company.display_name"></h2>
                                <p class="text-xs text-stone-500 dark:text-stone-400 mt-0.5 truncate" x-show="company.company_name" x-text="'Contact: ' + company.contact_name"></p>
                            </div>
                            <div class="flex flex-col items-end gap-1 shrink-0">
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold uppercase tracking-wide border"
                                    :class="company.role === 'company' ? 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-950/70 dark:text-emerald-300 dark:border-emerald-800/80' : 'bg-stone-100 text-stone-700 border-stone-200 dark:bg-stone-800 dark:text-stone-300 dark:border-stone-700'"
                                    x-text="company.role"
                                ></span>
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                    :class="company.is_active
                                        ? 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-950/70 dark:text-emerald-300 dark:border-emerald-800/80'
                                        : 'bg-red-100 text-red-800 border-red-200 dark:bg-red-950/70 dark:text-red-300 dark:border-red-800/80'"
                                    x-text="company.is_active ? 'Active' : 'Suspended'"
                                ></span>
                            </div>
                        </div>

                        <dl class="space-y-1.5 text-xs text-stone-600 dark:text-stone-400">
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-stone-400 dark:text-stone-500 shrink-0">Email</dt>
                                <dd class="font-medium text-stone-800 dark:text-stone-200 truncate min-w-0" x-text="company.email"></dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-stone-400 dark:text-stone-500 shrink-0">Phone</dt>
                                <dd class="font-medium text-stone-800 dark:text-stone-200 truncate min-w-0" x-text="company.phone || 'Not provided'"></dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-stone-400 dark:text-stone-500 shrink-0">Location</dt>
                                <dd class="font-medium text-stone-800 dark:text-stone-200 truncate min-w-0" x-text="company.location || 'Not provided'"></dd>
                            </div>
                        </dl>

                        <div class="grid grid-cols-3 gap-2 pt-2 border-t border-stone-100 dark:border-stone-800 text-center">
                            <div class="rounded-lg bg-stone-50 dark:bg-stone-800/80 py-1.5 px-1.5 sm:px-2 min-w-0">
                                <div class="text-xs sm:text-sm font-bold text-stone-900 dark:text-stone-100" x-text="company.total_orders"></div>
                                <div class="text-[11px] text-stone-500 dark:text-stone-400">Orders</div>
                            </div>
                            <div class="rounded-lg bg-amber-50 dark:bg-amber-950/40 py-1.5 px-1.5 sm:px-2 min-w-0">
                                <div class="text-xs sm:text-sm font-bold text-amber-800 dark:text-amber-300" x-text="company.pending_orders"></div>
                                <div class="text-[11px] text-amber-700 dark:text-amber-400">Pending</div>
                            </div>
                            <div class="rounded-lg bg-emerald-50 dark:bg-emerald-950/40 py-1.5 px-1.5 sm:px-2 min-w-0">
                                <div class="text-xs sm:text-sm font-bold text-emerald-800 dark:text-emerald-300 truncate" x-text="formatPrice(company.total_spend)"></div>
                                <div class="text-[11px] text-emerald-700 dark:text-emerald-400">Spend</div>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="openCompanyDetails(company)"
                            class="flex-1 min-h-10 sm:min-h-9 rounded-lg bg-emerald-800 hover:bg-emerald-700 dark:bg-emerald-700 dark:hover:bg-emerald-600 text-white px-3 py-2 text-xs font-semibold transition-colors cursor-pointer"
                        >
                            View Orders
                        </button>
                        <button
                            type="button"
                            :disabled="togglingCompanyId === company.id"
                            @click="toggleCompanyActive(company)"
                            class="shrink-0 min-h-10 sm:min-h-9 rounded-lg border px-3 py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                            :class="company.is_active
                                ? 'border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 hover:bg-red-100 dark:hover:bg-red-900/60 text-red-700 dark:text-red-300'
                                : 'border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-800 dark:text-emerald-200'"
                            x-text="togglingCompanyId === company.id ? '...' : (company.is_active ? 'Suspend' : 'Reactivate')"
                        ></button>
                    </div>
                </div>
            </template>
        </div>

        <!-- Selected Company Orders Panel -->
        <template x-if="selectedCompany">
            <div
                id="supplier-company-order-history"
                data-company-order-history="true"
                class="scroll-mt-20 sm:scroll-mt-24 rounded-2xl border border-emerald-200 dark:border-emerald-800/80 bg-white dark:bg-stone-900 shadow-sm overflow-hidden"
            >
                <div class="px-4 sm:px-5 py-4 bg-emerald-900 dark:bg-emerald-950 text-white flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-base font-bold break-words" x-text="selectedCompany.display_name + ' — Order History'"></h3>
                        <p class="text-xs text-emerald-100 mt-0.5 break-words">
                            <span x-text="selectedCompany.email"></span>
                            <span x-show="selectedCompany.phone" x-text="' · ' + selectedCompany.phone"></span>
                            <span x-show="selectedCompany.location" x-text="' · ' + selectedCompany.location"></span>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <button
                            type="button"
                            @click="downloadCompanyPdf()"
                            class="rounded-lg bg-white text-emerald-900 hover:bg-emerald-50 px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                        >
                            Buyer Statement (PDF)
                        </button>
                        <button
                            type="button"
                            @click="downloadCompanyCsv('summary')"
                            class="rounded-lg border border-emerald-400/50 bg-emerald-800/80 hover:bg-emerald-700 text-white px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                        >
                            Export CSV
                        </button>
                        <button
                            type="button"
                            @click="downloadCompanyCsv('items')"
                            class="rounded-lg border border-emerald-400/50 bg-emerald-800/80 hover:bg-emerald-700 text-white px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                        >
                            Line Items CSV
                        </button>
                        <button
                            type="button"
                            @click="closeCompanyDetails()"
                            class="rounded-lg bg-emerald-800 hover:bg-emerald-700 px-3.5 py-1.5 text-xs font-semibold text-white cursor-pointer"
                        >
                            Close Panel
                        </button>
                    </div>
                </div>

                <!-- Company Orders Filter Bar -->
                <div class="px-4 sm:px-5 py-3.5 border-b border-stone-200 dark:border-stone-800 bg-stone-50 dark:bg-stone-950/60 flex flex-col sm:flex-row sm:items-center gap-2.5">
                    <select
                        x-model="companyOrderStatusFilter"
                        @change="loadCompanyOrders()"
                        class="w-full sm:w-auto rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-3 py-2 sm:py-1.5 text-sm sm:text-xs font-medium text-stone-800 dark:text-stone-200 outline-none focus:border-emerald-500"
                    >
                        <option value="all">All Statuses</option>
                        <option value="pending">Pending</option>
                        <option value="received">Received</option>
                        <option value="in_progress">Picking</option>
                        <option value="shipping">Shipping</option>
                        <option value="delivered">Delivered</option>
                        <option value="declined">Declined</option>
                        <option value="cancelled">Cancelled</option>
                    </select>

                    <form @submit.prevent="loadCompanyOrders()" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:flex-1">
                        <input
                            type="text"
                            x-model="companyOrderNumberFilter"
                            placeholder="Filter by order #..."
                            class="flex-1 min-w-0 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-3 py-2 sm:py-1.5 text-sm sm:text-xs text-stone-800 dark:text-stone-200 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
                        >
                        <input
                            type="text"
                            x-model="companyPoNumberFilter"
                            placeholder="Filter by PO #..."
                            class="flex-1 min-w-0 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-3 py-2 sm:py-1.5 text-sm sm:text-xs text-stone-800 dark:text-stone-200 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
                        >
                        <button
                            type="submit"
                            class="shrink-0 rounded-lg bg-stone-900 hover:bg-stone-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-3.5 py-2 sm:py-1.5 text-xs font-semibold cursor-pointer"
                        >
                            Apply
                        </button>
                    </form>
                </div>

                <template x-if="companyOrdersError !== ''">
                    <div class="p-4 text-sm text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-950/60" x-text="companyOrdersError"></div>
                </template>

                <template x-if="companyOrdersLoading">
                    <div class="p-8 text-center text-sm text-stone-500 dark:text-stone-400">Loading company orders...</div>
                </template>

                <template x-if="!companyOrdersLoading && companyOrders.length === 0 && companyOrdersError === ''">
                    <div class="p-8 text-center text-sm text-stone-500 dark:text-stone-400">
                        No orders found for this account with the selected filter.
                    </div>
                </template>

                <!-- Mobile Company Order Cards -->
                <template x-if="!companyOrdersLoading && companyOrders.length > 0">
                    <div class="md:hidden divide-y divide-stone-200 dark:divide-stone-800">
                        <template x-for="order in companyOrders" :key="order.id">
                            <div class="p-4 space-y-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="font-mono text-sm font-bold text-stone-900 dark:text-stone-100 truncate" x-text="order.order_number"></div>
                                        <div class="text-xs text-stone-500 dark:text-stone-400 mt-0.5" x-text="order.ordered_at"></div>
                                        <div x-show="order.po_number || order.requested_delivery_date" class="flex flex-wrap items-center gap-x-2 gap-y-1 mt-1 text-[11px] text-emerald-800 dark:text-emerald-300">
                                            <span x-show="order.po_number" class="font-mono font-semibold" x-text="'PO: ' + order.po_number"></span>
                                            <span x-show="order.requested_delivery_date" x-text="'Delivery: ' + order.requested_delivery_date"></span>
                                            <span
                                                x-show="deliveryUrgency(order)"
                                                data-delivery-urgency-badge="true"
                                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                                :class="deliveryUrgencyBadgeClass(order)"
                                                x-text="deliveryUrgencyLabel(order)"
                                            ></span>
                                        </div>
                                    </div>
                                    <span
                                        class="shrink-0 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border"
                                        :class="statusBadgeClass(order.status)"
                                        x-text="statusLabel(order.status)"
                                    ></span>
                                </div>
                                <div class="flex items-center justify-between text-xs text-stone-600 dark:text-stone-400">
                                    <span><strong class="text-stone-900 dark:text-stone-100" x-text="order.item_count ?? 0"></strong> item(s)</span>
                                    <span class="text-sm font-bold text-stone-900 dark:text-stone-100 font-mono" x-text="formatPrice(order.total_amount)"></span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="openOrderModal(order.id)"
                                        class="flex-1 rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3 py-2 text-xs font-semibold transition-colors cursor-pointer"
                                    >
                                        Manage Order
                                    </button>
                                    <button
                                        x-show="canDownloadPackingSlip(order)"
                                        type="button"
                                        @click="downloadPackingSlip(order)"
                                        data-packing-slip-shortcut="true"
                                        title="Download Packing Slip (PDF)"
                                        :aria-label="'Download Packing Slip for ' + order.order_number"
                                        class="shrink-0 inline-flex items-center justify-center rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-2.5 py-2 transition-colors cursor-pointer"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                <!-- Desktop Company Orders Table -->
                <template x-if="!companyOrdersLoading && companyOrders.length > 0">
                    <div class="hidden md:block overflow-x-auto">
                        <table class="min-w-full divide-y divide-stone-200 dark:divide-stone-800 text-sm">
                            <thead class="bg-stone-50 dark:bg-stone-950/60 text-xs uppercase tracking-wider text-stone-500 dark:text-stone-400">
                                <tr>
                                    <th class="px-4 py-3 text-left font-semibold">Order #</th>
                                    <th class="px-4 py-3 text-left font-semibold">Ordered Date</th>
                                    <th class="px-4 py-3 text-left font-semibold">Status</th>
                                    <th class="px-4 py-3 text-right font-semibold">Items</th>
                                    <th class="px-4 py-3 text-right font-semibold">Total</th>
                                    <th class="px-4 py-3 text-right font-semibold">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-stone-100 dark:divide-stone-800">
                                <template x-for="order in companyOrders" :key="order.id">
                                    <tr class="hover:bg-stone-50/80 dark:hover:bg-stone-800/60">
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <div class="font-mono font-semibold text-stone-900 dark:text-stone-100" x-text="order.order_number"></div>
                                            <div x-show="order.po_number" class="text-[11px] font-mono text-emerald-800 dark:text-emerald-300 mt-0.5" x-text="'PO: ' + order.po_number"></div>
                                        </td>
                                        <td class="px-4 py-3 text-stone-600 dark:text-stone-400 whitespace-nowrap">
                                            <div x-text="order.ordered_at"></div>
                                            <div x-show="order.requested_delivery_date" class="flex flex-wrap items-center gap-1.5 text-[11px] font-medium text-emerald-800 dark:text-emerald-300 mt-0.5">
                                                <span x-text="'Delivery: ' + order.requested_delivery_date"></span>
                                                <span
                                                    x-show="deliveryUrgency(order)"
                                                    data-delivery-urgency-badge="true"
                                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                                    :class="deliveryUrgencyBadgeClass(order)"
                                                    x-text="deliveryUrgencyLabel(order)"
                                                ></span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <span
                                                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border"
                                                :class="statusBadgeClass(order.status)"
                                                x-text="statusLabel(order.status)"
                                            ></span>
                                        </td>
                                        <td class="px-4 py-3 text-right text-stone-600 dark:text-stone-400" x-text="order.item_count ?? 0"></td>
                                        <td class="px-4 py-3 text-right font-semibold text-stone-900 dark:text-stone-100 whitespace-nowrap" x-text="formatPrice(order.total_amount)"></td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">
                                            <div class="inline-flex items-center justify-end gap-1.5">
                                                <button
                                                    x-show="canDownloadPackingSlip(order)"
                                                    type="button"
                                                    @click="downloadPackingSlip(order)"
                                                    data-packing-slip-shortcut="true"
                                                    title="Download Packing Slip (PDF)"
                                                    :aria-label="'Download Packing Slip for ' + order.order_number"
                                                    class="inline-flex items-center justify-center rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 p-1.5 transition-colors cursor-pointer"
                                                >
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                                                    </svg>
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="openOrderModal(order.id)"
                                                    class="rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3 py-1 text-xs font-semibold transition-colors cursor-pointer"
                                                >
                                                    Manage Order
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>
        </template>
    </div>

    <!-- ===================== TAB 2: INVENTORY & PRICING ===================== -->
    <div x-show="activeTab === 'inventory'" x-cloak class="space-y-5 sm:space-y-6">
        <!-- Inventory Summary Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 sm:gap-4">
            <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Catalog Items</div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100" x-text="inventorySummary.total"></div>
            </div>
            <div class="rounded-xl border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/80 dark:bg-emerald-950/40 p-4 sm:p-5 shadow-xs">
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-emerald-800 dark:text-emerald-300">Active on Storefront</div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-emerald-950 dark:text-emerald-100" x-text="inventorySummary.active"></div>
            </div>
            <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Inactive / Hidden</div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-stone-700 dark:text-stone-300" x-text="inventorySummary.inactive"></div>
            </div>
            <button
                type="button"
                @click="setProductStockFilter('low_stock')"
                data-low-stock-kpi="true"
                class="text-left rounded-xl border border-amber-200 dark:border-amber-800/70 bg-amber-50/70 dark:bg-amber-950/35 p-4 sm:p-5 shadow-xs transition-all cursor-pointer hover:border-amber-400 dark:hover:border-amber-600"
                :class="productStockFilter === 'low_stock' ? 'ring-2 ring-amber-500 border-amber-500' : ''"
            >
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-amber-800 dark:text-amber-300">Low Stock (&le; 10)</div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-amber-950 dark:text-amber-100" x-text="inventorySummary.low_stock"></div>
                <div class="mt-0.5 text-[11px] text-amber-800/80 dark:text-amber-300/80" x-text="productStockFilter === 'low_stock' ? 'Filter active (click to clear)' : 'Click to filter'"></div>
            </button>
            <button
                type="button"
                @click="setProductStockFilter('out_of_stock')"
                data-out-of-stock-kpi="true"
                class="col-span-2 lg:col-span-1 text-left rounded-xl border border-red-200 dark:border-red-900/70 bg-red-50/70 dark:bg-red-950/35 p-4 sm:p-5 shadow-xs transition-all cursor-pointer hover:border-red-400 dark:hover:border-red-600"
                :class="productStockFilter === 'out_of_stock' ? 'ring-2 ring-red-500 border-red-500' : ''"
            >
                <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-red-800 dark:text-red-300">Out of Stock (0)</div>
                <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-red-950 dark:text-red-100" x-text="inventorySummary.out_of_stock"></div>
                <div class="mt-0.5 text-[11px] text-red-800/80 dark:text-red-300/80" x-text="productStockFilter === 'out_of_stock' ? 'Filter active (click to clear)' : 'Click to filter'"></div>
            </button>
        </div>

        <!-- Inventory Filters, CSV Export & Add Button -->
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 shadow-xs space-y-3">
            <form @submit.prevent="loadInventory()" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
                <input
                    type="text"
                    x-model="productSearch"
                    placeholder="Search description, SKU, or category..."
                    class="sm:col-span-2 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
                >

                <select
                    x-model="productCategoryFilter"
                    @change="loadInventory()"
                    aria-label="Filter inventory by category"
                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-800 dark:text-stone-200 outline-none focus:border-emerald-500"
                >
                    <option value="all">All Categories</option>
                    <template x-for="cat in categories" :key="cat.id">
                        <option :value="cat.slug" x-text="cat.name"></option>
                    </template>
                </select>

                <select
                    x-model="productStatusFilter"
                    @change="loadInventory()"
                    aria-label="Filter inventory by visibility"
                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-800 dark:text-stone-200 outline-none focus:border-emerald-500"
                >
                    <option value="all">All Visibility</option>
                    <option value="active">Active Only</option>
                    <option value="inactive">Inactive Only</option>
                </select>

                <select
                    x-model="productStockFilter"
                    @change="loadInventory()"
                    aria-label="Filter inventory by stock level"
                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-800 dark:text-stone-200 outline-none focus:border-emerald-500"
                >
                    <option value="all">All Stock Levels</option>
                    <option value="low_stock">Low Stock (&le; 10)</option>
                    <option value="out_of_stock">Out of Stock (0)</option>
                </select>

                <div class="flex gap-1.5">
                    <select
                        x-model="productSortBy"
                        @change="loadInventory()"
                        aria-label="Sort inventory"
                        class="flex-1 min-w-0 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-2.5 py-2 text-sm text-stone-800 dark:text-stone-200 outline-none focus:border-emerald-500"
                    >
                        <option value="category">Sort: Category</option>
                        <option value="description">Sort: Name</option>
                        <option value="unit_price">Sort: Price</option>
                        <option value="stock_quantity">Sort: Stock</option>
                    </select>
                    <button
                        type="button"
                        @click="toggleProductSortDir()"
                        :title="productSortDir === 'asc' ? 'Ascending (click for descending)' : 'Descending (click for ascending)'"
                        class="shrink-0 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-2.5 py-2 text-xs font-bold cursor-pointer"
                        x-text="productSortDir === 'asc' ? 'ASC' : 'DESC'"
                    ></button>
                </div>
            </form>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-stone-100 dark:border-stone-800">
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="loadInventory()"
                        class="rounded-lg bg-stone-900 hover:bg-stone-800 dark:bg-stone-700 dark:hover:bg-stone-600 text-white px-3.5 py-1.5 text-xs font-semibold cursor-pointer"
                    >
                        Apply Filters
                    </button>
                    <button
                        type="button"
                        @click="downloadInventoryCsv()"
                        data-export-inventory-csv="true"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-800 dark:text-stone-200 px-3.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        Export Inventory CSV
                    </button>
                </div>

                <button
                    type="button"
                    @click="openCreateProductModal()"
                    class="rounded-lg bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-4 py-2 text-xs sm:text-sm font-semibold shadow-xs transition-colors cursor-pointer"
                >
                    + Add Product
                </button>
            </div>
        </div>

        <template x-if="inventoryError !== ''">
            <div class="rounded-xl border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300" x-text="inventoryError"></div>
        </template>

        <!-- Inventory Table / Mobile Cards -->
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 shadow-xs overflow-hidden">
            <template x-if="inventoryLoading">
                <div class="p-8 sm:p-10 text-center text-sm text-stone-500 dark:text-stone-400">Loading product catalog...</div>
            </template>

            <template x-if="!inventoryLoading && products.length === 0">
                <div class="p-8 sm:p-10 text-center text-sm text-stone-500 dark:text-stone-400">No products match the selected filters.</div>
            </template>

            <!-- Mobile Inventory Cards -->
            <template x-if="!inventoryLoading && products.length > 0">
                <div class="md:hidden divide-y divide-stone-200 dark:divide-stone-800">
                    <template x-for="product in products" :key="product.id">
                        <div class="p-4 space-y-3" :class="!product.is_active ? 'opacity-70 bg-stone-50/50 dark:bg-stone-950/40' : ''">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-12 h-12 rounded-lg bg-stone-100 dark:bg-stone-800 border border-stone-200 dark:border-stone-700 overflow-hidden shrink-0 flex items-center justify-center">
                                        <template x-if="product.image_path">
                                            <img :src="productImageUrl(product.image_path)" :alt="product.description" class="w-full h-full object-cover">
                                        </template>
                                        <template x-if="!product.image_path">
                                            <span class="text-[10px] font-semibold text-stone-400 dark:text-stone-500">IMG</span>
                                        </template>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-semibold text-sm text-stone-900 dark:text-stone-100 break-words" x-text="product.description"></div>
                                        <div class="text-xs font-mono text-stone-500 dark:text-stone-400 truncate" x-text="product.sku"></div>
                                        <div class="text-[11px] text-stone-500 dark:text-stone-400 mt-0.5">
                                            <span x-text="product.category_name"></span> &middot; <span x-text="product.unit_name"></span>
                                        </div>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    @click="toggleProductActive(product)"
                                    class="shrink-0 inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border cursor-pointer transition-colors"
                                    :class="product.is_active ? 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-950/70 dark:text-emerald-300 dark:border-emerald-800/80' : 'bg-stone-100 text-stone-600 border-stone-300 dark:bg-stone-800 dark:text-stone-400 dark:border-stone-700'"
                                    x-text="product.is_active ? 'Active' : 'Inactive'"
                                ></button>
                            </div>

                            <template x-if="inlineEditProductId !== product.id">
                                <div class="space-y-3">
                                    <div class="flex items-center justify-between text-xs pt-2 border-t border-stone-100 dark:border-stone-800">
                                        <div>
                                            <span class="text-stone-500 dark:text-stone-400">Price: </span>
                                            <span class="font-bold text-sm text-stone-900 dark:text-stone-100 font-mono" x-text="formatPrice(product.unit_price)"></span>
                                        </div>
                                        <div>
                                            <span class="text-stone-500 dark:text-stone-400">Stock: </span>
                                            <span
                                                class="font-bold text-sm"
                                                :class="product.stock_quantity <= 0 ? 'text-red-600 dark:text-red-400' : (product.stock_quantity <= 10 ? 'text-amber-700 dark:text-amber-400' : 'text-stone-800 dark:text-stone-200')"
                                                x-text="product.stock_quantity"
                                            ></span>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-3 gap-2">
                                        <button
                                            type="button"
                                            @click="startInlineProductEdit(product)"
                                            class="rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/60 hover:bg-amber-100 dark:hover:bg-amber-900/60 text-amber-900 dark:text-amber-200 py-2 text-xs font-semibold cursor-pointer"
                                        >
                                            Quick Edit
                                        </button>
                                        <button
                                            type="button"
                                            @click="openEditProductModal(product)"
                                            class="rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 py-2 text-xs font-semibold cursor-pointer"
                                        >
                                            Full Edit
                                        </button>
                                        <button
                                            type="button"
                                            :disabled="deletingProductId === product.id"
                                            @click="deleteProduct(product)"
                                            class="rounded-lg border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 hover:bg-red-100 dark:hover:bg-red-900/60 text-red-700 dark:text-red-300 py-2 text-xs font-semibold cursor-pointer disabled:opacity-50"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </div>
                            </template>

                            <template x-if="inlineEditProductId === product.id">
                                <div class="space-y-2.5 pt-2 border-t border-emerald-200 dark:border-emerald-800/70">
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label class="block text-[11px] font-semibold text-stone-600 dark:text-stone-400 mb-1">Price (ZAR)</label>
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                x-model="inlineEditPrice"
                                                class="w-full rounded-lg border border-emerald-400 dark:border-emerald-600 bg-white dark:bg-stone-950 px-2.5 py-1.5 text-sm font-mono text-stone-900 dark:text-stone-100 outline-none"
                                            >
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-semibold text-stone-600 dark:text-stone-400 mb-1">Stock</label>
                                            <input
                                                type="number"
                                                :step="product.allow_decimal ? '0.1' : '1'"
                                                min="0"
                                                x-model="inlineEditStock"
                                                class="w-full rounded-lg border border-emerald-400 dark:border-emerald-600 bg-white dark:bg-stone-950 px-2.5 py-1.5 text-sm font-mono text-stone-900 dark:text-stone-100 outline-none"
                                            >
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <button
                                            type="button"
                                            :disabled="savingInlineProductId === product.id"
                                            @click="saveInlineProductEdit(product)"
                                            class="rounded-lg bg-emerald-700 hover:bg-emerald-600 text-white py-2 text-xs font-semibold cursor-pointer disabled:opacity-50"
                                            x-text="savingInlineProductId === product.id ? 'Saving...' : 'Save'"
                                        ></button>
                                        <button
                                            type="button"
                                            @click="cancelInlineProductEdit()"
                                            class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 text-stone-700 dark:text-stone-300 py-2 text-xs font-semibold cursor-pointer"
                                        >
                                            Cancel
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </template>

            <!-- Desktop Inventory Table -->
            <template x-if="!inventoryLoading && products.length > 0">
                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full divide-y divide-stone-200 dark:divide-stone-800 text-sm">
                        <thead class="bg-stone-50 dark:bg-stone-950/60 text-xs uppercase tracking-wider text-stone-500 dark:text-stone-400">
                            <tr>
                                <th class="px-4 py-3 text-left font-semibold">Product</th>
                                <th class="px-4 py-3 text-left font-semibold">Category</th>
                                <th class="px-4 py-3 text-left font-semibold">Unit</th>
                                <th class="px-4 py-3 text-right font-semibold">Price (ZAR)</th>
                                <th class="px-4 py-3 text-right font-semibold">Stock</th>
                                <th class="px-4 py-3 text-center font-semibold">Visibility</th>
                                <th class="px-4 py-3 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100 dark:divide-stone-800">
                            <template x-for="product in products" :key="product.id">
                                <tr class="hover:bg-stone-50/70 dark:hover:bg-stone-800/60" :class="!product.is_active ? 'opacity-65 bg-stone-50/40 dark:bg-stone-950/40' : ''">
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-3">
                                            <div class="w-10 h-10 rounded-lg bg-stone-100 dark:bg-stone-800 border border-stone-200 dark:border-stone-700 overflow-hidden shrink-0 flex items-center justify-center">
                                                <template x-if="product.image_path">
                                                    <img :src="productImageUrl(product.image_path)" :alt="product.description" class="w-full h-full object-cover">
                                                </template>
                                                <template x-if="!product.image_path">
                                                    <span class="text-[10px] font-semibold text-stone-400 dark:text-stone-500">IMG</span>
                                                </template>
                                            </div>
                                            <div>
                                                <div class="font-semibold text-stone-900 dark:text-stone-100" x-text="product.description"></div>
                                                <div class="text-xs font-mono text-stone-500 dark:text-stone-400" x-text="product.sku"></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-stone-600 dark:text-stone-400" x-text="product.category_name"></td>
                                    <td class="px-4 py-3 text-stone-600 dark:text-stone-400" x-text="product.unit_name"></td>
                                    <td class="px-4 py-3 text-right font-semibold text-stone-900 dark:text-stone-100 whitespace-nowrap">
                                        <template x-if="inlineEditProductId !== product.id">
                                            <span x-text="formatPrice(product.unit_price)"></span>
                                        </template>
                                        <template x-if="inlineEditProductId === product.id">
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                x-model="inlineEditPrice"
                                                @keydown.enter.prevent="saveInlineProductEdit(product)"
                                                @keydown.escape.prevent="cancelInlineProductEdit()"
                                                aria-label="Inline unit price"
                                                class="w-24 rounded-md border border-emerald-400 dark:border-emerald-600 bg-white dark:bg-stone-950 px-2 py-1 text-right text-xs font-mono text-stone-900 dark:text-stone-100 outline-none"
                                            >
                                        </template>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <template x-if="inlineEditProductId !== product.id">
                                            <span
                                                class="font-semibold"
                                                :class="product.stock_quantity <= 0 ? 'text-red-600 dark:text-red-400' : (product.stock_quantity <= 10 ? 'text-amber-700 dark:text-amber-400' : 'text-stone-800 dark:text-stone-200')"
                                                x-text="product.stock_quantity"
                                            ></span>
                                        </template>
                                        <template x-if="inlineEditProductId === product.id">
                                            <input
                                                type="number"
                                                :step="product.allow_decimal ? '0.1' : '1'"
                                                min="0"
                                                x-model="inlineEditStock"
                                                @keydown.enter.prevent="saveInlineProductEdit(product)"
                                                @keydown.escape.prevent="cancelInlineProductEdit()"
                                                aria-label="Inline stock quantity"
                                                class="w-20 rounded-md border border-emerald-400 dark:border-emerald-600 bg-white dark:bg-stone-950 px-2 py-1 text-right text-xs font-mono text-stone-900 dark:text-stone-100 outline-none"
                                            >
                                        </template>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <button
                                            type="button"
                                            @click="toggleProductActive(product)"
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border cursor-pointer transition-colors"
                                            :class="product.is_active ? 'bg-emerald-100 text-emerald-800 border-emerald-200 hover:bg-emerald-200 dark:bg-emerald-950/70 dark:text-emerald-300 dark:border-emerald-800/80 dark:hover:bg-emerald-900/70' : 'bg-stone-100 text-stone-600 border-stone-300 hover:bg-stone-200 dark:bg-stone-800 dark:text-stone-400 dark:border-stone-700 dark:hover:bg-stone-700'"
                                            x-text="product.is_active ? 'Active' : 'Inactive'"
                                        ></button>
                                    </td>
                                    <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                        <template x-if="inlineEditProductId === product.id">
                                            <span class="inline-flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    :disabled="savingInlineProductId === product.id"
                                                    @click="saveInlineProductEdit(product)"
                                                    class="rounded-md bg-emerald-700 hover:bg-emerald-600 text-white px-2.5 py-1 text-xs font-semibold cursor-pointer disabled:opacity-50"
                                                    x-text="savingInlineProductId === product.id ? 'Saving...' : 'Save'"
                                                ></button>
                                                <button
                                                    type="button"
                                                    @click="cancelInlineProductEdit()"
                                                    class="rounded-md border border-stone-300 dark:border-stone-700 text-stone-600 dark:text-stone-300 px-2 py-1 text-xs font-medium cursor-pointer"
                                                >
                                                    Cancel
                                                </button>
                                            </span>
                                        </template>
                                        <template x-if="inlineEditProductId !== product.id">
                                            <span class="inline-flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    @click="startInlineProductEdit(product)"
                                                    class="text-amber-700 dark:text-amber-400 hover:text-amber-900 dark:hover:text-amber-300 text-xs font-semibold cursor-pointer"
                                                >
                                                    Quick Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="openEditProductModal(product)"
                                                    class="text-emerald-700 dark:text-emerald-400 hover:text-emerald-900 dark:hover:text-emerald-300 text-xs font-semibold cursor-pointer"
                                                >
                                                    Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    :disabled="deletingProductId === product.id"
                                                    @click="deleteProduct(product)"
                                                    class="text-red-600 dark:text-red-400 hover:text-red-800 dark:hover:text-red-300 text-xs font-semibold cursor-pointer disabled:opacity-50"
                                                >
                                                    Delete
                                                </button>
                                            </span>
                                        </template>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </template>
        </div>
    </div>

    <!-- ===================== TAB 2.5: REVENUE, FULFILLMENT & DEMAND INSIGHTS ===================== -->
    <div x-show="activeTab === 'insights'" x-cloak data-supplier-insights-panel="true" class="space-y-5 sm:space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-stone-900 dark:text-stone-100">Revenue, Fulfillment &amp; Demand Insights</h2>
                <p class="text-xs sm:text-sm text-stone-600 dark:text-stone-400">
                    Track revenue trends, category share, best-selling produce, top buyers, and low-stock demand alerts.
                </p>
            </div>
            <div class="inline-flex rounded-lg border border-stone-200 dark:border-stone-700 bg-white dark:bg-stone-900 p-1 self-start sm:self-auto shadow-2xs">
                <button
                    type="button"
                    @click="setAnalyticsTimeframe('6m')"
                    data-supplier-analytics-timeframe="6m"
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
                    data-supplier-analytics-timeframe="12m"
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
                    data-supplier-analytics-timeframe="all"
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
                Loading supplier revenue &amp; fulfillment analytics...
            </div>
        </template>

        <template x-if="!analyticsLoading && analyticsError !== ''">
            <div class="rounded-xl border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300" x-text="analyticsError"></div>
        </template>

        <template x-if="!analyticsLoading && analyticsError === '' && analytics !== null">
            <div class="space-y-5 sm:space-y-6">
                <!-- Analytics KPI Grid -->
                <div class="grid grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
                    <div class="rounded-xl border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/80 dark:bg-emerald-950/40 p-4 sm:p-5 shadow-xs">
                        <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-emerald-800 dark:text-emerald-300">Active Revenue</div>
                        <div class="mt-1.5 text-lg sm:text-2xl font-bold text-emerald-950 dark:text-emerald-100 truncate" x-text="formatPrice(analytics.totals.active_revenue)"></div>
                        <div class="mt-1 text-[11px] sm:text-xs text-emerald-700 dark:text-emerald-400">
                            <span x-text="analytics.totals.active_order_count"></span> active order(s)
                        </div>
                    </div>

                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                        <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Delivered Revenue</div>
                        <div class="mt-1.5 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100 truncate" x-text="formatPrice(analytics.totals.delivered_revenue)"></div>
                        <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">
                            <span x-text="analytics.totals.delivered_order_count"></span> delivered order(s)
                        </div>
                    </div>

                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                        <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Open Pipeline</div>
                        <div class="mt-1.5 text-lg sm:text-2xl font-bold text-amber-700 dark:text-amber-400 truncate" x-text="formatPrice(analytics.totals.open_revenue)"></div>
                        <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">
                            <span x-text="analytics.totals.open_order_count"></span> pending, received &amp; packing
                        </div>
                    </div>

                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                        <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Avg Order Value</div>
                        <div class="mt-1.5 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100 truncate" x-text="formatPrice(analytics.totals.average_order_value)"></div>
                        <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">Per active order</div>
                    </div>

                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                        <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Fulfillment Rate</div>
                        <div class="mt-1.5 text-lg sm:text-2xl font-bold text-emerald-700 dark:text-emerald-400" x-text="analytics.totals.fulfillment_rate.toFixed(1) + '%'"></div>
                        <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">
                            <span x-text="analytics.totals.delivered_order_count"></span> of <span x-text="analytics.totals.total_order_count"></span> total orders
                        </div>
                    </div>

                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
                        <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Cancel / Decline Rate</div>
                        <div
                            class="mt-1.5 text-lg sm:text-2xl font-bold"
                            :class="analytics.totals.cancellation_decline_rate > 15 ? 'text-red-700 dark:text-red-400' : 'text-stone-900 dark:text-stone-100'"
                            x-text="analytics.totals.cancellation_decline_rate.toFixed(1) + '%'"
                        ></div>
                        <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">
                            <span x-text="analytics.totals.declined_order_count"></span> declined &middot; <span x-text="analytics.totals.cancelled_order_count"></span> cancelled
                        </div>
                    </div>
                </div>

                <!-- Revenue Trend & Category Breakdown Charts -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                    <!-- Monthly Revenue Trend -->
                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-sm font-bold text-stone-900 dark:text-stone-100">Monthly Revenue Trend</h3>
                            <div class="flex items-center gap-3 text-[11px] text-stone-600 dark:text-stone-400">
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-xs bg-emerald-600 dark:bg-emerald-500"></span>
                                    Delivered
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-xs bg-amber-400 dark:bg-amber-500"></span>
                                    Open Pipeline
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
                                                <span x-text="formatPrice(point.total_revenue)"></span>
                                                <span class="text-[11px] font-sans font-normal text-stone-500 dark:text-stone-400" x-text="' (' + point.order_count + ')'"></span>
                                            </span>
                                        </div>
                                        <div class="w-full h-3 rounded-full bg-stone-100 dark:bg-stone-800 overflow-hidden flex">
                                            <div
                                                class="h-full bg-emerald-600 dark:bg-emerald-500 transition-all duration-300"
                                                :style="{ width: monthlyBarWidth(point.delivered_revenue) }"
                                                :title="'Delivered: ' + formatPrice(point.delivered_revenue)"
                                            ></div>
                                            <div
                                                class="h-full bg-amber-400 dark:bg-amber-500 transition-all duration-300"
                                                :style="{ width: monthlyBarWidth(point.open_revenue) }"
                                                :title="'Open Pipeline: ' + formatPrice(point.open_revenue)"
                                            ></div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>

                    <!-- Category Revenue Breakdown -->
                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs space-y-4">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-sm font-bold text-stone-900 dark:text-stone-100">Category Revenue Breakdown</h3>
                            <span class="text-[11px] text-stone-500 dark:text-stone-400">Share of active revenue</span>
                        </div>

                        <template x-if="analytics.category_breakdown.length === 0">
                            <p class="text-xs text-stone-500 dark:text-stone-400 py-6 text-center">No category revenue recorded in this timeframe.</p>
                        </template>

                        <template x-if="analytics.category_breakdown.length > 0">
                            <div class="space-y-3.5">
                                <template x-for="cat in analytics.category_breakdown" :key="cat.category_slug">
                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between gap-2 text-xs">
                                            <span class="font-semibold text-stone-800 dark:text-stone-200" x-text="cat.category_name"></span>
                                            <span class="font-mono font-semibold text-stone-900 dark:text-stone-100">
                                                <span x-text="formatPrice(cat.total_revenue)"></span>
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

                <!-- Low-Stock Demand Alerts -->
                <div class="rounded-xl border border-amber-200 dark:border-amber-800/70 bg-white dark:bg-stone-900 shadow-xs overflow-hidden" data-low-stock-demand-card="true">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-amber-200/80 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/35 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <h3 class="text-sm font-bold text-amber-950 dark:text-amber-100">Low-Stock Demand Alerts</h3>
                            <span
                                class="inline-flex items-center justify-center rounded-full px-2 py-0.5 text-[11px] font-bold"
                                :class="analytics.low_stock_demand.length > 0
                                    ? 'bg-amber-200/90 text-amber-950 dark:bg-amber-900/70 dark:text-amber-200'
                                    : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300'"
                                x-text="analytics.low_stock_demand.length"
                            ></span>
                        </div>
                        <span class="text-xs text-amber-900/80 dark:text-amber-300/80">Popular active items with stock &le; 10</span>
                    </div>

                    <template x-if="analytics.low_stock_demand.length === 0">
                        <div class="p-6 text-center text-xs text-stone-500 dark:text-stone-400">
                            All popular produce items currently have healthy stock levels (&gt; 10 units).
                        </div>
                    </template>

                    <template x-if="analytics.low_stock_demand.length > 0">
                        <div class="divide-y divide-stone-100 dark:divide-stone-800">
                            <template x-for="alert in analytics.low_stock_demand" :key="alert.product_id">
                                <div class="p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-amber-50/35 dark:hover:bg-amber-950/20 transition-colors">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <div class="w-10 h-10 rounded-lg border border-stone-200 dark:border-stone-700 bg-stone-100 dark:bg-stone-800 overflow-hidden shrink-0 flex items-center justify-center">
                                            <template x-if="alert.image_path">
                                                <img :src="productImageUrl(alert.image_path)" :alt="alert.description" class="w-full h-full object-cover" loading="lazy">
                                            </template>
                                            <template x-if="!alert.image_path">
                                                <span class="text-[10px] font-bold text-stone-400 dark:text-stone-500">IMG</span>
                                            </template>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="text-sm font-semibold text-stone-900 dark:text-stone-100 truncate" x-text="alert.description"></span>
                                                <span
                                                    class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold border"
                                                    :class="alert.stock_quantity <= 0
                                                        ? 'bg-red-100 text-red-800 border-red-200 dark:bg-red-950/70 dark:text-red-300 dark:border-red-800/80'
                                                        : 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/70 dark:text-amber-300 dark:border-amber-800/80'"
                                                    x-text="alert.stock_quantity <= 0 ? 'Out of stock' : (formatAnalyticsQty(alert.stock_quantity, alert.unit_name, alert.allow_decimal) + ' left')"
                                                ></span>
                                            </div>
                                            <div class="text-xs text-stone-500 dark:text-stone-400 flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-0.5">
                                                <span x-text="formatAnalyticsQty(alert.total_quantity_ordered, alert.unit_name, alert.allow_decimal) + ' ordered'"></span>
                                                <span>&middot;</span>
                                                <span x-text="alert.order_count + ' order(s)'"></span>
                                                <span>&middot;</span>
                                                <span class="font-mono" x-text="formatPrice(alert.current_unit_price) + '/' + alert.unit_name"></span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0 pl-13 sm:pl-0">
                                        <div class="text-right">
                                            <div class="text-sm font-bold font-mono text-stone-900 dark:text-stone-100" x-text="formatPrice(alert.total_revenue)"></div>
                                            <div class="text-[11px] text-stone-500 dark:text-stone-400">Demand revenue</div>
                                        </div>
                                        <button
                                            type="button"
                                            @click="editAnalyticsProduct(alert.product_id)"
                                            class="inline-flex items-center justify-center rounded-lg bg-amber-600 hover:bg-amber-500 dark:bg-amber-600 dark:hover:bg-amber-500 text-white px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                                        >
                                            Restock
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>

                <!-- Top 5 Products & Top 5 Buyers -->
                <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
                    <!-- Top 5 Best-Selling Products -->
                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 shadow-xs overflow-hidden">
                        <div class="px-4 sm:px-5 py-3.5 border-b border-stone-200 dark:border-stone-800 bg-stone-50/70 dark:bg-stone-900/80 flex items-center justify-between gap-2">
                            <h3 class="text-sm font-bold text-stone-900 dark:text-stone-100">Top 5 Best-Selling Produce</h3>
                            <span class="text-xs text-stone-500 dark:text-stone-400">Ranked by ZAR revenue</span>
                        </div>

                        <template x-if="analytics.top_products.length === 0">
                            <div class="p-8 text-center text-xs text-stone-500 dark:text-stone-400">
                                No active product sales recorded in this timeframe yet.
                            </div>
                        </template>

                        <template x-if="analytics.top_products.length > 0">
                            <div class="divide-y divide-stone-100 dark:divide-stone-800">
                                <template x-for="(item, idx) in analytics.top_products" :key="item.product_id">
                                    <div class="p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-stone-50/70 dark:hover:bg-stone-800/40 transition-colors">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <span class="w-6 text-center text-xs font-bold text-stone-400 dark:text-stone-500 shrink-0" x-text="'#' + (idx + 1)"></span>
                                            <div class="w-10 h-10 rounded-lg border border-stone-200 dark:border-stone-700 bg-stone-100 dark:bg-stone-800 overflow-hidden shrink-0 flex items-center justify-center">
                                                <template x-if="item.image_path">
                                                    <img :src="productImageUrl(item.image_path)" :alt="item.description" class="w-full h-full object-cover" loading="lazy">
                                                </template>
                                                <template x-if="!item.image_path">
                                                    <span class="text-[10px] font-bold text-stone-400 dark:text-stone-500">IMG</span>
                                                </template>
                                            </div>
                                            <div class="min-w-0">
                                                <div class="text-sm font-semibold text-stone-900 dark:text-stone-100 truncate" x-text="item.description"></div>
                                                <div class="text-xs text-stone-500 dark:text-stone-400 flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-0.5">
                                                    <span x-text="formatAnalyticsQty(item.total_quantity, item.unit_name, item.allow_decimal) + ' sold'"></span>
                                                    <span>&middot;</span>
                                                    <span x-text="item.order_count + ' order(s)'"></span>
                                                    <span>&middot;</span>
                                                    <span
                                                        class="font-semibold"
                                                        :class="item.stock_quantity <= 0
                                                            ? 'text-red-600 dark:text-red-400'
                                                            : (item.stock_quantity <= 10 ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400')"
                                                        x-text="'Stock: ' + formatAnalyticsQty(item.stock_quantity, item.unit_name, item.allow_decimal)"
                                                    ></span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0 pl-9 sm:pl-0">
                                            <div class="text-right">
                                                <div class="text-sm font-bold font-mono text-stone-900 dark:text-stone-100" x-text="formatPrice(item.total_revenue)"></div>
                                                <div class="text-[11px] text-stone-500 dark:text-stone-400">Revenue</div>
                                            </div>
                                            <button
                                                type="button"
                                                @click="editAnalyticsProduct(item.product_id)"
                                                class="inline-flex items-center justify-center rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                                            >
                                                Edit / Restock
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>

                    <!-- Top 5 Buyers -->
                    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 shadow-xs overflow-hidden">
                        <div class="px-4 sm:px-5 py-3.5 border-b border-stone-200 dark:border-stone-800 bg-stone-50/70 dark:bg-stone-900/80 flex items-center justify-between gap-2">
                            <h3 class="text-sm font-bold text-stone-900 dark:text-stone-100">Top 5 Buyers</h3>
                            <span class="text-xs text-stone-500 dark:text-stone-400">Ranked by active revenue</span>
                        </div>

                        <template x-if="analytics.top_buyers.length === 0">
                            <div class="p-8 text-center text-xs text-stone-500 dark:text-stone-400">
                                No buyer orders recorded in this timeframe yet.
                            </div>
                        </template>

                        <template x-if="analytics.top_buyers.length > 0">
                            <div class="divide-y divide-stone-100 dark:divide-stone-800">
                                <template x-for="(buyer, idx) in analytics.top_buyers" :key="buyer.user_id">
                                    <div class="p-4 sm:px-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-stone-50/70 dark:hover:bg-stone-800/40 transition-colors">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <span class="w-6 text-center text-xs font-bold text-stone-400 dark:text-stone-500 shrink-0" x-text="'#' + (idx + 1)"></span>
                                            <div class="min-w-0">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="text-sm font-semibold text-stone-900 dark:text-stone-100 truncate" x-text="buyer.display_name"></span>
                                                    <span
                                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide border"
                                                        :class="buyer.role === 'company'
                                                            ? 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800/70'
                                                            : 'bg-stone-100 text-stone-700 border-stone-200 dark:bg-stone-800 dark:text-stone-300 dark:border-stone-700'"
                                                        x-text="buyer.role === 'company' ? 'Company' : 'Retail'"
                                                    ></span>
                                                </div>
                                                <div class="text-xs text-stone-500 dark:text-stone-400 flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-0.5">
                                                    <span x-text="buyer.order_count + ' order(s)'"></span>
                                                    <span>&middot;</span>
                                                    <span x-text="buyer.delivered_count + ' delivered'"></span>
                                                    <template x-if="buyer.location">
                                                        <span>&middot; <span x-text="buyer.location"></span></span>
                                                    </template>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0 pl-9 sm:pl-0">
                                            <div class="text-right">
                                                <div class="text-sm font-bold font-mono text-stone-900 dark:text-stone-100" x-text="formatPrice(buyer.total_revenue)"></div>
                                                <div class="text-[11px] text-stone-500 dark:text-stone-400">Active revenue</div>
                                            </div>
                                            <button
                                                type="button"
                                                @click="viewTopBuyerOrders(buyer)"
                                                class="inline-flex items-center justify-center rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-800 dark:text-stone-200 px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                                            >
                                                View Orders
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </template>
    </div>

    <!-- ===================== TAB 3: PROFILE & SETTINGS ===================== -->
    <div x-show="activeTab === 'profile'" x-cloak>
        <?php require dirname(__DIR__) . '/partials/profile_settings.php'; ?>
    </div>

    <!-- ===================== MODAL 1: ORDER DETAIL & STATUS TRANSITION ===================== -->
    <div
        x-show="orderModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4 bg-stone-900/60 dark:bg-black/75"
        @keydown.escape.window="closeOrderModal()"
    >
        <div
            @click.away="closeOrderModal()"
            class="bg-white dark:bg-stone-900 rounded-2xl shadow-xl border border-stone-200 dark:border-stone-800 max-w-2xl w-full max-h-[92dvh] sm:max-h-[90vh] flex flex-col overflow-hidden"
        >
            <div class="px-4 sm:px-6 py-3.5 sm:py-4 border-b border-stone-200 dark:border-stone-800 flex items-center justify-between gap-2 bg-stone-50 dark:bg-stone-950/60 shrink-0">
                <div class="min-w-0">
                    <h3 class="text-base font-bold text-stone-900 dark:text-stone-100 truncate" x-text="activeOrder ? activeOrder.order_number : 'Order Management'"></h3>
                    <p class="text-xs text-stone-500 dark:text-stone-400" x-show="activeOrder" x-text="activeOrder ? 'Ordered: ' + activeOrder.ordered_at : ''"></p>
                </div>
                <button
                    type="button"
                    @click="closeOrderModal()"
                    class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-stone-400 hover:text-stone-700 dark:hover:text-stone-200 hover:bg-stone-200/60 dark:hover:bg-stone-800 text-xl leading-none cursor-pointer shrink-0"
                    aria-label="Close modal"
                >&times;</button>
            </div>

            <div class="p-4 sm:p-6 overflow-y-auto space-y-5 flex-1">
                <template x-if="orderModalLoading">
                    <div class="py-10 text-center text-sm text-stone-500 dark:text-stone-400">Loading order details...</div>
                </template>

                <template x-if="!orderModalLoading && orderModalError !== ''">
                    <div class="rounded-lg border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300" x-text="orderModalError"></div>
                </template>

                <template x-if="!orderModalLoading && activeOrder">
                    <div class="space-y-5">
                        <template x-if="orderModalStale">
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
                                    x-show="deliveryUrgency(activeOrder)"
                                    data-delivery-urgency-badge="true"
                                    class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border"
                                    :class="deliveryUrgencyBadgeClass(activeOrder)"
                                    x-text="deliveryUrgencyLabel(activeOrder)"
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

                        <template x-if="activeOrder.customer">
                            <div class="rounded-lg bg-stone-50 dark:bg-stone-800/70 border border-stone-200 dark:border-stone-700 px-3.5 py-2.5 text-xs text-stone-700 dark:text-stone-300 space-y-0.5 break-words">
                                <div class="font-semibold text-stone-900 dark:text-stone-100" x-text="activeOrder.customer.company_name || activeOrder.customer.contact_name"></div>
                                <div x-text="activeOrder.customer.contact_name + ' · ' + activeOrder.customer.email"></div>
                                <div x-show="activeOrder.customer.phone || activeOrder.customer.location" x-text="[activeOrder.customer.phone, activeOrder.customer.location].filter(Boolean).join(' · ')"></div>
                            </div>
                        </template>

                        <template x-if="activeOrder.po_number || activeOrder.requested_delivery_date">
                            <div class="rounded-lg bg-emerald-50/80 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 px-3.5 py-2.5 text-xs text-emerald-950 dark:text-emerald-200 flex flex-wrap items-center gap-x-5 gap-y-1.5">
                                <div x-show="activeOrder.po_number">
                                    <span class="font-semibold">PO / Reference #:</span>
                                    <span class="font-mono" x-text="activeOrder.po_number"></span>
                                </div>
                                <div x-show="activeOrder.requested_delivery_date">
                                    <span class="font-semibold">Requested Delivery Date:</span>
                                    <span x-text="activeOrder.requested_delivery_date"></span>
                                </div>
                            </div>
                        </template>

                        <template x-if="activeOrder.notes">
                            <div class="rounded-lg bg-amber-50/70 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/70 px-3.5 py-2.5 text-xs text-amber-950 dark:text-amber-200">
                                <span class="font-semibold">Customer Notes:</span>
                                <span x-text="activeOrder.notes"></span>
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

                        <!-- Supplier Status Transition Controls -->
                        <template x-if="modalStatusActions(activeOrder.status).length > 0">
                            <div data-order-status-controls="true" class="rounded-xl border border-stone-200 dark:border-stone-700 bg-stone-50 dark:bg-stone-800/70 p-3.5 sm:p-4 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h4 class="text-xs font-semibold uppercase tracking-wider text-stone-700 dark:text-stone-300">Update Order Status (Notifies Customer via Email)</h4>
                                    <span class="text-[11px] text-stone-500 dark:text-stone-400">Progresses in order: Received &rarr; Picking &rarr; Shipping &rarr; Delivered</span>
                                </div>
                                <div>
                                    <label for="supplier-status-note" class="block text-xs text-stone-600 dark:text-stone-400 mb-1">Optional Supplier Note</label>
                                    <textarea
                                        id="supplier-status-note"
                                        rows="2"
                                        x-model="statusNote"
                                        placeholder="e.g. Dispatched with morning delivery van, or reason if declined..."
                                        class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-3 py-2 text-base sm:text-xs text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
                                    ></textarea>
                                </div>
                                <div class="grid grid-cols-1 sm:flex sm:flex-wrap gap-2">
                                    <template x-for="actionStatus in modalStatusActions(activeOrder.status)" :key="actionStatus">
                                        <button
                                            type="button"
                                            :data-status-action="actionStatus"
                                            :disabled="updatingStatus || !canTransitionOrderTo(activeOrder.status, actionStatus)"
                                            :aria-disabled="updatingStatus || !canTransitionOrderTo(activeOrder.status, actionStatus)"
                                            :title="statusActionTooltip(activeOrder.status, actionStatus)"
                                            @click="transitionOrder(actionStatus)"
                                            class="rounded-lg px-3.5 py-2.5 sm:py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                                            :class="transitionButtonClass(actionStatus)"
                                            x-text="actionStatus === 'declined' ? 'Decline' : ('Mark ' + statusLabel(actionStatus))"
                                        ></button>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <!-- Status Timeline -->
                        <template x-if="activeOrder.status_history && activeOrder.status_history.length > 0">
                            <div>
                                <h4 class="text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400 mb-2">Audit Timeline</h4>
                                <ul class="space-y-2 text-xs">
                                    <template x-for="entry in activeOrder.status_history" :key="entry.id">
                                        <li class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-1 sm:gap-3 rounded-lg bg-stone-50 dark:bg-stone-800/70 border border-stone-200 dark:border-stone-700 px-3 py-2">
                                            <div>
                                                <span class="font-semibold text-stone-900 dark:text-stone-100" x-text="statusLabel(entry.new_status)"></span>
                                                <span class="text-stone-500 dark:text-stone-400" x-show="entry.changed_by_name" x-text="' by ' + entry.changed_by_name"></span>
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
                <div>
                    <button
                        x-show="activeOrder && canDownloadPackingSlip(activeOrder)"
                        type="button"
                        @click="downloadPackingSlip(activeOrder)"
                        data-packing-slip-download="true"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-lg border border-emerald-700 dark:border-emerald-600 bg-emerald-700 dark:bg-emerald-600 hover:bg-emerald-800 dark:hover:bg-emerald-500 text-white px-4 py-2.5 sm:py-2 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                        <span>Download Packing Slip (PDF)</span>
                    </button>
                </div>
                <button
                    type="button"
                    @click="closeOrderModal()"
                    class="w-full sm:w-auto rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-4 py-2.5 sm:py-2 text-xs font-semibold cursor-pointer"
                >
                    Close
                </button>
            </div>
        </div>
    </div>

    <!-- ===================== MODAL 2: ADD / EDIT PRODUCT ===================== -->
    <div
        x-show="productModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4 bg-stone-900/60 dark:bg-black/75"
        @keydown.escape.window="closeProductModal()"
    >
        <div
            @click.away="closeProductModal()"
            class="bg-white dark:bg-stone-900 rounded-2xl shadow-xl border border-stone-200 dark:border-stone-800 max-w-lg w-full max-h-[92dvh] sm:max-h-[90vh] flex flex-col overflow-hidden"
        >
            <div class="px-4 sm:px-6 py-3.5 sm:py-4 border-b border-stone-200 dark:border-stone-800 flex items-center justify-between bg-stone-50 dark:bg-stone-950/60 shrink-0">
                <h3 class="text-base font-bold text-stone-900 dark:text-stone-100" x-text="productForm.id ? 'Edit Product' : 'Add New Product'"></h3>
                <button
                    type="button"
                    @click="closeProductModal()"
                    class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-stone-400 hover:text-stone-700 dark:hover:text-stone-200 hover:bg-stone-200/60 dark:hover:bg-stone-800 text-xl leading-none cursor-pointer"
                    aria-label="Close modal"
                >&times;</button>
            </div>

            <form @submit.prevent="saveProduct()" class="p-4 sm:p-6 overflow-y-auto space-y-4">
                <div>
                    <label for="prod-description" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1">Product Description *</label>
                    <input
                        id="prod-description"
                        type="text"
                        required
                        x-model="productForm.description"
                        placeholder="e.g. Oyster Mushrooms (Fresh)"
                        class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
                    >
                    <p x-show="productFormErrors.description" x-text="productFormErrors.description" class="text-xs text-red-600 dark:text-red-400 mt-1"></p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="prod-category" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1">Category *</label>
                        <select
                            id="prod-category"
                            required
                            x-model="productForm.category_id"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 outline-none focus:border-emerald-500"
                        >
                            <template x-for="cat in categories" :key="cat.id">
                                <option :value="String(cat.id)" x-text="cat.name"></option>
                            </template>
                        </select>
                        <p x-show="productFormErrors.category_id" x-text="productFormErrors.category_id" class="text-xs text-red-600 dark:text-red-400 mt-1"></p>
                    </div>

                    <div>
                        <label for="prod-unit" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1">Unit *</label>
                        <select
                            id="prod-unit"
                            required
                            x-model="productForm.unit_id"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 outline-none focus:border-emerald-500"
                        >
                            <template x-for="u in units" :key="u.id">
                                <option :value="String(u.id)" x-text="u.name + (u.allow_decimal ? ' (0.1 steps)' : ' (whole)')"></option>
                            </template>
                        </select>
                        <p x-show="productFormErrors.unit_id" x-text="productFormErrors.unit_id" class="text-xs text-red-600 dark:text-red-400 mt-1"></p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="prod-price" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1">Unit Price (ZAR) *</label>
                        <input
                            id="prod-price"
                            type="number"
                            step="0.01"
                            min="0"
                            required
                            x-model="productForm.unit_price"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 outline-none focus:border-emerald-500"
                        >
                        <p x-show="productFormErrors.unit_price" x-text="productFormErrors.unit_price" class="text-xs text-red-600 dark:text-red-400 mt-1"></p>
                    </div>

                    <div>
                        <label for="prod-stock" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1">Stock Quantity *</label>
                        <input
                            id="prod-stock"
                            type="number"
                            step="0.1"
                            min="0"
                            required
                            x-model="productForm.stock_quantity"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 outline-none focus:border-emerald-500"
                        >
                        <p x-show="productFormErrors.stock_quantity" x-text="productFormErrors.stock_quantity" class="text-xs text-red-600 dark:text-red-400 mt-1"></p>
                    </div>
                </div>

                <div>
                    <label for="prod-sku" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1">SKU (auto-generated if blank)</label>
                    <input
                        id="prod-sku"
                        type="text"
                        x-model="productForm.sku"
                        placeholder="e.g. MUSH-OYSTER-01"
                        class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm font-mono text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
                    >
                    <p x-show="productFormErrors.sku" x-text="productFormErrors.sku" class="text-xs text-red-600 dark:text-red-400 mt-1"></p>
                </div>

                <div>
                    <label for="prod-image-file" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1.5">Product Image (optional)</label>
                    <input
                        id="prod-image-file"
                        x-ref="productImageInput"
                        type="file"
                        accept="image/png,image/jpeg,image/webp,image/gif"
                        @change="handleProductImageFileChange($event)"
                        class="sr-only"
                    >

                    <div
                        @dragover.prevent="productImageDragging = true"
                        @dragleave.prevent="productImageDragging = false"
                        @drop.prevent="handleProductImageDrop($event)"
                        class="rounded-xl border border-dashed p-3.5 transition-colors"
                        :class="productImageDragging
                            ? 'border-emerald-500 bg-emerald-50/80 dark:border-emerald-500 dark:bg-emerald-950/40 ring-2 ring-emerald-500/20'
                            : 'border-stone-300 dark:border-stone-700 bg-stone-50/70 dark:bg-stone-950/60'"
                    >
                        <div class="flex flex-col sm:flex-row sm:items-center gap-3.5">
                            <div class="w-16 h-16 sm:w-20 sm:h-20 rounded-xl bg-white dark:bg-stone-900 border border-stone-200 dark:border-stone-700 overflow-hidden shrink-0 flex items-center justify-center shadow-2xs">
                                <template x-if="productForm.image_path">
                                    <img
                                        :src="productImageUrl(productForm.image_path)"
                                        :alt="productForm.description || 'Uploaded product image preview'"
                                        class="w-full h-full object-cover"
                                    >
                                </template>
                                <template x-if="!productForm.image_path">
                                    <svg class="w-7 h-7 text-stone-400 dark:text-stone-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                        <rect x="3" y="4" width="18" height="16" rx="2.5"></rect>
                                        <circle cx="8.5" cy="9.5" r="1.5"></circle>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 15.5l-4.5-4.5-4.5 4.5-2.5-2.5L4 18.5"></path>
                                    </svg>
                                </template>
                            </div>

                            <div class="flex-1 min-w-0 space-y-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        :disabled="uploadingProductImage || savingProduct"
                                        @click="triggerProductImagePicker()"
                                        data-product-image-upload-btn="true"
                                        class="inline-flex items-center justify-center gap-2 rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/70 dark:hover:bg-emerald-900/70 text-emerald-900 dark:text-emerald-200 px-3.5 py-2 text-xs font-semibold shadow-2xs transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500/40 disabled:opacity-50 disabled:cursor-not-allowed"
                                    >
                                        <template x-if="uploadingProductImage">
                                            <svg class="w-3.5 h-3.5 animate-spin text-emerald-700 dark:text-emerald-300" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                                <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                                            </svg>
                                        </template>
                                        <template x-if="!uploadingProductImage">
                                            <svg class="w-3.5 h-3.5 text-emerald-700 dark:text-emerald-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0l-4 4m4-4l4 4M4 16.5v1.75A1.75 1.75 0 005.75 20h12.5A1.75 1.75 0 0020 18.25V16.5"></path>
                                            </svg>
                                        </template>
                                        <span x-text="uploadingProductImage ? 'Uploading image...' : (productForm.image_path ? 'Replace Image' : 'Upload Image')"></span>
                                    </button>

                                    <button
                                        type="button"
                                        x-show="productForm.image_path !== '' && !uploadingProductImage"
                                        @click="clearProductImage()"
                                        class="inline-flex items-center justify-center rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-red-50 dark:hover:bg-red-950/50 hover:border-red-200 dark:hover:border-red-800 text-stone-600 dark:text-stone-300 hover:text-red-700 dark:hover:text-red-300 px-3 py-2 text-xs font-semibold transition-colors cursor-pointer"
                                    >
                                        Remove
                                    </button>
                                </div>

                                <p class="text-[11px] text-stone-500 dark:text-stone-400">
                                    PNG, JPG, WebP, or GIF up to 5 MB. Drag &amp; drop or click to upload.
                                </p>

                                <template x-if="productForm.image_path !== ''">
                                    <div class="inline-flex items-center gap-1.5 max-w-full rounded-md border border-emerald-200 dark:border-emerald-800/80 bg-emerald-50/80 dark:bg-emerald-950/50 px-2.5 py-1 text-[11px] text-emerald-800 dark:text-emerald-300">
                                        <svg class="w-3.5 h-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M16.704 5.29a1 1 0 010 1.42l-7.25 7.25a1 1 0 01-1.414 0l-3.25-3.25a1 1 0 011.414-1.42l2.543 2.544 6.543-6.544a1 1 0 011.414 0z" clip-rule="evenodd"></path>
                                        </svg>
                                        <span class="font-mono truncate" x-text="productForm.image_path" :title="productForm.image_path"></span>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    <p
                        x-show="productImageUploadError !== '' || Boolean(productFormErrors.image_path)"
                        x-text="productImageUploadError || productFormErrors.image_path"
                        class="text-xs text-red-600 dark:text-red-400 mt-1"
                    ></p>
                </div>

                <label class="inline-flex items-center gap-2 text-sm text-stone-700 dark:text-stone-300 cursor-pointer">
                    <input
                        type="checkbox"
                        x-model="productForm.is_active"
                        class="rounded border-stone-300 dark:border-stone-600 text-emerald-600 focus:ring-emerald-500"
                    >
                    <span>Active &amp; visible on customer storefront</span>
                </label>

                <div class="pt-3 border-t border-stone-200 dark:border-stone-800 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2">
                    <button
                        type="button"
                        @click="closeProductModal()"
                        class="w-full sm:w-auto rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-4 py-2.5 sm:py-2 text-xs font-semibold cursor-pointer"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        :disabled="savingProduct || uploadingProductImage"
                        class="w-full sm:w-auto rounded-lg bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-5 py-2.5 sm:py-2 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                        x-text="savingProduct ? 'Saving...' : (productForm.id ? 'Update Product' : 'Create Product')"
                    ></button>
                </div>
            </form>
        </div>
    </div>
</div>
