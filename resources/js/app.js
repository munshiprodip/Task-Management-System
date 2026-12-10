import './bootstrap';
import { registerBilingualInput } from './components/bilingual-input';
import { registerPhotoAttachment } from './components/photo-attachment';

function registerTmsAlpineComponents() {
    if (!window.Alpine || window.__tmsAlpineRegistered) {
        return;
    }
    window.__tmsAlpineRegistered = true;

    registerBilingualInput(window.Alpine);
    registerPhotoAttachment(window.Alpine);

    window.Alpine.data('tmsSearchableSelect', ($wire) => ({
        open: false,
        search: '',
        highlighted: 0,
        value: '',
        options: [],
        placeholder: 'Select an option...',
        disabled: false,
        model: null,
        isLive: false,
        panelStyle: '',

        _observer: null,

        readMeta() {
            const meta = this.$refs.optionsMeta || this.$el;
            this.disabled = meta.dataset.disabled === '1';
            try {
                this.options = JSON.parse(meta.dataset.options || '[]');
            } catch (e) {
                this.options = [];
            }
        },

        init() {
            const el = this.$el;
            this.placeholder = el.dataset.placeholder || 'Select an option...';
            this.model = el.dataset.model || null;
            this.isLive = el.dataset.live === '1';
            this.readMeta();

            if (this.$refs.optionsMeta && typeof MutationObserver !== 'undefined') {
                this._observer = new MutationObserver(() => this.readMeta());
                this._observer.observe(this.$refs.optionsMeta, { attributes: true, attributeFilter: ['data-options', 'data-disabled'] });
            }

            if (this.model && $wire) {
                const initial = $wire.get(this.model);
                this.value = initial === null || initial === undefined ? '' : String(initial);
                $wire.$watch(this.model, (newVal) => {
                    this.value = newVal === null || newVal === undefined ? '' : String(newVal);
                });
            }
        },

        destroy() {
            if (this._observer) {
                this._observer.disconnect();
                this._observer = null;
            }
        },

        get selectedOption() {
            const valStr = this.value === null || this.value === undefined ? '' : String(this.value);
            return this.options.find((o) => o.value === valStr) || null;
        },

        get filteredOptions() {
            const q = this.search.trim().toLowerCase();
            if (!q) return this.options;
            return this.options.filter(
                (o) =>
                    o.label.toLowerCase().includes(q) ||
                    (o.meta && o.meta.toLowerCase().includes(q))
            );
        },

        toggle() {
            if (this.disabled) return;
            this.open ? this.close() : this.openDropdown();
        },

        openDropdown() {
            this.positionPanel();
            this.open = true;
            this.search = '';
            this.highlighted = 0;
            this.$nextTick(() => {
                this.positionPanel();
                if (this.$refs.searchInput) this.$refs.searchInput.focus({ preventScroll: true });
            });
        },

        close() {
            this.open = false;
            this.search = '';
        },

        select(opt) {
            this.value = opt.value;
            if (this.model && $wire) {
                $wire.set(this.model, opt.value === '' ? null : opt.value, this.isLive);
            }
            this.close();
            this.$nextTick(() => this.$refs.trigger && this.$refs.trigger.focus({ preventScroll: true }));
        },

        clear() {
            this.value = '';
            if (this.model && $wire) {
                $wire.set(this.model, '', this.isLive);
            }
            this.close();
        },

        moveDown() {
            if (!this.open) {
                this.openDropdown();
                return;
            }
            if (this.highlighted < this.filteredOptions.length - 1) {
                this.highlighted++;
            }
        },

        moveUp() {
            if (this.highlighted > 0) {
                this.highlighted--;
            }
        },

        selectHighlighted() {
            const list = this.filteredOptions;
            if (this.open && list.length > 0 && list[this.highlighted]) {
                this.select(list[this.highlighted]);
            }
        },

        positionPanel() {
            if (!this.$refs.trigger) return;
            const rect = this.$refs.trigger.getBoundingClientRect();
            const spaceBelow = window.innerHeight - rect.bottom;
            const openUp = spaceBelow < 240 && rect.top > spaceBelow;
            const top = openUp ? Math.max(8, rect.top - 248) : rect.bottom + 4;
            const left = Math.max(8, Math.min(rect.left, window.innerWidth - rect.width - 8));
            this.panelStyle = `position:fixed;top:${top}px;left:${left}px;width:${rect.width}px;z-index:90;`;
        },
    }));

    window.Alpine.data('tmsSearchableMultiSelect', ($wire) => ({
        open: false,
        search: '',
        highlighted: 0,
        values: [],
        options: [],
        placeholder: 'Select options...',
        disabled: false,
        model: null,
        isLive: false,
        panelStyle: '',

        _observer: null,

        readMeta() {
            const meta = this.$refs.optionsMeta || this.$el;
            this.disabled = meta.dataset.disabled === '1';
            try {
                this.options = JSON.parse(meta.dataset.options || '[]');
            } catch (e) {
                this.options = [];
            }
        },

        init() {
            const el = this.$el;
            this.placeholder = el.dataset.placeholder || 'Select options...';
            this.model = el.dataset.model || null;
            this.isLive = el.dataset.live === '1';
            this.readMeta();

            if (this.$refs.optionsMeta && typeof MutationObserver !== 'undefined') {
                this._observer = new MutationObserver(() => this.readMeta());
                this._observer.observe(this.$refs.optionsMeta, { attributes: true, attributeFilter: ['data-options', 'data-disabled'] });
            }

            if (this.model && $wire) {
                const initial = $wire.get(this.model);
                this.values = Array.isArray(initial) ? [...initial] : [];
                $wire.$watch(this.model, (newVal) => {
                    this.values = Array.isArray(newVal) ? [...newVal] : [];
                });
            }
        },

        destroy() {
            if (this._observer) {
                this._observer.disconnect();
                this._observer = null;
            }
        },

        get selectedValues() {
            return Array.isArray(this.values) ? this.values.map((v) => String(v)) : [];
        },

        get selectedOptions() {
            const set = new Set(this.selectedValues);
            return this.options.filter((o) => set.has(o.value));
        },

        get filteredOptions() {
            const q = this.search.trim().toLowerCase();
            if (!q) return this.options;
            return this.options.filter(
                (o) =>
                    o.label.toLowerCase().includes(q) ||
                    (o.meta && o.meta.toLowerCase().includes(q))
            );
        },

        isSelected(val) {
            return this.selectedValues.includes(String(val));
        },

        toggle() {
            if (this.disabled) return;
            this.open ? this.close() : this.openDropdown();
        },

        openDropdown() {
            this.positionPanel();
            this.open = true;
            this.search = '';
            this.highlighted = 0;
            this.$nextTick(() => {
                this.positionPanel();
                if (this.$refs.searchInput) this.$refs.searchInput.focus({ preventScroll: true });
            });
        },

        close() {
            this.open = false;
            this.search = '';
        },

        syncToWire() {
            if (this.model && $wire) {
                $wire.set(this.model, [...this.values], this.isLive);
            }
        },

        toggleOption(opt) {
            const val = String(opt.value);
            const current = [...new Set(this.selectedValues)];
            const idx = current.indexOf(val);
            if (idx === -1) {
                current.push(val);
            } else {
                current.splice(idx, 1);
            }
            this.values = current.map((v) => (/^\d+$/.test(v) ? Number(v) : v));
            this.syncToWire();
            this.$nextTick(() => this.positionPanel());
        },

        removeValue(val) {
            const target = String(val);
            this.values = [...new Set(this.selectedValues)]
                .filter((v) => v !== target)
                .map((v) => (/^\d+$/.test(v) ? Number(v) : v));
            this.syncToWire();
            this.$nextTick(() => this.positionPanel());
        },

        clearAll() {
            this.values = [];
            this.syncToWire();
            this.$nextTick(() => this.positionPanel());
        },

        moveDown() {
            if (!this.open) {
                this.openDropdown();
                return;
            }
            if (this.highlighted < this.filteredOptions.length - 1) {
                this.highlighted++;
            }
        },

        moveUp() {
            if (this.highlighted > 0) {
                this.highlighted--;
            }
        },

        toggleHighlighted() {
            const list = this.filteredOptions;
            if (this.open && list.length > 0 && list[this.highlighted]) {
                this.toggleOption(list[this.highlighted]);
            }
        },

        positionPanel() {
            if (!this.$refs.trigger) return;
            const rect = this.$refs.trigger.getBoundingClientRect();
            const spaceBelow = window.innerHeight - rect.bottom;
            const openUp = spaceBelow < 240 && rect.top > spaceBelow;
            const top = openUp ? Math.max(8, rect.top - 256) : rect.bottom + 4;
            const left = Math.max(8, Math.min(rect.left, window.innerWidth - rect.width - 8));
            this.panelStyle = `position:fixed;top:${top}px;left:${left}px;width:${rect.width}px;z-index:90;`;
        },
    }));
}

document.addEventListener('alpine:init', registerTmsAlpineComponents);
if (window.Alpine) {
    registerTmsAlpineComponents();
}
