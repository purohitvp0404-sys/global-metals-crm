'use strict';

const cardButton = document.querySelector('#ocr-button');
if (cardButton) {
    const form = cardButton.form;
    const status = document.querySelector('#ocr-status');
    const result = document.querySelector('#ocr-result');
    const base = new URL('assets/ocr/', document.baseURI);
    let library;
    function loadOcr() {
        if (!library) {
            library = new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = new URL('tesseract.min.js', base);
                script.onload = resolve;
                script.onerror = () => {
                    script.remove();
                    library = undefined;
                    reject(new Error('OCR library unavailable'));
                };
                document.head.append(script);
            });
        }
        return library;
    }
    cardButton.addEventListener('click', async () => {
        const files = ['front', 'back'].map(key => form.elements[key].files[0]).filter(Boolean);
        if (!files.length) {
            status.textContent = 'Choose a front or back image first.';
            return;
        }
        if (files.some(file => file.size > 4 * 1024 * 1024)) {
            status.textContent = 'Choose images up to 4 MiB per side.';
            return;
        }
        cardButton.disabled = true;
        status.textContent = 'Loading OCR…';
        let worker;
        try {
            await loadOcr();
            worker = await Tesseract.createWorker('eng', 1, {
                workerPath: new URL('worker.min.js', base).href,
                corePath: new URL('core/tesseract-core-lstm.wasm.js', base).href,
                langPath: base.href.replace(/\/$/, ''),
                workerBlobURL: false,
                logger: entry => {
                    if (entry.status === 'recognizing text') status.textContent = 'Reading image… ' + Math.round(entry.progress * 100) + '%';
                }
            });
            const recognized = [];
            for (const file of files) {
                const image = await createImageBitmap(file);
                try {
                    const scale = Math.min(1, 2200 / Math.max(image.width, image.height));
                    const canvas = document.createElement('canvas');
                    canvas.width = Math.max(1, Math.round(image.width * scale));
                    canvas.height = Math.max(1, Math.round(image.height * scale));
                    canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
                    const imageBlob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
                    recognized.push((await worker.recognize(imageBlob)).data.text);
                } finally {
                    image.close();
                }
            }
            const text = recognized.join('\n');
            result.querySelector('pre').textContent = text;
            result.hidden = false;
            result.open = true;
            populateCardFields(form, text);
            status.textContent = text.trim() ? 'Review and correct the recognized details before saving.' : 'No text found. You can enter the contact manually.';
        } catch {
            status.textContent = 'The image could not be read. Enter the details manually or try another image.';
        } finally {
            cardButton.disabled = false;
            if (worker) await worker.terminate().catch(() => {});
        }
    });
}

function populateCardFields(form, text) {
    const lines = text.split(/\r?\n/).map(line => line.trim()).filter(Boolean);
    const set = (key, value) => {
        const input = form.elements[key];
        if (input && !input.value && value) input.value = value.trim();
    };
    const labeled = (pattern) => {
        const line = lines.find(item => pattern.test(item));
        return line ? line.replace(pattern, '') : '';
    };
    const emails = [...new Set(text.match(/[\w.+-]+@[\w.-]+\.[a-z]{2,}/gi) ?? [])];
    set('email', emails[0]);
    set('secondary_email', emails[1]);
    const noEmail = text.replace(/[\w.+-]+@[\w.-]+\.[a-z]{2,}/gi, '');
    set('website', noEmail.match(/(?:https?:\/\/|www\.)[^\s,]+/i)?.[0]);
    const mobile = labeled(/^(?:mobile|mob|cell)\s*[:.]\s*/i).match(/\+?[\d ()-]{7,}/)?.[0]?.trim();
    set('mobile', mobile);
    const phone = labeled(/^(?:tel(?:ephone)?|phone|office)\s*[:.]\s*/i).match(/\+?[\d ()-]{7,}/)?.[0];
    const otherPhone = [...text.matchAll(/\+\d[\d ()-]{7,}\d/g)]
        .map(match => match[0]).find(number => number.replace(/\D/g, '') !== mobile?.replace(/\D/g, ''));
    set('telephone', phone ?? otherPhone);
    set('whatsapp', labeled(/^whatsapp\s*[:.]\s*/i));
    set('address', labeled(/^(?:address|registered office)\s*:\s*/i) ||
        lines.find(line => /\b(?:street|road|avenue|industrial estate|suite)\b/i.test(line)));
    set('city', labeled(/^city\s*:\s*/i));
    set('state', labeled(/^state\s*:\s*/i));
    set('country', labeled(/^country\s*:\s*/i) ||
        text.match(/\b(?:India|United States|United Kingdom|United Arab Emirates|China|Japan|Germany|Singapore|Malaysia|Vietnam|Thailand|Indonesia|South Korea|Australia|Canada|Netherlands|Belgium|Türkiye|Turkey)\b/i)?.[0]);
    set('postal_code', labeled(/^(?:postal code|pin code|zip)\s*:\s*/i));
    set('designation', labeled(/^(?:designation|title|position)\s*:\s*/i) ||
        lines.find(line => /\b(?:manager|director|president|CEO|founder|executive|proprietor|partner)\b/i.test(line)));
    const company = labeled(/^company\s*:\s*/i) ||
        lines.find(line => /\b(?:ltd|llc|inc|limited|corp|gmbh|pvt|trading|metals)\b/i.test(line));
    set('company', company);
    const name = labeled(/^name\s*:\s*/i) ||
        lines.find(line => line !== company && line !== form.elements.designation.value &&
            /^\p{L}[\p{L}.'’-]*(?: +\p{L}[\p{L}.'’-]*){1,3}$/u.test(line));
    if (name) {
        const [first, ...rest] = name.split(/\s+/);
        set('first_name', first);
        set('last_name', rest.join(' '));
    }
}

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

const cardAi = document.querySelector('#ocr-ai');
if (cardAi) {
    const source = document.querySelector('#ocr-result pre');
    new MutationObserver(() => { cardAi.hidden = !source.textContent.trim(); }).observe(source,{childList:true});
    cardAi.addEventListener('click', async () => {
        const status = document.querySelector('#ocr-status');
        const form = cardAi.form;
        cardAi.disabled = true;
        try {
            const body = new URLSearchParams({csrf:form.elements.csrf.value,purpose:'card',ocr_text:source.textContent.slice(0,8000)});
            const response = await fetch(cardAi.dataset.action,{method:'POST',body});
            if (!response.ok) throw new Error('unavailable');
            const result = await response.json();
            if (!result.available) throw new Error('unavailable');
            const comparison = document.createElement('div');
            comparison.className = 'panel';
            const title = document.createElement('h3');
            title.textContent = 'Review OpenAI suggestions';
            comparison.append(title);
            for (const [key,value] of Object.entries(result.fields)) {
                const input = form.elements.namedItem(key);
                if (!input || !value || input.value === value) continue;
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'quiet';
                option.textContent = key.replaceAll('_',' ') + ': ' + value;
                option.addEventListener('click',() => { input.value = value; option.remove(); });
                comparison.append(option);
            }
            const previous = document.querySelector('#ocr-suggestions');
            if (previous) previous.remove();
            comparison.id = 'ocr-suggestions';
            document.querySelector('#ocr-result').after(comparison);
            status.textContent = 'Review suggestions individually before applying them.';
        } catch {
            status.textContent = 'OpenAI extraction unavailable. Review the OCR or edit fields manually.';
        } finally { cardAi.disabled = false; }
    });
}
