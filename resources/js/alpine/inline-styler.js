export function inlineStyler(targetSelector) {
    return {
        targetSelector,
        targetEl: null,
        hasFocused: false,
        previewOpen: false,
        previewHtml: '',

        init() {
            this.targetEl = document.querySelector(this.targetSelector);
            if (this.targetEl) {
                this.updatePreview();
                this.targetEl.addEventListener('focus', () => {
                    this.hasFocused = true;
                });
                this.targetEl.addEventListener('input', () => this.updatePreview());
            }
        },

        wrap(tag) {
            if (!this.targetEl) {
                this.targetEl = document.querySelector(this.targetSelector);
                if (this.targetEl) {
                    this.targetEl.addEventListener('focus', () => {
                        this.hasFocused = true;
                    });
                    this.targetEl.addEventListener('input', () => this.updatePreview());
                }
            }
            if (!this.targetEl) return;

            const value = this.targetEl.value || '';
            const rawStart = typeof this.targetEl.selectionStart === 'number' ? this.targetEl.selectionStart : value.length;
            const rawEnd = typeof this.targetEl.selectionEnd === 'number' ? this.targetEl.selectionEnd : value.length;
            const hasSelection = rawEnd > rawStart;

            const start = (!this.hasFocused && !hasSelection && rawStart === 0 && value.length > 0)
                ? value.length
                : rawStart;
            const end = (!this.hasFocused && !hasSelection && rawEnd === 0 && value.length > 0)
                ? value.length
                : rawEnd;

            const selected = value.substring(start, end);
            const wrapped = `[${tag}]${selected}[/${tag}]`;

            this.targetEl.focus();
            this.hasFocused = true;

            if (typeof this.targetEl.setRangeText === 'function') {
                this.targetEl.setRangeText(wrapped, start, end, 'end');
            } else {
                this.targetEl.value = value.substring(0, start) + wrapped + value.substring(end);
            }

            const innerStart = start + tag.length + 2;
            const innerEnd = innerStart + selected.length;
            if (typeof this.targetEl.setSelectionRange === 'function') {
                this.targetEl.setSelectionRange(innerStart, innerEnd);
            }

            this.targetEl.dispatchEvent(new Event('input', { bubbles: true }));
            this.updatePreview();
        },

        updatePreview() {
            if (!this.targetEl) return;
            const text = this.targetEl.value || '';
            let escaped = text
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');

            escaped = escaped.replace(/\[accent\](.*?)\[\/accent\]/gis, '<span class="text-maroon font-semibold">$1</span>');
            escaped = escaped.replace(/\[crimson\](.*?)\[\/crimson\]/gis, '<span class="text-rose-600 font-bold">$1</span>');
            escaped = escaped.replace(/\[mint\](.*?)\[\/mint\]/gis, '<span class="text-emerald-600 font-bold">$1</span>');
            escaped = escaped.replace(/\[cream\](.*?)\[\/cream\]/gis, '<span class="bg-amber-100 text-amber-900 px-1 rounded font-bold">$1</span>');
            escaped = escaped.replace(/\[maroon\](.*?)\[\/maroon\]/gis, '<span class="text-red-900 font-bold">$1</span>');
            escaped = escaped.replace(/\[gold\](.*?)\[\/gold\]/gis, '<span class="text-amber-600 font-bold">$1</span>');
            escaped = escaped.replace(/\[bold\](.*?)\[\/bold\]/gis, '<strong class="font-bold text-stone-900">$1</strong>');
            escaped = escaped.replace(/\[italic\](.*?)\[\/italic\]/gis, '<em class="italic">$1</em>');
            escaped = escaped.replace(/\[underline\](.*?)\[\/underline\]/gis, '<span class="underline decoration-rose-500/60 underline-offset-4 font-semibold">$1</span>');
            escaped = escaped.replace(/\[badge\](.*?)\[\/badge\]/gis, '<span class="inline-block px-2 py-0.5 rounded-full text-xs font-bold bg-maroon/10 text-maroon border border-maroon/20">$1</span>');
            escaped = escaped.replace(/\n/g, '<br>');

            this.previewHtml = escaped;
        },
    };
}
