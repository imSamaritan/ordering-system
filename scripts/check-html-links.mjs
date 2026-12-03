import fs from 'node:fs';
import path from 'node:path';
import process from 'node:process';

const ROOT = process.cwd();
const TEMPLATES_DIR = path.join(ROOT, 'templates');
const PUBLIC_DIR = path.join(ROOT, 'public');
const ROUTES_PATH = path.join(ROOT, 'config', 'routes.php');
const CONTROLLERS_DIR = path.join(ROOT, 'src', 'Controllers');
const PROD_SQL_PATH = path.join(ROOT, 'database', 'production_install.sql');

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
 * @param {string} filePath
 * @returns {string}
 */
function rel(filePath) {
  return path.relative(ROOT, filePath).split(path.sep).join('/');
}

const errors = [];

// 1. Verify required root static assets exist
for (const asset of ['favicon.ico', 'favicon.svg', 'robots.txt']) {
  if (!fs.existsSync(path.join(PUBLIC_DIR, asset))) {
    errors.push(`Missing required public file: public/${asset}`);
  }
}

// 2. Verify base layout includes favicon link and meta description
const baseLayoutPath = path.join(TEMPLATES_DIR, 'layouts', 'base.php');
if (fs.existsSync(baseLayoutPath)) {
  const baseHtml = fs.readFileSync(baseLayoutPath, 'utf8');
  if (!/<link\s+[^>]*rel=["']icon["']/i.test(baseHtml)) {
    errors.push('templates/layouts/base.php is missing a <link rel="icon"> tag.');
  }
  if (!/<meta\s+[^>]*name=["']description["']/i.test(baseHtml)) {
    errors.push('templates/layouts/base.php is missing a <meta name="description"> tag.');
  }
}

// 3. Collect defined GET routes from config/routes.php (web + API)
const routesContent = fs.readFileSync(ROUTES_PATH, 'utf8');
const definedGetRoutes = new Set();
for (const m of routesContent.matchAll(/\$app->get\(\s*'([^']+)'/g)) {
  definedGetRoutes.add(m[1]);
}
for (const m of routesContent.matchAll(/\$group->get\(\s*'([^']+)'/g)) {
  definedGetRoutes.add(`/api/v1${m[1]}`);
}

// 4. Verify all pageScript bundles referenced by routes/controllers exist
const phpSources = [ROUTES_PATH, ...collectFiles(CONTROLLERS_DIR, '.php')];
for (const file of phpSources) {
  const content = fs.readFileSync(file, 'utf8');
  for (const m of content.matchAll(/'pageScript'\s*=>\s*'([^']+)'/g)) {
    const scriptRel = m[1];
    const full = path.join(PUBLIC_DIR, 'assets', 'js', scriptRel);
    if (!fs.existsSync(full)) {
      errors.push(`Missing pageScript bundle public/assets/js/${scriptRel} (referenced in ${rel(file)})`);
    }
  }
}

// 5. Verify all product images referenced in production_install.sql exist
if (fs.existsSync(PROD_SQL_PATH)) {
  const productImagesDir = path.join(PUBLIC_DIR, 'assets', 'images', 'products');
  const existingImages = fs.existsSync(productImagesDir)
    ? new Set(fs.readdirSync(productImagesDir))
    : new Set();
  const sql = fs.readFileSync(PROD_SQL_PATH, 'utf8');
  const referenced = new Set();
  for (const m of sql.matchAll(/assets\/images\/products\/([A-Za-z0-9._-]+)/g)) {
    referenced.add(m[1]);
  }
  for (const img of referenced) {
    if (!existingImages.has(img)) {
      errors.push(`Missing product image public/assets/images/products/${img} (referenced in database/production_install.sql)`);
    }
  }
}

// 6. Audit all PHP templates for HTML, ARIA, and link consistency
const templateFiles = collectFiles(TEMPLATES_DIR, '.php');
const globalIds = new Map(); // id -> Set<relFile>

for (const file of templateFiles) {
  const raw = fs.readFileSync(file, 'utf8');
  const rfile = rel(file);

  // Strip PHP tags while preserving line count
  const stripped = raw.replace(/<\?(?:php|=)?[\s\S]*?\?>/g, (m) => {
    const newlines = (m.match(/\n/g) || []).length;
    return '__PHP__' + '\n'.repeat(newlines);
  });

  const ids = new Map();
  const labelFors = [];
  const tagRegex = /<(\/?)([a-zA-Z][a-zA-Z0-9-]*)((?:\s+(?:"[^"]*"|'[^']*'|[^<>"'])*)?)(\/?)>/g;

  for (const m of stripped.matchAll(tagRegex)) {
    const isClose = m[1] === '/';
    const tag = m[2].toLowerCase();
    const attrs = m[3] || '';
    const lineNum = stripped.slice(0, m.index).split('\n').length;

    if (isClose) continue;

    // Track static id attributes
    for (const idm of attrs.matchAll(/(?:^|\s)id\s*=\s*["']([^"']+)["']/g)) {
      const idVal = idm[1];
      if (!ids.has(idVal)) ids.set(idVal, []);
      ids.get(idVal).push(lineNum);

      if (!globalIds.has(idVal)) globalIds.set(idVal, new Set());
      globalIds.get(idVal).add(rfile);
    }

    // Track <label for="...">
    if (tag === 'label') {
      const fm = /(?:^|\s)for\s*=\s*["']([^"']+)["']/.exec(attrs);
      if (fm) {
        labelFors.push({ forVal: fm[1], line: lineNum });
      }
    }

    // Every <a> must have a static non-empty href (not '#' or missing)
    if (tag === 'a') {
      const staticHref = /(?:^|\s)href\s*=\s*["']([^"']*)["']/.exec(attrs);
      if (!staticHref) {
        errors.push(`<a> missing static href attribute in ${rfile}:${lineNum}`);
      } else if (staticHref[1].trim() === '' || staticHref[1].trim() === '#') {
        errors.push(`<a> has empty/placeholder href="${staticHref[1]}" in ${rfile}:${lineNum}`);
      }
    }

    // Every <img> must have alt or :alt
    if (tag === 'img') {
      const hasAlt = /(?:^|\s)(?::alt|x-bind:alt|alt)\s*=/.test(attrs);
      if (!hasAlt) {
        errors.push(`<img> missing alt attribute in ${rfile}:${lineNum}`);
      }
    }

    // Every <button> must have an explicit type
    if (tag === 'button') {
      const hasType = /(?:^|\s)(?::type|x-bind:type|type)\s*=/.test(attrs);
      if (!hasType) {
        errors.push(`<button> missing explicit type attribute in ${rfile}:${lineNum}`);
      }
    }
  }

  // Duplicate IDs in the same template
  for (const [idVal, locs] of ids.entries()) {
    if (locs.length > 1) {
      errors.push(`Duplicate id="${idVal}" in ${rfile} (lines ${locs.join(', ')})`);
    }
  }

  // Orphaned <label for="...">
  for (const lf of labelFors) {
    if (!ids.has(lf.forVal)) {
      errors.push(`<label for="${lf.forVal}"> has no matching id in ${rfile}:${lf.line}`);
    }
  }

  // ARIA tablist must have role="tab" children
  if (raw.includes('role="tablist"') && !raw.includes('role="tab"')) {
    errors.push(`role="tablist" without any role="tab" elements in ${rfile}`);
  }

  // Public page views must contain at least one <h1>
  if (rfile === 'templates/home.php' || rfile.startsWith('templates/auth/')) {
    if (!/<h1\b/i.test(raw)) {
      errors.push(`Public page template ${rfile} is missing an <h1> heading.`);
    }
  }

  // Verify internal $base . '/...' href targets match defined GET routes
  for (const m of raw.matchAll(/\bhref\s*=\s*["']([^"']+)["']/g)) {
    const val = m[1];
    const lineNum = raw.slice(0, m.index).split('\n').length;
    const phpPath = /\$base\s*\.\s*'([^']+)'/.exec(val);
    if (phpPath) {
      const routePath = phpPath[1].split('?')[0].split('#')[0];
      const isStaticPublic = fs.existsSync(path.join(PUBLIC_DIR, routePath.replace(/^\/+/, '')));
      if (!definedGetRoutes.has(routePath) && !isStaticPublic) {
        errors.push(`Broken internal href "${routePath}" in ${rfile}:${lineNum} (not a defined GET route or public file)`);
      }
    }
  }
}

// Cross-template duplicate IDs
for (const [idVal, fileSet] of globalIds.entries()) {
  if (fileSet.size > 1) {
    errors.push(`Duplicate id="${idVal}" shared across multiple templates: ${[...fileSet].join(', ')}`);
  }
}

if (errors.length > 0) {
  console.error('HTML & Link audit FAILED:\n');
  for (const err of errors) {
    console.error(`  - ${err}`);
  }
  process.exit(1);
}

console.log(
  `HTML & Link audit PASSED (${templateFiles.length} templates, ${definedGetRoutes.size} GET routes, favicon/robots/meta & product assets verified).`
);
