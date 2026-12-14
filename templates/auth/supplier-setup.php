<?php
/**
 * @var string $basePath
 * @var bool $setupAvailable
 */
$base = $basePath ?? '';
$isAvailable = !empty($setupAvailable);
?>
<section class="max-w-md mx-auto px-4 py-6 sm:py-12">
    <?php if (!$isAvailable): ?>
        <div class="bg-white dark:bg-stone-900 rounded-2xl shadow-sm border border-stone-200 dark:border-stone-800 p-5 sm:p-8 text-center">
            <div class="w-12 h-12 rounded-full bg-stone-100 dark:bg-stone-800 text-stone-700 dark:text-stone-300 mx-auto flex items-center justify-center text-xl font-bold mb-4">&#128274;</div>
            <h1 class="text-xl font-bold text-stone-900 dark:text-stone-100">Supplier Setup Locked</h1>
            <p class="mt-2 text-sm text-stone-600 dark:text-stone-400">
                A primary supplier account has already been onboarded. Additional supplier registrations are permanently disabled.
            </p>
            <div class="mt-6">
                <a
                    href="<?= htmlspecialchars($base . '/login', ENT_QUOTES, 'UTF-8') ?>"
                    class="inline-block w-full rounded-lg bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white font-semibold px-6 py-2.5 text-sm transition-colors"
                >
                    Go to Sign In
                </a>
            </div>
        </div>
    <?php else: ?>
        <div
            class="bg-white dark:bg-stone-900 rounded-2xl shadow-sm border border-stone-200 dark:border-stone-800 p-5 sm:p-8"
            x-data="supplierSetupForm()"
        >
            <div class="mb-6">
                <h1 class="text-xl sm:text-2xl font-bold text-stone-900 dark:text-stone-100">Primary Supplier Setup</h1>
                <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                    Authorize first-time supplier onboarding using your application <code class="text-xs font-mono bg-stone-100 dark:bg-stone-800 px-1.5 py-0.5 rounded">JWT_SECRET</code> from <code class="text-xs font-mono bg-stone-100 dark:bg-stone-800 px-1.5 py-0.5 rounded">.env</code>.
                </p>
            </div>

            <form @submit.prevent="submit()" class="space-y-4">
                <template x-if="error">
                    <div class="rounded-lg bg-red-50 dark:bg-red-950/60 border border-red-200 dark:border-red-900/80 p-3.5 text-sm text-red-800 dark:text-red-300" x-text="error"></div>
                </template>

                <div>
                    <label for="setup-secret" class="block text-sm font-medium text-stone-700 dark:text-stone-300 mb-1">Application Secret (JWT_SECRET)</label>
                    <input
                        id="setup-secret"
                        type="password"
                        x-model="setup_secret"
                        required
                        autocomplete="off"
                        class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-950 px-3.5 py-2.5 text-base sm:text-sm text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:border-emerald-600 dark:focus:border-emerald-500 focus:ring-2 focus:ring-emerald-600/20 outline-none"
                        placeholder="Paste your JWT_SECRET"
                    >
                    <p x-show="fieldErrors.setup_secret" x-text="fieldErrors.setup_secret" class="mt-1 text-xs text-red-600 dark:text-red-400"></p>
                </div>

                <div class="rounded-lg bg-stone-50 dark:bg-stone-950/70 border border-stone-200 dark:border-stone-800 p-3.5 text-xs text-stone-600 dark:text-stone-400 space-y-1">
                    <p class="font-semibold text-stone-800 dark:text-stone-200">One-time onboarding security</p>
                    <p>This generates a 1-hour database-backed invite link. Once the supplier verifies their email, the token is permanently marked as used and this setup page locks forever.</p>
                </div>

                <button
                    type="submit"
                    :disabled="submitting"
                    class="w-full rounded-lg bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 disabled:opacity-60 text-white font-semibold py-2.5 px-4 text-sm transition-colors cursor-pointer"
                >
                    <span x-text="submitting ? 'Authorizing...' : 'Continue to Supplier Registration'"></span>
                </button>
            </form>

            <p class="mt-6 text-center text-sm text-stone-600 dark:text-stone-400">
                Already have an account?
                <a href="<?= htmlspecialchars($base . '/login', ENT_QUOTES, 'UTF-8') ?>" class="font-semibold text-emerald-700 dark:text-emerald-400 hover:text-emerald-600 dark:hover:text-emerald-300">Sign in</a>
            </p>
        </div>
    <?php endif; ?>
</section>
