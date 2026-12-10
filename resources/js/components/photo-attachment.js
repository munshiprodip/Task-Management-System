import { formatFileSize, isSupportedPhotoFile, optimizePhotoClient } from '../lib/photo-optimizer';

export function registerPhotoAttachment(Alpine) {
    Alpine.data('tmsPhotoAttachment', ($wire, config = {}) => ({
        modelProp: config.modelProp || 'photos',
        maxFiles: Number(config.maxFiles || 5),
        maxMb: Number(config.maxMb || 10),
        items: [],
        dragging: false,
        processing: false,
        uploading: false,
        uploadProgress: 0,
        errorMessage: '',

        // Preview modal
        previewItem: null,

        // Camera modal state
        cameraOpen: false,
        cameraLoading: false,
        cameraError: '',
        cameras: [],
        selectedDeviceId: '',
        stream: null,
        capturedDataUrl: null,
        capturedBlob: null,
        _onResetEvent: null,

        init() {
            this._onResetEvent = (e) => {
                const targetProp = e.detail?.prop || 'photos';
                if (targetProp === this.modelProp) {
                    this.clearAllLocal();
                }
            };
            window.addEventListener('tms-photos-reset', this._onResetEvent);
        },

        destroy() {
            this.stopCameraTracks();
            this.revokeAllPreviews();
            if (this._onResetEvent) {
                window.removeEventListener('tms-photos-reset', this._onResetEvent);
            }
        },

        get remainingSlots() {
            return Math.max(0, this.maxFiles - this.items.length);
        },

        formatBytes(bytes) {
            return formatFileSize(bytes);
        },

        revokeAllPreviews() {
            for (const item of this.items) {
                if (item.previewUrl) {
                    URL.revokeObjectURL(item.previewUrl);
                }
            }
            if (this.capturedDataUrl && this.capturedDataUrl.startsWith('blob:')) {
                URL.revokeObjectURL(this.capturedDataUrl);
            }
        },

        clearAllLocal() {
            this.revokeAllPreviews();
            this.items = [];
            this.errorMessage = '';
            this.previewItem = null;
            this.uploadProgress = 0;
        },

        triggerFilePicker() {
            if (this.remainingSlots <= 0) {
                this.errorMessage = `Maximum ${this.maxFiles} photos allowed.`;
                return;
            }
            this.$refs.fileInput?.click();
        },

        triggerMobileCameraFallback() {
            if (this.remainingSlots <= 0) {
                this.errorMessage = `Maximum ${this.maxFiles} photos allowed.`;
                return;
            }
            this.$refs.mobileCameraInput?.click();
        },

        async handleFileInputChange(e) {
            const files = Array.from(e.target.files || []);
            e.target.value = '';
            if (files.length > 0) {
                await this.addFiles(files);
            }
        },

        async handleDrop(e) {
            this.dragging = false;
            const files = Array.from(e.dataTransfer?.files || []);
            if (files.length > 0) {
                await this.addFiles(files);
            }
        },

        async addFiles(files) {
            this.errorMessage = '';
            const maxBytes = this.maxMb * 1024 * 1024;
            const accepted = [];

            for (const file of files) {
                if (!isSupportedPhotoFile(file)) {
                    this.errorMessage = `"${file.name}" is not supported. Only JPG, PNG, and WebP photographs are allowed.`;
                    continue;
                }
                if (file.size > maxBytes) {
                    this.errorMessage = `"${file.name}" exceeds the ${this.maxMb} MB maximum file size.`;
                    continue;
                }
                if (this.items.length + accepted.length >= this.maxFiles) {
                    this.errorMessage = `Maximum ${this.maxFiles} photos can be attached.`;
                    break;
                }
                accepted.push(file);
            }

            if (accepted.length === 0) return;

            this.processing = true;
            try {
                for (const file of accepted) {
                    const result = await optimizePhotoClient(file);
                    this.items.push({
                        id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
                        file: result.file,
                        previewUrl: result.previewUrl,
                        name: result.file.name,
                        originalSize: result.originalSize,
                        optimizedSize: result.optimizedSize,
                    });
                }
                await this.syncToLivewire();
            } finally {
                this.processing = false;
            }
        },

        async removeItem(id) {
            const idx = this.items.findIndex((i) => i.id === id);
            if (idx === -1) return;

            const [removed] = this.items.splice(idx, 1);
            if (removed?.previewUrl) {
                URL.revokeObjectURL(removed.previewUrl);
            }
            if (this.previewItem?.id === id) {
                this.previewItem = null;
            }
            this.errorMessage = '';
            await this.syncToLivewire();
        },

        syncToLivewire() {
            if (!$wire) return Promise.resolve();

            if (this.items.length === 0) {
                this.uploading = false;
                this.uploadProgress = 0;
                return $wire.set(this.modelProp, [], false);
            }

            this.uploading = true;
            this.uploadProgress = 0;
            const files = this.items.map((i) => i.file);

            return new Promise((resolve) => {
                $wire.uploadMultiple(
                    this.modelProp,
                    files,
                    () => {
                        this.uploading = false;
                        this.uploadProgress = 100;
                        resolve(true);
                    },
                    () => {
                        this.uploading = false;
                        this.errorMessage = 'Failed to upload photos to the server. Please try again.';
                        resolve(false);
                    },
                    (event) => {
                        this.uploadProgress = event.detail?.progress ?? 0;
                    }
                );
            });
        },

        // ── Camera Capture (CR-02 & CR-08) ───────────────────────────────

        async openCamera() {
            if (this.remainingSlots <= 0) {
                this.errorMessage = `Maximum ${this.maxFiles} photos allowed.`;
                return;
            }

            this.cameraError = '';
            this.capturedBlob = null;
            this.clearCapturedPreview();
            this.cameraOpen = true;

            if (!window.isSecureContext && !['localhost', '127.0.0.1'].includes(window.location.hostname)) {
                this.cameraError = 'Camera capture requires a secure HTTPS connection. Please use Upload Photos instead.';
                return;
            }

            if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
                this.cameraError = 'Your browser does not support live camera capture. Use Upload Photos or your device camera picker.';
                return;
            }

            await this.startCameraStream();
        },

        async startCameraStream(deviceId = null) {
            this.stopCameraTracks();
            this.cameraLoading = true;
            this.cameraError = '';

            const videoConstraints = deviceId
                ? { deviceId: { exact: deviceId }, width: { ideal: 1600 }, height: { ideal: 1200 } }
                : { facingMode: { ideal: 'environment' }, width: { ideal: 1600 }, height: { ideal: 1200 } };

            try {
                // Never request microphone (audio: false)
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: videoConstraints,
                    audio: false,
                });

                if (!this.cameraOpen) {
                    stream.getTracks().forEach((t) => t.stop());
                    return;
                }

                this.stream = stream;
                const [videoTrack] = stream.getVideoTracks();
                if (videoTrack) {
                    const settings = videoTrack.getSettings?.() || {};
                    if (settings.deviceId) {
                        this.selectedDeviceId = settings.deviceId;
                    }
                    videoTrack.onended = () => {
                        if (this.cameraOpen && !this.capturedBlob) {
                            this.cameraError = 'Camera was disconnected during use.';
                            this.stopCameraTracks();
                        }
                    };
                }

                await this.$nextTick();
                if (this.$refs.cameraVideo) {
                    this.$refs.cameraVideo.srcObject = stream;
                    await this.$refs.cameraVideo.play().catch(() => {});
                }

                await this.refreshCameraList();
            } catch (err) {
                this.cameraError = this.mapCameraError(err);
            } finally {
                this.cameraLoading = false;
            }
        },

        async refreshCameraList() {
            if (!navigator.mediaDevices?.enumerateDevices) return;
            try {
                const devices = await navigator.mediaDevices.enumerateDevices();
                this.cameras = devices
                    .filter((d) => d.kind === 'videoinput')
                    .map((d, idx) => ({
                        deviceId: d.deviceId,
                        label: d.label || `Camera ${idx + 1}`,
                    }));
            } catch {
                this.cameras = [];
            }
        },

        async switchCamera(deviceId) {
            this.selectedDeviceId = deviceId;
            this.capturedBlob = null;
            this.clearCapturedPreview();
            await this.startCameraStream(deviceId);
        },

        captureFrame() {
            const video = this.$refs.cameraVideo;
            if (!video || !this.stream || video.readyState < 2) return;

            const w = video.videoWidth || 1280;
            const h = video.videoHeight || 720;
            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d');
            if (!ctx) return;

            ctx.drawImage(video, 0, 0, w, h);

            canvas.toBlob(
                (blob) => {
                    canvas.width = 0;
                    canvas.height = 0;
                    if (!blob) {
                        this.cameraError = 'Failed to capture photograph from camera.';
                        return;
                    }
                    this.clearCapturedPreview();
                    this.capturedBlob = blob;
                    this.capturedDataUrl = URL.createObjectURL(blob);
                },
                'image/webp',
                0.88
            );
        },

        retakePhoto() {
            this.capturedBlob = null;
            this.clearCapturedPreview();
            if (!this.stream) {
                this.startCameraStream(this.selectedDeviceId || null);
            }
        },

        async useCapturedPhoto() {
            if (!this.capturedBlob) return;
            const ext = this.capturedBlob.type === 'image/webp' ? 'webp' : 'jpg';
            const filename = `camera-${new Date().toISOString().replace(/[:.]/g, '-')}.${ext}`;
            const file = new File([this.capturedBlob], filename, {
                type: this.capturedBlob.type || 'image/webp',
                lastModified: Date.now(),
            });

            this.capturedBlob = null;
            this.clearCapturedPreview();
            await this.addFiles([file]);

            if (this.remainingSlots <= 0) {
                this.closeCamera();
            }
        },

        clearCapturedPreview() {
            if (this.capturedDataUrl && this.capturedDataUrl.startsWith('blob:')) {
                URL.revokeObjectURL(this.capturedDataUrl);
            }
            this.capturedDataUrl = null;
        },

        stopCameraTracks() {
            if (this.stream) {
                this.stream.getTracks().forEach((track) => {
                    try {
                        track.stop();
                    } catch {
                        // Ignore
                    }
                });
                this.stream = null;
            }
            if (this.$refs.cameraVideo) {
                this.$refs.cameraVideo.srcObject = null;
            }
        },

        closeCamera() {
            this.cameraOpen = false;
            this.capturedBlob = null;
            this.cameraError = '';
            this.clearCapturedPreview();
            this.stopCameraTracks();
        },

        mapCameraError(err) {
            const name = err?.name || '';
            if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
                return 'Camera permission was denied. Allow camera access in your browser settings or use Upload Photos.';
            }
            if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
                return 'No camera was detected on this device. Use Upload Photos instead.';
            }
            if (name === 'NotReadableError' || name === 'TrackStartError') {
                return 'The camera is currently in use by another application. Close the other app or use Upload Photos.';
            }
            if (name === 'OverconstrainedError') {
                return 'Selected camera could not be opened with the requested settings.';
            }
            return 'Unable to access the camera. Please use Upload Photos instead.';
        },
    }));
}
