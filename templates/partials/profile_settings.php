<?php
/**
 * Shared Profile & Settings Panel Partial (Customer, Company & Supplier)
 * Mounted inside the "Profile & Settings" tab on /dashboard and /supplier.
 */
?>
<div x-data="accountProfilePanel" class="space-y-5 sm:space-y-6" data-profile-settings-panel="true">
    <!-- Loading State -->
    <template x-if="loading && !loaded">
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-8 sm:p-10 text-center text-sm text-stone-500 dark:text-stone-400">
            Loading your account profile and notification history...
        </div>
    </template>

    <!-- Error Banner -->
    <template x-if="loadError !== ''">
        <div class="rounded-xl border border-red-200 dark:border-red-900/80 bg-red-50 dark:bg-red-950/60 px-4 py-3 text-sm text-red-800 dark:text-red-300 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <span x-text="loadError"></span>
            <button
                type="button"
                @click="loadProfile(1, true)"
                class="self-start sm:self-auto rounded-lg border border-red-300 dark:border-red-800 bg-white dark:bg-stone-900 px-3 py-1.5 text-xs font-semibold text-red-700 dark:text-red-300 hover:bg-red-50 dark:hover:bg-red-950/40 transition-colors cursor-pointer"
            >
                Retry
            </button>
        </div>
    </template>

    <!-- Main Content -->
    <div x-show="!loading || loaded" class="space-y-5 sm:space-y-6">
        <!-- Account Identity Summary Bar -->
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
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

        <!-- Forms Grid: Profile Details + Change Password -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 sm:gap-6">
            <!-- Profile & Delivery Details Card -->
            <form
                @submit.prevent="saveProfile()"
                data-profile-details-form="true"
                class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-6 shadow-xs flex flex-col justify-between space-y-5"
            >
                <div class="space-y-4">
                    <div>
                        <h3 class="text-base font-bold text-stone-900 dark:text-stone-100" x-text="profileSectionTitle"></h3>
                        <p class="text-xs sm:text-sm text-stone-500 dark:text-stone-400 mt-0.5" x-text="profileSectionSubtitle"></p>
                    </div>

                    <!-- Read-only Email -->
                    <div>
                        <label for="profile-email" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1.5">
                            Email Address <span class="font-normal text-stone-400 dark:text-stone-500">(Read-only)</span>
                        </label>
                        <input
                            id="profile-email"
                            type="email"
                            :value="profileUser?.email || $store.auth.user?.email || ''"
                            readonly
                            disabled
                            class="w-full rounded-lg border border-stone-200 dark:border-stone-800 bg-stone-50 dark:bg-stone-950/60 px-3.5 py-2.5 text-base sm:text-sm text-stone-500 dark:text-stone-400 cursor-not-allowed"
                        >
                        <p class="mt-1 text-[11px] text-stone-500 dark:text-stone-400">
                            Used for sign-in and security notifications. Contact support to change your email address.
                        </p>
                    </div>

                    <!-- Company / Business Name -->
                    <div>
                        <label for="profile-company-name" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1.5">
                            <span x-text="companyFieldLabel"></span>
                            <span x-show="isCompanyAccount" class="text-red-600 dark:text-red-400">*</span>
                        </label>
                        <input
                            id="profile-company-name"
                            type="text"
                            x-model="profileForm.company_name"
                            :required="isCompanyAccount"
                            maxlength="191"
                            placeholder="e.g. Fresh Valley Kitchen (Pty) Ltd"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                        >
                        <p x-show="profileErrors.company_name" class="mt-1 text-xs text-red-600 dark:text-red-400" x-text="profileErrors.company_name"></p>
                    </div>

                    <!-- Contact Name -->
                    <div>
                        <label for="profile-contact-name" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1.5">
                            Contact Person <span class="text-red-600 dark:text-red-400">*</span>
                        </label>
                        <input
                            id="profile-contact-name"
                            type="text"
                            x-model="profileForm.contact_name"
                            required
                            minlength="2"
                            maxlength="191"
                            placeholder="Full name"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                        >
                        <p x-show="profileErrors.contact_name" class="mt-1 text-xs text-red-600 dark:text-red-400" x-text="profileErrors.contact_name"></p>
                    </div>

                    <!-- Phone -->
                    <div>
                        <label for="profile-phone" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1.5">
                            Phone Number
                        </label>
                        <input
                            id="profile-phone"
                            type="tel"
                            x-model="profileForm.phone"
                            maxlength="50"
                            placeholder="e.g. +27 11 555 0142"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                        >
                        <p x-show="profileErrors.phone" class="mt-1 text-xs text-red-600 dark:text-red-400" x-text="profileErrors.phone"></p>
                    </div>

                    <!-- Location / Delivery Address -->
                    <div>
                        <label for="profile-location" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1.5" x-text="locationFieldLabel"></label>
                        <input
                            id="profile-location"
                            type="text"
                            x-model="profileForm.location"
                            maxlength="255"
                            :placeholder="locationFieldPlaceholder"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                        >
                        <p x-show="profileErrors.location" class="mt-1 text-xs text-red-600 dark:text-red-400" x-text="profileErrors.location"></p>
                    </div>
                </div>

                <div class="pt-2 border-t border-stone-100 dark:border-stone-800 flex justify-end">
                    <button
                        type="submit"
                        :disabled="profileSaving"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-5 py-2.5 text-sm font-semibold shadow-xs transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span x-text="profileSaving ? 'Saving...' : 'Save Profile Changes'"></span>
                    </button>
                </div>
            </form>

            <!-- Change Password Card -->
            <form
                @submit.prevent="changePassword()"
                data-change-password-form="true"
                class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-6 shadow-xs flex flex-col justify-between space-y-5"
            >
                <div class="space-y-4">
                    <div>
                        <h3 class="text-base font-bold text-stone-900 dark:text-stone-100">Change Password</h3>
                        <p class="text-xs sm:text-sm text-stone-500 dark:text-stone-400 mt-0.5">
                            Choose a strong password of at least 8 characters. A security confirmation email will be sent to your address.
                        </p>
                    </div>

                    <!-- Current Password -->
                    <div>
                        <label for="profile-current-password" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1.5">
                            Current Password <span class="text-red-600 dark:text-red-400">*</span>
                        </label>
                        <input
                            id="profile-current-password"
                            type="password"
                            x-model="passwordForm.current_password"
                            required
                            autocomplete="current-password"
                            placeholder="Enter your current password"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                        >
                        <p x-show="passwordErrors.current_password" class="mt-1 text-xs text-red-600 dark:text-red-400" x-text="passwordErrors.current_password"></p>
                    </div>

                    <!-- New Password -->
                    <div>
                        <label for="profile-new-password" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1.5">
                            New Password <span class="text-red-600 dark:text-red-400">*</span>
                        </label>
                        <input
                            id="profile-new-password"
                            type="password"
                            x-model="passwordForm.new_password"
                            required
                            minlength="8"
                            maxlength="128"
                            autocomplete="new-password"
                            placeholder="Minimum 8 characters"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                        >
                        <p x-show="passwordErrors.new_password" class="mt-1 text-xs text-red-600 dark:text-red-400" x-text="passwordErrors.new_password"></p>
                    </div>

                    <!-- Confirm New Password -->
                    <div>
                        <label for="profile-confirm-password" class="block text-xs font-semibold text-stone-700 dark:text-stone-300 mb-1.5">
                            Confirm New Password <span class="text-red-600 dark:text-red-400">*</span>
                        </label>
                        <input
                            id="profile-confirm-password"
                            type="password"
                            x-model="passwordForm.confirm_password"
                            required
                            minlength="8"
                            maxlength="128"
                            autocomplete="new-password"
                            placeholder="Re-enter your new password"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none"
                        >
                        <p x-show="passwordErrors.confirm_password" class="mt-1 text-xs text-red-600 dark:text-red-400" x-text="passwordErrors.confirm_password"></p>
                    </div>

                    <!-- Security Notice -->
                    <div class="rounded-lg border border-amber-200 dark:border-amber-800/70 bg-amber-50/70 dark:bg-amber-950/35 px-3.5 py-2.5 text-xs text-amber-900 dark:text-amber-200">
                        For your security, updating your password immediately logs and sends a confirmation email to your verified address.
                    </div>
                </div>

                <div class="pt-2 border-t border-stone-100 dark:border-stone-800 flex justify-end">
                    <button
                        type="submit"
                        :disabled="passwordSaving"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 rounded-lg bg-stone-900 hover:bg-stone-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-5 py-2.5 text-sm font-semibold shadow-xs transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span x-text="passwordSaving ? 'Updating...' : 'Update Password'"></span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Notification History Card -->
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 shadow-xs overflow-hidden" data-notification-history="true">
            <div class="px-4 sm:px-5 py-3.5 border-b border-stone-200 dark:border-stone-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                    <h3 class="text-sm font-semibold text-stone-800 dark:text-stone-200">
                        Notification History (<span x-text="pagination.total"></span>)
                    </h3>
                    <span x-show="pagination.total > 0" class="text-xs text-stone-500 dark:text-stone-400">
                        Showing <span x-text="pageStartIndex"></span>&ndash;<span x-text="pageEndIndex"></span> of <span x-text="pagination.total"></span>
                    </span>
                </div>

                <div class="flex items-center gap-2">
                    <label for="notifications-per-page" class="text-xs font-medium text-stone-500 dark:text-stone-400">Per page:</label>
                    <select
                        id="notifications-per-page"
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
                        @click="loadProfile(pagination.page, false)"
                        :disabled="notificationsLoading"
                        class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-50 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-200 px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                    >
                        Refresh
                    </button>
                </div>
            </div>

            <!-- Notifications Loading State -->
            <template x-if="notificationsLoading">
                <div class="px-5 py-8 text-center text-sm text-stone-500 dark:text-stone-400">
                    Loading notification logs...
                </div>
            </template>

            <!-- Empty State -->
            <template x-if="!notificationsLoading && notifications.length === 0">
                <div class="px-5 py-10 text-center space-y-1">
                    <p class="text-sm font-medium text-stone-700 dark:text-stone-300">No email notifications recorded yet.</p>
                    <p class="text-xs text-stone-500 dark:text-stone-400">
                        Order confirmations, status updates, and security alerts sent to your account will appear here.
                    </p>
                </div>
            </template>

            <!-- Desktop Table -->
            <div x-show="!notificationsLoading && notifications.length > 0" class="hidden md:block overflow-x-auto">
                <table class="min-w-full divide-y divide-stone-200 dark:divide-stone-800 text-sm">
                    <thead class="bg-stone-50 dark:bg-stone-950/60 text-left text-xs font-semibold uppercase tracking-wider text-stone-500 dark:text-stone-400">
                        <tr>
                            <th class="px-4 py-3 whitespace-nowrap">Date &amp; Time</th>
                            <th class="px-4 py-3 whitespace-nowrap">Type</th>
                            <th class="px-4 py-3">Subject</th>
                            <th class="px-4 py-3 whitespace-nowrap text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100 dark:divide-stone-800/80">
                        <template x-for="item in notifications" :key="item.id">
                            <tr class="hover:bg-stone-50/70 dark:hover:bg-stone-800/40 transition-colors">
                                <td class="px-4 py-3 text-xs text-stone-600 dark:text-stone-400 whitespace-nowrap font-mono" x-text="formatSentAt(item.sent_at)"></td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border"
                                        :class="emailTypeBadgeClass(item.email_type)"
                                        x-text="formatEmailType(item.email_type)"
                                    ></span>
                                </td>
                                <td class="px-4 py-3 text-stone-900 dark:text-stone-100">
                                    <div class="font-medium break-words" x-text="item.subject"></div>
                                    <div x-show="item.order_number" class="mt-0.5 text-xs text-stone-500 dark:text-stone-400">
                                        Order: <span class="font-mono font-semibold text-stone-700 dark:text-stone-300" x-text="item.order_number"></span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-right">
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
            <div x-show="!notificationsLoading && notifications.length > 0" class="md:hidden divide-y divide-stone-200 dark:divide-stone-800">
                <template x-for="item in notifications" :key="item.id">
                    <div class="p-4 space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border"
                                :class="emailTypeBadgeClass(item.email_type)"
                                x-text="formatEmailType(item.email_type)"
                            ></span>
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold uppercase tracking-wide border shrink-0"
                                :class="notificationStatusClass(item.status)"
                                x-text="item.status"
                            ></span>
                        </div>
                        <p class="text-sm font-medium text-stone-900 dark:text-stone-100 break-words" x-text="item.subject"></p>
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-stone-500 dark:text-stone-400">
                            <span class="font-mono" x-text="formatSentAt(item.sent_at)"></span>
                            <span x-show="item.order_number" class="font-mono font-semibold text-stone-700 dark:text-stone-300" x-text="'Order ' + item.order_number"></span>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Theme-Matched Pagination Footer -->
            <template x-if="!notificationsLoading && pagination.total_pages > 1">
                <div class="px-4 sm:px-5 py-3 border-t border-stone-200 dark:border-stone-800 bg-stone-50/70 dark:bg-stone-900/80 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5" data-notifications-pagination="true">
                    <div class="text-xs text-stone-600 dark:text-stone-400">
                        Page <strong class="text-stone-900 dark:text-stone-100" x-text="pagination.page"></strong>
                        of <strong class="text-stone-900 dark:text-stone-100" x-text="pagination.total_pages"></strong>
                        (<span x-text="pagination.total"></span> total emails)
                    </div>
                    <div class="flex items-center gap-2">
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
