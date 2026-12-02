import './bootstrap';
import { earningsCalculator } from './earnings-calculator';
import { copyButton } from './copy-button';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('earningsCalculator', earningsCalculator);
    window.Alpine.data('copyButton', copyButton);
});
