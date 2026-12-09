import { computed, ref } from 'vue';

const deferredPrompt = ref(null);
const isInstalled = ref(false);
const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);
const updateAvailable = ref(false);
const waitingWorker = ref(null);

let initialized = false;
let swRegistration = null;

function detectStandalone() {
  if (typeof window === 'undefined') return false;
  return (
    window.matchMedia?.('(display-mode: standalone)')?.matches ||
    window.navigator?.standalone === true
  );
}

const isIosSafari = computed(() => {
  if (typeof navigator === 'undefined') return false;
  const ua = navigator.userAgent || '';
  const isIos = /iPad|iPhone|iPod/.test(ua);
  const isWebkit = /WebKit/.test(ua);
  const isCriOS = /CriOS|FxiOS|EdgiOS/.test(ua);
  return isIos && isWebkit && !isCriOS;
});

const canPromptInstall = computed(() => !isInstalled.value && Boolean(deferredPrompt.value));
const showIosInstallHint = computed(() => !isInstalled.value && isIosSafari.value && !deferredPrompt.value);

function trackRegistration(registration) {
  swRegistration = registration;

  if (registration.waiting && navigator.serviceWorker.controller) {
    waitingWorker.value = registration.waiting;
    updateAvailable.value = true;
  }

  registration.addEventListener('updatefound', () => {
    const installing = registration.installing;
    if (!installing) return;

    installing.addEventListener('statechange', () => {
      if (installing.state === 'installed' && navigator.serviceWorker.controller) {
        waitingWorker.value = installing;
        updateAvailable.value = true;
      }
    });
  });
}

export function initPwa() {
  if (initialized || typeof window === 'undefined') return;
  initialized = true;

  isInstalled.value = detectStandalone();
  isOnline.value = navigator.onLine;

  window.addEventListener('online', () => {
    isOnline.value = true;
  });

  window.addEventListener('offline', () => {
    isOnline.value = false;
  });

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredPrompt.value = event;
  });

  window.addEventListener('appinstalled', () => {
    isInstalled.value = true;
    deferredPrompt.value = null;
  });

  const isSecureContextForSw =
    window.location.protocol === 'https:' ||
    window.location.hostname === 'localhost' ||
    window.location.hostname === '127.0.0.1';

  if ('serviceWorker' in navigator && isSecureContextForSw) {
    let refreshing = false;
    navigator.serviceWorker.addEventListener('controllerchange', () => {
      if (refreshing) return;
      refreshing = true;
      window.location.reload();
    });

    window.addEventListener('load', () => {
      navigator.serviceWorker
        .register('/sw.js')
        .then(trackRegistration)
        .catch(() => {
          // Ignore SW registration failures on unsupported/local origins
        });
    });
  }
}

async function promptInstall() {
  if (!deferredPrompt.value) return false;
  const promptEvent = deferredPrompt.value;
  promptEvent.prompt();
  const choice = await promptEvent.userChoice;
  deferredPrompt.value = null;
  if (choice?.outcome === 'accepted') {
    isInstalled.value = true;
    return true;
  }
  return false;
}

function applyUpdate() {
  if (waitingWorker.value) {
    waitingWorker.value.postMessage({ type: 'SKIP_WAITING' });
  } else if (swRegistration?.waiting) {
    swRegistration.waiting.postMessage({ type: 'SKIP_WAITING' });
  } else if (typeof window !== 'undefined') {
    window.location.reload();
  }
}

function dismissUpdate() {
  updateAvailable.value = false;
}

export function usePwa() {
  return {
    isOnline,
    isInstalled,
    canPromptInstall,
    showIosInstallHint,
    updateAvailable,
    promptInstall,
    applyUpdate,
    dismissUpdate,
  };
}
