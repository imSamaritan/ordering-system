import fs from 'node:fs';
import path from 'node:path';
import process from 'node:process';

const ROOT = process.cwd();
const TS_DIR = path.join(ROOT, 'resources', 'ts');
const TEMPLATES_DIR = path.join(ROOT, 'templates');
const APP_CSS_PATH = path.join(ROOT, 'resources', 'css', 'app.css');

/**
 * Recursively collect files matching an extension under a directory.
 * @param {string} dir
 * @param {string} ext
 * @returns {string[]}
 */
function collectFiles(dir, ext) {
  if (!fs.existsSync(dir)) return [];
  const results = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      results.push(...collectFiles(full, ext));
    } else if (entry.isFile() && entry.name.endsWith(ext)) {
      results.push(full);
    }
  }
  return results;
}

/**
 * Convert an absolute path to a repo-relative POSIX path for readable output.
 * @param {string} filePath
 * @returns {string}
 */
function rel(filePath) {
  return path.relative(ROOT, filePath).split(path.sep).join('/');
}

const errors = [];

// 1. Scan TypeScript sources for Alpine.data(), Alpine.store(), and Alpine.start()
const registeredComponents = new Map(); // name -> file
const registeredStores = new Map(); // name -> file
const startCalls = []; // { file, line }

const tsFiles = collectFiles(TS_DIR, '.ts');
for (const file of tsFiles) {
  const content = fs.readFileSync(file, 'utf8');
  const lines = content.split(/\r?\n/);

  lines.forEach((line, idx) => {
    const lineNum = idx + 1;

    // Alpine.data('name', ...) or window.Alpine.data('name', ...)
    const dataRegex = /(?:window\.)?Alpine\.data\(\s*['"]([A-Za-z_][A-Za-z0-9_]*)['"]/g;
    for (const match of line.matchAll(dataRegex)) {
      const name = match[1];
      if (registeredComponents.has(name)) {
        errors.push(
          `Duplicate Alpine.data('${name}') registration in ${rel(file)}:${lineNum} (already registered in ${registeredComponents.get(name)})`
        );
      } else {
        registeredComponents.set(name, `${rel(file)}:${lineNum}`);
      }
    }

    // Alpine.store('name', value) — only count registration calls (2 arguments)
    const storeRegRegex = /(?:window\.)?Alpine\.store\(\s*['"]([A-Za-z_][A-Za-z0-9_]*)['"]\s*,/g;
    for (const match of line.matchAll(storeRegRegex)) {
      const name = match[1];
      if (registeredStores.has(name)) {
        errors.push(
          `Duplicate Alpine.store('${name}', ...) registration in ${rel(file)}:${lineNum} (already registered in ${registeredStores.get(name)})`
        );
      } else {
        registeredStores.set(name, `${rel(file)}:${lineNum}`);
      }
    }

    // Alpine.start()
    if (/(?:window\.)?Alpine\.start\(\s*\)/.test(line)) {
      startCalls.push({ file: rel(file), line: lineNum });
    }
  });
}

if (startCalls.length === 0) {
  errors.push('Missing Alpine.start() call in resources/ts/shared/index.ts.');
} else if (startCalls.length > 1) {
  const locs = startCalls.map((c) => `${c.file}:${c.line}`).join(', ');
  errors.push(`Multiple Alpine.start() calls detected (${locs}). Call Alpine.start() only once.`);
} else if (startCalls[0].file !== 'resources/ts/shared/index.ts') {
  errors.push(
    `Alpine.start() should only be called from resources/ts/shared/index.ts (found in ${startCalls[0].file}:${startCalls[0].line}).`
  );
}

// 2. Scan PHP templates for x-data, $store.<name>, x-html, and x-cloak
const templateFiles = collectFiles(TEMPLATES_DIR, '.php');
let usesXCloak = false;
const usedComponents = new Set();
const usedStores = new Set();

for (const file of templateFiles) {
  const content = fs.readFileSync(file, 'utf8');
  const lines = content.split(/\r?\n/);

  // x-data="..." or x-data='...'
  const xDataRegex = /\bx-data\s*=\s*(?:"([^"]*)"|'([^']*)')/g;
  for (const match of content.matchAll(xDataRegex)) {
    const expr = (match[1] ?? match[2] ?? '').trim();
    if (!expr || expr.startsWith('{') || expr.startsWith('[')) {
      // Inline object/array literal — valid Alpine expression
      continue;
    }

    const fnMatch = /^([A-Za-z_][A-Za-z0-9_]*)\b/.exec(expr);
    if (!fnMatch) {
      errors.push(`Unrecognized x-data expression "${expr}" in ${rel(file)}`);
      continue;
    }

    const componentName = fnMatch[1];
    usedComponents.add(componentName);
    if (!registeredComponents.has(componentName)) {
      errors.push(
        `Unregistered Alpine component x-data="${componentName}" in ${rel(file)}. Registered components: ${[...registeredComponents.keys()].join(', ')}`
      );
    }
  }

  // $store.<name>
  const storeRefRegex = /\$store\.([A-Za-z_][A-Za-z0-9_]*)/g;
  for (const match of content.matchAll(storeRefRegex)) {
    const storeName = match[1];
    usedStores.add(storeName);
    if (!registeredStores.has(storeName)) {
      errors.push(
        `Unregistered Alpine store "$store.${storeName}" in ${rel(file)}. Registered stores: ${[...registeredStores.keys()].join(', ')}`
      );
    }
  }

  // x-html XSS guard & x-cloak detection (line-by-line for accurate reporting)
  lines.forEach((line, idx) => {
    const lineNum = idx + 1;
    if (/\bx-html\b/.test(line)) {
      const prevLine = idx > 0 ? lines[idx - 1] : '';
      const allowed =
        line.includes('alpine-guard: allow-x-html') ||
        prevLine.includes('alpine-guard: allow-x-html');
      if (!allowed) {
        errors.push(
          `Disallowed x-html directive in ${rel(file)}:${lineNum} (XSS risk). Prefer x-text, or add "<!-- alpine-guard: allow-x-html -->" after sanitizing.`
        );
      }
    }
    if (/\bx-cloak\b/.test(line)) {
      usesXCloak = true;
    }
  });
}

// 3. Verify [x-cloak] CSS rule exists when x-cloak is used in templates
if (usesXCloak) {
  const cssContent = fs.existsSync(APP_CSS_PATH) ? fs.readFileSync(APP_CSS_PATH, 'utf8') : '';
  if (!/\[x-cloak\]/.test(cssContent)) {
    errors.push(
      'Templates use x-cloak, but [x-cloak] { display: none !important; } is missing from resources/css/app.css.'
    );
  }
}

if (errors.length > 0) {
  console.error('Alpine.js guardrail check FAILED:\n');
  for (const err of errors) {
    console.error(`  - ${err}`);
  }
  process.exit(1);
}

console.log(
  `Alpine.js guardrail check PASSED (${registeredComponents.size} components, ${registeredStores.size} stores, ${templateFiles.length} templates verified; ${usedComponents.size} components & ${usedStores.size} stores bound).`
);
