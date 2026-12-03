<?php
/**
 * Shared Profile & Settings Panel Partial (Customer, Company & Supplier)
 * Mounted inside the "Profile & Settings" tab on /dashboard and /supplier.
 *
 * @var string|null $basePath
 */
$profileBasePath = $basePath ?? '';
?>
<div x-data="accountProfilePanel" class="space-y-5 sm:space-y-6" data-profile-settings-panel="true">
    <!-- Loading State -->
    <template x-if="loading && !loaded">
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-8 sm:p-10 text-center text-sm text-stone-500 dark:text-stone-400">
            Loading your account profile...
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

        <!-- Email Reports Shortcut Callout -->
        <div class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 p-4 sm:p-5 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3" data-email-reports-callout="true">
            <div class="min-w-0 space-y-0.5">
                <h3 class="text-sm font-semibold text-stone-900 dark:text-stone-100">Email Delivery Status Reports</h3>
                <p class="text-xs text-stone-500 dark:text-stone-400">
                    View your read-only archive of sent and failed order confirmations, status updates, and security notifications in the dedicated Email Reports tab.
                </p>
            </div>
            <div class="shrink-0">
                <template x-if="isSupplierAccount">
                    <a
                        href="<?= htmlspecialchars($profileBasePath, ENT_QUOTES, 'UTF-8') ?>/supplier/email-reports"
                        class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3.5 py-2 text-xs font-semibold transition-colors"
                    >
                        <span>Open Email Reports</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </template>
                <template x-if="!isSupplierAccount">
                    <button
                        type="button"
                        @click="$dispatch('open-email-reports-tab')"
                        class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        <span>Open Email Reports</span>
                        <span aria-hidden="true">&rarr;</span>
                    </button>
                </template>
            </div>
        </div>
    </div>
</div>
