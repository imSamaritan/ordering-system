<?php
/**
 * @var string $basePath
 * @var string|null $initialInvoiceTab
 */
$allowedInvoiceTabs = ['delivered', 'declined', 'cancelled'];
$invoiceTab = in_array($initialInvoiceTab ?? 'delivered', $allowedInvoiceTabs, true)
    ? (string) ($initialInvoiceTab ?? 'delivered')
    : 'delivered';
$supplierNavMode = 'invoices';
$supplierSubtitle = 'Review finalized order invoices across Delivered, Declined, and Cancelled records with full search and pagination.';
?>
<div x-data="supplierInvoicesPage('<?= $invoiceTab ?>')" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-8 space-y-5 sm:space-y-6">
    <?php require __DIR__ . '/partials/nav.php'; ?>

    <!-- Invoice Archive KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div
            class="rounded-xl border p-4 sm:p-5 shadow-xs"
            :class="activeInvoiceTab === 'delivered'
                ? 'border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/80 dark:bg-emerald-950/40'
                : (activeInvoiceTab === 'declined'
                    ? 'border-red-200 dark:border-red-900/70 bg-red-50/70 dark:bg-red-950/35'
                    : 'border-slate-200 dark:border-slate-700 bg-slate-50/80 dark:bg-slate-900/60')"
        >
            <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-600 dark:text-stone-400" x-text="activeTabLabel() + ' Invoices'"></div>
            <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100" x-text="invoiceSummary.count"></div>
            <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">Matched by current filters</div>
        </div>

        <div class="rounded-xl border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/80 dark:bg-emerald-950/40 p-4 sm:p-5 shadow-xs">
            <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-emerald-800 dark:text-emerald-300" x-text="activeTabValueLabel()"></div>
            <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-emerald-950 dark:text-emerald-100 truncate" x-text="formatPrice(invoiceSummary.active_revenue)"></div>
            <div class="mt-1 text-[11px] sm:text-xs text-emerald-700 dark:text-emerald-400">Across all matched rows</div>
        </div>

        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
            <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Total Archived</div>
            <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100" x-text="invoiceStatusCounts.all"></div>
            <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400">
                <span x-text="invoiceStatusCounts.delivered"></span> delivered &middot;
                <span x-text="invoiceStatusCounts.declined"></span> declined &middot;
                <span x-text="invoiceStatusCounts.cancelled"></span> cancelled
            </div>
        </div>

        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs">
            <div class="text-[11px] sm:text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Average Invoice</div>
            <div class="mt-1.5 sm:mt-2 text-lg sm:text-2xl font-bold text-stone-900 dark:text-stone-100 truncate" x-text="formatPrice(averageInvoiceValue())"></div>
            <div class="mt-1 text-[11px] sm:text-xs text-stone-500 dark:text-stone-400" x-text="activeTabLabel() + ' average'"></div>
        </div>
    </div>

    <!-- Invoice Sub-Tabs (Delivered / Declined / Cancelled) & Filters -->
    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 shadow-xs space-y-4">
        <!-- 3 Archive Sub-Tabs -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div role="tablist" aria-label="Invoice status archive tabs" class="inline-flex flex-wrap items-center gap-1.5">
                <template x-for="tab in invoiceTabs" :key="tab.id">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="activeInvoiceTab === tab.id ? 'true' : 'false'"
                        :data-invoice-tab="tab.id"
                        @click="selectInvoiceTab(tab.id)"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full text-xs sm:text-sm font-semibold border transition-colors cursor-pointer"
                        :class="invoiceTabButtonClass(tab.id)"
                    >
                        <span x-text="tab.label"></span>
                        <span
                            class="inline-flex items-center justify-center min-w-[1.35rem] px-1.5 py-0.2 rounded-full text-[11px]"
                            :class="activeInvoiceTab === tab.id
                                ? 'bg-white/20 text-white'
                                : 'bg-stone-200/80 dark:bg-stone-800 text-stone-700 dark:text-stone-300'"
                            x-text="invoiceTabCount(tab.id)"
                        ></span>
                    </button>
                </template>
            </div>

            <!-- Order Date Quick Presets -->
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400 mr-1">Ordered:</span>
                <template x-for="preset in datePresetOptions" :key="preset.id">
                    <button
                        type="button"
                        @click="applyDatePreset(preset.id)"
                        class="px-2.5 py-1 rounded-lg text-xs font-medium border transition-colors cursor-pointer"
                        :class="isDatePresetActive(preset.id)
                            ? 'bg-emerald-100 dark:bg-emerald-950/70 text-emerald-900 dark:text-emerald-200 border-emerald-300 dark:border-emerald-700 font-semibold'
                            : 'bg-white dark:bg-stone-950 text-stone-600 dark:text-stone-400 border-stone-200 dark:border-stone-700 hover:bg-stone-100 dark:hover:bg-stone-800'"
                        x-text="preset.label"
                    ></button>
                </template>
            </div>
        </div>

        <!-- Search & Date Range Filter Form -->
        <form @submit.prevent="loadInvoices(true)" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 pt-2 border-t border-stone-100 dark:border-stone-800">
            <input
                type="text"
                x-model="buyerSearch"
                placeholder="Buyer, contact, or email..."
                class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
            >
            <input
                type="text"
                x-model="orderNumber"
                placeholder="Order #..."
                class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
            >
            <input
                type="text"
                x-model="poNumber"
                placeholder="PO / Ref #..."
                class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
            >
            <input
                type="text"
                x-model="productSearch"
                placeholder="Product name..."
                class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-2 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
            >
            <div class="grid grid-cols-2 gap-1.5">
                <input
                    type="date"
                    x-model="dateFrom"
                    aria-label="Order date from"
                    class="w-full min-w-0 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-2 py-2 text-xs text-stone-900 dark:text-stone-100 outline-none focus:border-emerald-500"
                >
                <input
                    type="date"
                    x-model="dateTo"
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
                    @click="clearFilters()"
                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3 py-2 text-xs font-medium transition-colors cursor-pointer"
                >
                    Reset
                </button>
            </div>
        </form>

        <!-- Phase 28: Orders Invoices Archive Accounting Exports (CSV & PDF) -->
        <div class="pt-3 border-t border-stone-200 dark:border-stone-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
            <div class="text-[11px] font-medium text-stone-500 dark:text-stone-400">
                <span class="font-semibold uppercase tracking-wider text-stone-600 dark:text-stone-300">Accounting Exports:</span>
                <span class="ml-1" x-text="'Scoped to ' + activeTabLabel() + ' invoices & current filters'"></span>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <button
                    type="button"
                    @click="downloadInvoicesCsv('summary')"
                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-2.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                >
                    CSV Summary
                </button>
                <button
                    type="button"
                    @click="downloadInvoicesCsv('items')"
                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-2.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                >
                    CSV Line Items
                </button>
                <button
                    type="button"
                    @click="downloadInvoicesPdf()"
                    class="rounded-lg bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-2.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                >
                    Statement PDF
                </button>
            </div>
        </div>
    </div>

    <template x-if="invoicesError !== ''">
        <div class="rounded-xl border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300" x-text="invoicesError"></div>
    </template>

    <!-- Invoices Table / Mobile Cards -->
    <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 shadow-xs overflow-hidden">
        <template x-if="invoicesLoading">
            <div class="p-8 sm:p-10 text-center text-sm text-stone-500 dark:text-stone-400">
                Loading <span x-text="activeTabLabel().toLowerCase()"></span> invoices...
            </div>
        </template>

        <template x-if="!invoicesLoading && invoices.length === 0 && invoicesError === ''">
            <div class="p-8 sm:p-10 text-center text-sm text-stone-500 dark:text-stone-400">
                No <span x-text="activeTabLabel().toLowerCase()"></span> invoices matched your current filters.
            </div>
        </template>

        <!-- Mobile Invoice Cards -->
        <template x-if="!invoicesLoading && invoices.length > 0">
            <div class="md:hidden divide-y divide-stone-200 dark:divide-stone-800">
                <div class="px-4 py-2.5 bg-stone-50 dark:bg-stone-950/60 flex items-center justify-between text-xs text-stone-500 dark:text-stone-400">
                    <span class="font-semibold text-stone-700 dark:text-stone-300" x-text="activeTabLabel() + ' Invoices'"></span>
                    <span x-text="pagination.total + ' matched'"></span>
                </div>

                <template x-for="order in invoices" :key="order.id">
                    <div class="p-4 space-y-2.5 transition-colors duration-500" :class="isOrderHighlighted(order.id) ? 'bg-amber-50/80 dark:bg-amber-950/35' : ''">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-mono text-sm font-bold text-stone-900 dark:text-stone-100 truncate" x-text="order.order_number"></div>
                                <div class="text-xs font-semibold text-stone-700 dark:text-stone-300 truncate" x-text="order.customer ? (order.customer.company_name || order.customer.contact_name) : 'Buyer'"></div>
                                <div class="text-[11px] text-stone-500 dark:text-stone-400 mt-0.5" x-text="'Ordered: ' + order.ordered_at"></div>
                                <div class="text-[11px] text-stone-500 dark:text-stone-400" x-text="activeTimestampLabel() + ': ' + orderFinalizedAt(order)"></div>
                                <div x-show="order.po_number || order.requested_delivery_date" class="flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-1 text-[11px] text-emerald-800 dark:text-emerald-300">
                                    <span x-show="order.po_number" class="font-mono font-semibold" x-text="'PO: ' + order.po_number"></span>
                                    <span x-show="order.requested_delivery_date" x-text="'Req. Delivery: ' + order.requested_delivery_date"></span>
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

                        <div>
                            <button
                                type="button"
                                @click="openOrderModal(order.id)"
                                class="w-full rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3 py-2 text-xs font-semibold transition-colors cursor-pointer"
                            >
                                View Invoice
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </template>

        <!-- Desktop Invoices Table -->
        <template x-if="!invoicesLoading && invoices.length > 0">
            <div class="hidden md:block overflow-x-auto">
                <table class="min-w-full divide-y divide-stone-200 dark:divide-stone-800 text-sm">
                    <thead class="bg-stone-50 dark:bg-stone-950/60 text-xs uppercase tracking-wider text-stone-500 dark:text-stone-400">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold">Order # / PO</th>
                            <th class="px-4 py-3 text-left font-semibold">Buyer</th>
                            <th class="px-4 py-3 text-left font-semibold">
                                <button type="button" @click="toggleSort('ordered_at')" class="inline-flex items-center gap-1 hover:text-stone-900 dark:hover:text-stone-100 cursor-pointer uppercase">
                                    <span>Ordered</span>
                                    <span x-text="sortIndicator('ordered_at')"></span>
                                </button>
                            </th>
                            <th class="px-4 py-3 text-left font-semibold">
                                <button type="button" @click="toggleSort(activeTimestampSortKey())" class="inline-flex items-center gap-1 hover:text-stone-900 dark:hover:text-stone-100 cursor-pointer uppercase">
                                    <span x-text="activeTimestampLabel()"></span>
                                    <span x-text="sortIndicator(activeTimestampSortKey())"></span>
                                </button>
                            </th>
                            <th class="px-4 py-3 text-left font-semibold">Status</th>
                            <th class="px-4 py-3 text-right font-semibold">Items</th>
                            <th class="px-4 py-3 text-right font-semibold">
                                <button type="button" @click="toggleSort('total_amount')" class="inline-flex items-center gap-1 hover:text-stone-900 dark:hover:text-stone-100 cursor-pointer uppercase">
                                    <span>Total</span>
                                    <span x-text="sortIndicator('total_amount')"></span>
                                </button>
                            </th>
                            <th class="px-4 py-3 text-right font-semibold">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100 dark:divide-stone-800">
                        <template x-for="order in invoices" :key="order.id">
                            <tr
                                class="hover:bg-stone-50/80 dark:hover:bg-stone-800/60 transition-colors duration-500"
                                :class="isOrderHighlighted(order.id) ? 'bg-amber-50/80 dark:bg-amber-950/35' : ''"
                            >
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="font-mono font-semibold text-stone-900 dark:text-stone-100" x-text="order.order_number"></div>
                                    <div x-show="order.po_number" class="text-[11px] font-mono text-emerald-800 dark:text-emerald-300 mt-0.5" x-text="'PO: ' + order.po_number"></div>
                                </td>
                                <td class="px-4 py-3 max-w-[220px]">
                                    <div class="font-semibold text-stone-900 dark:text-stone-100 truncate" x-text="order.customer ? (order.customer.company_name || order.customer.contact_name) : 'Buyer'"></div>
                                    <div class="text-xs text-stone-500 dark:text-stone-400 truncate" x-text="order.customer ? order.customer.email : ''"></div>
                                </td>
                                <td class="px-4 py-3 text-stone-600 dark:text-stone-400 whitespace-nowrap text-xs" x-text="order.ordered_at"></td>
                                <td class="px-4 py-3 text-stone-600 dark:text-stone-400 whitespace-nowrap text-xs">
                                    <div x-text="orderFinalizedAt(order)"></div>
                                    <div x-show="order.requested_delivery_date" class="text-[11px] text-emerald-800 dark:text-emerald-300 mt-0.5" x-text="'Req: ' + order.requested_delivery_date"></div>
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
                                    <button
                                        type="button"
                                        @click="openOrderModal(order.id)"
                                        class="rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3 py-1 text-xs font-semibold transition-colors cursor-pointer"
                                    >
                                        View
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </template>

        <!-- Pagination Footer -->
        <template x-if="!invoicesLoading && pagination.total > 0">
            <div class="px-4 py-3 border-t border-stone-200 dark:border-stone-800 bg-stone-50 dark:bg-stone-950/60 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs text-stone-600 dark:text-stone-400">
                <div>
                    Showing <strong class="text-stone-900 dark:text-stone-100" x-text="pageStart()"></strong>&ndash;<strong class="text-stone-900 dark:text-stone-100" x-text="pageEnd()"></strong>
                    of <strong class="text-stone-900 dark:text-stone-100" x-text="pagination.total"></strong> invoices
                </div>
                <div class="flex items-center gap-2" x-show="pagination.total_pages > 1">
                    <button
                        type="button"
                        :disabled="pagination.page <= 1"
                        @click="goToPage(pagination.page - 1)"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 px-3 py-1.5 font-semibold text-stone-700 dark:text-stone-300 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        Previous
                    </button>
                    <span>
                        Page <strong class="text-stone-900 dark:text-stone-100" x-text="pagination.page"></strong>
                        of <strong class="text-stone-900 dark:text-stone-100" x-text="pagination.total_pages"></strong>
                    </span>
                    <button
                        type="button"
                        :disabled="pagination.page >= pagination.total_pages"
                        @click="goToPage(pagination.page + 1)"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 px-3 py-1.5 font-semibold text-stone-700 dark:text-stone-300 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        Next
                    </button>
                </div>
            </div>
        </template>
    </div>

    <!-- Read-Only Invoice Detail Modal -->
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
                    <h2 class="text-base font-bold text-stone-900 dark:text-stone-100 truncate" x-text="activeOrder ? activeOrder.order_number : 'Invoice Details'"></h2>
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
                    <div class="py-10 text-center text-sm text-stone-500 dark:text-stone-400">Loading invoice details...</div>
                </template>

                <template x-if="!orderModalLoading && orderModalError !== ''">
                    <div class="rounded-lg border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300" x-text="orderModalError"></div>
                </template>

                <template x-if="!orderModalLoading && activeOrder">
                    <div class="space-y-5">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <span
                                class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border"
                                :class="statusBadgeClass(activeOrder.status)"
                                x-text="statusLabel(activeOrder.status)"
                            ></span>
                            <div class="text-lg font-bold text-emerald-900 dark:text-emerald-400 font-mono" x-text="formatPrice(activeOrder.total_amount)"></div>
                        </div>

                        <!-- 4-Step Visual Fulfillment Progress Stepper -->
                        <template x-if="activeOrderProgress">
                            <div
                                data-order-progress-stepper="true"
                                class="rounded-xl border border-stone-200 dark:border-stone-800 bg-stone-50/70 dark:bg-stone-950/50 p-3.5 sm:p-4 space-y-3"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <h3 class="text-[11px] font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">
                                        Fulfillment Progress
                                    </h3>
                                    <span
                                        x-show="activeOrderProgress.terminalStatus"
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold border"
                                        :class="activeOrderProgress.terminalStatus === 'declined'
                                            ? 'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/60 dark:text-red-300 dark:border-red-800/80'
                                            : 'bg-slate-100 text-slate-700 border-slate-300 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700'"
                                        x-text="activeOrderProgress.terminalLabel"
                                    ></span>
                                </div>

                                <ol class="grid grid-cols-2 sm:grid-cols-4 gap-3 relative" aria-label="Order fulfillment progress">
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
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400 mb-2">Line Items</h3>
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

                        <!-- Audit Timeline -->
                        <template x-if="activeOrder.status_history && activeOrder.status_history.length > 0">
                            <div>
                                <h3 class="text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400 mb-2">Audit Timeline</h3>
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

            <div class="px-4 sm:px-6 py-3.5 border-t border-stone-200 dark:border-stone-800 bg-stone-50 dark:bg-stone-950/60 flex justify-end shrink-0">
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
</div>
