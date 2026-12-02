import './bootstrap';
import { earningsCalculator } from './earnings-calculator';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('earningsCalculator', earningsCalculator);

    window.Alpine.data('copyButton', (value = '') => ({
        copied: false,

        copy() {
            const text = this.$el.dataset.copyValue || value;

            const done = () => {
                this.copied = true;
                setTimeout(() => {
                    this.copied = false;
                }, 1800);
            };

            const legacyCopy = () => {
                const field = document.createElement('textarea');
                field.value = text;
                field.setAttribute('readonly', '');
                field.style.position = 'fixed';
                field.style.top = '-1000px';
                document.body.appendChild(field);
                field.select();

                try {
                    document.execCommand('copy');
                } catch (error) {
                    // Clipboard access is unavailable; nothing else we can do.
                }

                document.body.removeChild(field);
                done();
            };

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done).catch(legacyCopy);

                return;
            }

            legacyCopy();
        },
    }));
});
