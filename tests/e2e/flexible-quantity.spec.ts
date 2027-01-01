import { expect, test } from '@playwright/test';

test.describe('Phase 42 — Flexible KG Step Dropdown & Direct Quantity Input', () => {
  test('storefront kg step dropdown, direct numeric input, clamping, revert, zero-removal, and cart drawer sync', async ({
    page,
  }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    await page.goto('./');
    await page.evaluate(() => window.localStorage.clear());
    await page.reload();

    // Find the first in-stock decimal (kg) product card
    const decimalCard = page
      .locator('article')
      .filter({ has: page.locator('[data-storefront-step-select="true"]:visible') })
      .first();
    await expect(decimalCard).toBeVisible({ timeout: 15_000 });

    const stepSelect = decimalCard.locator('[data-storefront-step-select="true"]');
    await expect(stepSelect).toHaveValue('0.1');

    // Switch step to 10 kg before adding and verify Add button updates
    await stepSelect.selectOption('10');
    const addBtn = decimalCard.getByRole('button', { name: /^Add 10 / });
    await expect(addBtn).toBeVisible();
    await addBtn.click();

    // Stepper input should now be visible with 10.0
    const qtyInput = decimalCard.locator('[data-storefront-qty-input="true"]');
    await expect(qtyInput).toBeVisible();
    await expect(qtyInput).toHaveValue('10.0');

    // Increment once with 10 kg step => 20.0 (or clamped if stock < 20)
    await decimalCard.getByRole('button', { name: 'Increase quantity' }).click();
    const afterIncrement = Number(await qtyInput.inputValue());
    expect(afterIncrement).toBeGreaterThan(10);

    // Direct numeric typing: exact decimal value
    await qtyInput.fill('6.5');
    await qtyInput.press('Enter');
    await expect(qtyInput).toHaveValue('6.5');

    // Invalid input should revert back to 6.5
    await qtyInput.fill('abc');
    await qtyInput.press('Enter');
    await expect(qtyInput).toHaveValue('6.5');

    // Exceeding available stock should clamp and show a toast
    await qtyInput.fill('999999');
    await qtyInput.press('Enter');
    const clampedValue = Number(await qtyInput.inputValue());
    expect(clampedValue).toBeGreaterThan(0);
    expect(clampedValue).toBeLessThan(999999);
    await expect(page.getByText(/maximum available stock/i).first()).toBeVisible();

    // Open Cart Drawer and verify step synced to 10 kg
    await page.getByRole('button', { name: /View Cart/ }).click();
    const cartDialog = page.getByRole('dialog', { name: 'Shopping Cart' });
    await expect(cartDialog).toBeVisible();

    const cartStepSelect = cartDialog.locator('[data-cart-step-select="true"]').first();
    await expect(cartStepSelect).toHaveValue('10');

    // Switch step to 6.5 kg in Cart Drawer and type 6.5 directly
    await cartStepSelect.selectOption('6.5');
    const cartQtyInput = cartDialog.locator('[data-cart-qty-input="true"]').first();
    await cartQtyInput.fill('6.5');
    await cartQtyInput.press('Enter');
    await expect(cartQtyInput).toHaveValue('6.5');

    // Increment in Cart Drawer by 6.5 kg => 13.0
    await cartDialog.getByRole('button', { name: 'Increase cart item quantity' }).first().click();
    await expect(cartQtyInput).toHaveValue('13.0');

    // Close Cart Drawer and verify storefront card synced to 6.5 kg step and 13.0 qty
    await cartDialog.getByRole('button', { name: 'Close cart' }).click();
    await expect(stepSelect).toHaveValue('6.5');
    await expect(qtyInput).toHaveValue('13.0');

    // Typing 0 removes the item cleanly
    await qtyInput.fill('0');
    await qtyInput.press('Enter');
    await expect(qtyInput).toBeHidden();
    await expect(decimalCard.getByRole('button', { name: /^Add 6\.5 / })).toBeVisible();

    expect(pageErrors).toEqual([]);
  });

  test('storefront integer unit item supports direct numeric input and zero removal', async ({
    page,
  }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    await page.goto('./');
    await page.evaluate(() => window.localStorage.clear());
    await page.reload();

    // Find an in-stock integer product card (Add 1 Unit or Add 1 Punnet) and pin it by title
    const candidateIntCard = page
      .locator('article')
      .filter({ has: page.getByRole('button', { name: /^Add 1 (Unit|Punnet)$/i }) })
      .first();
    await expect(candidateIntCard).toBeVisible({ timeout: 15_000 });
    const intProductTitle = (await candidateIntCard.locator('h2').textContent())?.trim() ?? '';
    expect(intProductTitle).not.toBe('');

    const intCard = page
      .locator('article')
      .filter({ has: page.locator('h2', { hasText: intProductTitle }) })
      .first();

    // Integer card should not show a decimal step dropdown
    await expect(intCard.locator('[data-storefront-step-select="true"]')).toBeHidden();

    await intCard.getByRole('button', { name: /^Add 1 (Unit|Punnet)$/i }).click();
    const qtyInput = intCard.locator('[data-storefront-qty-input="true"]');
    await expect(qtyInput).toHaveValue('1');

    // Type 3 directly and verify
    await qtyInput.fill('3');
    await qtyInput.press('Enter');
    await expect(qtyInput).toHaveValue('3');

    // Typing 0 removes the item
    await qtyInput.fill('0');
    await qtyInput.press('Enter');
    await expect(qtyInput).toBeHidden();

    expect(pageErrors).toEqual([]);
  });
});
