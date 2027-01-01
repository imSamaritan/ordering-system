export const DECIMAL_STEP_OPTIONS = [0.1, 0.5, 1, 2, 5, 6.5, 7, 10, 20] as const;

export const DEFAULT_DECIMAL_STEP = 0.1;

export const DEFAULT_INTEGER_STEP = 1;

const POSITIVE_NUMBER_PATTERN = /^(?:\d+(?:\.\d*)?|\.\d+)$/;

/**
 * Normalize a step value for decimal or integer units.
 * Integer units always use step 1; decimal units round to 0.1 increments (min 0.1).
 */
export function normalizeStep(step: number, allowDecimal: boolean): number {
  if (!allowDecimal) {
    return DEFAULT_INTEGER_STEP;
  }
  if (!Number.isFinite(step) || step <= 0) {
    return DEFAULT_DECIMAL_STEP;
  }
  const tenths = Math.max(1, Math.round(step * 10));
  return tenths / 10;
}

/**
 * Convert a step size into integer tenths (min 1 for decimal, 10 for integer).
 */
export function stepToTenths(step: number, allowDecimal: boolean): number {
  if (!allowDecimal) {
    if (!Number.isFinite(step) || step <= 0) {
      return 10;
    }
    return Math.max(10, Math.round(step) * 10);
  }
  if (!Number.isFinite(step) || step <= 0) {
    return 1;
  }
  return Math.max(1, Math.round(step * 10));
}

/**
 * Format a step label such as "0.1 kg", "6.5 kg", "10 kg", or "1 Unit".
 */
export function formatStepLabel(step: number, unitName: string): string {
  const safeUnit = unitName.trim() !== '' ? unitName.trim() : 'Unit';
  const safeStep = Number.isFinite(step) && step > 0 ? step : DEFAULT_DECIMAL_STEP;
  const roundedTenths = Math.round(safeStep * 10);
  const formattedNumber =
    roundedTenths % 10 === 0 ? String(roundedTenths / 10) : (roundedTenths / 10).toFixed(1);
  return `${formattedNumber} ${safeUnit}`;
}

/**
 * Parse raw user text input into integer tenths.
 * - Explicit zero ("0", "0.0") returns 0.
 * - Blank, negative, or non-numeric input returns null.
 * - Positive decimal inputs round to nearest 0.1 (min 1 tenth).
 * - Positive integer inputs round to nearest whole unit (min 10 tenths).
 */
export function parseQuantityInputToTenths(raw: string, allowDecimal: boolean): number | null {
  const trimmed = raw.trim();
  if (trimmed === '' || !POSITIVE_NUMBER_PATTERN.test(trimmed)) {
    return null;
  }

  const parsed = Number(trimmed);
  if (!Number.isFinite(parsed) || parsed < 0) {
    return null;
  }

  if (parsed === 0) {
    return 0;
  }

  if (allowDecimal) {
    return Math.max(1, Math.round(parsed * 10));
  }

  return Math.max(10, Math.round(parsed) * 10);
}

/**
 * Clamp requested integer tenths to available stock in valid unit granularity.
 */
export function clampTenthsToStock(
  tenths: number,
  maxStock: number | undefined,
  allowDecimal: boolean
): { tenths: number; clamped: boolean } {
  if (maxStock === undefined || !Number.isFinite(maxStock)) {
    return { tenths, clamped: false };
  }

  if (maxStock <= 0) {
    return { tenths: 0, clamped: tenths > 0 };
  }

  const rawStockTenths = Math.floor(Math.round(maxStock * 10 * 100) / 100);
  const maxTenths = allowDecimal ? rawStockTenths : Math.floor(rawStockTenths / 10) * 10;

  if (tenths > maxTenths) {
    return { tenths: maxTenths, clamped: true };
  }

  return { tenths, clamped: false };
}
