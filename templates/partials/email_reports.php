<?php
/**
 * Shared Read-Only Email Reports Panel Partial (Customer, Company & Supplier)
 * Mounted inside the "Email Reports" tab on /dashboard and on /supplier/email-reports.
 *
 * Optional variables:
 * @var string|null $emailReportsInitialStatus 'all' | 'sent' | 'failed'
 * @var string|null $emailReportsInitialAudience 'all' | 'supplier' | 'customer'
 * @var bool|null $emailReportsAutoLoad Whether to fetch immediately on init
 * @var bool|null $emailReportsSyncUrl Whether to sync ?status=&audience= in URL
 */
$allowedStatuses = ['all', 'sent', 'failed'];
$initialStatus = in_array($emailReportsInitialStatus ?? 'all', $allowedStatuses, true)
    ? (string) ($emailReportsInitialStatus ?? 'all')
    : 'all';
$allowedAudiences = ['all', 'supplier', 'customer'];
$initialAudience = in_array($emailReportsInitialAudience ?? 'all', $allowedAudiences, true)
    ? (string) ($emailReportsInitialAudience ?? 'all')
    : 'all';
$autoLoadFlag = ($emailReportsAutoLoad ?? false) ? 'true' : 'false';
$syncUrlFlag = ($emailReportsSyncUrl ?? false) ? 'true' : 'false';
$defaultDocumentHref = ($basePath ?? '') . (($supplierNavMode ?? '') === 'email_reports' ? '/supplier' : '/dashboard');
?>
<div
    x-data="emailReportsPanel('<?= $initialStatus ?>', <?= $autoLoadFlag ?>, <?= $syncUrlFlag ?>, '<?= $initialAudience ?>')"
    class="space-y-5 sm:space-y-6"
    data-email-reports-panel="true"
>
    <!-- Loading State -->
    <template x-if="loading && !loaded">
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-8 sm:p-10 text-center text-sm text-stone-500 dark:text-stone-400">
            Loading account identity and email status reports...
        </div>
    </template>

    <!-- Error Banner -->
    <template x-if="loadError !== ''">
        <div class="rounded-xl border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <span x-text="loadError"></span>
            <button
                type="button"
                @click="loadReports(1, true)"
                class="self-start sm:self-auto rounded-lg border border-red-300 dark:border-red-800 bg-white dark:bg-stone-900 px-3 py-1.5 text-xs font-semibold text-red-700 dark:text-red-300 hover:bg-red-50 dark:hover:bg-red-950/40 transition-colors cursor-pointer"
            >
                Retry
            </button>
        </div>
    </template>

    <!-- Main Content -->
    <div x-show="!loading || loaded" class="space-y-5 sm:space-y-6">
        <!-- Account Identity Summary Bar (same design as Profile & Settings) -->
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3" data-email-reports-identity="true">
            <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base sm:text-lg font-bold text-stone-900 dark:text-stone-100 truncate" x-text="profileUser?.company_name || profileUser?.contact_name || $store.auth.user?.contact_name || 'Account Profile'"></h2>
                    <span
                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold uppercase tracking-wide border"
                        :class="isSupplierAccount
                            ? 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-950/70 dark:text-emerald-300 dark:border-emerald-800/80'
                            : isCompanyAccount
                                ? 'bg-sky-50 text-sky-800 border-sky-200 dark:bg-sky-950/70 dark:text-sky-300 dark:border-sky-800/80'
                                : 'bg-stone-100 text-stone-700 border-stone-200 dark:bg-stone-800 dark:text-stone-300 dark:border-stone-700'"
                        x-text="roleBadgeLabel"
                    ></span>
                </div>
                <p class="text-xs sm:text-sm text-stone-500 dark:text-stone-400 truncate" x-text="profileUser?.email || $store.auth.user?.email || ''"></p>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800/70 px-3 py-1 text-xs font-semibold text-emerald-800 dark:text-emerald-300">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                    <span>Verified Account</span>
                </span>
            </div>
        </div>

        <!-- Filters Card: Supplier Audience Stream + Status Breadcrumb Pills + Search -->
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 shadow-xs space-y-3.5">
            <!-- Supplier Dual-Stream Audience Switcher -->
            <template x-if="isSupplierAccount">
                <div class="pb-3 border-b border-stone-200 dark:border-stone-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">Stream</span>
                    <div role="tablist" aria-label="Email notification stream filter" class="inline-flex flex-wrap items-center gap-1.5">
                        <template x-for="tab in audienceTabs" :key="tab.id">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="audienceFilter === tab.id ? 'true' : 'false'"
                                :data-email-audience-tab="tab.id"
                                @click="selectAudience(tab.id)"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold border transition-colors cursor-pointer"
                                :class="audienceTabButtonClass(tab.id)"
                            >
                                <span x-text="tab.label"></span>
                                <span
                                    class="inline-flex items-center justify-center min-w-[1.35rem] px-1.5 py-0.2 rounded-full text-[11px]"
                                    :class="audienceFilter === tab.id
                                        ? 'bg-white/20 text-current'
                                        : 'bg-stone-200/80 dark:bg-stone-800 text-stone-700 dark:text-stone-300'"
                                    x-text="audienceCount(tab.id)"
                                ></span>
                            </button>
                        </template>
                    </div>
                </div>
            </template>

            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <!-- Status Breadcrumb / Pill Bar -->
                <div role="tablist" aria-label="Email delivery status filter" class="inline-flex flex-wrap items-center gap-1.5">
                    <template x-for="tab in statusTabs" :key="tab.id">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="statusFilter === tab.id ? 'true' : 'false'"
                            :data-email-status-tab="tab.id"
                            @click="selectStatus(tab.id)"
                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs sm:text-sm font-semibold border transition-colors cursor-pointer"
                            :class="statusTabButtonClass(tab.id)"
                        >
                            <span x-text="tab.label"></span>
                            <span
                                class="inline-flex items-center justify-center min-w-[1.35rem] px-1.5 py-0.2 rounded-full text-[11px]"
                                :class="statusFilter === tab.id
                                    ? 'bg-white/20 text-white'
                                    : 'bg-stone-200/80 dark:bg-stone-800 text-stone-700 dark:text-stone-300'"
                                x-text="statusCount(tab.id)"
                            ></span>
                        </button>
                    </template>
                </div>

                <!-- Search Form -->
                <form @submit.prevent="applySearch()" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full lg:w-auto">
                    <input
                        type="text"
                        x-model="searchQuery"
                        :placeholder="isSupplierAccount ? 'Search subject, order #, buyer, or email...' : 'Search subject, order #, or type...'"
                        aria-label="Search email reports"
                        class="w-full sm:w-64 rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3 py-1.5 text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 outline-none focus:border-emerald-500"
                    >
                    <div class="flex items-center gap-2">
                        <button
                            type="submit"
                            class="flex-1 sm:flex-none rounded-lg bg-stone-900 hover:bg-stone-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-3.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                        >
                            Search
                        </button>
                        <button
                            type="button"
                            x-show="searchQuery !== ''"
                            @click="clearSearch()"
                            class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3 py-1.5 text-xs font-medium transition-colors cursor-pointer"
                        >
                            Clear
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Read-Only Email Status Reports Archive Card -->
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 shadow-xs overflow-hidden" data-notification-history="true">
            <div class="px-4 sm:px-5 py-3.5 border-b border-stone-200 dark:border-stone-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                    <h3 class="text-sm font-semibold text-stone-800 dark:text-stone-200">
                        Email Status Reports (<span x-text="pagination.total"></span>)
                    </h3>
                    <span x-show="pagination.total > 0" class="text-xs text-stone-500 dark:text-stone-400">
                        Showing <span x-text="pageStartIndex"></span>&ndash;<span x-text="pageEndIndex"></span> of <span x-text="pagination.total"></span>
                    </span>
                </div>

                <div class="flex items-center gap-2">
                    <label for="email-reports-per-page" class="text-xs font-medium text-stone-500 dark:text-stone-400">Per page:</label>
                    <select
                        id="email-reports-per-page"
                        :value="pagination.per_page"
                        @change="changePerPage(Number($event.target.value))"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-2.5 py-1.5 text-xs font-medium text-stone-700 dark:text-stone-200 focus:border-emerald-500 outline-none"
                    >
                        <option value="10">10</option>
                        <option value="20">20</option>
                        <option value="50">50</option>
                    </select>
                    <button
                        type="button"
                        @click="loadReports(pagination.page, false)"
                        :disabled="reportsLoading"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-50 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        Refresh
                    </button>
                </div>
            </div>

            <!-- Loading State -->
            <template x-if="reportsLoading">
                <div class="px-5 py-8 text-center text-sm text-stone-500 dark:text-stone-400">
                    Loading email status reports...
                </div>
            </template>

            <!-- Empty State -->
            <template x-if="!reportsLoading && notifications.length === 0">
                <div class="px-5 py-10 text-center space-y-1">
                    <p class="text-sm font-medium text-stone-700 dark:text-stone-300" x-text="statusFilter === 'all' && searchQuery.trim() === '' && (!isSupplierAccount || audienceFilter === 'all') ? 'No email notifications recorded yet.' : 'No ' + activeStatusLabel().toLowerCase() + ' email reports matched your current filters.'"></p>
                    <p class="text-xs text-stone-500 dark:text-stone-400" x-text="isSupplierAccount ? 'Incoming order alerts, buyer cancellations, outbound customer order notifications, and security alerts appear in this archive.' : 'Order confirmations, status updates, and security alerts sent to your account appear in this read-only archive.'"></p>
                </div>
            </template>

            <!-- Desktop Table -->
            <div x-show="!reportsLoading && notifications.length > 0" class="hidden md:block overflow-x-auto">
                <table class="min-w-full divide-y divide-stone-200 dark:divide-stone-800 text-sm">
                    <thead class="bg-stone-50 dark:bg-stone-950/60 text-left text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">
                        <tr>
                            <th class="px-4 py-3 whitespace-nowrap">Date &amp; Time</th>
                            <th class="px-4 py-3 whitespace-nowrap">Type</th>
                            <th x-show="isSupplierAccount" class="px-4 py-3 whitespace-nowrap">Recipient / Buyer</th>
                            <th class="px-4 py-3">Subject &amp; Document</th>
                            <th class="px-4 py-3 whitespace-nowrap text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100 dark:divide-stone-800/80">
                        <template x-for="item in notifications" :key="item.id">
                            <tr class="hover:bg-stone-50/70 dark:hover:bg-stone-800/40 transition-colors">
                                <td class="px-4 py-3 text-xs text-stone-600 dark:text-stone-400 whitespace-nowrap font-mono align-top" x-text="formatSentAt(item.sent_at)"></td>
                                <td class="px-4 py-3 whitespace-nowrap align-top">
                                    <div class="flex flex-col items-start gap-1">
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border"
                                            :class="emailTypeBadgeClass(item.email_type)"
                                            x-text="formatEmailType(item.email_type)"
                                        ></span>
                                        <span
                                            x-show="isSupplierAccount && item.audience"
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                            :class="audienceBadgeClass(item)"
                                            x-text="formatAudienceLabel(item)"
                                        ></span>
                                    </div>
                                </td>
                                <td x-show="isSupplierAccount" class="px-4 py-3 text-xs align-top max-w-[220px]">
                                    <div class="font-medium text-stone-800 dark:text-stone-200 truncate" x-text="item.recipient_email" :title="item.recipient_email"></div>
                                    <div x-show="item.buyer_name" class="mt-0.5 text-stone-500 dark:text-stone-400 truncate" x-text="'Buyer: ' + item.buyer_name" :title="item.buyer_name"></div>
                                </td>
                                <td class="px-4 py-3 text-stone-900 dark:text-stone-100 align-top">
                                    <div class="font-medium break-words" x-text="item.subject"></div>
                                    <div x-show="item.order_id && item.order_number" class="mt-1 flex flex-wrap items-center gap-2 text-xs">
                                        <a
                                            href="<?= htmlspecialchars($defaultDocumentHref, ENT_QUOTES, 'UTF-8') ?>"
                                            :href="getDocumentUrl(item) || '#'"
                                            @click="openNotificationDocument(item, $event)"
                                            data-email-order-link="true"
                                            class="inline-flex items-center gap-1.5 rounded-md border border-emerald-200 dark:border-emerald-800/80 bg-emerald-50/70 dark:bg-emerald-950/50 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 px-2 py-0.5 font-mono font-semibold text-emerald-800 dark:text-emerald-300 transition-colors"
                                        >
                                            <span x-text="item.order_number"></span>
                                            <span class="font-sans font-semibold" x-text="getDocumentLabel(item) + ' →'"></span>
                                        </a>
                                    </div>
                                    <div
                                        x-show="item.status === 'failed' && item.error_message"
                                        data-email-error-message="true"
                                        class="mt-1.5 rounded-md border border-red-200/80 dark:border-red-900/70 bg-red-50/80 dark:bg-red-950/40 px-2.5 py-1.5 text-xs text-red-700 dark:text-red-300 break-words"
                                        x-text="item.error_message"
                                    ></div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-right align-top">
                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold uppercase tracking-wide border"
                                        :class="notificationStatusClass(item.status)"
                                        x-text="item.status"
                                    ></span>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Cards -->
            <div x-show="!reportsLoading && notifications.length > 0" class="md:hidden divide-y divide-stone-200 dark:divide-stone-800">
                <template x-for="item in notifications" :key="item.id">
                    <div class="p-4 space-y-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border"
                                    :class="emailTypeBadgeClass(item.email_type)"
                                    x-text="formatEmailType(item.email_type)"
                                ></span>
                                <span
                                    x-show="isSupplierAccount && item.audience"
                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                    :class="audienceBadgeClass(item)"
                                    x-text="formatAudienceLabel(item)"
                                ></span>
                            </div>
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold uppercase tracking-wide border shrink-0"
                                :class="notificationStatusClass(item.status)"
                                x-text="item.status"
                            ></span>
                        </div>
                        <p class="text-sm font-medium text-stone-900 dark:text-stone-100 break-words" x-text="item.subject"></p>
                        <div x-show="isSupplierAccount" class="text-xs text-stone-600 dark:text-stone-400 space-y-0.5">
                            <div class="truncate" x-text="'To: ' + item.recipient_email"></div>
                            <div x-show="item.buyer_name" class="truncate" x-text="'Buyer: ' + item.buyer_name"></div>
                        </div>
                        <div
                            x-show="item.status === 'failed' && item.error_message"
                            data-email-error-message="true"
                            class="rounded-md border border-red-200/80 dark:border-red-900/70 bg-red-50/80 dark:bg-red-950/40 px-2.5 py-1.5 text-xs text-red-700 dark:text-red-300 break-words"
                            x-text="item.error_message"
                        ></div>
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-stone-500 dark:text-stone-400 pt-0.5">
                            <span class="font-mono" x-text="formatSentAt(item.sent_at)"></span>
                            <a
                                x-show="item.order_id && item.order_number"
                                href="<?= htmlspecialchars($defaultDocumentHref, ENT_QUOTES, 'UTF-8') ?>"
                                :href="getDocumentUrl(item) || '#'"
                                @click="openNotificationDocument(item, $event)"
                                data-email-order-link="true"
                                class="inline-flex items-center gap-1 rounded-md border border-emerald-200 dark:border-emerald-800/80 bg-emerald-50/70 dark:bg-emerald-950/50 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 px-2 py-1 font-mono font-semibold text-emerald-800 dark:text-emerald-300 transition-colors"
                            >
                                <span x-text="item.order_number"></span>
                                <span class="font-sans" x-text="getDocumentLabel(item) + ' →'"></span>
                            </a>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Pagination Footer -->
            <template x-if="!reportsLoading && pagination.total > 0">
                <div class="px-4 sm:px-5 py-3 border-t border-stone-200 dark:border-stone-800 bg-stone-50/70 dark:bg-stone-900/80 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5" data-notifications-pagination="true">
                    <div class="text-xs text-stone-600 dark:text-stone-400">
                        Page <strong class="text-stone-900 dark:text-stone-100" x-text="pagination.page"></strong>
                        of <strong class="text-stone-900 dark:text-stone-100" x-text="pagination.total_pages"></strong>
                        (<span x-text="pagination.total"></span> total emails)
                    </div>
                    <div class="flex items-center gap-2" x-show="pagination.total_pages > 1">
                        <button
                            type="button"
                            @click="goToPage(pagination.page - 1)"
                            :disabled="pagination.page <= 1"
                            class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-50 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                            Previous
                        </button>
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
</div>
