import { expect, test } from '@playwright/test';

test.describe('Production Smoke Suite', () => {
  test('health endpoint returns ok with active database', async ({ request }) => {
    const res = await request.get('api/v1/health');
    expect(res.status()).toBe(200);

    const body = (await res.json()) as {
      success: boolean;
      data?: { status?: string; database?: string };
    };
    expect(body.success).toBe(true);
    expect(body.data?.status).toBe('ok');
    expect(body.data?.database).toBe('ok');
  });

  test('storefront loads catalog with zero JS errors and supports search filtering', async ({
    page,
  }) => {
    const pageErrors: string[] = [];
    const consoleErrors: string[] = [];
    let authMeRequests = 0;

    page.on('pageerror', (err) => pageErrors.push(err.message));
    page.on('request', (req) => {
      if (req.url().endsWith('/api/v1/auth/me')) {
        authMeRequests += 1;
      }
    });
    page.on('console', (msg) => {
      if (msg.type() === 'error') {
        const text = msg.text();
        // Anonymous storefront visits probe /api/v1/auth/me which legitimately returns 401
        if (!text.includes('401 (Unauthorized)')) {
          consoleErrors.push(text);
        }
      }
    });

    await page.goto('./');

    // Wait for Alpine.js + /api/v1/products to render product cards
    const cards = page.locator('article');
    await expect(cards.first()).toBeVisible({ timeout: 15_000 });
    const initialCount = await cards.count();
    expect(initialCount).toBeGreaterThan(0);

    // Search for an impossible term and verify empty state + reset
    const searchInput = page.locator('#catalog-search');
    await searchInput.fill('zzznonexistentproduceitem999');
    await expect(page.getByText('No produce items match your filter.')).toBeVisible();

    await page.getByRole('button', { name: 'Reset Filters' }).click();
    await expect(cards.first()).toBeVisible();

    expect(authMeRequests).toBe(1);
    expect(pageErrors).toEqual([]);
    expect(consoleErrors).toEqual([]);
  });

  test('add-to-cart, cart drawer, and localStorage persistence work end-to-end', async ({
    page,
  }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    await page.goto('./');
    await page.evaluate(() => window.localStorage.clear());
    await page.reload();

    const firstAddButton = page.locator('article').getByRole('button', { name: /^Add / }).first();
    await expect(firstAddButton).toBeVisible({ timeout: 15_000 });
    await firstAddButton.click();

    // Quantity stepper should replace the Add button
    const increaseBtn = page.getByRole('button', { name: 'Increase quantity' }).first();
    await expect(increaseBtn).toBeVisible();
    await increaseBtn.click();

    // Open cart drawer via View Cart button
    await page.getByRole('button', { name: /View Cart/ }).click();
    const cartDialog = page.getByRole('dialog', { name: 'Shopping Cart' });
    await expect(cartDialog).toBeVisible();
    await expect(cartDialog.getByRole('heading', { name: 'Your Order Cart' })).toBeVisible();

    // Reload and verify cart persisted in localStorage
    await page.reload();
    await expect(page.getByRole('button', { name: 'Increase quantity' }).first()).toBeVisible({
      timeout: 15_000,
    });

    expect(pageErrors).toEqual([]);
  });

  test('theme mode toggle cycles and persists across reloads', async ({ page }) => {
    await page.goto('./');
    await page.evaluate(() => window.localStorage.removeItem('fresh_produce_theme_preference'));
    await page.reload();

    const themeButton = page.locator('button[aria-label^="Switch theme mode"]').first();
    await expect(themeButton).toBeVisible({ timeout: 15_000 });
    await themeButton.click();

    const savedAfterClick = await page.evaluate(() =>
      window.localStorage.getItem('fresh_produce_theme_preference')
    );
    expect(savedAfterClick).toBe('dark');
    await expect(page.locator('html')).toHaveClass(/\bdark\b/);

    await page.reload();
    await expect(page.locator('html')).toHaveClass(/\bdark\b/);
  });

  test('auth views render cleanly, reject invalid credentials, and guard /dashboard', async ({
    page,
  }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    // Unauthenticated /dashboard access should redirect to /login
    await page.goto('dashboard');
    await expect(page).toHaveURL(/\/login$/);
    await expect(page.getByRole('heading', { name: 'Sign In' })).toBeVisible();

    // Submit invalid credentials and verify error banner renders
    await page.locator('#login-email').fill('nonexistent-smoke@example.com');
    await page.locator('#login-password').fill('WrongPassword123!');
    await page.getByRole('button', { name: 'Sign In' }).click();

    await expect(page.locator('div.bg-red-50, div[class*="bg-red-50"]').first()).toBeVisible({
      timeout: 10_000,
    });

    // Register page renders cleanly
    await page.goto('register');
    await expect(page.getByRole('heading', { name: /Create/i })).toBeVisible();

    expect(pageErrors).toEqual([]);
  });
});
