import { onBeforeUnmount, toValue, watch } from 'vue';

const activeStack = [];

function handleWindowKeydown(event) {
  if (event.key !== 'Escape' || activeStack.length === 0) return;

  const topEntry = activeStack[activeStack.length - 1];
  event.stopPropagation();
  topEntry.onEscape(event);
}

function attachEntry(entry) {
  const existingIdx = activeStack.indexOf(entry);
  if (existingIdx !== -1) {
    activeStack.splice(existingIdx, 1);
  }
  if (activeStack.length === 0 && typeof window !== 'undefined') {
    window.addEventListener('keydown', handleWindowKeydown);
  }
  activeStack.push(entry);
}

function detachEntry(entry) {
  const idx = activeStack.indexOf(entry);
  if (idx !== -1) {
    activeStack.splice(idx, 1);
  }
  if (activeStack.length === 0 && typeof window !== 'undefined') {
    window.removeEventListener('keydown', handleWindowKeydown);
  }
}

/**
 * Register an Escape-key close handler while a dialog/modal is active.
 * Uses a LIFO stack so nested modals close topmost-first.
 *
 * @param {import('vue').MaybeRefOrGetter<boolean>} isActive
 * @param {(event: KeyboardEvent) => void} onEscape
 */
export function useEscapeKey(isActive, onEscape) {
  const entry = { onEscape };

  watch(
    () => Boolean(toValue(isActive)),
    (active) => {
      if (active) {
        attachEntry(entry);
      } else {
        detachEntry(entry);
      }
    },
    { immediate: true }
  );

  onBeforeUnmount(() => {
    detachEntry(entry);
  });
}
