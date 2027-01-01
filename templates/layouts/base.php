<?php
/**
 * @var string $content
 * @var string $appName
 * @var string $basePath
 * @var string $currency
 * @var string $currencySymbol
 * @var string|null $title
 * @var string|null $pageScript
 * @var array<string, mixed>|null $authUser
 */
$pageTitle = isset($title) && $title !== '' ? "{$title} | {$appName}" : $appName;
$assetBase = ($basePath ?? '') . '/assets';
$base = $basePath ?? '';
$initialAuthUser = isset($authUser) && is_array($authUser) ? $authUser : null;
$isInitialSupplier = is_array($initialAuthUser) && (($initialAuthUser['role'] ?? null) === 'supplier');
$publicAssetsDir = dirname(__DIR__, 2) . '/public/assets';
$versionedAsset = static function (string $relativePath) use ($assetBase, $publicAssetsDir): string {
    $clean = ltrim($relativePath, '/');
    $fullPath = $publicAssetsDir . '/' . $clean;
    $ver = is_file($fullPath) ? (string) filemtime($fullPath) : '';
    return $assetBase . '/' . $clean . ($ver !== '' ? '?v=' . $ver : '');
};
?>
<!DOCTYPE html>
<html lang="en" data-theme="light" data-theme-preference="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($metaDescription ?? ($appName . ' — Fresh wholesale and retail produce ordering platform.'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="icon" type="image/svg+xml" href="<?= htmlspecialchars($base . '/favicon.svg', ENT_QUOTES, 'UTF-8') ?>">
    <link rel="alternate icon" href="<?= htmlspecialchars($base . '/favicon.ico', ENT_QUOTES, 'UTF-8') ?>">
    <meta name="app-base-path" content="<?= htmlspecialchars($base, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="app-currency" content="<?= htmlspecialchars($currency ?? 'ZAR', ENT_QUOTES, 'UTF-8') ?>">
    <meta name="app-currency-symbol" content="<?= htmlspecialchars($currencySymbol ?? 'R', ENT_QUOTES, 'UTF-8') ?>">
    <?php if ($initialAuthUser !== null): ?>
        <script id="app-initial-auth" type="application/json"><?= json_encode($initialAuthUser, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <?php endif; ?>
    <script>
        (function () {
            try {
                var key = 'fresh_produce_theme_preference';
                var pref = window.localStorage.getItem(key) || 'light';
                var isSystem = pref === 'system';
                var prefersDark = typeof window.matchMedia === 'function' && window.matchMedia('(prefers-color-scheme: dark)').matches;
                var resolved = isSystem ? (prefersDark ? 'dark' : 'light') : pref;
                var isDark = resolved === 'dark';
                var root = document.documentElement;
                root.dataset.theme = resolved;
                root.dataset.themePreference = pref;
                root.classList.toggle('dark', isDark);
                root.style.colorScheme = isDark ? 'dark' : 'light';
            } catch (e) {
                document.documentElement.dataset.theme = 'light';
                document.documentElement.dataset.themePreference = 'light';
                document.documentElement.style.colorScheme = 'light';
            }
        })();
    </script>
    <link rel="stylesheet" href="<?= htmlspecialchars($versionedAsset('css/app.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="min-h-screen bg-stone-50 text-stone-900 dark:bg-stone-950 dark:text-stone-100 antialiased flex flex-col overflow-x-hidden transition-colors duration-200">
    <header
        class="sticky top-0 z-40 bg-emerald-900 dark:bg-emerald-950 dark:border-b dark:border-emerald-900/80 text-white shadow-sm transition-colors duration-200"
        x-data="{ mobileMenuOpen: false }"
        @keydown.escape.window="mobileMenuOpen = false"
    >
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-3">
            <a
                href="<?= htmlspecialchars($base . ($isInitialSupplier ? '/supplier' : '/'), ENT_QUOTES, 'UTF-8') ?>"
                :href="$store.auth.user && $store.auth.user.role === 'supplier' ? '<?= htmlspecialchars($base . '/supplier', ENT_QUOTES, 'UTF-8') ?>' : '<?= htmlspecialchars($base . '/', ENT_QUOTES, 'UTF-8') ?>'"
                class="font-semibold text-base sm:text-lg tracking-tight truncate"
            >
                Fresh Produce
            </a>

            <!-- Desktop Navigation -->
            <nav class="hidden md:flex items-center gap-5 text-sm font-medium shrink-0" aria-label="Main navigation">
                <template x-if="$store.auth.ready && (!$store.auth.user || $store.auth.user.role !== 'supplier')">
                    <a
                        href="<?= htmlspecialchars($base . '/', ENT_QUOTES, 'UTF-8') ?>"
                        data-nav-storefront="desktop"
                        class="hover:text-emerald-200 transition-colors"
                    >Storefront</a>
                </template>

                <template x-if="$store.auth.ready && (!$store.auth.user || $store.auth.user.role !== 'supplier')">
                    <button
                        type="button"
                        @click="$store.cart.toggle()"
                        data-nav-cart="desktop"
                        class="relative inline-flex items-center gap-1.5 rounded-lg bg-emerald-800/80 hover:bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white transition-colors cursor-pointer"
                        aria-label="Open shopping cart"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        <span>Cart</span>
                        <span
                            x-show="$store.cart.totalItems > 0"
                            x-text="$store.cart.totalItems"
                            class="inline-flex items-center justify-center min-w-5 h-5 px-1 rounded-full bg-amber-400 text-emerald-950 text-[11px] font-bold"
                        ></span>
                    </button>
                </template>

                <button
                    type="button"
                    @click="$store.theme.cycle()"
                    :title="'Theme: ' + $store.theme.currentDefinition().label + ' (click to switch to ' + $store.theme.nextDefinition().label + ')'"
                    :aria-label="'Switch theme mode. Current: ' + $store.theme.currentDefinition().label"
                    data-theme-toggle="desktop"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-800/70 hover:bg-emerald-700 dark:bg-emerald-900/80 dark:hover:bg-emerald-800 px-2.5 py-1.5 text-xs font-semibold text-emerald-50 transition-colors cursor-pointer"
                >
                    <svg x-show="$store.theme.currentDefinition().icon === 'sun'" class="w-4 h-4 text-amber-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
                    </svg>
                    <svg x-show="$store.theme.currentDefinition().icon === 'moon'" x-cloak class="w-4 h-4 text-emerald-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
                    </svg>
                    <svg x-show="$store.theme.currentDefinition().icon === 'monitor'" x-cloak class="w-4 h-4 text-sky-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25m18 0A2.25 2.25 0 0018.75 3H5.25A2.25 2.25 0 003 5.25m18 0V12a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 12V5.25" />
                    </svg>
                    <svg x-show="$store.theme.currentDefinition().icon === 'palette'" x-cloak class="w-4 h-4 text-amber-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.098 19.902a3.75 3.75 0 005.304 0l6.401-6.402M6.75 21A3.75 3.75 0 013 17.25V4.125C3 3.504 3.504 3 4.125 3h5.25c.621 0 1.125.504 1.125 1.125v4.072M6.75 21a3.75 3.75 0 003.75-3.75V8.197M6.75 21h13.125c.621 0 1.125-.504 1.125-1.125v-5.25c0-.621-.504-1.125-1.125-1.125h-4.072M10.5 8.197l2.88-2.88c.438-.439 1.15-.439 1.59 0l3.712 3.713c.44.44.44 1.152 0 1.59l-2.879 2.88M6.75 17.25h.008v.008H6.75v-.008z" />
                    </svg>
                    <span x-text="$store.theme.currentDefinition().shortLabel">Light</span>
                </button>

                <template x-if="$store.auth.user && ($store.auth.user.role === 'customer' || $store.auth.user.role === 'company')">
                    <a href="<?= htmlspecialchars($base . '/dashboard', ENT_QUOTES, 'UTF-8') ?>" class="hover:text-emerald-200 transition-colors">Customer Portal</a>
                </template>

                <template x-if="$store.auth.user && $store.auth.user.role === 'supplier'">
                    <div class="flex items-center gap-4">
                        <a href="<?= htmlspecialchars($base . '/supplier', ENT_QUOTES, 'UTF-8') ?>" class="hover:text-emerald-200 transition-colors">Supplier Portal</a>
                        <a href="<?= htmlspecialchars($base . '/supplier/inventory', ENT_QUOTES, 'UTF-8') ?>" class="hover:text-emerald-200 transition-colors">Inventory</a>
                    </div>
                </template>

                <template x-if="$store.auth.ready && !$store.auth.user">
                    <div class="flex items-center gap-3">
                        <a href="<?= htmlspecialchars($base . '/login', ENT_QUOTES, 'UTF-8') ?>" class="hover:text-emerald-200 transition-colors">Sign In</a>
                        <a href="<?= htmlspecialchars($base . '/register', ENT_QUOTES, 'UTF-8') ?>" class="bg-emerald-600 hover:bg-emerald-500 text-white px-3.5 py-1.5 rounded-lg transition-colors">Register</a>
                    </div>
                </template>

                <template x-if="$store.auth.user">
                    <div class="flex items-center gap-3 pl-3 border-l border-emerald-700">
                        <span class="text-emerald-100 text-xs hidden lg:inline" x-text="$store.auth.user.contact_name + ' (' + $store.auth.user.role + ')'"></span>
                        <button
                            type="button"
                            @click="$store.auth.logout().then(() => { $store.toast.push('Signed out.', 'info'); window.location.href = '<?= htmlspecialchars($base . '/login', ENT_QUOTES, 'UTF-8') ?>'; })"
                            class="bg-emerald-800 hover:bg-emerald-700 text-white px-3 py-1.5 rounded-lg text-xs font-medium transition-colors cursor-pointer"
                        >
                            Sign Out
                        </button>
                    </div>
                </template>
            </nav>

            <!-- Mobile Header Actions (Theme + Cart + Hamburger) -->
            <div class="flex md:hidden items-center gap-2 shrink-0">
                <button
                    type="button"
                    @click="$store.theme.cycle()"
                    :title="'Theme: ' + $store.theme.currentDefinition().label"
                    :aria-label="'Switch theme mode. Current: ' + $store.theme.currentDefinition().label"
                    data-theme-toggle="mobile"
                    class="inline-flex items-center justify-center w-10 h-10 rounded-lg bg-emerald-800/80 hover:bg-emerald-700 dark:bg-emerald-900/80 dark:hover:bg-emerald-800 text-white transition-colors cursor-pointer"
                >
                    <svg x-show="$store.theme.currentDefinition().icon === 'sun'" class="w-4 h-4 text-amber-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
                    </svg>
                    <svg x-show="$store.theme.currentDefinition().icon === 'moon'" x-cloak class="w-4 h-4 text-emerald-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
                    </svg>
                    <svg x-show="$store.theme.currentDefinition().icon === 'monitor'" x-cloak class="w-4 h-4 text-sky-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25m18 0A2.25 2.25 0 0018.75 3H5.25A2.25 2.25 0 003 5.25m18 0V12a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 12V5.25" />
                    </svg>
                    <svg x-show="$store.theme.currentDefinition().icon === 'palette'" x-cloak class="w-4 h-4 text-amber-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.098 19.902a3.75 3.75 0 005.304 0l6.401-6.402M6.75 21A3.75 3.75 0 013 17.25V4.125C3 3.504 3.504 3 4.125 3h5.25c.621 0 1.125.504 1.125 1.125v4.072M6.75 21a3.75 3.75 0 003.75-3.75V8.197M6.75 21h13.125c.621 0 1.125-.504 1.125-1.125v-5.25c0-.621-.504-1.125-1.125-1.125h-4.072M10.5 8.197l2.88-2.88c.438-.439 1.15-.439 1.59 0l3.712 3.713c.44.44.44 1.152 0 1.59l-2.879 2.88M6.75 17.25h.008v.008H6.75v-.008z" />
                    </svg>
                </button>

                <template x-if="$store.auth.ready && (!$store.auth.user || $store.auth.user.role !== 'supplier')">
                    <button
                        type="button"
                        @click="mobileMenuOpen = false; $store.cart.toggle()"
                        data-nav-cart="mobile"
                        class="relative inline-flex items-center gap-1.5 rounded-lg bg-emerald-800/90 hover:bg-emerald-700 px-3 min-h-10 text-xs font-semibold text-white transition-colors cursor-pointer"
                        aria-label="Open shopping cart"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        <span>Cart</span>
                        <span
                            x-show="$store.cart.totalItems > 0"
                            x-text="$store.cart.totalItems"
                            class="inline-flex items-center justify-center min-w-5 h-5 px-1 rounded-full bg-amber-400 text-emerald-950 text-[11px] font-bold"
                        ></span>
                    </button>
                </template>

                <button
                    type="button"
                    @click="mobileMenuOpen = !mobileMenuOpen"
                    :aria-expanded="mobileMenuOpen.toString()"
                    aria-controls="mobile-nav-menu"
                    aria-label="Toggle navigation menu"
                    class="inline-flex items-center justify-center w-10 h-10 rounded-lg bg-emerald-800/80 hover:bg-emerald-700 text-white transition-colors cursor-pointer"
                >
                    <svg x-show="!mobileMenuOpen" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                    <svg x-show="mobileMenuOpen" x-cloak class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>

        <!-- Mobile Collapsible Navigation Menu -->
        <nav
            id="mobile-nav-menu"
            x-show="mobileMenuOpen"
            x-cloak
            x-transition
            @click.away="mobileMenuOpen = false"
            class="md:hidden border-t border-emerald-800 bg-emerald-950/95 backdrop-blur-xs px-4 py-3 space-y-1.5 text-sm font-medium"
            aria-label="Mobile navigation"
        >
            <template x-if="$store.auth.ready && (!$store.auth.user || $store.auth.user.role !== 'supplier')">
                <a
                    href="<?= htmlspecialchars($base . '/', ENT_QUOTES, 'UTF-8') ?>"
                    @click="mobileMenuOpen = false"
                    data-nav-storefront="mobile"
                    class="block rounded-lg px-3 py-2.5 text-emerald-50 hover:bg-emerald-800/80 transition-colors"
                >
                    Storefront
                </a>
            </template>

            <template x-if="$store.auth.user && ($store.auth.user.role === 'customer' || $store.auth.user.role === 'company')">
                <a
                    href="<?= htmlspecialchars($base . '/dashboard', ENT_QUOTES, 'UTF-8') ?>"
                    @click="mobileMenuOpen = false"
                    class="block rounded-lg px-3 py-2.5 text-emerald-50 hover:bg-emerald-800/80 transition-colors"
                >
                    Customer Portal
                </a>
            </template>

            <template x-if="$store.auth.user && $store.auth.user.role === 'supplier'">
                <div class="space-y-1.5">
                    <a
                        href="<?= htmlspecialchars($base . '/supplier', ENT_QUOTES, 'UTF-8') ?>"
                        @click="mobileMenuOpen = false"
                        class="block rounded-lg px-3 py-2.5 text-emerald-50 hover:bg-emerald-800/80 transition-colors"
                    >
                        Supplier Portal
                    </a>
                    <a
                        href="<?= htmlspecialchars($base . '/supplier/inventory', ENT_QUOTES, 'UTF-8') ?>"
                        @click="mobileMenuOpen = false"
                        class="block rounded-lg px-3 py-2.5 text-emerald-50 hover:bg-emerald-800/80 transition-colors"
                    >
                        Inventory &amp; Pricing
                    </a>
                </div>
            </template>

            <div class="pt-2 mt-2 border-t border-emerald-800 px-1">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-emerald-300/90 mb-1.5">Appearance</p>
                <div class="grid grid-cols-3 gap-1.5" role="group" aria-label="Theme mode selection">
                    <template x-for="mode in $store.theme.modes" :key="mode.id">
                        <button
                            type="button"
                            @click="$store.theme.setPreference(mode.id)"
                            :aria-pressed="($store.theme.preference === mode.id).toString()"
                            :class="$store.theme.preference === mode.id
                                ? 'bg-emerald-600 text-white border-emerald-400 shadow-xs'
                                : 'bg-emerald-900/70 text-emerald-100 border-emerald-800 hover:bg-emerald-800'"
                            class="rounded-lg border px-2.5 py-2 text-xs font-semibold transition-colors cursor-pointer text-center"
                            x-text="mode.shortLabel"
                        ></button>
                    </template>
                </div>
            </div>

            <template x-if="$store.auth.ready && !$store.auth.user">
                <div class="pt-2 mt-2 border-t border-emerald-800 grid grid-cols-2 gap-2">
                    <a
                        href="<?= htmlspecialchars($base . '/login', ENT_QUOTES, 'UTF-8') ?>"
                        @click="mobileMenuOpen = false"
                        class="text-center rounded-lg border border-emerald-700 bg-emerald-900 hover:bg-emerald-800 px-3 py-2.5 text-sm font-semibold text-white transition-colors"
                    >
                        Sign In
                    </a>
                    <a
                        href="<?= htmlspecialchars($base . '/register', ENT_QUOTES, 'UTF-8') ?>"
                        @click="mobileMenuOpen = false"
                        class="text-center rounded-lg bg-emerald-600 hover:bg-emerald-500 px-3 py-2.5 text-sm font-semibold text-white transition-colors"
                    >
                        Register
                    </a>
                </div>
            </template>

            <template x-if="$store.auth.user">
                <div class="pt-2.5 mt-2 border-t border-emerald-800 flex items-center justify-between gap-3 px-1">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold text-white truncate" x-text="$store.auth.user.contact_name"></p>
                        <p class="text-[11px] text-emerald-300 capitalize" x-text="$store.auth.user.role"></p>
                    </div>
                    <button
                        type="button"
                        @click="mobileMenuOpen = false; $store.auth.logout().then(() => { $store.toast.push('Signed out.', 'info'); window.location.href = '<?= htmlspecialchars($base . '/login', ENT_QUOTES, 'UTF-8') ?>'; })"
                        class="shrink-0 bg-emerald-800 hover:bg-emerald-700 text-white px-3.5 py-2 rounded-lg text-xs font-semibold transition-colors cursor-pointer"
                    >
                        Sign Out
                    </button>
                </div>
            </template>
        </nav>
    </header>

    <main class="flex-1">
        <?= $content ?>
    </main>

    <!-- Global Slide-Over Cart & Checkout Drawer -->
    <div
        x-data="cartDrawer()"
        x-show="$store.cart.isOpen && $store.auth.ready && (!$store.auth.user || $store.auth.user.role !== 'supplier')"
        x-cloak
        @keydown.escape.window="$store.cart.close()"
        data-global-cart-drawer="true"
        class="fixed inset-0 z-50 flex justify-end"
        role="dialog"
        aria-modal="true"
        aria-label="Shopping Cart"
    >
        <!-- Backdrop -->
        <div
            class="fixed inset-0 bg-stone-950/50 dark:bg-black/70 backdrop-blur-[1px]"
            @click="$store.cart.close()"
        ></div>

        <!-- Drawer Panel -->
        <div class="relative z-10 w-full max-w-md bg-white dark:bg-stone-900 dark:border-l dark:border-stone-800 h-full max-h-[100dvh] shadow-2xl flex flex-col">
            <div class="px-4 sm:px-5 py-3.5 sm:py-4 border-b border-stone-200 dark:border-emerald-900 flex items-center justify-between bg-emerald-900 dark:bg-emerald-950 text-white shrink-0">
                <div>
                    <h2 class="font-bold text-base">Your Order Cart</h2>
                    <p class="text-xs text-emerald-200" x-text="$store.cart.totalItems + ' line item(s)'"></p>
                </div>
                <button
                    type="button"
                    @click="$store.cart.close()"
                    class="w-10 h-10 inline-flex items-center justify-center rounded-lg text-xl leading-none text-emerald-100 hover:bg-emerald-800 cursor-pointer"
                    aria-label="Close cart"
                >
                    &times;
                </button>
            </div>

            <!-- Cart Section Controls (Collapse All / Expand All) -->
            <div
                x-show="$store.cart.items.length > 0"
                data-cart-section-controls="true"
                class="px-4 sm:px-5 py-2 border-b border-stone-200 dark:border-stone-800 bg-stone-50/90 dark:bg-stone-900/90 flex items-center justify-between gap-2 shrink-0"
            >
                <span
                    class="text-[11px] font-medium text-stone-500 dark:text-stone-400"
                    x-text="groupedItems.length + (groupedItems.length === 1 ? ' category' : ' categories')"
                ></span>
                <div class="inline-flex items-center gap-1.5">
                    <button
                        type="button"
                        @click="expandAllCategories()"
                        :disabled="allSectionsExpanded"
                        data-cart-expand-all="true"
                        class="rounded-md border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-800 hover:border-emerald-500 hover:text-emerald-800 dark:hover:border-emerald-500 dark:hover:text-emerald-300 disabled:opacity-45 disabled:cursor-not-allowed px-2.5 py-1 text-[11px] font-semibold text-stone-700 dark:text-stone-200 transition-colors cursor-pointer"
                    >
                        Expand All
                    </button>
                    <button
                        type="button"
                        @click="collapseAllCategories()"
                        :disabled="allSectionsCollapsed"
                        data-cart-collapse-all="true"
                        class="rounded-md border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-800 hover:border-emerald-500 hover:text-emerald-800 dark:hover:border-emerald-500 dark:hover:text-emerald-300 disabled:opacity-45 disabled:cursor-not-allowed px-2.5 py-1 text-[11px] font-semibold text-stone-700 dark:text-stone-200 transition-colors cursor-pointer"
                    >
                        Collapse All
                    </button>
                </div>
            </div>

            <!-- Cart Items List (Grouped by Category) -->
            <div class="flex-1 overflow-y-auto p-4 sm:p-5 space-y-3">
                <template x-if="$store.cart.items.length === 0">
                    <div class="text-center py-12 space-y-3">
                        <p class="text-stone-500 dark:text-stone-400 text-sm">
                            Your cart is currently empty. Add fresh produce items to begin an order.
                        </p>
                        <div class="flex flex-wrap items-center justify-center gap-2">
                            <a
                                href="<?= htmlspecialchars($base . '/', ENT_QUOTES, 'UTF-8') ?>"
                                :href="storefrontUrl()"
                                @click="$store.cart.close()"
                                class="inline-flex items-center justify-center rounded-lg bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-4 py-2 text-xs font-semibold transition-colors"
                            >
                                Browse Storefront
                            </a>
                            <template x-if="$store.auth.user && ($store.auth.user.role === 'customer' || $store.auth.user.role === 'company')">
                                <a
                                    href="<?= htmlspecialchars($base . '/dashboard?tab=templates', ENT_QUOTES, 'UTF-8') ?>"
                                    :href="savedListsUrl()"
                                    @click="openSavedLists($event)"
                                    data-cart-saved-lists="true"
                                    class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/60 dark:hover:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200 px-4 py-2 text-xs font-semibold transition-colors"
                                >
                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z" />
                                    </svg>
                                    <span>Saved Lists</span>
                                </a>
                            </template>
                        </div>
                    </div>
                </template>

                <template x-for="group in groupedItems" :key="group.slug">
                    <section
                        data-cart-category-section="true"
                        :data-category-slug="group.slug"
                        class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900/70 overflow-hidden"
                    >
                        <button
                            type="button"
                            @click="toggleCategory(group.slug)"
                            :aria-expanded="(!isCategoryCollapsed(group.slug)).toString()"
                            :aria-controls="'cart-section-' + group.slug"
                            data-cart-category-header="true"
                            class="w-full px-3.5 py-2.5 flex items-center justify-between gap-2 bg-emerald-50/80 hover:bg-emerald-100/70 dark:bg-emerald-950/50 dark:hover:bg-emerald-950/80 text-left transition-colors cursor-pointer"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <svg
                                    data-cart-category-chevron="true"
                                    class="w-4 h-4 shrink-0 text-emerald-700 dark:text-emerald-400 transition-transform duration-200"
                                    :class="isCategoryCollapsed(group.slug) ? '-rotate-90' : 'rotate-0'"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2.25"
                                    viewBox="0 0 24 24"
                                    aria-hidden="true"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                                </svg>
                                <span class="text-xs font-bold uppercase tracking-wide text-emerald-950 dark:text-emerald-100 truncate" x-text="group.name"></span>
                                <span
                                    class="inline-flex items-center justify-center rounded-full bg-emerald-200/80 dark:bg-emerald-900/90 px-2 py-0.5 text-[11px] font-semibold text-emerald-900 dark:text-emerald-200 shrink-0"
                                    x-text="group.itemCount"
                                ></span>
                            </div>
                            <span
                                class="text-xs font-bold font-mono text-emerald-900 dark:text-emerald-300 shrink-0"
                                x-text="formatPrice(group.subtotal)"
                            ></span>
                        </button>

                        <div
                            :id="'cart-section-' + group.slug"
                            x-show="!isCategoryCollapsed(group.slug)"
                            class="p-2.5 space-y-2.5 border-t border-stone-200/80 dark:border-stone-800"
                        >
                            <template x-for="item in group.items" :key="item.productId">
                                <div class="rounded-xl border border-stone-200 dark:border-stone-800 p-3.5 bg-stone-50/70 dark:bg-stone-800/60">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <div
                                                data-cart-item-thumb="true"
                                                class="w-12 h-12 rounded-lg bg-stone-100 dark:bg-stone-800 border border-stone-200 dark:border-stone-700 overflow-hidden shrink-0 flex items-center justify-center"
                                            >
                                                <template x-if="productImageUrl(item.imagePath) && !brokenImages[item.productId]">
                                                    <img
                                                        :src="productImageUrl(item.imagePath)"
                                                        :alt="item.description"
                                                        loading="lazy"
                                                        @error="markImageBroken(item.productId)"
                                                        class="w-full h-full object-cover"
                                                    >
                                                </template>
                                                <template x-if="!productImageUrl(item.imagePath) || brokenImages[item.productId]">
                                                    <span class="text-[10px] font-semibold text-stone-400 dark:text-stone-500">IMG</span>
                                                </template>
                                            </div>
                                            <div class="min-w-0">
                                                <h3 class="text-sm font-semibold text-stone-900 dark:text-stone-100 break-words" x-text="item.description"></h3>
                                                <p class="text-xs text-stone-500 dark:text-stone-400">
                                                    <span x-text="formatPrice(item.unitPrice)"></span> / <span x-text="item.unitName"></span>
                                                </p>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            @click="$store.cart.remove(item.productId)"
                                            class="shrink-0 text-xs text-stone-500 dark:text-stone-400 hover:text-red-600 dark:hover:text-red-400 px-2 py-1 rounded cursor-pointer"
                                            title="Remove item"
                                        >
                                            Remove
                                        </button>
                                    </div>

                                    <div class="mt-3 space-y-2">
                                        <div
                                            x-show="item.allowDecimal"
                                            class="flex items-center justify-between gap-2"
                                        >
                                            <label
                                                :for="'cart-step-' + item.productId"
                                                class="text-[11px] font-medium text-stone-500 dark:text-stone-400 shrink-0"
                                            >
                                                Step
                                            </label>
                                            <select
                                                :id="'cart-step-' + item.productId"
                                                data-cart-step-select="true"
                                                :aria-label="'Step size for ' + item.description"
                                                :value="String(itemStep(item))"
                                                @change="setCartItemStep(item, $event.target.value)"
                                                class="rounded-md border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-2 py-0.5 text-[11px] font-semibold text-stone-800 dark:text-stone-200 focus:outline-none focus:ring-2 focus:ring-emerald-500 cursor-pointer"
                                            >
                                                <template x-for="opt in decimalStepOptions" :key="opt">
                                                    <option
                                                        :value="String(opt)"
                                                        :selected="itemStep(item) === opt"
                                                        x-text="formatStepLabel(opt, item.unitName)"
                                                    ></option>
                                                </template>
                                            </select>
                                        </div>

                                        <div class="flex items-center justify-between gap-2">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    @click="$store.cart.decrement(item.productId)"
                                                    class="w-9 h-9 sm:w-7 sm:h-7 rounded-md bg-white dark:bg-stone-900 border border-stone-300 dark:border-stone-700 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-800 dark:text-stone-200 font-bold text-sm sm:text-xs cursor-pointer"
                                                    aria-label="Decrease cart item quantity"
                                                >
                                                    &minus;
                                                </button>
                                                <div class="inline-flex items-center gap-1">
                                                    <input
                                                        type="text"
                                                        data-cart-qty-input="true"
                                                        :inputmode="item.allowDecimal ? 'decimal' : 'numeric'"
                                                        :aria-label="'Cart quantity for ' + item.description + ' in ' + item.unitName"
                                                        :value="$store.cart.formatQuantity(item.quantityTenths / 10, item.allowDecimal)"
                                                        @focus="$event.target.select()"
                                                        @change="commitCartItemQuantity(item, $event)"
                                                        @keydown.enter.prevent="$event.target.blur()"
                                                        class="w-16 rounded-md border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-1.5 py-1 text-center text-xs font-mono font-semibold text-stone-900 dark:text-stone-100 focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                                    >
                                                    <span class="text-[11px] font-medium text-stone-600 dark:text-stone-400" x-text="item.unitName"></span>
                                                </div>
                                                <button
                                                    type="button"
                                                    @click="incrementCartItem(item.productId)"
                                                    class="w-9 h-9 sm:w-7 sm:h-7 rounded-md bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white font-bold text-sm sm:text-xs cursor-pointer"
                                                    aria-label="Increase cart item quantity"
                                                >
                                                    +
                                                </button>
                                            </div>
                                            <span class="text-sm font-bold text-emerald-900 dark:text-emerald-400 font-mono" x-text="formatPrice($store.cart.lineTotal(item))"></span>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </section>
                </template>
            </div>

            <!-- Checkout Footer -->
            <div class="border-t border-stone-200 dark:border-stone-800 p-4 sm:p-5 pb-[max(1rem,env(safe-area-inset-bottom))] bg-stone-50 dark:bg-stone-950/80 space-y-3 shrink-0">
                <div class="flex items-center justify-between text-base font-bold text-stone-900 dark:text-stone-100">
                    <span>Order Subtotal</span>
                    <span class="font-mono text-emerald-900 dark:text-emerald-400" x-text="formatPrice($store.cart.subtotal)"></span>
                </div>

                <!-- Collapsible Order Reference & Delivery Options -->
                <div
                    x-show="$store.cart.items.length > 0"
                    data-cart-order-options="true"
                    class="rounded-xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900/70 overflow-hidden"
                >
                    <button
                        type="button"
                        @click="toggleOrderOptions()"
                        :aria-expanded="orderOptionsOpen.toString()"
                        aria-controls="cart-order-options-panel"
                        data-cart-order-options-toggle="true"
                        class="w-full px-3.5 py-2.5 flex items-center justify-between gap-2 bg-stone-100/80 hover:bg-stone-200/70 dark:bg-stone-900 dark:hover:bg-stone-800/80 text-left transition-colors cursor-pointer"
                    >
                        <div class="flex items-center gap-2 min-w-0">
                            <svg
                                data-cart-order-options-chevron="true"
                                class="w-4 h-4 shrink-0 text-emerald-700 dark:text-emerald-400 transition-transform duration-200"
                                :class="orderOptionsOpen ? 'rotate-0' : '-rotate-90'"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2.25"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                            </svg>
                            <span class="text-xs font-semibold text-stone-800 dark:text-stone-200 truncate">
                                PO #, Delivery Date &amp; Notes
                            </span>
                            <span
                                x-show="filledOrderOptionsCount > 0"
                                x-cloak
                                class="inline-flex items-center rounded-full bg-emerald-100 dark:bg-emerald-950/80 border border-emerald-200 dark:border-emerald-800 px-2 py-0.5 text-[10px] font-bold text-emerald-800 dark:text-emerald-300 shrink-0"
                                x-text="filledOrderOptionsCount + ' set'"
                            ></span>
                        </div>
                        <span
                            class="text-[11px] font-semibold text-emerald-700 dark:text-emerald-400 shrink-0"
                            x-text="orderOptionsOpen ? 'Hide' : 'Optional'"
                        ></span>
                    </button>

                    <div
                        id="cart-order-options-panel"
                        x-show="orderOptionsOpen"
                        x-cloak
                        data-cart-order-options-panel="true"
                        class="p-3 space-y-2.5 border-t border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900/40"
                    >
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label for="order-po-number" class="block text-xs font-medium text-stone-700 dark:text-stone-300 mb-1">PO / Reference # (optional)</label>
                                <input
                                    id="order-po-number"
                                    type="text"
                                    maxlength="64"
                                    x-model="poNumber"
                                    placeholder="e.g. PO-2026-0042"
                                    class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-3 py-2 text-base sm:text-xs text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                                >
                            </div>
                            <div>
                                <label for="order-delivery-date" class="block text-xs font-medium text-stone-700 dark:text-stone-300 mb-1">Requested Delivery Date</label>
                                <input
                                    id="order-delivery-date"
                                    type="date"
                                    :min="minDeliveryDate"
                                    x-model="requestedDeliveryDate"
                                    class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-3 py-2 text-base sm:text-xs text-stone-900 dark:text-stone-100 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                                >
                            </div>
                        </div>

                        <div>
                            <label for="order-notes" class="block text-xs font-medium text-stone-700 dark:text-stone-300 mb-1">Delivery / Packing Notes (optional)</label>
                            <textarea
                                id="order-notes"
                                rows="2"
                                maxlength="1000"
                                x-model="orderNotes"
                                placeholder="e.g. Deliver before 09:00 at receiving gate"
                                class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-3 py-2 text-base sm:text-xs text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                            ></textarea>
                        </div>
                    </div>
                </div>

                <template x-if="checkoutError">
                    <p class="text-xs text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-950/60 border border-red-200 dark:border-red-900/80 rounded-lg px-3 py-2" x-text="checkoutError"></p>
                </template>

                <template x-if="!$store.auth.user && $store.cart.items.length > 0">
                    <a
                        href="<?= htmlspecialchars($base . '/login', ENT_QUOTES, 'UTF-8') ?>"
                        :href="loginUrl()"
                        class="block w-full text-center rounded-xl bg-amber-500 hover:bg-amber-600 text-stone-950 font-semibold py-3 sm:py-2.5 text-sm transition-colors"
                    >
                        Sign In to Place Order
                    </a>
                </template>

                <template x-if="$store.auth.user && ($store.auth.user.role === 'customer' || $store.auth.user.role === 'company') && $store.cart.items.length > 0">
                    <div class="space-y-2">
                        <button
                            type="button"
                            :disabled="submittingOrder"
                            @click="submitOrder()"
                            class="w-full rounded-xl bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 disabled:opacity-60 text-white font-semibold py-3 sm:py-2.5 text-sm transition-colors cursor-pointer"
                        >
                            <span x-text="submittingOrder ? 'Placing Order...' : 'Place Order'"></span>
                        </button>

                        <!-- Inline Save Cart as Template Form -->
                        <div
                            x-show="saveTemplateOpen"
                            x-cloak
                            class="rounded-xl border border-emerald-200 dark:border-emerald-800/80 bg-emerald-50/70 dark:bg-emerald-950/40 p-3 space-y-2"
                        >
                            <label for="cart-template-name" class="block text-xs font-semibold text-emerald-950 dark:text-emerald-200">
                                Save Cart as Standing List
                            </label>
                            <input
                                id="cart-template-name"
                                type="text"
                                maxlength="120"
                                x-model="templateName"
                                @keydown.enter.prevent="saveCartAsTemplate()"
                                placeholder="e.g. Weekly Kitchen Order"
                                class="w-full rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 px-3 py-2 text-base sm:text-xs text-stone-900 dark:text-stone-100 placeholder:text-stone-400 dark:placeholder:text-stone-500 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                            >
                            <p class="text-[11px] text-emerald-800/80 dark:text-emerald-300/80">
                                Current delivery notes (if any) will also be saved with this list.
                            </p>
                            <p
                                x-show="saveTemplateError"
                                x-text="saveTemplateError"
                                class="text-xs text-red-700 dark:text-red-300"
                            ></p>
                            <div class="flex items-center justify-end gap-2">
                                <button
                                    type="button"
                                    @click="closeSaveTemplateForm()"
                                    :disabled="savingTemplate"
                                    class="rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="button"
                                    @click="saveCartAsTemplate()"
                                    :disabled="savingTemplate"
                                    class="rounded-lg bg-emerald-700 hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-3.5 py-1.5 text-xs font-semibold transition-colors cursor-pointer disabled:opacity-50"
                                >
                                    <span x-text="savingTemplate ? 'Saving...' : 'Save List'"></span>
                                </button>
                            </div>
                        </div>
                    </div>
                </template>

                <div
                    x-show="$store.cart.items.length > 0"
                    class="flex items-center justify-between gap-2 pt-0.5"
                >
                    <template x-if="$store.auth.user && ($store.auth.user.role === 'customer' || $store.auth.user.role === 'company')">
                        <button
                            type="button"
                            x-show="!saveTemplateOpen"
                            @click="openSaveTemplateForm()"
                            data-save-cart-template="true"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-800 dark:text-emerald-400 hover:text-emerald-950 dark:hover:text-emerald-300 py-1.5 cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z" />
                            </svg>
                            <span>Save Cart as Template</span>
                        </button>
                    </template>

                    <button
                        type="button"
                        @click="clearCart()"
                        class="ml-auto text-xs text-stone-500 dark:text-stone-400 hover:text-stone-800 dark:hover:text-stone-200 py-1.5 cursor-pointer"
                    >
                        Clear Cart
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Global Confirmation / Decision Utility Modal -->
    <div
        x-data
        x-show="$store.confirm.open"
        x-cloak
        data-confirm-modal="true"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="global-confirm-title"
        aria-describedby="global-confirm-message"
        @keydown.escape.window="$store.confirm.open && $store.confirm.cancel()"
        class="fixed inset-0 z-[60] flex items-center justify-center p-4"
    >
        <div
            x-show="$store.confirm.open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="$store.confirm.cancel()"
            class="fixed inset-0 bg-stone-950/60 dark:bg-black/75 backdrop-blur-[2px]"
            aria-hidden="true"
        ></div>

        <div
            x-show="$store.confirm.open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-2 sm:translate-y-0 sm:scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
            x-transition:leave-end="opacity-0 translate-y-2 sm:translate-y-0 sm:scale-95"
            class="relative w-full max-w-md rounded-2xl border border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 shadow-2xl overflow-hidden"
        >
            <div class="p-5 sm:p-6 flex items-start gap-4">
                <div
                    class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0 border"
                    :class="{
                        'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/70 dark:text-emerald-300 dark:border-emerald-800/80': $store.confirm.variant === 'primary',
                        'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/70 dark:text-amber-300 dark:border-amber-800/80': $store.confirm.variant === 'warning',
                        'bg-red-50 text-red-700 border-red-200 dark:bg-red-950/70 dark:text-red-300 dark:border-red-800/80': $store.confirm.variant === 'danger'
                    }"
                    aria-hidden="true"
                >
                    <svg x-show="$store.confirm.variant === 'primary'" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <svg x-show="$store.confirm.variant === 'warning'" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                    <svg x-show="$store.confirm.variant === 'danger'" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                    </svg>
                </div>

                <div class="min-w-0 flex-1">
                    <h2 id="global-confirm-title" class="text-base font-bold text-stone-900 dark:text-stone-100 leading-snug" x-text="$store.confirm.title"></h2>
                    <p id="global-confirm-message" class="mt-1.5 text-sm text-stone-600 dark:text-stone-400 leading-relaxed break-words" x-text="$store.confirm.message"></p>
                </div>
            </div>

            <div class="px-5 sm:px-6 py-3.5 bg-stone-50 dark:bg-stone-950/60 border-t border-stone-200 dark:border-stone-800 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2">
                <button
                    type="button"
                    data-confirm-cancel="true"
                    @click="$store.confirm.cancel()"
                    class="w-full sm:w-auto rounded-lg border border-stone-300 dark:border-stone-700 bg-white dark:bg-stone-900 hover:bg-stone-100 dark:hover:bg-stone-800 text-stone-700 dark:text-stone-300 px-4 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer"
                    x-text="$store.confirm.cancelLabel"
                ></button>
                <button
                    type="button"
                    data-confirm-accept="true"
                    @click="$store.confirm.accept()"
                    class="w-full sm:w-auto rounded-lg px-4 py-2 text-xs sm:text-sm font-semibold text-white shadow-xs transition-colors cursor-pointer"
                    :class="{
                        'bg-emerald-700 hover:bg-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500': $store.confirm.variant === 'primary',
                        'bg-amber-600 hover:bg-amber-500 dark:bg-amber-600 dark:hover:bg-amber-500': $store.confirm.variant === 'warning',
                        'bg-red-600 hover:bg-red-500 dark:bg-red-600 dark:hover:bg-red-500': $store.confirm.variant === 'danger'
                    }"
                    x-text="$store.confirm.confirmLabel"
                ></button>
            </div>
        </div>
    </div>

    <!-- Global Toast Stack (Bottom-Right) -->
    <div x-data aria-live="polite" aria-atomic="true" class="fixed bottom-4 left-4 right-4 sm:left-auto sm:right-4 z-50 flex flex-col gap-2 sm:max-w-sm sm:w-full pointer-events-none">
        <template x-for="toast in $store.toast.messages" :key="toast.id">
            <div
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-2"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 translate-y-0"
                x-transition:leave-end="opacity-0 translate-y-2"
                class="pointer-events-auto rounded-lg shadow-lg px-4 py-3 text-sm font-medium flex items-center justify-between gap-3 border"
                :class="{
                    'bg-emerald-50 text-emerald-900 border-emerald-200 dark:bg-emerald-950/95 dark:text-emerald-100 dark:border-emerald-800': toast.type === 'success',
                    'bg-red-50 text-red-900 border-red-200 dark:bg-red-950/95 dark:text-red-100 dark:border-red-800': toast.type === 'error',
                    'bg-stone-900 text-white border-stone-700 dark:bg-stone-800 dark:text-stone-100 dark:border-stone-700': toast.type === 'info'
                }"
            >
                <span class="min-w-0 break-words" x-text="toast.text"></span>
                <button type="button" @click="$store.toast.dismiss(toast.id)" class="opacity-70 hover:opacity-100 text-base leading-none px-1 cursor-pointer shrink-0" aria-label="Dismiss notification">&times;</button>
            </div>
        </template>
    </div>

    <footer class="border-t border-stone-200 dark:border-stone-800 bg-white dark:bg-stone-900 py-5 sm:py-6 px-4 text-center text-xs text-stone-500 dark:text-stone-400 transition-colors duration-200">
        &copy; <?= date('Y') ?> <?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?> &middot; Currency: <?= htmlspecialchars($currency ?? 'ZAR', ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($currencySymbol ?? 'R', ENT_QUOTES, 'UTF-8') ?>)
    </footer>

    <script type="module" src="<?= htmlspecialchars($versionedAsset('js/shared/index.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php if (!empty($pageScript)): ?>
        <script type="module" src="<?= htmlspecialchars($versionedAsset('js/' . ltrim($pageScript, '/')), ENT_QUOTES, 'UTF-8') ?>"></script>
    <?php endif; ?>
</body>
</html>
