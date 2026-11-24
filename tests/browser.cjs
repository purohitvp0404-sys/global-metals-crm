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
        for (const device of ['Desktop Chrome', 'iPhone 13', 'iPhone SE', 'Pixel 7']) {
            if (engine === 'webkit' && !device.startsWith('iPhone')) continue;
            const { defaultBrowserType, ...settings } = devices[device];
            const context = await browser.newContext(settings);
            const page = await context.newPage();
            await page.goto(address + '?page=login');
            await page.locator('[name=email]').fill('admin@example.test');
            await page.locator('[name=login_password]').fill(process.env.GM_TEST_ADMIN_PASSWORD || 'Admin-Private-Test-123');
            await page.getByRole('button', { name: 'Sign in' }).click();
            await page.getByRole('heading', { name: 'Dashboard', exact: true }).waitFor();
            for (const route of ['dashboard','contacts','scan','followups','master','employees','reports','settings','meetings','meeting','relationships','interaction','mail','mail-compose','reminders','integrations']) {
                const response = await page.goto(address + '?page=' + route);
                assert.equal(response.status(),200,route);
                await checkLayout(page, device + ' ' + route);
            }
            if (settings.isMobile) {
                const quick = page.getByRole('navigation', {name:'Quick actions'});
                const scanLink = quick.getByRole('link', {name:'Scan Card',exact:true});
                assert.ok((await scanLink.boundingBox()).height >= 44);
                await scanLink.click();
                assert.equal(await page.locator('[name=front]').getAttribute('capture'),'environment');
                await page.getByRole('link',{name:'Upload existing images'}).click();
                assert.equal(await page.locator('[name=front]').getAttribute('capture'),null);
            }
            if (device === 'iPhone 13') {
                await page.locator('[name=front]').setInputFiles(sample('front'));
                await page.locator('[name=back]').setInputFiles(sample('back'));
                await page.locator('#ocr-button').click();
                await page.locator('#ocr-status').filter({ hasText: 'Review and correct' }).waitFor({ timeout: 60000 });
                for (const [name, expected] of Object.entries({
                    first_name:'Leena',last_name:'Shah',company:'Example Metals Ltd',designation:'Trading Director',
                    email:'leena@example.test',mobile:'+91 91234 56789',telephone:'+91 22345 67890',
                    website:'www.example.test',address:'29 Market Road',city:'Mumbai',country:'India',
                })) assert.equal(await page.locator('[name='+name+']').inputValue(),expected,name);
                await page.locator('[name=designation]').fill('Edited Trading Director');
                await page.getByRole('button',{name:'Save contact'}).click();
                const confirmation = page.getByText('Save this as a separate contact');
                if (await confirmation.isVisible()) {
                    await page.locator('[name=front]').setInputFiles(sample('front'));
                    await page.locator('[name=back]').setInputFiles(sample('back'));
                    await page.locator('[name=confirm_duplicate]').check();
                    await page.getByRole('button',{name:'Save contact'}).click();
                }
                await page.getByText('Contact saved.', {exact:true}).waitFor();
                assert.equal(await page.locator('[name=designation]').inputValue(),'Edited Trading Director');
                const images = page.locator('.card-images img');
                assert.equal(await images.count(),2);
                await page.waitForFunction(() => [...document.querySelectorAll('.card-images img')].every(image => image.complete && image.naturalWidth));
            }
            console.log('PASS ' + engine + ' ' + device);
            await context.close();
        }
    } finally {
        await browser.close();
    }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
