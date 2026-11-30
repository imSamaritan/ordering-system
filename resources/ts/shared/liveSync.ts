import { getBasePath } from './api.js';

export type LiveSyncStatus = 'idle' | 'live' | 'syncing' | 'paused' | 'error' | 'stopped';

export type SyncBroadcastTopic = 'orders' | 'inventory' | 'all';

export interface SyncFetchResult<T> {
  ok: boolean;
  status: number;
  data?: T;
}

export interface LiveSyncEventSummary {
  history_id: number;
  order_id: number;
  order_number: string;
  old_status: string | null;
  new_status: string;
  changed_at: string | null;
  buyer_name?: string;
}

export interface SupplierSyncPayload {
  version: string;
  orders_version: string;
  inventory_version: string;
  total_orders: number;
  pending_count: number;
  open_count: number;
  latest_event: LiveSyncEventSummary | null;
}

export interface CustomerSyncPayload {
  version: string;
  orders_version: string;
  total_orders: number;
  active_count: number;
  latest_event: LiveSyncEventSummary | null;
}

export interface LiveSyncOptions<T extends { version: string }> {
  intervalMs?: number;
  maxBackoffMs?: number;
  fetchState: () => Promise<SyncFetchResult<T>>;
  onInitial?: (state: T) => void;
  onChange: (next: T, prev: T) => Promise<void> | void;
  onStatusChange?: (status: LiveSyncStatus, lastSyncedAt: Date | null) => void;
  channelName?: string;
}

export interface LiveSyncController {
  start(): void;
  stop(): void;
  pause(): void;
  resume(): void;
  checkNow(): Promise<void>;
  isPaused(): boolean;
  isRunning(): boolean;
}

export const LIVE_SYNC_CHANNEL_NAME = 'fresh_produce_live_sync';
export const DEFAULT_POLL_INTERVAL_MS = 8000;
const DEFAULT_MAX_BACKOFF_MS = 60000;

export function broadcastSyncSignal(
  topic: SyncBroadcastTopic = 'all',
  channelName: string = LIVE_SYNC_CHANNEL_NAME
): void {
  if (typeof window === 'undefined' || typeof window.BroadcastChannel !== 'function') {
    return;
  }

  try {
    const channel = new window.BroadcastChannel(channelName);
    channel.postMessage({ topic, ts: Date.now() });
    channel.close();
  } catch {
    // Ignore BroadcastChannel errors in restricted browsing contexts.
  }
}

export async function fetchSyncEndpoint<T>(path: string): Promise<SyncFetchResult<T>> {
  const normalizedPath = path.startsWith('/') ? path : `/${path}`;
  const url = `${getBasePath()}/api/v1${normalizedPath}`;

  try {
    const response = await fetch(url, {
      method: 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        Accept: 'application/json',
      },
    });

    if (!response.ok) {
      return { ok: false, status: response.status };
    }

    const payload = (await response.json()) as { success?: boolean; data?: T };
    if (!payload || payload.success !== true || !payload.data) {
      return { ok: false, status: response.status };
    }

    return {
      ok: true,
      status: response.status,
      data: payload.data,
    };
  } catch {
    return { ok: false, status: 0 };
  }
}

export function formatSyncStatusTime(date: Date | null): string {
  if (!date) {
    return '';
  }
  const hh = String(date.getHours()).padStart(2, '0');
  const mm = String(date.getMinutes()).padStart(2, '0');
  const ss = String(date.getSeconds()).padStart(2, '0');
  return `${hh}:${mm}:${ss}`;
}

export function createLiveSyncController<T extends { version: string }>(
  options: LiveSyncOptions<T>
): LiveSyncController {
  const baseIntervalMs = options.intervalMs ?? DEFAULT_POLL_INTERVAL_MS;
  const maxBackoffMs = options.maxBackoffMs ?? DEFAULT_MAX_BACKOFF_MS;
  const channelName = options.channelName ?? LIVE_SYNC_CHANNEL_NAME;

  let running = false;
  let userPaused = false;
  let inFlight = false;
  let pendingRecheck = false;
  let timerId: number | null = null;
  let consecutiveFailures = 0;
  let lastState: T | null = null;
  let lastSyncedAt: Date | null = null;
  let currentStatus: LiveSyncStatus = 'idle';
  let channel: BroadcastChannel | null = null;

  const setStatus = (next: LiveSyncStatus): void => {
    if (currentStatus === next && next !== 'live') {
      return;
    }
    currentStatus = next;
    options.onStatusChange?.(next, lastSyncedAt);
  };

  const clearTimer = (): void => {
    if (timerId !== null) {
      window.clearTimeout(timerId);
      timerId = null;
    }
  };

  const isDocumentHidden = (): boolean => {
    return typeof document !== 'undefined' && document.hidden === true;
  };

  const scheduleNext = (): void => {
    clearTimer();
    if (!running || userPaused || isDocumentHidden()) {
      return;
    }

    const delay =
      consecutiveFailures > 0
        ? Math.min(baseIntervalMs * Math.pow(2, consecutiveFailures), maxBackoffMs)
        : baseIntervalMs;

    timerId = window.setTimeout(() => {
      void runCheck();
    }, delay);
  };

  const runCheck = async (): Promise<void> => {
    if (!running || userPaused) {
      return;
    }

    if (inFlight) {
      pendingRecheck = true;
      return;
    }

    clearTimer();
    inFlight = true;
    setStatus('syncing');

    try {
      const result = await options.fetchState();

      if (!running) {
        return;
      }

      if (result.status === 401 || result.status === 403) {
        stop();
        return;
      }

      if (!result.ok || !result.data) {
        consecutiveFailures += 1;
        setStatus('error');
        return;
      }

      consecutiveFailures = 0;
      lastSyncedAt = new Date();
      const nextState = result.data;

      if (lastState === null) {
        lastState = nextState;
        options.onInitial?.(nextState);
      } else if (nextState.version !== lastState.version) {
        const previous = lastState;
        lastState = nextState;
        await options.onChange(nextState, previous);
      }

      if (running && !userPaused) {
        setStatus(isDocumentHidden() ? 'paused' : 'live');
      }
    } catch {
      consecutiveFailures += 1;
      if (running && !userPaused) {
        setStatus('error');
      }
    } finally {
      inFlight = false;
      if (running && !userPaused) {
        if (pendingRecheck && !isDocumentHidden()) {
          pendingRecheck = false;
          void runCheck();
        } else {
          pendingRecheck = false;
          scheduleNext();
        }
      }
    }
  };

  const handleVisibilityChange = (): void => {
    if (!running || userPaused) {
      return;
    }

    if (isDocumentHidden()) {
      clearTimer();
      setStatus('paused');
    } else {
      void runCheck();
    }
  };

  const handleWindowFocus = (): void => {
    if (!running || userPaused || isDocumentHidden()) {
      return;
    }
    void runCheck();
  };

  const handleOnline = (): void => {
    if (!running || userPaused || isDocumentHidden()) {
      return;
    }
    consecutiveFailures = 0;
    void runCheck();
  };

  const handleChannelMessage = (): void => {
    if (!running || userPaused || isDocumentHidden()) {
      return;
    }
    void runCheck();
  };

  const attachListeners = (): void => {
    if (typeof document !== 'undefined') {
      document.addEventListener('visibilitychange', handleVisibilityChange);
    }
    if (typeof window !== 'undefined') {
      window.addEventListener('focus', handleWindowFocus);
      window.addEventListener('online', handleOnline);
      if (typeof window.BroadcastChannel === 'function') {
        try {
          channel = new window.BroadcastChannel(channelName);
          channel.addEventListener('message', handleChannelMessage);
        } catch {
          channel = null;
        }
      }
    }
  };

  const detachListeners = (): void => {
    if (typeof document !== 'undefined') {
      document.removeEventListener('visibilitychange', handleVisibilityChange);
    }
    if (typeof window !== 'undefined') {
      window.removeEventListener('focus', handleWindowFocus);
      window.removeEventListener('online', handleOnline);
    }
    if (channel !== null) {
      channel.removeEventListener('message', handleChannelMessage);
      channel.close();
      channel = null;
    }
  };

  const start = (): void => {
    if (running) {
      return;
    }
    running = true;
    userPaused = false;
    consecutiveFailures = 0;
    attachListeners();

    if (isDocumentHidden()) {
      setStatus('paused');
    } else {
      void runCheck();
    }
  };

  const stop = (): void => {
    if (!running && currentStatus === 'stopped') {
      return;
    }
    running = false;
    pendingRecheck = false;
    clearTimer();
    detachListeners();
    setStatus('stopped');
  };

  const pause = (): void => {
    if (!running || userPaused) {
      return;
    }
    userPaused = true;
    clearTimer();
    setStatus('paused');
  };

  const resume = (): void => {
    if (!running || !userPaused) {
      return;
    }
    userPaused = false;
    consecutiveFailures = 0;
    if (isDocumentHidden()) {
      setStatus('paused');
    } else {
      void runCheck();
    }
  };

  const checkNow = async (): Promise<void> => {
    if (!running) {
      return;
    }
    consecutiveFailures = 0;
    await runCheck();
  };

  return {
    start,
    stop,
    pause,
    resume,
    checkNow,
    isPaused: () => userPaused,
    isRunning: () => running,
  };
}
