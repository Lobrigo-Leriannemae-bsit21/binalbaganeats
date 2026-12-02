// Bootstrap CSS must load first so our brand overrides in app.css win.
import 'bootstrap/dist/css/bootstrap.min.css';
import 'bootstrap-icons/font/bootstrap-icons.css';
import '../css/app.css';
import '../css/customer.css';
import '../css/catalog.css';
import '../css/orders.css';
import '../css/suki.css';
import '../css/account.css';
import '../css/portal.css';
import '../css/menu.css';
import '../css/vendor-orders.css';
import '../css/rider.css';
import '../css/admin-reports.css';

import * as bootstrap from 'bootstrap';

import './checkout';

// Makes modals, dropdowns, tooltips, etc. available to inline scripts.
window.bootstrap = bootstrap;

// Show / hide password buttons (used by <x-form.input type="password">)
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-toggle-password]');
    if (!button) return;

    const input = document.getElementById(button.dataset.togglePassword);
    if (!input) return;

    const reveal = input.type === 'password';
    input.type = reveal ? 'text' : 'password';
    button.querySelector('i').className = reveal ? 'bi bi-eye-slash' : 'bi bi-eye';
    button.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
    button.setAttribute('aria-pressed', reveal ? 'true' : 'false');
});

// Quantity steppers (used by <x-quantity-input>)
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-qty-minus], [data-qty-plus]');
    if (!button) return;

    const input = button.closest('[data-qty]')?.querySelector('input[type="number"]');
    if (!input) return;

    const min = Number(input.min || 1);
    const max = Number(input.max || 99);
    const current = Number(input.value) || min;
    const next = button.hasAttribute('data-qty-plus')
        ? Math.min(max, current + 1)
        : Math.max(min, current - 1);

    if (next !== current) {
        input.value = next;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }
});

// Keep typed quantities inside their limits, then auto-submit forms marked data-autosubmit.
document.addEventListener('change', (event) => {
    const target = event.target;

    if (target.matches?.('.be-qty input[type="number"]')) {
        const min = Number(target.min);
        const max = Number(target.max);
        const value = Math.round(Number(target.value)) || min;
        target.value = Math.min(max, Math.max(min, value));
    }

    const form = target.closest?.('form[data-autosubmit]');
    if (form) form.requestSubmit();
});

// Add items without navigating away from the store menu or its scroll position.
let cartFeedbackTimeout;

const showCartFeedback = (feedback, message, type) => {
    feedback.textContent = message;
    feedback.classList.remove('d-none', 'text-success', 'text-danger');
    feedback.classList.add(type === 'success' ? 'text-success' : 'text-danger');

    window.clearTimeout(cartFeedbackTimeout);
    cartFeedbackTimeout = window.setTimeout(() => {
        feedback.classList.add('d-none');
    }, 4000);
};

document.addEventListener('submit', async (event) => {
    const form = event.target.closest?.('form[data-cart-add]');
    if (!form) return;

    const button = form.querySelector('button[type="submit"]');
    const feedback = document.querySelector('[data-cart-feedback]');
    if (!button || !feedback) return;

    event.preventDefault();
    if (button.disabled) return;

    button.disabled = true;
    button.setAttribute('aria-busy', 'true');

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const contentType = response.headers.get('content-type') || '';

        if (!contentType.includes('application/json')) {
            showCartFeedback(feedback, response.status === 419
                ? 'Your session expired. Refresh the page and sign in again.'
                : 'Could not add this item. Please refresh the page and try again.', 'error');
            return;
        }

        const result = await response.json();

        if (!response.ok) {
            const validationMessage = Object.values(result.errors || {}).flat()[0];
            const message = response.status >= 500
                ? 'Could not add this item right now. Please try again.'
                : result.message || validationMessage || 'Could not add this item. Please try again.';
            showCartFeedback(feedback, message, 'error');
            return;
        }

        showCartFeedback(feedback, result.message, 'success');

        const cartCount = Number(result.cartCount);
        const cartBadge = document.querySelector('[data-cart-count]');
        const cartLink = document.querySelector('[data-cart-link]');

        if (cartBadge && Number.isFinite(cartCount)) {
            cartBadge.textContent = cartCount > 99 ? '99+' : String(cartCount);
            cartBadge.classList.toggle('d-none', cartCount === 0);
            cartLink?.setAttribute('aria-label', `My cart (${cartCount} items)`);
        }
    } catch {
        showCartFeedback(feedback, 'Could not reach the server. Check your connection and try again.', 'error');
    } finally {
        button.disabled = false;
        button.removeAttribute('aria-busy');
    }
});

// Ask before submitting forms marked data-confirm="Are you sure?"
document.addEventListener('submit', (event) => {
    const message = event.target.dataset?.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});