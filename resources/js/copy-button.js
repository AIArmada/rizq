export const copyButton = (
    writeText = (text) => navigator.clipboard.writeText(text),
    schedule = setTimeout,
    cancel = clearTimeout,
) => ({
    copied: false,
    failed: false,
    pending: false,
    timer: null,

    async copy() {
        if (this.pending) return;

        if (this.timer !== null) cancel(this.timer);
        this.copied = false;
        this.failed = false;
        this.pending = true;

        try {
            const text = this.$el.dataset.copyValue;
            if (!text) throw new Error('Nothing to copy');
            await writeText(text);
            this.copied = true;
        } catch {
            this.failed = true;
        } finally {
            this.pending = false;
            this.timer = schedule(() => {
                this.copied = false;
                this.failed = false;
                this.timer = null;
            }, 1800);
        }
    },

    destroy() {
        if (this.timer !== null) cancel(this.timer);
    },
});
