<template>
  <Teleport to="body">
    <div
      v-if="isOpen"
      role="dialog"
      aria-modal="true"
      aria-label="Scan Barcode Kamera"
      class="fixed inset-0 z-[70] bg-black flex flex-col"
    >
      <div class="px-4 py-3 pt-safe bg-black/80 text-white flex items-center justify-between gap-3 z-10">
        <div class="min-w-0">
          <h3 class="text-sm font-bold leading-tight">
            Scan Barcode / QR
          </h3>
          <p class="text-[11px] text-gray-300 truncate">
            Arahkan kamera ke barcode produk atau serial number
          </p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
          <button
            v-if="torchSupported"
            type="button"
            class="min-w-[42px] min-h-[42px] rounded-xl flex items-center justify-center transition-colors cursor-pointer"
            :class="torchEnabled ? 'bg-amber-400 text-gray-900' : 'bg-white/15 text-white hover:bg-white/25'"
            aria-label="Toggle Senter"
            @click="toggleTorch"
          >
            <svg
              class="w-5 h-5"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M13 10V3L4 14h7v7l9-11h-7z"
              />
            </svg>
          </button>

          <button
            type="button"
            class="min-w-[42px] min-h-[42px] rounded-xl bg-white/15 text-white hover:bg-white/25 flex items-center justify-center cursor-pointer"
            aria-label="Tutup kamera"
            @click="closeCamera"
          >
            <svg
              class="w-5 h-5"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                stroke-linecap="round"
                stroke-linejoin="round"
                stroke-width="2"
                d="M6 18L18 6M6 6l12 12"
              />
            </svg>
          </button>
        </div>
      </div>

      <div class="relative flex-1 bg-black flex items-center justify-center overflow-hidden">
        <video
          ref="videoRef"
          autoplay
          playsinline
          muted
          class="w-full h-full object-cover"
        />

        <!-- Aiming frame overlay -->
        <div
          v-if="!errorMessage"
          class="pointer-events-none absolute inset-0 flex items-center justify-center p-8"
        >
          <div class="w-full max-w-xs aspect-[4/3] rounded-2xl border-2 border-emerald-400 shadow-[0_0_0_9999px_rgba(0,0,0,0.45)] relative">
            <div class="absolute inset-x-4 top-1/2 h-0.5 bg-emerald-400/90 animate-pulse" />
          </div>
        </div>

        <div
          v-if="starting"
          class="absolute inset-0 bg-black/75 flex flex-col items-center justify-center text-white text-xs gap-2 p-6 text-center"
        >
          <span class="w-6 h-6 border-2 border-white/30 border-t-white rounded-full animate-spin" />
          <span>Menyiapkan kamera...</span>
        </div>

        <div
          v-if="errorMessage"
          class="absolute inset-0 bg-gray-950/95 flex flex-col items-center justify-center text-center p-6 space-y-3"
        >
          <p class="text-sm font-semibold text-rose-400">
            Kamera Tidak Dapat Dibuka
          </p>
          <p class="text-xs text-gray-300 max-w-sm leading-relaxed">
            {{ errorMessage }}
          </p>
          <button
            type="button"
            class="min-h-[44px] px-5 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold cursor-pointer"
            @click="closeCamera"
          >
            Kembali ke Input Manual
          </button>
        </div>
      </div>

      <div class="px-4 py-3 pb-safe bg-black/85 text-center text-xs text-gray-300">
        <span v-if="lastCode">
          Terbaca: <strong class="font-mono text-emerald-400">{{ lastCode }}</strong>
        </span>
        <span v-else>
          Pastikan pencahayaan cukup dan barcode berada di dalam bingkai hijau.
        </span>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useEscapeKey } from '@/shared/composables/useEscapeKey';

const props = defineProps({
  isOpen: { type: Boolean, default: false },
  continuous: { type: Boolean, default: false },
});

const emit = defineEmits(['close', 'detected']);

const videoRef = ref(null);
const starting = ref(false);
const errorMessage = ref('');
const lastCode = ref('');
const torchSupported = ref(false);
const torchEnabled = ref(false);

let mediaStream = null;
let rafId = null;
let detector = null;
let lastDetectAt = 0;

useEscapeKey(() => props.isOpen, closeCamera);

const SUPPORTED_FORMATS = [
  'ean_13',
  'ean_8',
  'code_128',
  'code_39',
  'code_93',
  'upc_a',
  'upc_e',
  'itf',
  'qr_code',
];

async function createDetector() {
  if (typeof window !== 'undefined' && 'BarcodeDetector' in window) {
    return new window.BarcodeDetector({ formats: SUPPORTED_FORMATS });
  }
  const { BarcodeDetector: PonyfillDetector } = await import('barcode-detector/ponyfill');
  return new PonyfillDetector({ formats: SUPPORTED_FORMATS });
}

function stopCamera() {
  if (rafId) {
    cancelAnimationFrame(rafId);
    rafId = null;
  }
  if (mediaStream) {
    mediaStream.getTracks().forEach((track) => track.stop());
    mediaStream = null;
  }
  torchSupported.value = false;
  torchEnabled.value = false;
}

function closeCamera() {
  stopCamera();
  emit('close');
}

async function toggleTorch() {
  if (!mediaStream || !torchSupported.value) return;
  const videoTrack = mediaStream.getVideoTracks()[0];
  if (!videoTrack) return;
  const next = !torchEnabled.value;
  try {
    await videoTrack.applyConstraints({ advanced: [{ torch: next }] });
    torchEnabled.value = next;
  } catch {
    // Hardware torch not toggleable
  }
}

async function scanLoop() {
  if (!props.isOpen || !videoRef.value || !detector) return;

  const video = videoRef.value;
  if (video.readyState >= 2) {
    try {
      const results = await detector.detect(video);
      if (results && results.length > 0) {
        const raw = String(results[0].rawValue || '').trim();
        const now = Date.now();
        if (raw && (raw !== lastCode.value || now - lastDetectAt > 1500)) {
          lastCode.value = raw;
          lastDetectAt = now;
          if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
            navigator.vibrate(60);
          }
          emit('detected', raw);
          if (!props.continuous) {
            closeCamera();
            return;
          }
        }
      }
    } catch {
      // Ignore single-frame decode errors
    }
  }

  rafId = requestAnimationFrame(scanLoop);
}

async function startCamera() {
  starting.value = true;
  errorMessage.value = '';
  lastCode.value = '';

  if (typeof navigator === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
    starting.value = false;
    errorMessage.value = 'Browser atau koneksi ini tidak mendukung akses kamera. Pastikan aplikasi dibuka lewat HTTPS.';
    return;
  }

  try {
    detector = await createDetector();
    mediaStream = await navigator.mediaDevices.getUserMedia({
      video: {
        facingMode: { ideal: 'environment' },
        width: { ideal: 1280 },
        height: { ideal: 720 },
      },
      audio: false,
    });

    await nextTick();
    if (!videoRef.value) {
      stopCamera();
      return;
    }

    videoRef.value.srcObject = mediaStream;
    await videoRef.value.play();

    const videoTrack = mediaStream.getVideoTracks()[0];
    const caps = videoTrack?.getCapabilities?.();
    torchSupported.value = Boolean(caps?.torch);

    starting.value = false;
    rafId = requestAnimationFrame(scanLoop);
  } catch (err) {
    stopCamera();
    starting.value = false;
    if (err?.name === 'NotAllowedError') {
      errorMessage.value = 'Izin kamera ditolak. Aktifkan izin kamera pada pengaturan browser untuk memindai barcode.';
    } else if (err?.name === 'NotFoundError') {
      errorMessage.value = 'Kamera tidak ditemukan pada perangkat ini.';
    } else {
      errorMessage.value = err?.message || 'Gagal mengaktifkan kamera perangkat.';
    }
  }
}

watch(
  () => props.isOpen,
  (open) => {
    if (open) {
      startCamera();
    } else {
      stopCamera();
    }
  }
);

onBeforeUnmount(() => {
  stopCamera();
});
</script>
