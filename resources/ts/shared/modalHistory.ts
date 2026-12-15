interface ModalHistoryEntry {
  id: string;
  onBack: () => void;
}

const stack: ModalHistoryEntry[] = [];
let listenerAttached = false;
let pendingProgrammaticBacks = 0;
let handlingPopstate = false;

function hasHistoryApi(): boolean {
  return (
    typeof window !== 'undefined' &&
    typeof window.history !== 'undefined' &&
    typeof window.history.pushState === 'function' &&
    typeof window.history.back === 'function'
  );
}

function handlePopState(): void {
  if (pendingProgrammaticBacks > 0) {
    pendingProgrammaticBacks -= 1;
    return;
  }

  if (stack.length === 0) {
    return;
  }

  const top = stack.pop();
  if (!top) {
    return;
  }

  handlingPopstate = true;
  try {
    top.onBack();
  } finally {
    handlingPopstate = false;
  }
}

function ensureListener(): void {
  if (listenerAttached || typeof window === 'undefined') {
    return;
  }
  window.addEventListener('popstate', handlePopState);
  listenerAttached = true;
}

/**
 * Pushes a synthetic history entry on the current route when a modal or drawer opens,
 * so pressing the mobile Back button or swiping back dismisses only the topmost modal
 * instead of navigating away from the current page.
 */
export function pushModalHistory(id: string, onBack: () => void): void {
  if (!hasHistoryApi()) {
    return;
  }

  ensureListener();

  const existingIndex = stack.findIndex((entry) => entry.id === id);
  if (existingIndex !== -1) {
    stack[existingIndex] = { id, onBack };
    return;
  }

  const prevState =
    window.history.state && typeof window.history.state === 'object'
      ? (window.history.state as Record<string, unknown>)
      : {};

  try {
    window.history.pushState({ ...prevState, __modalId: id }, '', window.location.href);
    stack.push({ id, onBack });
  } catch {
    // Ignore history restrictions in opaque origins or sandboxed contexts.
  }
}

/**
 * Removes a modal's synthetic history entry when closed via UI controls
 * (X button, Cancel, overlay click, Escape key, or form submission).
 */
export function popModalHistory(id: string, options?: { skipHistoryBack?: boolean }): void {
  const index = stack.findIndex((entry) => entry.id === id);
  if (index === -1) {
    return;
  }

  stack.splice(index, 1);

  if (handlingPopstate || options?.skipHistoryBack || !hasHistoryApi()) {
    return;
  }

  pendingProgrammaticBacks += 1;
  try {
    window.history.back();
  } catch {
    pendingProgrammaticBacks = Math.max(0, pendingProgrammaticBacks - 1);
  }
}

export function isModalHistoryActive(id?: string): boolean {
  if (id === undefined) {
    return stack.length > 0;
  }
  return stack.some((entry) => entry.id === id);
}
