declare module 'alpinejs' {
  export interface AlpineStoreMap {
    theme: import('../shared/themeStore.js').ThemeStore;
    auth: import('../shared/authStore.js').AuthStore;
    cart: import('../shared/cartStore.js').CartStore;
    toast: import('../shared/toast.js').ToastStore;
    confirm: import('../shared/confirmStore.js').ConfirmStore;
  }

  export interface AlpineStatic {
    start(): void;
    store<K extends keyof AlpineStoreMap>(name: K, value?: AlpineStoreMap[K]): AlpineStoreMap[K];
    data<T extends object>(name: string, callback: (...args: unknown[]) => T): void;
    nextTick(callback?: () => void): Promise<void>;
    reactive<T extends object>(obj: T): T;
  }

  const Alpine: AlpineStatic;
  export default Alpine;
}
