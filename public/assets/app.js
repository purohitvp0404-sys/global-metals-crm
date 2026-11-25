'use strict';

const countdown = document.querySelector('[data-countdown]');
if (countdown) {
    const update = () => {
        const remaining = Math.max(0, Math.ceil((Date.parse(countdown.dataset.countdown) - Date.now()) / 60000));
        countdown.textContent = remaining ? Math.floor(remaining / 60) + 'h ' + remaining % 60 + 'm until start' : 'Starting now';
    };
    update();
    setInterval(update, 15000);
}

const subscriptionForm = document.querySelector('#push-subscribe');
if (subscriptionForm) {
    subscriptionForm.addEventListener('click', async event => {
        const action = event.target.dataset.action;
        if (!action) return;
        const status = subscriptionForm.querySelector('[role=status]');
        event.target.disabled = true;
        try {
            if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) throw new Error('unsupported');
            if (action === 'enable' && await Notification.requestPermission() !== 'granted') throw new Error('permission');
            await navigator.serviceWorker.register('sw.js');
            const registration = await navigator.serviceWorker.ready;
            let subscription = await registration.pushManager.getSubscription();
            if (action === 'enable' && !subscription) {
                const key = subscriptionForm.dataset.key.replace(/-/g,'+').replace(/_/g,'/');
                const bytes = Uint8Array.from(atob(key.padEnd(Math.ceil(key.length / 4) * 4,'=')), letter => letter.charCodeAt(0));
                subscription = await registration.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:bytes});
            }
            if (subscription) {
                const data = new FormData(subscriptionForm);
                data.set('action',action);
                data.set('subscription',JSON.stringify(subscription));
                const response = await fetch(subscriptionForm.action,{method:'POST',body:data});
                if (!response.ok || !(await response.json()).ok) throw new Error('failed');
                if (action === 'disable') await subscription.unsubscribe();
            }
            status.textContent = action === 'enable' ? 'Notifications enabled on this device.' : 'Notifications disabled on this device.';
        } catch {
            status.textContent = 'Notifications could not be updated. Check browser support and notification permissions.';
        } finally { event.target.disabled = false; }
    });
}


document.querySelectorAll('.multi-picker').forEach(picker => {
    const label = picker.querySelector('.picker-search');
    const search = label.querySelector('input');
    const options = [...picker.querySelectorAll('.picker-options label')];
    const count = picker.querySelector('[data-selection-count]');
    label.hidden = options.length < 8;
    search.addEventListener('input', () => {
        const term = search.value.trim().toLowerCase();
        options.forEach(option => { option.classList.toggle('picker-search-mismatch', !option.textContent.toLowerCase().includes(term));
            option.hidden = option.classList.contains('picker-search-mismatch') || option.classList.contains('picker-parent-mismatch'); });
    });
    picker.addEventListener('change', () => {
        count.textContent = picker.querySelectorAll('input:checked').length + ' selected';
    });
});

const classification = document.querySelector('[name=roles_present]');
if (classification) {
    const form = classification.form;
    const selected = name => [...form.querySelectorAll('[name="' + name + '[]"]:checked')].map(input=>input.value);
    function updateCatalogueChoices() {
        const roles = selected('business_roles');
        for (const group of form.querySelectorAll('[data-business-role]')) {
            const role = group.dataset.businessRole;
            const direction = role.toLowerCase();
            group.hidden = group.disabled = !roles.includes(role);
            const metals = selected(direction + '_metals');
            const categories = selected(direction + '_categories');
            for (const option of group.querySelectorAll('[data-parent-metal]')) {
                const label = option.closest('label');
                const matches = (!metals.length || metals.includes(option.dataset.parentMetal)) &&
                    (!option.dataset.parentCategory || !categories.length || categories.includes(option.dataset.parentCategory));
                label.classList.toggle('picker-parent-mismatch', !matches && !option.checked);
                label.hidden = label.classList.contains('picker-search-mismatch') || label.classList.contains('picker-parent-mismatch');
            }
        }
    }
    form.addEventListener('change',updateCatalogueChoices);
    updateCatalogueChoices();
}
