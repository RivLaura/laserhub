document.addEventListener('alpine:init', () => {
    Alpine.data('recoveryCodesCopy', () => {
        let timer;

        const fallbackCopy = (text) => {
            const area = document.createElement('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();

            let copied = false;
            try {
                copied = document.execCommand('copy');
            } catch {
                copied = false;
            }

            document.body.removeChild(area);

            return copied;
        };

        return {
            copied: false,
            failed: false,
            async copy() {
                const text = Array.from(this.$refs.codes.querySelectorAll('li'))
                    .map((item) => item.textContent.trim())
                    .join('\n');
                let done = false;

                try {
                    await navigator.clipboard.writeText(text);
                    done = true;
                } catch {
                    done = fallbackCopy(text);
                }

                this.copied = done;
                this.failed = !done;

                clearTimeout(timer);
                timer = setTimeout(() => {
                    this.copied = false;
                    this.failed = false;
                }, 2500);
            },
            destroy() {
                clearTimeout(timer);
            },
        };
    });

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
