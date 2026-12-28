import Alpine from 'alpinejs';

window.Alpine = Alpine;

/**
 * Floating toast notification manager.
 * Trigger via: window.dispatchEvent(new CustomEvent('zoi-toast', { detail: { type: 'success', message: 'Saved!' } }))
 */
Alpine.data('toastManager', (initial = []) => ({
    toasts: Array.isArray(initial) ? initial : [],
    nextId: 1,

    init() {
        this.toasts = this.toasts.map((t) => ({ ...t, id: this.nextId++ }));
        this.toasts.forEach((t) => this.scheduleDismiss(t.id));

        window.addEventListener('zoi-toast', (event) => {
            const detail = event.detail || {};
            this.push(detail.type || 'success', detail.message || '');
        });
    },

    push(type, message) {
        if (!message) return;
        const id = this.nextId++;
        this.toasts.push({ id, type, message });
        this.scheduleDismiss(id);
    },

    scheduleDismiss(id) {
        window.setTimeout(() => this.dismiss(id), 4200);
    },

    dismiss(id) {
        this.toasts = this.toasts.filter((t) => t.id !== id);
    },
}));

/**
 * Smooth dashboard KPI count-up animation (respects prefers-reduced-motion).
 */
Alpine.data('countUp', (target, prefix = '', suffix = '', decimals = 0) => ({
    display: '',

    init() {
        const end = Number(target) || 0;
        const format = (val) =>
            prefix +
            val.toLocaleString('en-PH', {
                minimumFractionDigits: decimals,
                maximumFractionDigits: decimals,
            }) +
            suffix;

        const prefersReduced =
            window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (prefersReduced || end === 0) {
            this.display = format(end);
            return;
        }

        const duration = 560;
        const startTime = performance.now();

        const tick = (now) => {
            const progress = Math.min(1, (now - startTime) / duration);
            const eased = 1 - Math.pow(1 - progress, 3);
            this.display = format(end * eased);
            if (progress < 1) {
                requestAnimationFrame(tick);
            } else {
                this.display = format(end);
            }
        };

        this.display = format(0);
        requestAnimationFrame(tick);
    },
}));

/**
 * Interactive Delivery / Customer Pickup fulfillment checklist persisted to MySQL via fetch().
 */
Alpine.data('fulfillmentChecklist', (config) => ({
    orderId: config.orderId,
    toggleUrlTemplate: config.toggleUrlTemplate,
    csrfToken: config.csrfToken,
    state: config.initial,
    isCancelled: Boolean(config.isCancelled),
    busyStep: null,
    errorMessage: '',
    confirmModalOpen: false,
    pendingFinalStep: null,

    get pendingSteps() {
        return (this.state.steps || []).filter((s) => !s.is_completed);
    },

    get completedSteps() {
        return (this.state.steps || []).filter((s) => s.is_completed);
    },

    onToggle(step) {
        if (this.isCancelled || this.busyStep) return;
        this.errorMessage = '';

        const targetCompleted = !step.is_completed;

        // Require explicit confirmation before checking the final completion step
        if (targetCompleted && step.is_final) {
            this.pendingFinalStep = step;
            this.confirmModalOpen = true;
            return;
        }

        this.sendToggle(step.step_key, targetCompleted, false);
    },

    confirmFinalStep() {
        if (!this.pendingFinalStep) return;
        const key = this.pendingFinalStep.step_key;
        this.confirmModalOpen = false;
        this.pendingFinalStep = null;
        this.sendToggle(key, true, true);
    },

    cancelFinalStep() {
        this.confirmModalOpen = false;
        this.pendingFinalStep = null;
    },

    async sendToggle(stepKey, isCompleted, confirmed) {
        this.busyStep = stepKey;
        this.errorMessage = '';

        try {
            const url = this.toggleUrlTemplate.replace('__STEP__', encodeURIComponent(stepKey));
            const response = await fetch(url, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken,
                },
                body: JSON.stringify({
                    is_completed: isCompleted,
                    confirm_completion: confirmed,
                }),
            });

            const data = await response.json();

            if (!response.ok) {
                this.errorMessage = data.message || 'Unable to update checklist step.';
                window.dispatchEvent(
                    new CustomEvent('zoi-toast', {
                        detail: { type: 'error', message: this.errorMessage },
                    }),
                );
                return;
            }

            this.state = data.checklist;

            // Notify other elements on the Order page (e.g., header status badge)
            window.dispatchEvent(
                new CustomEvent('zoi-order-status-updated', {
                    detail: {
                        orderStatusLabel: data.checklist.order_status_label,
                        orderStatusBadge: data.checklist.order_status_badge,
                        fulfillmentStatusLabel: data.checklist.fulfillment_status_label,
                        progressPercent: data.checklist.progress_percent,
                        completedAt: data.checklist.completed_at,
                    },
                }),
            );

            window.dispatchEvent(
                new CustomEvent('zoi-toast', {
                    detail: { type: 'success', message: data.message || 'Checklist updated.' },
                }),
            );
        } catch (err) {
            this.errorMessage = 'Network error while saving checklist progress. Please try again.';
            window.dispatchEvent(
                new CustomEvent('zoi-toast', {
                    detail: { type: 'error', message: this.errorMessage },
                }),
            );
        } finally {
            this.busyStep = null;
        }
    },
}));

Alpine.start();
