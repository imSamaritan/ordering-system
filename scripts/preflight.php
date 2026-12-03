<?php

declare(strict_types=1);

/**
 * Production Preflight & Quality Guardrail Runner.
 *
 * Usage:
 *   php scripts/preflight.php
 *   php scripts/preflight.php --production
 *   php scripts/preflight.php --production --env-file=.env
 *   php scripts/preflight.php --unit-only --skip-audit
 *   php scripts/preflight.php --backend-only
 *   php scripts/preflight.php --frontend-only
 */

$root = dirname(__DIR__);
chdir($root);

$args = array_slice($argv, 1);
$production = in_array('--production', $args, true);
$skipAudit = in_array('--skip-audit', $args, true);
$unitOnly = in_array('--unit-only', $args, true);
$backendOnly = in_array('--backend-only', $args, true);
$frontendOnly = in_array('--frontend-only', $args, true);
$envFile = null;

foreach ($args as $arg) {
    if (str_starts_with($arg, '--env-file=')) {
        $envFile = substr($arg, strlen('--env-file='));
    }
}

$runBackend = !$frontendOnly;
$runFrontend = !$backendOnly;
$npmCmd = static fn (string ...$npmArgs): array => ['npm', ...$npmArgs];
$composerCmd = static fn (string ...$composerArgs): array => ['composer', ...$composerArgs];

$failures = [];
$passed = 0;

/**
 * @param callable(): array{bool, string} $check
 */
$runCheck = static function (string $label, callable $check) use (&$failures, &$passed): void {
    fwrite(STDOUT, "[CHECK] {$label} ... ");
    [$ok, $detail] = $check();
    if ($ok) {
        $passed++;
        fwrite(STDOUT, "PASS\n");
        if ($detail !== '') {
            fwrite(STDOUT, "        {$detail}\n");
        }
    } else {
        $failures[] = "{$label}: {$detail}";
        fwrite(STDOUT, "FAIL\n");
        if ($detail !== '') {
            foreach (explode("\n", trim($detail)) as $line) {
                fwrite(STDOUT, "        {$line}\n");
            }
        }
    }
};

/**
 * @param list<string> $command
 * @return array{int, string}
 */
$execCmd = static function (array $command) use ($root): array {
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $env = getenv();
    if (!is_array($env)) {
        $env = [];
    }
    $env['XDEBUG_MODE'] = 'off';

    $procCommand = PHP_OS_FAMILY === 'Windows'
        ? implode(' ', array_map(static fn (string $part): string => preg_match('/[\s"&|<>^]/', $part) === 1 ? escapeshellarg($part) : $part, $command))
        : $command;

    $process = proc_open($procCommand, $descriptors, $pipes, $root, $env);
    if (!is_resource($process)) {
        return [1, 'Failed to start process: ' . implode(' ', $command)];
    }

    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    $exitCode = proc_close($process);
    $output = trim($stdout . ($stderr !== '' ? "\n" . $stderr : ''));

    return [$exitCode, $output];
};

/**
 * @return array{bool, string}
 */
$runShellCheck = static function (array $command) use ($execCmd): array {
    [$code, $output] = $execCmd($command);
    if ($code === 0) {
        return [true, ''];
    }

    $lines = explode("\n", $output);
    $tail = implode("\n", array_slice($lines, -20));

    return [false, $tail !== '' ? $tail : "Exited with code {$code}"];
};

fwrite(STDOUT, "=== Ordering System Production Preflight ===\n\n");

// 1. PHP Runtime & Required cPanel Extensions
$runCheck('PHP >= 8.4 & required extensions', static function (): array {
    if (version_compare(PHP_VERSION, '8.4.0', '<')) {
        return [false, 'PHP 8.4+ required, found ' . PHP_VERSION];
    }

    $required = ['mysqli', 'mbstring', 'gd', 'dom', 'xml', 'openssl', 'fileinfo', 'json'];
    $missing = [];
    foreach ($required as $ext) {
        if (!extension_loaded($ext)) {
            $missing[] = $ext;
        }
    }

    if ($missing !== []) {
        return [false, 'Missing PHP extensions: ' . implode(', ', $missing)];
    }

    return [true, 'PHP ' . PHP_VERSION . ' with all ' . count($required) . ' extensions loaded'];
});

// 2. .htaccess Security Guardrails
$runCheck('.htaccess dotfile & security rules', static function () use ($root): array {
    $files = ['.htaccess', 'public/.htaccess'];
    foreach ($files as $rel) {
        $full = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (!is_file($full)) {
            return [false, "Missing {$rel}"];
        }
        $content = (string) file_get_contents($full);
        if (!str_contains($content, 'Options -Indexes')) {
            return [false, "{$rel} is missing 'Options -Indexes'"];
        }
        if (!str_contains($content, 'FilesMatch "^\."') || !str_contains($content, 'Require all denied')) {
            return [false, "{$rel} is missing dotfile (.env) denial rule"];
        }
    }

    return [true, 'Root and public .htaccess files verified'];
});

// 3. Git Secret-Leak Guardrail
$runCheck('Secret-leak & tracked .env check', static function () use ($root, $execCmd): array {
    if (!is_dir($root . DIRECTORY_SEPARATOR . '.git')) {
        return [true, 'No .git directory present (skipped)'];
    }

    [$code, $output] = $execCmd(['git', 'ls-files']);
    if ($code !== 0) {
        return [false, 'Unable to run git ls-files'];
    }

    $trackedFiles = array_filter(explode("\n", str_replace("\r\n", "\n", $output)));
    $issues = [];

    $forbiddenExact = ['.env', '.env.production', '.env.local'];
    $secretPatterns = [
        '/-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----/' => 'Private key header',
        '/\bghp_[A-Za-z0-9]{36}\b/' => 'GitHub personal access token',
        '/\bAKIA[0-9A-Z]{16}\b/' => 'AWS access key ID',
    ];

    foreach ($trackedFiles as $relPath) {
        $base = basename($relPath);
        if (in_array($relPath, $forbiddenExact, true) || str_ends_with($base, '.pem') || str_ends_with($base, '.key')) {
            $issues[] = "Sensitive file tracked in Git: {$relPath}";
            continue;
        }

        if (
            $relPath === '.env.example'
            || str_starts_with($relPath, 'vendor/')
            || str_starts_with($relPath, 'node_modules/')
            || str_starts_with($relPath, 'public/assets/')
            || str_ends_with($relPath, '.lock')
            || $relPath === 'package-lock.json'
            || $relPath === 'scripts/preflight.php'
        ) {
            continue;
        }

        $full = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
        if (!is_file($full) || filesize($full) > 512 * 1024) {
            continue;
        }

        $content = (string) file_get_contents($full);
        foreach ($secretPatterns as $pattern => $desc) {
            if (preg_match($pattern, $content) === 1) {
                $issues[] = "{$desc} detected in tracked file: {$relPath}";
            }
        }
    }

    if ($issues !== []) {
        return [false, implode("\n", $issues)];
    }

    return [true, count($trackedFiles) . ' tracked files scanned'];
});

// 4. Backend Checks
if ($runBackend) {
    $runCheck('PHP syntax lint (templates, database, scripts)', static function () use ($root, $execCmd): array {
        $dirs = ['templates', 'database/migrations', 'database/seeds', 'scripts'];
        $phpFiles = [];
        foreach ($dirs as $dir) {
            $fullDir = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dir);
            if (!is_dir($fullDir)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fullDir));
            foreach ($it as $file) {
                if ($file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'php') {
                    $phpFiles[] = $file->getPathname();
                }
            }
        }

        $syntaxErrors = [];
        foreach ($phpFiles as $file) {
            [$code, $out] = $execCmd([PHP_BINARY, '-l', $file]);
            if ($code !== 0) {
                $syntaxErrors[] = $out;
            }
        }

        if ($syntaxErrors !== []) {
            return [false, implode("\n", $syntaxErrors)];
        }

        return [true, count($phpFiles) . ' PHP files linted'];
    });

    $runCheck('Composer validate (--strict)', static fn (): array => $runShellCheck($composerCmd('validate', '--strict', '--no-check-publish')));

    if (!$skipAudit) {
        $runCheck('Composer security audit', static fn (): array => $runShellCheck($composerCmd('audit', '--no-interaction')));
    }

    $runCheck('Laravel Pint code style', static fn (): array => $runShellCheck([PHP_BINARY, 'vendor/bin/pint', '--test']));
    $runCheck('PHPStan static analysis (Level 6)', static fn (): array => $runShellCheck([PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '--memory-limit=512M', '--no-progress']));

    $phpunitCmd = [PHP_BINARY, 'vendor/bin/phpunit'];
    $phpunitLabel = 'PHPUnit full test suite';
    if ($unitOnly) {
        $phpunitCmd[] = '--testsuite';
        $phpunitCmd[] = 'Unit';
        $phpunitLabel = 'PHPUnit Unit test suite';
    }
    $runCheck($phpunitLabel, static fn (): array => $runShellCheck($phpunitCmd));
}

// 5. Frontend Checks
if ($runFrontend) {
    $runCheck('ESLint (type-checked)', static fn (): array => $runShellCheck($npmCmd('run', 'lint:js')));
    $runCheck('Prettier formatting check', static fn (): array => $runShellCheck($npmCmd('run', 'format:check')));
    $runCheck('TypeScript typecheck (tsc --noEmit)', static fn (): array => $runShellCheck($npmCmd('run', 'typecheck')));
    $runCheck('Alpine.js contract & XSS guard', static fn (): array => $runShellCheck($npmCmd('run', 'check:alpine')));
    $runCheck('Vitest frontend unit tests', static fn (): array => $runShellCheck($npmCmd('run', 'test:js')));
    $runCheck('Production asset build (build:prod)', static fn (): array => $runShellCheck($npmCmd('run', 'build:prod')));

    $runCheck('Built production assets present', static function () use ($root): array {
        $expected = [
            'public/assets/css/app.css',
            'public/assets/js/shared/index.js',
            'public/assets/js/pages/auth.js',
            'public/assets/js/pages/storefront.js',
            'public/assets/js/pages/customerDashboard.js',
            'public/assets/js/pages/supplierDashboard.js',
            'public/assets/js/pages/supplierInvoices.js',
        ];
        $missing = [];
        foreach ($expected as $rel) {
            $full = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (!is_file($full) || filesize($full) === 0) {
                $missing[] = $rel;
            }
        }
        if ($missing !== []) {
            return [false, 'Missing or empty built assets: ' . implode(', ', $missing)];
        }

        return [true, count($expected) . ' production bundles verified'];
    });

    if (!$skipAudit) {
        $runCheck('npm production security audit', static fn (): array => $runShellCheck($npmCmd('audit', '--omit=dev', '--audit-level=high')));
    }
}

// 6. Production .env Invariant Check (only when --production or --env-file is specified)
if ($production || $envFile !== null) {
    $targetEnv = $envFile ?? '.env';
    $runCheck("Production .env invariants ({$targetEnv})", static function () use ($root, $targetEnv): array {
        $path = str_starts_with($targetEnv, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $targetEnv) === 1
            ? $targetEnv
            : $root . DIRECTORY_SEPARATOR . $targetEnv;

        if (!is_file($path)) {
            return [false, "Env file not found: {$targetEnv}"];
        }

        $vars = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $trimmed, 2);
            $k = trim($k);
            $v = trim($v);
            if (
                (str_starts_with($v, '"') && str_ends_with($v, '"'))
                || (str_starts_with($v, "'") && str_ends_with($v, "'"))
            ) {
                $v = substr($v, 1, -1);
            }
            $vars[$k] = $v;
        }

        $errors = [];
        if (($vars['APP_ENV'] ?? '') !== 'production') {
            $errors[] = 'APP_ENV must be "production"';
        }
        if (strtolower($vars['APP_DEBUG'] ?? '') !== 'false') {
            $errors[] = 'APP_DEBUG must be "false"';
        }
        if (strtolower($vars['MAIL_DRY_RUN'] ?? 'false') === 'true') {
            $errors[] = 'MAIL_DRY_RUN must not be "true" in production';
        }
        if (!str_starts_with($vars['APP_URL'] ?? '', 'https://')) {
            $errors[] = 'APP_URL must start with "https://"';
        }
        $jwtSecret = $vars['JWT_SECRET'] ?? '';
        if (strlen($jwtSecret) < 32 || stripos($jwtSecret, 'change-me') !== false) {
            $errors[] = 'JWT_SECRET must be at least 32 characters and not a placeholder';
        }
        $dbPass = $vars['DB_PASS'] ?? '';
        if ($dbPass === '' || stripos($dbPass, 'change-me') !== false || stripos($dbPass, '<your-') !== false) {
            $errors[] = 'DB_PASS must be set to a real non-placeholder password';
        }
        $supplierPass = $vars['SUPPLIER_PASSWORD'] ?? '';
        if ($supplierPass !== '' && stripos($supplierPass, 'change-me') !== false) {
            $errors[] = 'SUPPLIER_PASSWORD must not use the default placeholder';
        }

        if ($errors !== []) {
            return [false, implode("\n", $errors)];
        }

        return [true, 'All production .env invariants satisfied'];
    });
}

fwrite(STDOUT, "\n=== Summary: {$passed} passed, " . count($failures) . " failed ===\n");

if ($failures !== []) {
    exit(1);
}

exit(0);
