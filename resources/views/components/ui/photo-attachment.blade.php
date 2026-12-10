@props([
    'label' => 'Attach Photos',
    'maxFiles' => 5,
    'maxMb' => 10,
    'error' => null,
    'id' => null,
])

@php
    $wireModel = $attributes->wire('model');
    $modelProp = $wireModel->value() ?: 'photos';
    $uid = $id ?? 'pa-'.trim(preg_replace('/[^a-zA-Z0-9_-]+/', '-', $modelProp), '-');
@endphp

<div class="w-full"
     wire:key="{{ $uid }}-root"
     x-data="tmsPhotoAttachment($wire, { modelProp: @js($modelProp), maxFiles: {{ (int) $maxFiles }}, maxMb: {{ (int) $maxMb }} })">

    <div wire:ignore wire:key="{{ $uid }}-body">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <label class="tms-label mb-0">
                {{ $label }}
                <span class="ml-1 font-normal normal-case tracking-normal text-charcoal-400">
                    (Optional &middot; <span x-text="items.length"></span>/{{ (int) $maxFiles }})
                </span>
            </label>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button"
                        @click="triggerFilePicker()"
                        :disabled="remainingSlots <= 0 || processing"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-canvas-border bg-canvas-paper px-3 py-1.5 text-xs font-semibold text-charcoal-800 transition hover:border-forest-500 hover:bg-sage-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-canvas dark:hover:border-forest-400 dark:hover:bg-forest-900/40">
                    <svg class="h-3.5 w-3.5 text-forest-600 dark:text-sage-200" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
                    </svg>
                    <span>Upload Photos</span>
                </button>

                <button type="button"
                        @click="openCamera()"
                        :disabled="remainingSlots <= 0 || processing"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-forest-600/30 bg-forest-600 px-3 py-1.5 text-xs font-semibold text-canvas-paper shadow-sm transition hover:bg-forest-700 disabled:cursor-not-allowed disabled:opacity-50 dark:border-forest-500/40 dark:bg-forest-500 dark:hover:bg-forest-600">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0zM18.75 10.5h.008v.008h-.008V10.5z" />
                    </svg>
                    <span>Take Photo</span>
                </button>
            </div>
        </div>

        <input type="file"
               x-ref="fileInput"
               multiple
               accept="image/jpeg,image/png,image/webp"
               @change="handleFileInputChange($event)"
               class="hidden">

        <input type="file"
               x-ref="mobileCameraInput"
               accept="image/jpeg,image/png,image/webp"
               capture="environment"
               @change="handleFileInputChange($event)"
               class="hidden">

        {{-- Drag & drop zone --}}
        <div @dragover.prevent="dragging = true"
             @dragleave.prevent="dragging = false"
             @drop.prevent="handleDrop($event)"
             :class="dragging
                ? 'border-forest-600 bg-sage-50/70 dark:border-forest-400 dark:bg-forest-900/30'
                : 'border-canvas-border bg-canvas/50 dark:border-charcoal-700 dark:bg-charcoal-800/40'"
             class="rounded-xl border-2 border-dashed p-4 text-center transition">
            <p class="text-xs text-charcoal-600 dark:text-charcoal-300">
                Drag and drop photographs here, or use <strong>Upload Photos</strong> / <strong>Take Photo</strong> above.
            </p>
            <p class="mt-1 text-[11px] text-charcoal-400 dark:text-charcoal-400">
                JPG, PNG, or WebP only &middot; Max {{ (int) $maxFiles }} photos &middot; Up to {{ (int) $maxMb }} MB each &middot; Auto-optimized to WebP
            </p>
            <p class="mt-1 text-[11px] text-gold-700 dark:text-gold-200">
                Avoid capturing identifiable patients or confidential medical records.
            </p>
        </div>

        {{-- Progress / processing indicator --}}
        <div x-show="processing || uploading" x-cloak class="mt-2.5 space-y-1">
            <div class="flex items-center justify-between text-[11px] font-medium text-forest-700 dark:text-sage-200">
                <span x-text="processing ? 'Optimizing photograph(s) to WebP...' : 'Uploading optimized photos...'"></span>
                <span x-show="uploading" x-text="uploadProgress + '%'"></span>
            </div>
            <div class="h-1.5 w-full overflow-hidden rounded-full bg-canvas-warm dark:bg-charcoal-800">
                <div class="h-full rounded-full bg-forest-600 transition-all duration-150 dark:bg-forest-400"
                     :style="'width: ' + (processing ? 45 : Math.max(10, uploadProgress)) + '%'"></div>
            </div>
        </div>

        {{-- Client validation error --}}
        <p x-show="errorMessage" x-cloak x-text="errorMessage" class="mt-2 text-xs text-terracotta-600 dark:text-terracotta-200"></p>

        {{-- Responsive Thumbnail Grid --}}
        <div x-show="items.length > 0" x-cloak class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-5">
            <template x-for="item in items" :key="item.id">
                <div class="group relative overflow-hidden rounded-xl border border-canvas-border bg-canvas-paper shadow-sm dark:border-charcoal-700 dark:bg-charcoal-900">
                    <button type="button"
                            @click="previewItem = item"
                            class="block w-full overflow-hidden bg-canvas-warm focus:outline-none dark:bg-charcoal-800">
                        <img :src="item.previewUrl" :alt="item.name" class="h-24 w-full object-cover transition duration-200 group-hover:scale-105">
                    </button>

                    <button type="button"
                            @click="removeItem(item.id)"
                            aria-label="Remove photo"
                            class="absolute right-1.5 top-1.5 flex h-6 w-6 items-center justify-center rounded-full bg-charcoal-950/75 text-canvas-paper transition hover:bg-terracotta-600">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>

                    <div class="flex items-center justify-between gap-1 px-2 py-1.5 text-[10px] text-charcoal-500 dark:text-charcoal-300">
                        <span class="truncate font-medium" x-text="item.name"></span>
                        <span class="shrink-0 font-mono text-forest-700 dark:text-sage-200" x-text="formatBytes(item.optimizedSize)"></span>
                    </div>
                </div>
            </template>
        </div>

        {{-- Camera Capture Modal --}}
        <template x-teleport="body">
            <div x-show="cameraOpen"
                 x-cloak
                 @keydown.escape.window="if (cameraOpen) closeCamera()"
                 @click.self="closeCamera()"
                 class="fixed inset-0 z-[90] flex items-center justify-center bg-charcoal-950/75 p-4 backdrop-blur-[2px]">
                <div class="w-full max-w-xl overflow-hidden rounded-2xl border border-canvas-border bg-canvas-paper shadow-2xl dark:border-charcoal-700 dark:bg-charcoal-900">
                    <div class="flex items-center justify-between border-b border-canvas-border px-5 py-3.5 dark:border-charcoal-700">
                        <div>
                            <h3 class="font-display text-base font-semibold text-charcoal-900 dark:text-canvas">Take Photo</h3>
                            <p class="text-[11px] text-charcoal-500 dark:text-charcoal-400">
                                Still photograph only &middot; <span x-text="items.length"></span>/{{ (int) $maxFiles }} attached
                            </p>
                        </div>
                        <button type="button"
                                @click="closeCamera()"
                                class="rounded-lg p-1.5 text-charcoal-500 hover:bg-canvas-warm dark:text-charcoal-300 dark:hover:bg-charcoal-800"
                                aria-label="Close camera">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <div class="space-y-4 p-5">
                        {{-- Camera selector when multiple cameras exist --}}
                        <div x-show="cameras.length > 1 && !capturedDataUrl" class="flex flex-wrap items-center gap-1.5">
                            <span class="tms-label mb-0 mr-1 shrink-0">Camera:</span>
                            <template x-for="cam in cameras" :key="cam.deviceId">
                                <button type="button"
                                        @click="switchCamera(cam.deviceId)"
                                        :class="selectedDeviceId === cam.deviceId
                                            ? 'border-forest-600 bg-forest-600 text-canvas-paper dark:border-forest-500 dark:bg-forest-500'
                                            : 'border-canvas-border bg-canvas-warm text-charcoal-700 hover:border-forest-400 dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-canvas'"
                                        class="rounded-md border px-2.5 py-1 text-[11px] font-medium transition"
                                        x-text="cam.label"></button>
                            </template>
                        </div>

                        {{-- Camera error & fallback --}}
                        <div x-show="cameraError" x-cloak class="rounded-xl border border-terracotta-200 bg-terracotta-50 p-4 text-xs text-terracotta-700 dark:border-terracotta-700/50 dark:bg-terracotta-700/20 dark:text-terracotta-200">
                            <p x-text="cameraError"></p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <button type="button"
                                        @click="closeCamera(); triggerFilePicker()"
                                        class="rounded-lg bg-forest-600 px-3 py-1.5 font-semibold text-canvas-paper hover:bg-forest-700">
                                    Upload Photos
                                </button>
                                <button type="button"
                                        @click="closeCamera(); triggerMobileCameraFallback()"
                                        class="rounded-lg border border-canvas-border bg-canvas-paper px-3 py-1.5 font-semibold text-charcoal-800 hover:bg-canvas-warm dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-canvas">
                                    Use Device Camera App
                                </button>
                            </div>
                        </div>

                        {{-- Live Preview or Captured Still --}}
                        <div x-show="!cameraError" class="relative overflow-hidden rounded-xl border border-canvas-border bg-charcoal-950 dark:border-charcoal-700">
                            <div x-show="cameraLoading" class="flex h-64 items-center justify-center text-xs text-canvas-warm">
                                Starting camera preview...
                            </div>
                            <video x-ref="cameraVideo"
                                   x-show="!cameraLoading && !capturedDataUrl"
                                   autoplay
                                   playsinline
                                   muted
                                   class="max-h-[55vh] w-full object-contain"></video>
                            <img x-show="capturedDataUrl"
                                 :src="capturedDataUrl"
                                 alt="Captured photograph preview"
                                 class="max-h-[55vh] w-full object-contain">
                        </div>

                        <p class="text-[11px] text-gold-700 dark:text-gold-200">
                            Reminder: Do not photograph identifiable patients or confidential medical records.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-canvas-border bg-canvas-warm/40 px-5 py-3 dark:border-charcoal-700 dark:bg-charcoal-800/40">
                        <button type="button"
                                @click="closeCamera()"
                                class="rounded-lg border border-canvas-border bg-canvas-paper px-3.5 py-2 text-xs font-semibold text-charcoal-700 hover:bg-canvas-warm dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-canvas">
                            Close
                        </button>

                        <template x-if="!cameraError && !capturedDataUrl">
                            <button type="button"
                                    @click="captureFrame()"
                                    :disabled="cameraLoading || !stream"
                                    class="rounded-lg bg-forest-600 px-4 py-2 text-xs font-semibold text-canvas-paper shadow-sm hover:bg-forest-700 disabled:opacity-50 dark:bg-forest-500">
                                Capture Photo
                            </button>
                        </template>

                        <template x-if="capturedDataUrl">
                            <div class="flex items-center gap-2">
                                <button type="button"
                                        @click="retakePhoto()"
                                        class="rounded-lg border border-canvas-border bg-canvas-paper px-3.5 py-2 text-xs font-semibold text-charcoal-700 hover:bg-canvas-warm dark:border-charcoal-700 dark:bg-charcoal-800 dark:text-canvas">
                                    Retake
                                </button>
                                <button type="button"
                                        @click="useCapturedPhoto()"
                                        :disabled="processing || uploading"
                                        class="rounded-lg bg-forest-600 px-4 py-2 text-xs font-semibold text-canvas-paper shadow-sm hover:bg-forest-700 disabled:opacity-50 dark:bg-forest-500">
                                    Use Photo
                                </button>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </template>

        {{-- Thumbnail Preview Modal --}}
        <template x-teleport="body">
            <div x-show="previewItem"
                 x-cloak
                 @click.self="previewItem = null"
                 @keydown.escape.window="if (previewItem) previewItem = null"
                 class="fixed inset-0 z-[95] flex items-center justify-center bg-charcoal-950/80 p-4 backdrop-blur-sm">
                <div class="relative max-h-[90vh] max-w-3xl overflow-hidden rounded-2xl border border-charcoal-700 bg-charcoal-900 p-2 shadow-2xl">
                    <div class="flex items-center justify-between gap-3 px-3 py-2 text-xs text-canvas">
                        <span class="truncate font-medium" x-text="previewItem?.name + ' (' + formatBytes(previewItem?.optimizedSize || 0) + ')'"></span>
                        <button type="button" @click="previewItem = null" class="rounded-md bg-charcoal-800 px-2.5 py-1 font-semibold hover:bg-charcoal-700">Close</button>
                    </div>
                    <img :src="previewItem?.previewUrl" :alt="previewItem?.name" class="max-h-[78vh] w-auto rounded-xl object-contain">
                </div>
            </div>
        </template>
    </div>

    @if($error)
        <p class="mt-1.5 text-xs text-terracotta-600 dark:text-terracotta-200">{{ $error }}</p>
    @endif
</div>
