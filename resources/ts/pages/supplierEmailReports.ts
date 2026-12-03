import {
  createLiveSyncController,
  DEFAULT_POLL_INTERVAL_MS,
  fetchSyncEndpoint,
  formatSyncStatusTime,
  type LiveSyncController,
  type LiveSyncStatus,
  type SupplierSyncPayload,
} from '../shared/liveSync.js';

export interface SupplierEmailReportsPageComponent {
  syncStatus: LiveSyncStatus;
  syncPaused: boolean;
  lastSyncedLabel: string;

  init(): void;
  destroy(): void;
  toggleLiveSync(): void;
  manualRefresh(): void;
}

function supplierEmailReportsPage(): SupplierEmailReportsPageComponent {
  let syncController: LiveSyncController | null = null;

  return {
    syncStatus: 'idle',
    syncPaused: false,
    lastSyncedLabel: '',

    init(): void {
      syncController = createLiveSyncController<SupplierSyncPayload>({
        intervalMs: DEFAULT_POLL_INTERVAL_MS,
        fetchState: () => fetchSyncEndpoint<SupplierSyncPayload>('/supplier/sync'),
        onStatusChange: (status, lastSyncedAt) => {
          this.syncStatus = status;
          this.syncPaused = syncController?.isPaused() ?? false;
          if (lastSyncedAt) {
            this.lastSyncedLabel = formatSyncStatusTime(lastSyncedAt);
          }
        },
        onChange: () => {
          window.dispatchEvent(new CustomEvent('email-reports:refresh'));
        },
      });
      syncController.start();
    },

    destroy(): void {
      syncController?.stop();
      syncController = null;
    },

    toggleLiveSync(): void {
      if (!syncController) {
        return;
      }
      if (this.syncPaused) {
        syncController.resume();
      } else {
        syncController.pause();
      }
    },

    manualRefresh(): void {
      window.dispatchEvent(new CustomEvent('email-reports:refresh'));
      void syncController?.checkNow();
    },
  };
}

document.addEventListener('alpine:init', () => {
  window.Alpine.data('supplierEmailReportsPage', supplierEmailReportsPage);
});
