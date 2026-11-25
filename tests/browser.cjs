'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium, webkit, devices } = require(process.env.GM_TEST_PLAYWRIGHT || 'playwright');

const address = process.env.GM_TEST_URL || 'http://127.0.0.1:8080/index.php';
const engine = process.env.GM_TEST_ENGINE || 'chromium';
const profile = engine === 'webkit' ? webkit : chromium;
const sample = name => path.join(__dirname, 'fixtures', name + '.png');

async function checkLayout(page, name) {
    const body = await page.evaluate(() => ({
        width: document.documentElement.clientWidth,
        content: document.documentElement.scrollWidth,
    }));
    assert.ok(body.content <= body.width + 1, name + ' page overflows: ' + JSON.stringify(body));
}

async function run() {
    const browser = await profile.launch({
        ...(engine === 'chromium' && process.env.GM_TEST_CHROMIUM ? { executablePath: process.env.GM_TEST_CHROMIUM } : {}),
    });
    try {
        for (const device of ['Desktop Chrome', 'iPhone 13', 'iPhone SE', 'iPhone 320px', 'iPhone 430px', 'Pixel 7']) {
            if (engine === 'webkit' && !device.startsWith('iPhone')) continue;
            const { defaultBrowserType, ...settings } = devices[device] ?? devices['iPhone SE'];
            if (device === 'iPhone 320px') settings.viewport = {width:320,height:568};
            if (device === 'iPhone 430px') settings.viewport = {width:430,height:932};
            const context = await browser.newContext(settings);
            const page = await context.newPage();
            await page.goto(address + '?page=login');
            await page.locator('[name=email]').fill('admin@example.test');
            await page.locator('[name=login_password]').fill(process.env.GM_TEST_ADMIN_PASSWORD || 'Admin-Private-Test-123');
            await page.getByRole('button', { name: 'Sign in' }).click();
            await page.getByRole('heading', { name: 'Dashboard', exact: true }).waitFor();
            for (const route of ['dashboard','contacts','scan','followups','master','employees','reports','settings','opportunities','opportunity','conference','meetings','meeting','relationships','interaction','mail','mail-compose','reminders','integrations']) {
                const response = await page.goto(address + '?page=' + route);
                assert.equal(response.status(),200,route);
                await checkLayout(page, device + ' ' + route);
            }
            if (settings.isMobile) {
                const quick = page.getByRole('navigation', {name:'Quick actions'});
                const scanLink = quick.getByRole('link', {name:'Scan Card',exact:true});
                assert.ok((await scanLink.boundingBox()).height >= 44);
                await page.locator('.mobile-menu summary').click();
                await checkLayout(page,device + ' expanded navigation');
                await page.locator('.mobile-menu summary').click();
                await scanLink.click();
                assert.equal(await page.locator('[data-side=front] [data-camera]').getAttribute('capture'),'environment');
                assert.equal(await page.locator('[name=front]').getAttribute('capture'),null);
                await page.locator('.multi-picker summary').first().click();
                await checkLayout(page,device + ' expanded picker');
                await page.locator('.multi-picker summary').first().click();
            }
            if (device === 'iPhone 13') {
                const front = page.locator('[data-side=front]');
                await page.locator('[name=front]').setInputFiles(path.join(__dirname,'fixtures','front.heic'));
                await front.locator('canvas').waitFor();
                await front.getByRole('button',{name:'Remove photo'}).click();
                await page.locator('[name=front]').setInputFiles(sample('front'));
                await page.locator('[name=back]').setInputFiles(sample('back'));
                await page.locator('[data-side=back] canvas').waitFor();
                const width = await front.locator('canvas').evaluate(canvas=>canvas.width);
                await front.getByRole('button',{name:'Rotate',exact:true}).click();
                assert.ok(await front.locator('canvas').evaluate(canvas=>canvas.width) < width);
                await front.getByRole('button',{name:'Reset edits'}).click();
                await front.locator('[data-crop] summary').click();
                await front.locator('[data-edge=left]').evaluate(range=>{ range.value='2'; range.dispatchEvent(new Event('input')); });
                assert.ok(await front.locator('canvas').evaluate(canvas=>canvas.width) < width);
                await front.getByRole('button',{name:'Reset edits'}).click();
                await checkLayout(page,device + ' opened scanner');
                let sent = 0;
                await page.route('**/index.php?page=ai-action',async route => {
                    sent++;
                    const body = route.request().postDataBuffer().toString('latin1');
                    assert.match(body,/name="vision_consent"\r\n\r\n1/);
                    assert.match(body,/name="front"; filename="front.jpg"/);
                    assert.match(body,/name="back"; filename="back.jpg"/);
                    await route.fulfill({json:{available:true,fields:{first_name:'Leena'}}});
                });
                await page.locator('#vision-button').click();
                await page.getByText('Confirm consent before sending photos to OpenAI.').waitFor();
                assert.equal(sent,0);
                await page.locator('#vision-consent').check();
                await page.locator('#vision-button').click();
                await page.locator('[data-field-suggestion=first_name]').waitFor();
                assert.equal(sent,1);
                assert.equal(await page.locator('[name=first_name]').inputValue(),'');
                await page.locator('#ocr-button').click();
                await page.locator('#ocr-status').filter({hasText:'The form changes only'}).waitFor({timeout:60000});
                assert.equal(await page.locator('#ocr-result').getAttribute('open'),null);
                const expectedFields = {
                    first_name:'Leena',last_name:'Shah',company:'Example Metals Ltd',designation:'Trading Director',
                    email:'leena@example.test',mobile:'+91 91234 56789',telephone:'+91 22345 67890',
                    website:'www.example.test',address:'29 Market Road',city:'Mumbai',country:'India',
                };
                for (const [name,expected] of Object.entries(expectedFields)) {
                    assert.equal(await page.locator('[name='+name+']').inputValue(),'',name);
                    await page.locator('[data-field-suggestion='+name+']').click();
                    assert.equal(await page.locator('[name='+name+']').inputValue(),expected,name);
                }
                await front.getByRole('button',{name:'Rotate',exact:true}).click();
                await page.locator('[name=back]').setInputFiles(path.join(__dirname,'fixtures','front.heic'));
                await page.locator('#vision-button').waitFor();
                await page.waitForFunction(() => !document.querySelector('#vision-button').disabled);
                await page.locator('[name=designation]').fill('Edited Trading Director');
                await page.getByRole('button',{name:'Save contact'}).click();
                const confirmation = page.getByText('Save this as a separate contact');
                if (await confirmation.isVisible()) {
                    await page.locator('[name=front]').setInputFiles(sample('front'));
                    await page.locator('[name=back]').setInputFiles(path.join(__dirname,'fixtures','front.heic'));
                    await page.waitForFunction(() => !document.querySelector('#vision-button').disabled);
                    await front.getByRole('button',{name:'Rotate',exact:true}).click();
                    await page.waitForFunction(() => !document.querySelector('#vision-button').disabled);
                    await page.locator('[name=confirm_duplicate]').check();
                    await page.getByRole('button',{name:'Save contact'}).click();
                }
                await page.getByText('Contact saved.', {exact:true}).waitFor();
                assert.equal(await page.locator('[name=designation]').inputValue(),'Edited Trading Director');
                const images = page.locator('.card-images img');
                assert.equal(await images.count(),2);
                await page.waitForFunction(() => [...document.querySelectorAll('.card-images img')].every(image => image.complete && image.naturalWidth));
                assert.equal(await page.getByAltText('Front of visiting card').evaluate(image=>image.naturalWidth),510);
                assert.equal(await page.getByAltText('Back of visiting card').evaluate(image=>image.naturalWidth),420);
            }
            console.log('PASS ' + engine + ' ' + device);
            await context.close();
        }
        if (process.env.GM_TEST_DATA_ENTRY === '1') {
            const { defaultBrowserType, ...settings } = devices['iPhone 13'];
            const context = await browser.newContext(settings);
            const page = await context.newPage();
            await page.goto(address + '?page=login');
            await page.locator('[name=email]').fill('entry-access@example.test');
            await page.locator('[name=login_password]').fill('Entry-Final-Fixture-123');
            await page.getByRole('button',{name:'Sign in'}).click();
            await page.getByRole('heading',{name:'Dashboard',exact:true}).waitFor();
            await page.locator('.mobile-menu summary').click();
            for (const forbidden of ['Reports','Settings','Product master','Employees','Archived Contacts','Integrations']) {
                assert.equal(await page.getByRole('link',{name:forbidden,exact:true}).count(),0);
            }
            await checkLayout(page,'restricted navigation');
            await page.getByRole('navigation',{name:'Quick actions'}).getByRole('link',{name:'Scan Card',exact:true}).click();
            await page.locator('[name=front]').setInputFiles(sample('front'));
            await page.locator('[data-side=front] canvas').waitFor();
            await page.locator('#ocr-button').click();
            await page.locator('[data-field-suggestion=first_name]').waitFor({timeout:60000});
            assert.equal((await page.goto(address + '?page=export')).status(),403);
            console.log('PASS ' + engine + ' Data Entry Executive iPhone navigation and device OCR');
            await context.close();
        }
    } finally {
        await browser.close();
    }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
