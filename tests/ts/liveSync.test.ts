import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
  createLiveSyncController,
  formatSyncStatusTime,
  type LiveSyncStatus,
  type SyncFetchResult,
} from '../../resources/ts/shared/liveSync.js';

interface MockSyncState {
  version: string;
  count: number;
}

describe('liveSync controller', () => {
  beforeEach(() => {
    vi.useFakeTimers();
    Object.defineProperty(document, 'hidden', {
      configurable: true,
      get: () => false,
    });
  });

  afterEach(() => {
    vi.useRealTimers();
    vi.restoreAllMocks();
  });

  it('captures initial version without firing onChange, and only fires onChange when version mutates', async () => {
    let serverState: MockSyncState = { version: 'v1', count: 1 };
    const fetchState = vi.fn((): Promise<SyncFetchResult<MockSyncState>> =>
      Promise.resolve({
        ok: true,
        status: 200,
        data: { ...serverState },
      })
    );
    const onInitial = vi.fn();
    const onChange = vi.fn();

    const controller = createLiveSyncController<MockSyncState>({
      intervalMs: 8000,
      fetchState,
      onInitial,
      onChange,
    });

    controller.start();
    await vi.advanceTimersByTimeAsync(0);

    expect(fetchState).toHaveBeenCalledTimes(1);
    expect(onInitial).toHaveBeenCalledWith({ version: 'v1', count: 1 });
    expect(onChange).not.toHaveBeenCalled();

    // Next tick with unchanged version -> no onChange
    await vi.advanceTimersByTimeAsync(8000);
    expect(fetchState).toHaveBeenCalledTimes(2);
    expect(onChange).not.toHaveBeenCalled();

    // Mutate server version -> next tick fires onChange(next, prev)
    serverState = { version: 'v2', count: 2 };
    await vi.advanceTimersByTimeAsync(8000);
    expect(fetchState).toHaveBeenCalledTimes(3);
    expect(onChange).toHaveBeenCalledTimes(1);
    expect(onChange).toHaveBeenCalledWith({ version: 'v2', count: 2 }, { version: 'v1', count: 1 });

    controller.stop();
  });

  it('pauses polling while document is hidden and immediately checks when visible again', async () => {
    let hidden = false;
    Object.defineProperty(document, 'hidden', {
      configurable: true,
      get: () => hidden,
    });

    const fetchState = vi.fn((): Promise<SyncFetchResult<MockSyncState>> =>
      Promise.resolve({
        ok: true,
        status: 200,
        data: { version: 'v1', count: 1 },
      })
    );
    const statuses: LiveSyncStatus[] = [];

    const controller = createLiveSyncController<MockSyncState>({
      intervalMs: 8000,
      fetchState,
      onChange: vi.fn(),
      onStatusChange: (status) => statuses.push(status),
    });

    controller.start();
    await vi.advanceTimersByTimeAsync(0);
    expect(fetchState).toHaveBeenCalledTimes(1);

    // Hide tab -> no polls should run even after 30s
    hidden = true;
    document.dispatchEvent(new Event('visibilitychange'));
    await vi.advanceTimersByTimeAsync(30000);
    expect(fetchState).toHaveBeenCalledTimes(1);
    expect(statuses).toContain('paused');

    // Return to tab -> immediate check
    hidden = false;
    document.dispatchEvent(new Event('visibilitychange'));
    await vi.advanceTimersByTimeAsync(0);
    expect(fetchState).toHaveBeenCalledTimes(2);

    controller.stop();
  });

  it('stops permanently on 401 unauthorized responses', async () => {
    const fetchState = vi.fn((): Promise<SyncFetchResult<MockSyncState>> =>
      Promise.resolve({
        ok: false,
        status: 401,
      })
    );
    const statuses: LiveSyncStatus[] = [];

    const controller = createLiveSyncController<MockSyncState>({
      intervalMs: 8000,
      fetchState,
      onChange: vi.fn(),
      onStatusChange: (status) => statuses.push(status),
    });

    controller.start();
    await vi.advanceTimersByTimeAsync(0);
    expect(controller.isRunning()).toBe(false);
    expect(statuses[statuses.length - 1]).toBe('stopped');

    await vi.advanceTimersByTimeAsync(24000);
    expect(fetchState).toHaveBeenCalledTimes(1);
  });

  it('applies exponential backoff on network errors and recovers once healthy', async () => {
    let fail = true;
    const fetchState = vi.fn((): Promise<SyncFetchResult<MockSyncState>> =>
      Promise.resolve(
        fail
          ? { ok: false, status: 0 }
          : { ok: true, status: 200, data: { version: 'v1', count: 1 } }
      )
    );

    const controller = createLiveSyncController<MockSyncState>({
      intervalMs: 8000,
      maxBackoffMs: 60000,
      fetchState,
      onChange: vi.fn(),
    });

    controller.start();
    await vi.advanceTimersByTimeAsync(0);
    expect(fetchState).toHaveBeenCalledTimes(1);

    // After 1st failure, backoff is 16000ms (not 8000ms)
    await vi.advanceTimersByTimeAsync(8000);
    expect(fetchState).toHaveBeenCalledTimes(1);

    fail = false;
    await vi.advanceTimersByTimeAsync(8000);
    expect(fetchState).toHaveBeenCalledTimes(2);

    // Recovered -> back to normal 8000ms cadence
    await vi.advanceTimersByTimeAsync(8000);
    expect(fetchState).toHaveBeenCalledTimes(3);

    controller.stop();
  });

  it('formats sync status time as HH:MM:SS', () => {
    expect(formatSyncStatusTime(null)).toBe('');
    const d = new Date(2026, 10, 30, 9, 5, 7);
    expect(formatSyncStatusTime(d)).toBe('09:05:07');
  });
});
