document.addEventListener('alpine:init', () => {
    Alpine.data('versionConfirmationFocus', () => {
        let triggerKey;
        let observer;

        return {
            rememberVersionTrigger(event) {
                const button = event.submitter ?? event.target.querySelector('[data-version-trigger]');

                this.forgetVersionTrigger();
                triggerKey = button?.dataset.versionTrigger;
            },
            forgetVersionTrigger() {
                triggerKey = undefined;
                observer?.disconnect();
                observer = undefined;
            },
            restoreVersionTrigger(event) {
                const key = triggerKey;
                this.forgetVersionTrigger();

                const scope = event.target.closest('[data-version-focus-scope]');
                if (!key || !scope) return;

                const restore = () => {
                    if (observer !== pendingObserver) return;

                    const button = scope.querySelector(`[data-version-trigger="${CSS.escape(key)}"]`);
                    if (!button || button.disabled) return;

                    this.forgetVersionTrigger();
                    button.focus();
                };

                const pendingObserver = new MutationObserver(restore);
                observer = pendingObserver;
                observer.observe(scope, { attributes: true, attributeFilter: ['disabled'], childList: true, subtree: true });
                this.$nextTick(restore);
            },
            destroy() {
                this.forgetVersionTrigger();
            },
        };
    });
});
