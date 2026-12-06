import { expect, test } from '@playwright/test';

const PUBLIC_PAGES = [
  { name: 'Storefront', path: './', waitForSelector: 'article' },
  { name: 'Login', path: 'login', waitForSelector: 'form' },
  { name: 'Register', path: 'register', waitForSelector: 'form' },
  { name: 'Forgot Password', path: 'forgot-password', waitForSelector: 'form' },
  { name: 'Verify Email', path: 'verify-email', waitForSelector: 'h1' },
  { name: 'Reset Password', path: 'reset-password', waitForSelector: 'h1' },
];

test.describe('Automated Link, Asset & HTML/A11y Audit', () => {
  test('standard root assets (favicon.ico, favicon.svg, robots.txt) return 200', async ({
    request,
  }) => {
    for (const asset of ['favicon.ico', 'favicon.svg', 'robots.txt']) {
      const res = await request.get(asset);
      expect(res.status(), `${asset} should return HTTP 200`).toBe(200);
    }
  });

  for (const route of PUBLIC_PAGES) {
    test(`${route.name} (${route.path}) has no dead links, broken assets, or HTML/ARIA inconsistencies`, async ({
      page,
      request,
    }) => {
      const failedResponses: string[] = [];
      const pageErrors: string[] = [];
      const consoleErrors: string[] = [];

      page.on('pageerror', (err) => pageErrors.push(err.message));
      page.on('console', (msg) => {
        if (msg.type() === 'error') {
          consoleErrors.push(msg.text());
        }
      });
      page.on('response', (res) => {
        if (res.status() >= 400) {
          failedResponses.push(`${res.status()} ${res.url()}`);
        }
      });

      await page.goto(route.path, { waitUntil: 'networkidle' });
      await expect(page.locator(route.waitForSelector).first()).toBeVisible({ timeout: 15_000 });

      // Force eager loading of below-the-fold lazy images so the DOM audit verifies all visible assets
      await page.evaluate(async () => {
        const imgs = Array.from(document.querySelectorAll('img'));
        const pending = imgs.map(
          (img) =>
            new Promise<void>((resolve) => {
              if (img.loading === 'lazy') {
                img.loading = 'eager';
              }
              if (img.complete) {
                resolve();
                return;
              }
              const done = (): void => {
                img.removeEventListener('load', done);
                img.removeEventListener('error', done);
                resolve();
              };
              img.addEventListener('load', done, { once: true });
              img.addEventListener('error', done, { once: true });
            })
        );
        await Promise.all(pending);
      });

      // 1. Zero 4xx/5xx network responses and zero JS/console errors
      expect(failedResponses, `HTTP >= 400 responses on ${route.name}`).toEqual([]);
      expect(pageErrors, `Uncaught page errors on ${route.name}`).toEqual([]);
      expect(consoleErrors, `Console errors on ${route.name}`).toEqual([]);

      // 2. Inspect rendered DOM for HTML/ARIA/accessibility consistency
      const domAudit = await page.evaluate(() => {
        const issues: string[] = [];

        // Document metadata
        const title = document.title.trim();
        if (!title) issues.push('Missing or empty <title>.');
        const metaDesc = document
          .querySelector('meta[name="description"]')
          ?.getAttribute('content')
          ?.trim();
        if (!metaDesc) issues.push('Missing or empty <meta name="description">.');
        if (!document.querySelector('link[rel="icon"]')) {
          issues.push('Missing <link rel="icon">.');
        }

        // Duplicate IDs in rendered DOM
        const idCounts = new Map<string, number>();
        for (const el of document.querySelectorAll('[id]')) {
          const id = el.getAttribute('id');
          if (!id) continue;
          idCounts.set(id, (idCounts.get(id) ?? 0) + 1);
        }
        for (const [id, count] of idCounts.entries()) {
          if (count > 1) {
            issues.push(`Duplicate rendered id="${id}" (${count} occurrences).`);
          }
        }

        // Visible heading hierarchy
        const isVisible = (el: Element): boolean => {
          const style = window.getComputedStyle(el);
          if (style.display === 'none' || style.visibility === 'hidden') return false;
          const rect = el.getBoundingClientRect();
          return rect.width > 0 || rect.height > 0;
        };

        const visibleHeadings = Array.from(document.querySelectorAll('h1, h2, h3, h4, h5, h6'))
          .filter(isVisible)
          .map((h) => Number(h.tagName.slice(1)));

        const h1Count = visibleHeadings.filter((lvl) => lvl === 1).length;
        if (h1Count !== 1) {
          issues.push(`Expected exactly 1 visible <h1>, found ${h1Count}.`);
        }
        for (let i = 1; i < visibleHeadings.length; i += 1) {
          const prev = visibleHeadings[i - 1];
          const curr = visibleHeadings[i];
          if (prev !== undefined && curr !== undefined && curr > prev + 1) {
            issues.push(`Skipped heading level: h${prev} followed by h${curr}.`);
          }
        }

        // ARIA tablist consistency
        for (const tablist of document.querySelectorAll('[role="tablist"]')) {
          if (!isVisible(tablist)) continue;
          const tabs = tablist.querySelectorAll('[role="tab"]');
          if (tabs.length === 0) {
            issues.push('Visible [role="tablist"] has no [role="tab"] children.');
          }
          for (const tab of tabs) {
            const sel = tab.getAttribute('aria-selected');
            if (sel !== 'true' && sel !== 'false') {
              issues.push('[role="tab"] is missing valid aria-selected="true|false".');
            }
          }
        }

        // Visible images must load cleanly and have alt text
        for (const img of document.querySelectorAll('img')) {
          if (!isVisible(img)) continue;
          if (!img.hasAttribute('alt')) {
            issues.push(`Visible <img> missing alt attribute (src="${img.src}").`);
          }
          if (!img.complete || img.naturalWidth === 0) {
            issues.push(`Broken <img> failed to load (src="${img.src}").`);
          }
        }

        // Visible form controls must have an accessible name
        for (const field of document.querySelectorAll('input, select, textarea')) {
          const input = field as HTMLInputElement;
          if (input.type === 'hidden' || !isVisible(input)) continue;
          const hasAriaLabel = Boolean(
            input.getAttribute('aria-label')?.trim() ||
            input.getAttribute('aria-labelledby')?.trim()
          );
          const hasLabel =
            Boolean(input.id && document.querySelector(`label[for="${CSS.escape(input.id)}"]`)) ||
            Boolean(input.closest('label'));
          if (!hasAriaLabel && !hasLabel) {
            issues.push(
              `Visible <${input.tagName.toLowerCase()}> (id="${input.id || 'none'}") is missing a <label> or aria-label.`
            );
          }
        }

        // Collect all visible same-origin links to verify HTTP status
        const visibleHrefs = new Set<string>();
        for (const a of document.querySelectorAll('a')) {
          if (!isVisible(a)) continue;
          const rawHref = a.getAttribute('href');
          if (!rawHref || rawHref.trim() === '' || rawHref.trim() === '#') {
            issues.push(`Visible <a> ("${a.textContent?.trim() ?? ''}") has missing/empty href.`);
            continue;
          }
          if (a.href.startsWith(window.location.origin)) {
            visibleHrefs.add(a.href);
          }
        }

        return { issues, visibleHrefs: Array.from(visibleHrefs) };
      });

      expect(domAudit.issues, `DOM/A11y issues on ${route.name}`).toEqual([]);

      // 3. Verify every visible internal link responds with HTTP < 400
      for (const href of domAudit.visibleHrefs) {
        const res = await request.get(href);
        expect(res.status(), `Dead link ${href} on ${route.name}`).toBeLessThan(400);
      }
    });
  }
});
