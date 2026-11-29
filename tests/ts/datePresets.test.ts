import { describe, expect, it } from 'vitest';
import {
  computeBarWidthPercent,
  computeDatePresetRange,
  detectActiveDatePreset,
  formatLocalDateYmd,
} from '../../resources/ts/shared/datePresets.js';

describe('datePresets helpers', () => {
  it('formats local dates as YYYY-MM-DD', () => {
    expect(formatLocalDateYmd(new Date(2026, 0, 7))).toBe('2026-01-07');
    expect(formatLocalDateYmd(new Date(2026, 10, 29))).toBe('2026-11-29');
  });

  it('computes this_week starting on Monday (including Sunday edge case)', () => {
    // 2026-11-29 is a Sunday -> Monday was 2026-11-23
    const sunday = new Date(2026, 10, 29);
    expect(computeDatePresetRange('this_week', sunday)).toEqual({
      dateFrom: '2026-11-23',
      dateTo: '2026-11-29',
    });

    // 2026-11-25 is a Wednesday -> Monday was 2026-11-23
    const wednesday = new Date(2026, 10, 25);
    expect(computeDatePresetRange('this_week', wednesday)).toEqual({
      dateFrom: '2026-11-23',
      dateTo: '2026-11-25',
    });
  });

  it('computes this_month, last_30_days, this_quarter, and all_time accurately', () => {
    const ref = new Date(2026, 10, 29); // Nov 29, 2026 (Q4)

    expect(computeDatePresetRange('this_month', ref)).toEqual({
      dateFrom: '2026-11-01',
      dateTo: '2026-11-29',
    });

    expect(computeDatePresetRange('last_30_days', ref)).toEqual({
      dateFrom: '2026-10-31',
      dateTo: '2026-11-29',
    });

    expect(computeDatePresetRange('this_quarter', ref)).toEqual({
      dateFrom: '2026-10-01',
      dateTo: '2026-11-29',
    });

    expect(computeDatePresetRange('all_time', ref)).toEqual({
      dateFrom: '',
      dateTo: '',
    });
  });

  it('detects active date presets and returns null for custom ranges', () => {
    const ref = new Date(2026, 10, 29);

    expect(detectActiveDatePreset('', '', ref)).toBe('all_time');
    expect(detectActiveDatePreset('2026-11-01', '2026-11-29', ref)).toBe('this_month');
    expect(detectActiveDatePreset('2026-10-01', '2026-11-29', ref)).toBe('this_quarter');
    expect(detectActiveDatePreset('2026-11-10', '2026-11-20', ref)).toBeNull();
  });

  it('computes clamped bar width percentages safely', () => {
    expect(computeBarWidthPercent(50, 200)).toBe(25);
    expect(computeBarWidthPercent(0, 200)).toBe(0);
    expect(computeBarWidthPercent(50, 0)).toBe(0);
    expect(computeBarWidthPercent(-10, 100)).toBe(0);
    expect(computeBarWidthPercent(300, 100)).toBe(100);
  });
});
