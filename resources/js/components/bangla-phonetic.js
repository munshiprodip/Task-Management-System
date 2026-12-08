const TOKEN_RE = /([A-Za-z][A-Za-z`^~]*)$/;

/**
 * Extract the Romanized token immediately preceding the caret when no text is selected.
 */
export function extractWordAtCaret(value, selectionStart, selectionEnd = selectionStart) {
    if (typeof value !== 'string' || selectionStart == null || selectionStart !== selectionEnd) {
        return null;
    }

    const before = value.slice(0, selectionStart);
    const match = before.match(TOKEN_RE);

    if (!match) {
        return null;
    }

    const word = match[1];
    return {
        word,
        start: selectionStart - word.length,
        end: selectionStart,
    };
}

/**
 * Replace only [start, end] in an input/textarea without clobbering surrounding text,
 * preserving caret position and dispatching an `input` event for Livewire/Alpine.
 */
export function replaceTextRange(el, replacement, start, end, appendSpace = false) {
    if (!el) return;

    const textToInsert = appendSpace ? `${replacement} ` : replacement;

    if (typeof el.setRangeText === 'function') {
        el.setRangeText(textToInsert, start, end, 'end');
    } else {
        const val = el.value ?? '';
        el.value = val.slice(0, start) + textToInsert + val.slice(end);
        const nextPos = start + textToInsert.length;
        el.setSelectionRange?.(nextPos, nextPos);
    }

    el.dispatchEvent(new Event('input', { bubbles: true }));
}

const MIRROR_PROPS = [
    'direction',
    'boxSizing',
    'width',
    'height',
    'overflowX',
    'overflowY',
    'borderTopWidth',
    'borderRightWidth',
    'borderBottomWidth',
    'borderLeftWidth',
    'paddingTop',
    'paddingRight',
    'paddingBottom',
    'paddingLeft',
    'fontStyle',
    'fontVariant',
    'fontWeight',
    'fontStretch',
    'fontSize',
    'fontSizeAdjust',
    'lineHeight',
    'fontFamily',
    'textAlign',
    'textTransform',
    'textIndent',
    'textDecoration',
    'letterSpacing',
    'wordSpacing',
    'tabSize',
];

/**
 * Compute viewport coordinates (top, left, lineHeight) for the caret inside an input or textarea.
 */
export function getCaretCoordinates(el, position) {
    const rect = el.getBoundingClientRect();
    const isInput = el.nodeName === 'INPUT';
    const computed = window.getComputedStyle(el);

    const div = document.createElement('div');
    div.style.position = 'fixed';
    div.style.visibility = 'hidden';
    div.style.pointerEvents = 'none';
    div.style.top = '0px';
    div.style.left = '-9999px';

    for (const prop of MIRROR_PROPS) {
        div.style[prop] = computed[prop];
    }

    div.style.whiteSpace = isInput ? 'pre' : 'pre-wrap';
    div.style.wordWrap = isInput ? 'normal' : 'break-word';
    div.style.overflow = 'hidden';

    const safePos = Math.max(0, Math.min(position ?? 0, el.value.length));
    div.textContent = el.value.slice(0, safePos);

    const span = document.createElement('span');
    span.textContent = el.value.slice(safePos) || '.';
    div.appendChild(span);

    document.body.appendChild(div);

    const spanRect = span.getBoundingClientRect();
    const divRect = div.getBoundingClientRect();
    const lineHeight = parseFloat(computed.lineHeight) || parseFloat(computed.fontSize) * 1.4 || 20;

    const relTop = spanRect.top - divRect.top - el.scrollTop;
    const relLeft = spanRect.left - divRect.left - el.scrollLeft;

    document.body.removeChild(div);

    return {
        top: rect.top + Math.max(0, Math.min(relTop, rect.height)),
        left: rect.left + Math.max(0, Math.min(relLeft, rect.width - 16)),
        lineHeight,
        rect,
    };
}
