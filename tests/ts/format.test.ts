import { describe, expect, it } from 'vitest';
import { formatCurrencyAmount } from '../../resources/ts/shared/format.js';

describe('formatCurrencyAmount', () => {
  it('formats standard amounts with two decimal places', () => {
    expect(formatCurrencyAmount(0)).toBe('R0.00');
    expect(formatCurrencyAmount(50)).toBe('R50.00');
    expect(formatCurrencyAmount(100.5)).toBe('R100.50');
    expect(formatCurrencyAmount(99.99)).toBe('R99.99');
  });

  it('groups thousands with comma and non-breaking space', () => {
    expect(formatCurrencyAmount(1000)).toBe('R1,\u00A0000.00');
    expect(formatCurrencyAmount(10000)).toBe('R10,\u00A0000.00');
    expect(formatCurrencyAmount(135599.99)).toBe('R135,\u00A0599.99');
    expect(formatCurrencyAmount(1250000.5)).toBe('R1,\u00A0250,\u00A0000.50');
  });

  it('handles negative values and custom currency symbols', () => {
    expect(formatCurrencyAmount(-42.5, 'R')).toBe('-R42.50');
    expect(formatCurrencyAmount(2500, '$')).toBe('$2,\u00A0500.00');
  });

  it('handles numeric strings and invalid/nullish inputs safely', () => {
    expect(formatCurrencyAmount('1234.56')).toBe('R1,\u00A0234.56');
    expect(formatCurrencyAmount(null)).toBe('R0.00');
    expect(formatCurrencyAmount(undefined)).toBe('R0.00');
    expect(formatCurrencyAmount(Number.NaN)).toBe('R0.00');
    expect(formatCurrencyAmount('not-a-number')).toBe('R0.00');
  });
});
