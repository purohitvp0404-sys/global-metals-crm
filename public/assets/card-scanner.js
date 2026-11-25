const scanner = document.querySelector('#card-scanner');

if (scanner) {
    const form = scanner.closest('form');
    const status = document.querySelector('#ocr-status');
    const consent = document.querySelector('#vision-consent');
    const vision = document.querySelector('#vision-button');
    const ocr = document.querySelector('#ocr-button');
    const raw = document.querySelector('#ocr-result');
    const suggestions = document.querySelector('#card-suggestions');
    const sides = [...scanner.querySelectorAll('[data-side]')].map(group => ({
        group, name:group.dataset.side, upload:group.querySelector('input[name]'), camera:group.querySelector('[data-camera]'),
        preview:group.querySelector('canvas'), status:group.querySelector('[data-card-status]'),
        crop:group.querySelector('[data-crop]'), sliders:[...group.querySelectorAll('[data-edge]')],
        source:null, original:null, prepared:null, revision:0, rotation:0, busy:false, invalid:false, usePrepared:false,
    }));
    let extracting = false;
    const updateButtons = () => {
        const blocked = extracting || sides.some(side => side.busy || side.invalid);
        vision.disabled = blocked;
        ocr.disabled = blocked;
    };
    function clearResult() {
        suggestions.replaceChildren();
        suggestions.hidden = true;
        raw.hidden = true;
        raw.open = false;
        raw.querySelector('pre').textContent = '';
        status.textContent = '';
    }
    for (const side of sides) {
        for (const picker of [side.upload,side.camera]) {
            picker.addEventListener('change', () => {
                if (!picker.files.length) return;
                const file = picker.files[0];
                if (picker === side.camera) side.upload.value = '';
                else side.camera.value = '';
                readPhoto(side,file,picker === side.camera);
            });
        }
        side.group.addEventListener('click', event => {
            const action = event.target.closest('button')?.dataset.cardAction;
            if (!action || extracting) return;
            if (action === 'camera') { side.camera.click(); return; }
            if (action === 'clear') {
                side.revision++;
                side.upload.value = side.camera.value = '';
                side.source = side.original = side.prepared = null;
                side.busy = side.invalid = side.usePrepared = false;
                side.preview.width = side.preview.height = 1;
                side.status.textContent = '';
                showEditor(side,false);
                clearResult();
                consent.checked = false;
                updateButtons();
                return;
            }
            if (!side.source) return;
            if (action === 'rotate') {
                side.rotation = (side.rotation + 90) % 360;
                side.sliders.forEach(slider => { slider.value = '0'; });
            }
            if (action === 'reset') {
                side.rotation = 0;
                side.sliders.forEach(slider => { slider.value = '0'; });
            }
            renderEdits(side);
        });
        side.sliders.forEach(slider => slider.addEventListener('input',() => {
            if (side.source && !extracting) renderEdits(side);
        }));
    }

    function showEditor(side, visible) {
        side.crop.hidden = side.preview.hidden = !visible;
        side.group.querySelector('[data-card-action=camera]').textContent = visible ? 'Retake photo' : 'Take photo';
        side.group.querySelectorAll('[data-card-action=rotate],[data-card-action=reset],[data-card-action=clear]').forEach(button => {
            button.hidden = !visible && !(side.invalid && button.dataset.cardAction === 'clear');
        });
    }
    async function readPhoto(side,file,fromCamera) {
        const revision = ++side.revision;
        side.busy = true;
        side.invalid = false;
        side.prepared = side.source = null;
        clearResult();
        consent.checked = false;
        updateButtons();
        showEditor(side,false);
        side.status.textContent = 'Preparing photo…';
        try {
            if (file.size > 20 * 1024 * 1024) throw new Error('Choose a photo under 20 MiB.');
            const heic = /heic|heif/i.test(file.type) || /\.(heic|heif)$/i.test(file.name);
            if (!heic && !/\.(jpe?g|png|webp)$/i.test(file.name) && !['image/jpeg','image/png','image/webp'].includes(file.type)) {
                throw new Error('Choose a JPEG, PNG, WebP or HEIC photo.');
            }
            const image = await decodePhoto(file,heic);
            try {
                if (side.revision !== revision) return;
                const width = image.width || image.naturalWidth;
                const height = image.height || image.naturalHeight;
                if (!width || !height || width * height > 50000000) throw new Error('Choose a photo of at most 50 megapixels.');
                const scale = Math.min(1,2200 / Math.max(width,height));
                const source = document.createElement('canvas');
                source.width = Math.max(1,Math.round(width * scale));
                source.height = Math.max(1,Math.round(height * scale));
                const context = source.getContext('2d',{alpha:false});
                context.fillStyle = '#fff';
                context.fillRect(0,0,source.width,source.height);
                context.drawImage(image,0,0,source.width,source.height);
                side.source = source;
                // Retain ordinary uploads exactly as selected unless they need conversion or editing.
                side.original = !heic && file.size <= 4 * 1024 * 1024 && width * height <= 40000000 ? file : null;
                side.fromCamera = fromCamera;
                side.rotation = 0;
                side.sliders.forEach(slider => { slider.value = '0'; });
                await renderEdits(side);
            } finally { image.close?.(); }
        } catch (error) {
            if (side.revision !== revision) return;
            side.invalid = true;
            side.status.textContent = error.message || 'This photo could not be opened. Try a JPEG or PNG.';
            showEditor(side,false);
        } finally {
            if (side.revision === revision) { side.busy = false; updateButtons(); }
        }
    }
    async function renderEdits(side) {
        const revision = ++side.revision;
        side.busy = true;
        side.invalid = false;
        clearResult();
        consent.checked = false;
        updateButtons();
        const input = side.source;
        const rotated = document.createElement('canvas');
        const quarter = side.rotation % 180 !== 0;
        rotated.width = quarter ? input.height : input.width;
        rotated.height = quarter ? input.width : input.height;
        const context = rotated.getContext('2d',{alpha:false});
        context.translate(rotated.width / 2,rotated.height / 2);
        context.rotate(side.rotation * Math.PI / 180);
        context.drawImage(input,-input.width / 2,-input.height / 2);
        const trims = Object.fromEntries(side.sliders.map(slider => [slider.dataset.edge, Number(slider.value) / 100]));
        const x = Math.round(rotated.width * trims.left);
        const y = Math.round(rotated.height * trims.top);
        const width = Math.max(1,Math.round(rotated.width * (1 - trims.left - trims.right)));
        const height = Math.max(1,Math.round(rotated.height * (1 - trims.top - trims.bottom)));
        side.preview.width = width;
        side.preview.height = height;
        side.preview.getContext('2d',{alpha:false}).drawImage(rotated,x,y,width,height,0,0,width,height);
        try {
            const jpeg = await canvasBlob(side.preview,'image/jpeg',0.89);
            if (side.revision !== revision) return;
            const prepared = jpeg.size <= 2 * 1024 * 1024 ? jpeg : await canvasBlob(side.preview,'image/jpeg',0.68);
            if (side.revision !== revision) return;
            if (prepared.size > 2 * 1024 * 1024) throw new Error('Photo too large after preparation. Crop closer or retake.');
            side.prepared = prepared;
            side.usePrepared = !side.original || side.rotation !== 0 || Object.values(trims).some(Boolean);
            side.status.textContent = side.usePrepared ? 'Prepared JPEG will be saved with the contact.' : 'Original photo will be saved with the contact.';
            showEditor(side,true);
        } catch (error) {
            if (side.revision !== revision) return;
            side.invalid = true;
            side.status.textContent = error.message;
            showEditor(side,false);
        } finally {
            if (side.revision === revision) { side.busy = false; updateButtons(); }
        }
    }

    form.addEventListener('submit',event => {
        if (extracting || sides.some(side => side.busy || side.invalid)) {
            event.preventDefault();
            status.textContent = 'Finish preparing or remove the selected photos before saving.';
        }
    });
    form.addEventListener('formdata',event => {
        for (const side of sides) {
            if (side.usePrepared && side.prepared) event.formData.set(side.name,side.prepared,side.name + '-card.jpg');
            else if (side.fromCamera && side.original) event.formData.set(side.name,side.original,side.original.name);
        }
    });
    function setExtracting(active) {
        extracting = active;
        scanner.querySelectorAll('[data-side] input,[data-side] button,#vision-consent').forEach(control => { control.disabled = active; });
        updateButtons();
    }
    function renderSuggestions(fields) {
        suggestions.replaceChildren();
        const heading = document.createElement('h3');
        heading.textContent = 'Review suggested fields';
        suggestions.append(heading);
        let count = 0;
        for (const [name,value] of Object.entries(fields ?? {})) {
            const input = form.elements.namedItem(name);
            if (!input || typeof value !== 'string' || !value || input.value === value) continue;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'quiet';
            button.dataset.fieldSuggestion = name;
            button.textContent = name.replaceAll('_',' ') + ': ' + value;
            button.addEventListener('click',() => { input.value = value; button.remove(); });
            suggestions.append(button);
            count++;
        }
        suggestions.hidden = count === 0;
        return count;
    }
    vision.addEventListener('click',async () => {
        if (!consent.checked) { status.textContent = 'Confirm consent before sending photos to OpenAI.'; return; }
        if (!sides.some(side => side.prepared)) { status.textContent = 'Choose at least one card photo.'; return; }
        const body = new FormData();
        body.set('csrf',form.elements.csrf.value);
        body.set('purpose','card-vision');
        body.set('vision_consent','1');
        for (const side of sides) if (side.prepared) body.set(side.name,side.prepared,side.name + '.jpg');
        clearResult();
        setExtracting(true);
        status.textContent = 'Extracting details with OpenAI…';
        try {
            const response = await fetch(scanner.dataset.endpoint,{method:'POST',body});
            const result = await response.json();
            status.textContent = renderSuggestions(result.fields)
                ? 'Check the suggestions before applying them. Uncertain fields were left blank.'
                : (result.available ? 'The returned fields match the form.' : (result.message || 'No reliable details were found.') + ' You can use device OCR or enter the fields manually.');
        } catch {
            status.textContent = 'OpenAI extraction could not complete. Try device OCR or manual entry.';
        } finally { consent.checked = false; setExtracting(false); }
    });

    let ocrLibrary;
    ocr.addEventListener('click',async () => {
        if (!sides.some(side => side.prepared)) { status.textContent = 'Choose at least one card photo.'; return; }
        clearResult();
        setExtracting(true);
        let worker;
        status.textContent = 'Preparing device OCR…';
        try {
            const base = new URL('ocr/',import.meta.url);
            ocrLibrary ??= loadScript(new URL('tesseract.min.js',base)).catch(error => { ocrLibrary = null; throw error; });
            await ocrLibrary;
            worker = await Tesseract.createWorker('eng',1,{
                workerPath:new URL('worker.min.js',base).href,
                corePath:new URL('core/tesseract-core-lstm.wasm.js',base).href,
                langPath:base.href.replace(/\/$/,''),
                workerBlobURL:false,
                logger:entry => {
                    if (entry.status === 'recognizing text') status.textContent = 'Reading photo… ' + Math.round(entry.progress * 100) + '%';
                }
            });
            const rawText = [];
            const reliableText = [];
            for (const side of sides) {
                if (!side.prepared) continue;
                const {data} = await worker.recognize(side.prepared);
                rawText.push(data.text);
                if (data.confidence >= 70) reliableText.push(data.text);
            }
            raw.querySelector('pre').textContent = rawText.join('\n');
            raw.hidden = false;
            raw.open = false;
            status.textContent = renderSuggestions(ocrFields(reliableText.join('\n')))
                ? 'Check the suggestions. The form changes only when you select one.'
                : 'No high-confidence fields found. Inspect the raw text or enter the details manually.';
        } catch {
            status.textContent = 'Device OCR could not read the card. Try a clearer photo or enter the details manually.';
        } finally {
            setExtracting(false);
            if (worker) await worker.terminate().catch(() => {});
        }
    });
}
function canvasBlob(canvas,type,quality) {
    return new Promise((resolve,reject) => canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('Could not prepare the image.')),type,quality));
}
function loadScript(url) {
    return new Promise((resolve,reject) => {
        const script = document.createElement('script');
        script.src = url.href;
        script.onload = resolve;
        script.onerror = () => { script.remove(); reject(new Error('Could not load device OCR.')); };
        document.head.append(script);
    });
}
async function imageElement(blob) {
    const url = URL.createObjectURL(blob);
    try {
        const image = new Image();
        await new Promise((resolve,reject) => {
            image.onload = resolve;
            image.onerror = reject;
            image.src = url;
        });
        return image;
    } finally { URL.revokeObjectURL(url); }
}
async function decodePhoto(blob,heic) {
    try {
        if (typeof createImageBitmap === 'function') return await createImageBitmap(blob,{imageOrientation:'from-image'});
    } catch {}
    try { return await imageElement(blob); }
    catch {
        if (!heic) throw new Error('This photo could not be opened. Try a JPEG or PNG.');
    }
    try {
        const {heicTo} = await import('./heic/heic-to.min.js');
        const converted = await heicTo({blob,type:'image/jpeg',quality:0.9});
        return await imageElement(converted);
    } catch { throw new Error('This HEIC photo could not be converted. Retake it or use a JPEG copy.'); }
}
function ocrFields(text) {
    const result = {};
    const lines = text.split(/\r?\n/).map(line => line.trim()).filter(Boolean);
    const label = pattern => {
        const line = lines.find(item => pattern.test(item));
        return line ? line.replace(pattern,'').trim() : '';
    };
    const add = (key,value) => {
        if (value && value.length <= 190 && !/[�|<>]/.test(value)) result[key] = value;
    };
    const emails = [...new Set(text.match(/[\w.+-]+@[\w.-]+\.[a-z]{2,}/gi) ?? [])];
    add('email',emails[0]);
    add('secondary_email',emails[1]);
    const noEmail = text.replace(/[\w.+-]+@[\w.-]+\.[a-z]{2,}/gi,'');
    add('website',noEmail.match(/(?:https?:\/\/|www\.)[\w.-]+(?:\/[^\s,]*)?/i)?.[0]);
    const mobile = label(/^(?:mobile|mob|cell)\s*[:.]\s*/i);
    if (/^\+[1-9][0-9 ()-]*$/.test(mobile) && /^[1-9][0-9]{6,14}$/.test(mobile.replace(/\D/g,''))) add('mobile',mobile);
    for (const [key,pattern] of Object.entries({
        telephone:/^(?:tel(?:ephone)?|phone|office)\s*[:.]\s*/i, whatsapp:/^whatsapp\s*[:.]\s*/i,
        address:/^(?:address|registered office)\s*:\s*/i, city:/^city\s*:\s*/i, state:/^state\s*:\s*/i,
        country:/^country\s*:\s*/i, postal_code:/^(?:postal code|pin code|zip)\s*:\s*/i,
        designation:/^(?:designation|title|position)\s*:\s*/i, company:/^company\s*:\s*/i,
    })) {
        const value = label(pattern);
        if (['telephone','whatsapp'].includes(key) && !/^\+?[0-9 ()-]{7,40}$/.test(value)) continue;
        add(key,value);
    }
    const name = label(/^name\s*:\s*/i);
    if (/^\p{L}[\p{L}.'’-]*(?: +\p{L}[\p{L}.'’-]*){0,5}$/u.test(name)) {
        const [first,...last] = name.split(/\s+/);
        add('first_name',first);
        add('last_name',last.join(' '));
    }
    return result;
}
