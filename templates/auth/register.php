<?php
/**
 * @var string $basePath
 * @var bool|null $supplierRegistrationOpen
 * @var string|null $supplierInviteToken
 * @var bool|null $hasPendingUnverifiedSupplier
 */
$base = $basePath ?? '';
$supplierOpen = !empty($supplierRegistrationOpen);
$inviteTokenValue = $supplierOpen ? (string) ($supplierInviteToken ?? '') : '';
$pendingUnverifiedSupplier = $supplierOpen && !empty($hasPendingUnverifiedSupplier);
?>
<section class="max-w-lg mx-auto px-4 py-6 sm:py-12">
    <div
        class="bg-white dark:bg-stone-900 rounded-2xl shadow-sm border border-stone-200 dark:border-stone-800 p-5 sm:p-8"
        x-data="registerForm(<?= $supplierOpen ? 'true' : 'false' ?>, <?= htmlspecialchars(json_encode($inviteTokenValue, JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8') ?>)"
    >
        <div class="mb-6">
            <h1 class="text-xl sm:text-2xl font-bold text-stone-900 dark:text-stone-100">Create Account</h1>
            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">Register as an individual customer or a wholesale company buyer.</p>
        </div>

        <template x-if="successMessage">
            <div class="rounded-xl bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800/80 p-5 text-sm text-emerald-900 dark:text-emerald-200 space-y-3">
                <p class="font-semibold" x-text="successMessage"></p>
                <template x-if="debugVerifyUrl">
                    <div class="pt-2 border-t border-emerald-200 dark:border-emerald-800">
                        <p class="text-xs text-emerald-700 dark:text-emerald-300 mb-1">Local dev verification link:</p>
                        <a href="<?= htmlspecialchars($base . '/verify-email', ENT_QUOTES, 'UTF-8') ?>" :href="debugVerifyUrl" class="text-xs font-semibold underline text-emerald-800 dark:text-emerald-200 break-all" x-text="debugVerifyUrl"></a>
                    </div>
                </template>
                <div>
                    <a href="<?= htmlspecialchars($base . '/login', ENT_QUOTES, 'UTF-8') ?>" class="inline-block rounded-lg bg-emerald-700 dark:bg-emerald-600 text-white px-4 py-2 text-xs font-semibold hover:bg-emerald-800 dark:hover:bg-emerald-500">
                        Go to Sign In
                    </a>
                </div>
            </div>
        </template>

        <template x-if="!successMessage">
            <form @submit.prevent="submit()" class="space-y-4">
                <template x-if="error">
                    <div class="rounded-lg bg-red-50 dark:bg-red-950/60 border border-red-200 dark:border-red-900/80 p-3.5 text-sm text-red-800 dark:text-red-300" x-text="error"></div>
                </template>

                <div>
                    <label class="block text-sm font-medium text-stone-700 dark:text-stone-300 mb-1.5">Account Type</label>
                    <div class="grid <?= $supplierOpen ? 'grid-cols-3' : 'grid-cols-2' ?> gap-2.5 sm:gap-3">
                        <button
                            type="button"
                            @click="role = 'customer'"
                            :class="role === 'customer' ? 'border-emerald-600 bg-emerald-50 text-emerald-900 dark:border-emerald-500 dark:bg-emerald-950/70 dark:text-emerald-200' : 'border-stone-300 bg-white text-stone-700 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-300'"
                            class="rounded-lg border px-2.5 sm:px-4 py-2.5 text-xs sm:text-sm font-medium transition-colors cursor-pointer text-center"
                        >
                            Customer
                        </button>
                        <button
                            type="button"
                            @click="role = 'company'"
                            :class="role === 'company' ? 'border-emerald-600 bg-emerald-50 text-emerald-900 dark:border-emerald-500 dark:bg-emerald-950/70 dark:text-emerald-200' : 'border-stone-300 bg-white text-stone-700 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-300'"
                            class="rounded-lg border px-2.5 sm:px-4 py-2.5 text-xs sm:text-sm font-medium transition-colors cursor-pointer text-center"
                        >
                            Company / Business
                        </button>
                        <?php if ($supplierOpen): ?>
                            <button
                                type="button"
                                @click="role = 'supplier'"
                                :class="role === 'supplier' ? 'border-emerald-600 bg-emerald-50 text-emerald-900 dark:border-emerald-500 dark:bg-emerald-950/70 dark:text-emerald-200' : 'border-stone-300 bg-white text-stone-700 dark:border-stone-700 dark:bg-stone-950 dark:text-stone-300'"
                                class="rounded-lg border px-2.5 sm:px-4 py-2.5 text-xs sm:text-sm font-medium transition-colors cursor-pointer text-center"
                            >
                                Supplier
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($supplierOpen): ?>
                    <div x-show="role === 'supplier'" x-transition class="rounded-lg bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800/80 p-3.5 text-xs text-emerald-900 dark:text-emerald-200 space-y-1">
                        <p class="font-semibold">Primary Supplier Onboarding</p>
                        <p>This creates the single primary supplier account for the store and automatically routes order alerts to this email. Once verified, further supplier registrations are permanently blocked.</p>
                    </div>
                    <?php if ($pendingUnverifiedSupplier): ?>
                        <div x-show="role === 'supplier'" x-transition class="rounded-lg bg-amber-50 dark:bg-amber-950/50 border border-amber-200 dark:border-amber-800/80 p-3.5 text-xs text-amber-900 dark:text-amber-200">
                            An unverified supplier setup is currently pending. Re-submitting this form will replace the unverified entry (helpful if the email address was mistyped).
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <div x-show="role === 'company' || role === 'supplier'" x-transition>
                    <label for="reg-company" class="block text-sm font-medium text-stone-700 dark:text-stone-300 mb-1">Company Name</label>
                    <input
                        id="reg-company"
                        type="text"
                        x-model="company_name"
                        :required="role === 'company' || role === 'supplier'"
                        class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-600 dark:focus:border-emerald-500 focus:ring-2 focus:ring-emerald-600/20 outline-none"
                        placeholder="e.g. Green Valley Bistro (Pty) Ltd"
                    >
                    <p x-show="fieldErrors.company_name" x-text="fieldErrors.company_name" class="mt-1 text-xs text-red-600 dark:text-red-400"></p>
                </div>

                <div>
                    <label for="reg-contact" class="block text-sm font-medium text-stone-700 dark:text-stone-300 mb-1">Contact Name</label>
                    <input
                        id="reg-contact"
                        type="text"
                        x-model="contact_name"
                        required
                        class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-600 dark:focus:border-emerald-500 focus:ring-2 focus:ring-emerald-600/20 outline-none"
                        placeholder="Full name"
                    >
                    <p x-show="fieldErrors.contact_name" x-text="fieldErrors.contact_name" class="mt-1 text-xs text-red-600 dark:text-red-400"></p>
                </div>

                <div>
                    <label for="reg-email" class="block text-sm font-medium text-stone-700 dark:text-stone-300 mb-1">Email Address</label>
                    <input
                        id="reg-email"
                        type="email"
                        x-model="email"
                        required
                        autocomplete="email"
                        class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-600 dark:focus:border-emerald-500 focus:ring-2 focus:ring-emerald-600/20 outline-none"
                        placeholder="you@company.co.za"
                    >
                    <p x-show="fieldErrors.email" x-text="fieldErrors.email" class="mt-1 text-xs text-red-600 dark:text-red-400"></p>
                </div>

                <?php if ($supplierOpen): ?>
                    <div x-show="role === 'supplier'" x-transition>
                        <label for="reg-confirm-email" class="block text-sm font-medium text-stone-700 dark:text-stone-300 mb-1">Confirm Email Address</label>
                        <input
                            id="reg-confirm-email"
                            type="email"
                            x-model="confirm_email"
                            :required="role === 'supplier'"
                            autocomplete="email"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-600 dark:focus:border-emerald-500 focus:ring-2 focus:ring-emerald-600/20 outline-none"
                            placeholder="Re-enter supplier email address"
                        >
                        <p x-show="fieldErrors.confirm_email" x-text="fieldErrors.confirm_email" class="mt-1 text-xs text-red-600 dark:text-red-400"></p>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="reg-phone" class="block text-sm font-medium text-stone-700 dark:text-stone-300 mb-1">Phone (optional)</label>
                        <input
                            id="reg-phone"
                            type="tel"
                            x-model="phone"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-600 dark:focus:border-emerald-500 focus:ring-2 focus:ring-emerald-600/20 outline-none"
                            placeholder="+27 82 000 0000"
                        >
                        <p x-show="fieldErrors.phone" x-text="fieldErrors.phone" class="mt-1 text-xs text-red-600 dark:text-red-400"></p>
                    </div>
                    <div>
                        <label for="reg-location" class="block text-sm font-medium text-stone-700 dark:text-stone-300 mb-1">Delivery Location (optional)</label>
                        <input
                            id="reg-location"
                            type="text"
                            x-model="location"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-600 dark:focus:border-emerald-500 focus:ring-2 focus:ring-emerald-600/20 outline-none"
                            placeholder="City / Suburb"
                        >
                        <p x-show="fieldErrors.location" x-text="fieldErrors.location" class="mt-1 text-xs text-red-600 dark:text-red-400"></p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="reg-password" class="block text-sm font-medium text-stone-700 dark:text-stone-300 mb-1">Password</label>
                        <input
                            id="reg-password"
                            type="password"
                            x-model="password"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-600 dark:focus:border-emerald-500 focus:ring-2 focus:ring-emerald-600/20 outline-none"
                            placeholder="At least 8 characters"
                        >
                        <p x-show="fieldErrors.password" x-text="fieldErrors.password" class="mt-1 text-xs text-red-600 dark:text-red-400"></p>
                    </div>
                    <div>
                        <label for="reg-confirm" class="block text-sm font-medium text-stone-700 dark:text-stone-300 mb-1">Confirm Password</label>
                        <input
                            id="reg-confirm"
                            type="password"
                            x-model="confirm_password"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-600 dark:focus:border-emerald-500 focus:ring-2 focus:ring-emerald-600/20 outline-none"
                            placeholder="Repeat password"
                        >
                        <p x-show="fieldErrors.confirm_password" x-text="fieldErrors.confirm_password" class="mt-1 text-xs text-red-600 dark:text-red-400"></p>
                    </div>
                </div>

                <button
                    type="submit"
                    :disabled="submitting"
                    class="w-full rounded-lg bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 disabled:opacity-60 text-white font-semibold py-2.5 px-4 text-sm transition-colors cursor-pointer"
                >
                    <span x-text="submitting ? 'Creating account...' : 'Create Account'"></span>
                </button>
            </form>
        </template>

        <p class="mt-6 text-center text-sm text-stone-600 dark:text-stone-400">
            Already have an account?
            <a href="<?= htmlspecialchars($base . '/login', ENT_QUOTES, 'UTF-8') ?>" class="font-semibold text-emerald-700 dark:text-emerald-400 hover:text-emerald-600 dark:hover:text-emerald-300">Sign in</a>
        </p>
    </div>
</section>
