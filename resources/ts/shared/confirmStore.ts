export type ConfirmVariant = 'primary' | 'warning' | 'danger';

export interface ConfirmOptions {
  title: string;
  message: string;
  confirmLabel?: string;
  cancelLabel?: string;
  variant?: ConfirmVariant;
}

export interface ConfirmStore {
  open: boolean;
  title: string;
  message: string;
  confirmLabel: string;
  cancelLabel: string;
  variant: ConfirmVariant;
  ask(options: ConfirmOptions): Promise<boolean>;
  accept(): void;
  cancel(): void;
}

export function createConfirmStore(): ConfirmStore {
  let pendingResolve: ((value: boolean) => void) | null = null;

  const resolvePending = (result: boolean): void => {
    const resolver = pendingResolve;
    pendingResolve = null;
    if (resolver) {
      resolver(result);
    }
  };

  return {
    open: false,
    title: '',
    message: '',
    confirmLabel: 'Confirm',
    cancelLabel: 'Cancel',
    variant: 'primary',

    ask(options: ConfirmOptions): Promise<boolean> {
      if (pendingResolve) {
        resolvePending(false);
      }

      this.title = options.title;
      this.message = options.message;
      this.confirmLabel = options.confirmLabel ?? 'Confirm';
      this.cancelLabel = options.cancelLabel ?? 'Cancel';
      this.variant = options.variant ?? 'primary';
      this.open = true;

      return new Promise<boolean>((resolve) => {
        pendingResolve = resolve;
      });
    },

    accept(): void {
      this.open = false;
      resolvePending(true);
    },

    cancel(): void {
      this.open = false;
      resolvePending(false);
    },
  };
}
