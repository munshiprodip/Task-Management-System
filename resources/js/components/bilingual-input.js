import {
    commitBanglaSuggestion,
    ensurePhoneticReady,
    getBanglaSuggestions,
} from '../lib/phonetic/avro-engine';
import {
    extractWordAtCaret,
    getCaretCoordinates,
    replaceTextRange,
} from './bangla-phonetic';

const STORAGE_KEY = 'tms_typing_mode';
const MODE_EVENT = 'tms-typing-mode-changed';

function getStoredMode() {
    try {
        return localStorage.getItem(STORAGE_KEY) === 'bn' ? 'bn' : 'en';
    } catch {
        return 'en';
    }
}

function setStoredMode(mode) {
    try {
        localStorage.setItem(STORAGE_KEY, mode);
    } catch {
        // Ignore storage errors
    }
}

export function registerBilingualInput(Alpine) {
    Alpine.data('tmsBilingualInput', () => ({
        mode: getStoredMode(),
        open: false,
        candidates: [],
        highlighted: 0,
        activeToken: null,
        dismissedSignature: null,
        isComposing: false,
        engineError: false,
        popupStyle: '',
        _requestId: 0,
        _onModeEvent: null,
        _onReposition: null,

        init() {
            this._onModeEvent = (e) => {
                const nextMode = e.detail?.mode === 'bn' ? 'bn' : 'en';
                if (this.mode !== nextMode) {
                    this.mode = nextMode;
                    if (this.mode === 'en') {
                        this.closePopup();
                    }
                }
            };
            window.addEventListener(MODE_EVENT, this._onModeEvent);

            this._onReposition = () => {
                if (this.open) {
                    this.positionPopup();
                }
            };
            window.addEventListener('resize', this._onReposition, { passive: true });
            window.addEventListener('scroll', this._onReposition, { passive: true, capture: true });

            if (this.mode === 'bn') {
                ensurePhoneticReady().catch(() => {
                    this.engineError = true;
                });
            }
        },

        destroy() {
            if (this._onModeEvent) {
                window.removeEventListener(MODE_EVENT, this._onModeEvent);
            }
            if (this._onReposition) {
                window.removeEventListener('resize', this._onReposition);
                window.removeEventListener('scroll', this._onReposition, true);
            }
        },

        setMode(nextMode, focusField = true) {
            const normalized = nextMode === 'bn' ? 'bn' : 'en';
            this.mode = normalized;
            setStoredMode(normalized);
            window.dispatchEvent(new CustomEvent(MODE_EVENT, { detail: { mode: normalized } }));

            if (normalized === 'bn') {
                ensurePhoneticReady()
                    .then(() => {
                        this.engineError = false;
                        if (focusField && this.$refs.field) {
                            this.$refs.field.focus();
                            this.refreshSuggestions();
                        }
                    })
                    .catch(() => {
                        this.engineError = true;
                    });
            } else {
                this.closePopup();
                if (focusField && this.$refs.field) {
                    this.$refs.field.focus();
                }
            }
        },

        toggleMode() {
            this.setMode(this.mode === 'bn' ? 'en' : 'bn', true);
        },

        handleCompositionStart() {
            this.isComposing = true;
            this.closePopup();
        },

        handleCompositionEnd() {
            this.isComposing = false;
            this.refreshSuggestions();
        },

        handleInput() {
            this.dismissedSignature = null;
            this.refreshSuggestions();
        },

        handleClickOrKeyup(e) {
            if (!this.open) return;
            if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e?.key)) {
                this.refreshSuggestions();
            }
        },

        handleBlur() {
            setTimeout(() => {
                const popup = this.$refs.popup;
                if (popup && popup.contains(document.activeElement)) {
                    return;
                }
                this.closePopup();
            }, 140);
        },

        handleKeydown(e) {
            // Ctrl + Shift + B toggles Bangla/English mode inside supported fields
            if ((e.ctrlKey || e.metaKey) && e.shiftKey && !e.altKey && e.key.toLowerCase() === 'b') {
                e.preventDefault();
                e.stopPropagation();
                this.toggleMode();
                return;
            }

            if (this.mode !== 'bn' || this.isComposing || !this.open || this.candidates.length === 0) {
                return;
            }

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                this.highlighted = (this.highlighted + 1) % this.candidates.length;
                return;
            }

            if (e.key === 'ArrowUp') {
                e.preventDefault();
                this.highlighted = (this.highlighted - 1 + this.candidates.length) % this.candidates.length;
                return;
            }

            if (e.key === 'Enter') {
                e.preventDefault();
                e.stopPropagation();
                this.acceptCandidate(this.highlighted, false);
                return;
            }

            if (e.key === ' ') {
                e.preventDefault();
                this.acceptCandidate(this.highlighted, true);
                return;
            }

            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                if (this.activeToken) {
                    this.dismissedSignature = `${this.activeToken.start}:${this.activeToken.word}`;
                }
                this.closePopup();
            }
        },

        async refreshSuggestions() {
            const el = this.$refs.field;
            if (!el || this.mode !== 'bn' || this.isComposing || el.disabled || el.readOnly) {
                this.closePopup();
                return;
            }

            const token = extractWordAtCaret(el.value, el.selectionStart, el.selectionEnd);
            if (!token) {
                this.closePopup();
                return;
            }

            const sig = `${token.start}:${token.word}`;
            if (this.dismissedSignature === sig) {
                return;
            }

            const reqId = ++this._requestId;
            try {
                const list = await getBanglaSuggestions(token.word, 7);
                if (reqId !== this._requestId || this.mode !== 'bn' || document.activeElement !== el) {
                    return;
                }

                this.activeToken = token;
                this.candidates = list;
                this.highlighted = 0;
                this.open = list.length > 0;

                if (this.open) {
                    this.$nextTick(() => this.positionPopup());
                }
            } catch {
                this.engineError = true;
                this.closePopup();
            }
        },

        acceptCandidate(index, appendSpace = false) {
            const el = this.$refs.field;
            const candidate = this.candidates[index];
            const token = this.activeToken;

            if (!el || !candidate || !token) {
                this.closePopup();
                return;
            }

            commitBanglaSuggestion(token.word, candidate);
            replaceTextRange(el, candidate, token.start, token.end, appendSpace);
            this.closePopup();
            el.focus();
        },

        closePopup() {
            this.open = false;
            this.candidates = [];
            this.highlighted = 0;
            this.activeToken = null;
        },

        positionPopup() {
            const el = this.$refs.field;
            if (!el || !this.open) return;

            const coords = getCaretCoordinates(el, this.activeToken?.end ?? el.selectionStart);
            const popupWidth = 240;
            const popupHeight = Math.min(280, this.candidates.length * 38 + 24);
            const margin = 8;

            let left = coords.left;
            if (left + popupWidth > window.innerWidth - margin) {
                left = Math.max(margin, window.innerWidth - popupWidth - margin);
            }
            left = Math.max(margin, left);

            let top = coords.top + coords.lineHeight + 6;
            if (top + popupHeight > window.innerHeight - margin) {
                const aboveTop = coords.top - popupHeight - 6;
                top = aboveTop >= margin ? aboveTop : Math.max(margin, window.innerHeight - popupHeight - margin);
            }

            this.popupStyle = `top: ${Math.round(top)}px; left: ${Math.round(left)}px; min-width: 210px; max-width: min(290px, calc(100vw - 16px));`;
        },
    }));
}
