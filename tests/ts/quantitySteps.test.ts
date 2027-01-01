import { describe, expect, it } from 'vitest';
import {
  clampTenthsToStock,
  DECIMAL_STEP_OPTIONS,
  DEFAULT_DECIMAL_STEP,
  DEFAULT_INTEGER_STEP,
  formatStepLabel,
  normalizeStep,
  parseQuantityInputToTenths,
  stepToTenths,
} from '../../resources/ts/shared/quantitySteps.js';

describe('quantitySteps', () => {
  it('exposes the curated decimal step options and defaults', () => {
    expect([...DECIMAL_STEP_OPTIONS]).toEqual([0.1, 0.5, 1, 2, 5, 6.5, 7, 10, 20]);
    expect(DEFAULT_DECIMAL_STEP).toBe(0.1);
    expect(DEFAULT_INTEGER_STEP).toBe(1);
  });

  it('normalizes decimal and integer steps safely', () => {
    expect(normalizeStep(6.5, true)).toBe(6.5);
    expect(normalizeStep(10, true)).toBe(10);
    expect(normalizeStep(0, true)).toBe(0.1);
    expect(normalizeStep(-5, true)).toBe(0.1);
    expect(normalizeStep(Number.NaN, true)).toBe(0.1);
    expect(normalizeStep(6.5, false)).toBe(1);
  });

  it('converts step sizes into exact integer tenths', () => {
    expect(stepToTenths(0.1, true)).toBe(1);
    expect(stepToTenths(0.5, true)).toBe(5);
    expect(stepToTenths(6.5, true)).toBe(65);
    expect(stepToTenths(10, true)).toBe(100);
    expect(stepToTenths(20, true)).toBe(200);
    expect(stepToTenths(0, true)).toBe(1);
    expect(stepToTenths(1, false)).toBe(10);
    expect(stepToTenths(0, false)).toBe(10);
  });

  it('formats step labels cleanly without trailing .0 on whole numbers', () => {
    expect(formatStepLabel(0.1, 'kg')).toBe('0.1 kg');
    expect(formatStepLabel(0.5, 'kg')).toBe('0.5 kg');
    expect(formatStepLabel(6.5, 'kg')).toBe('6.5 kg');
    expect(formatStepLabel(10, 'kg')).toBe('10 kg');
    expect(formatStepLabel(1, 'Unit')).toBe('1 Unit');
    expect(formatStepLabel(1, '')).toBe('1 Unit');
  });

  it('parses direct numeric inputs for decimal and integer units', () => {
    expect(parseQuantityInputToTenths('150', true)).toBe(1500);
    expect(parseQuantityInputToTenths('6.5', true)).toBe(65);
    expect(parseQuantityInputToTenths('6.56', true)).toBe(66);
    expect(parseQuantityInputToTenths('0.01', true)).toBe(1);
    expect(parseQuantityInputToTenths('0', true)).toBe(0);
    expect(parseQuantityInputToTenths('0.0', true)).toBe(0);

    expect(parseQuantityInputToTenths('50', false)).toBe(500);
    expect(parseQuantityInputToTenths('2.6', false)).toBe(30);
    expect(parseQuantityInputToTenths('0.4', false)).toBe(10);
    expect(parseQuantityInputToTenths('0', false)).toBe(0);

    expect(parseQuantityInputToTenths('', true)).toBeNull();
    expect(parseQuantityInputToTenths('   ', true)).toBeNull();
    expect(parseQuantityInputToTenths('-5', true)).toBeNull();
    expect(parseQuantityInputToTenths('abc', true)).toBeNull();
    expect(parseQuantityInputToTenths('12kg', true)).toBeNull();
    expect(parseQuantityInputToTenths('1.2.3', true)).toBeNull();
    expect(parseQuantityInputToTenths('.', true)).toBeNull();
  });

  it('clamps requested tenths to available stock in valid unit granularity', () => {
    expect(clampTenthsToStock(1500, undefined, true)).toEqual({ tenths: 1500, clamped: false });
    expect(clampTenthsToStock(150, 20, true)).toEqual({ tenths: 150, clamped: false });
    expect(clampTenthsToStock(250, 20.5, true)).toEqual({ tenths: 205, clamped: true });
    expect(clampTenthsToStock(250, 20.5, false)).toEqual({ tenths: 200, clamped: true });
    expect(clampTenthsToStock(10, 0, true)).toEqual({ tenths: 0, clamped: true });
  });
});
