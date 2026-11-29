export type DatePresetId =
  'this_week' | 'this_month' | 'last_30_days' | 'this_quarter' | 'all_time';

export interface DatePresetRange {
  dateFrom: string;
  dateTo: string;
}

export interface DatePresetOption {
  id: DatePresetId;
  label: string;
}

export const DATE_PRESET_OPTIONS: readonly DatePresetOption[] = [
  { id: 'this_week', label: 'This Week' },
  { id: 'this_month', label: 'This Month' },
  { id: 'last_30_days', label: 'Last 30 Days' },
  { id: 'this_quarter', label: 'This Quarter' },
  { id: 'all_time', label: 'All Time' },
];

export function formatLocalDateYmd(date: Date): string {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

/**
 * Computes local YYYY-MM-DD start/end bounds for a quick date preset.
 * "This Week" starts on Monday (ISO week).
 */
export function computeDatePresetRange(
  preset: DatePresetId,
  referenceDate: Date = new Date()
): DatePresetRange {
  if (preset === 'all_time') {
    return { dateFrom: '', dateTo: '' };
  }

  const today = new Date(
    referenceDate.getFullYear(),
    referenceDate.getMonth(),
    referenceDate.getDate()
  );
  const dateTo = formatLocalDateYmd(today);

  if (preset === 'this_week') {
    const dayOfWeek = today.getDay(); // 0 = Sun, 1 = Mon, ...
    const daysSinceMonday = dayOfWeek === 0 ? 6 : dayOfWeek - 1;
    const monday = new Date(
      today.getFullYear(),
      today.getMonth(),
      today.getDate() - daysSinceMonday
    );
    return { dateFrom: formatLocalDateYmd(monday), dateTo };
  }

  if (preset === 'this_month') {
    const firstOfMonth = new Date(today.getFullYear(), today.getMonth(), 1);
    return { dateFrom: formatLocalDateYmd(firstOfMonth), dateTo };
  }

  if (preset === 'last_30_days') {
    const start = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 29);
    return { dateFrom: formatLocalDateYmd(start), dateTo };
  }

  // this_quarter
  const quarterStartMonth = Math.floor(today.getMonth() / 3) * 3;
  const firstOfQuarter = new Date(today.getFullYear(), quarterStartMonth, 1);
  return { dateFrom: formatLocalDateYmd(firstOfQuarter), dateTo };
}

export function detectActiveDatePreset(
  dateFrom: string,
  dateTo: string,
  referenceDate: Date = new Date()
): DatePresetId | null {
  const from = dateFrom.trim();
  const to = dateTo.trim();

  if (from === '' && to === '') {
    return 'all_time';
  }

  for (const option of DATE_PRESET_OPTIONS) {
    if (option.id === 'all_time') {
      continue;
    }
    const range = computeDatePresetRange(option.id, referenceDate);
    if (range.dateFrom === from && range.dateTo === to) {
      return option.id;
    }
  }

  return null;
}

/**
 * Computes a safe percentage width (0..100) for pure-CSS bar charts.
 */
export function computeBarWidthPercent(value: number, maxValue: number): number {
  if (!Number.isFinite(value) || !Number.isFinite(maxValue) || value <= 0 || maxValue <= 0) {
    return 0;
  }
  const pct = (value / maxValue) * 100;
  return Math.min(100, Math.max(0, Math.round(pct * 10) / 10));
}
