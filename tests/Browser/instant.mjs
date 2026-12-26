// Run against the private, freshly seeded local QA server described in README.md.
import { chromium } from 'playwright';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const browser = await chromium.launch({channel:process.env.BROWSER_CHANNEL || 'chrome'});
const baseURL = process.env.QA_URL || 'http://127.0.0.1:8011';
assert.match(baseURL, /^http:\/\/127\.0\.0\.1:801[13]$/);
const errors = [];
const context = await browser.newContext({baseURL,viewport:{width:375,height:844},isMobile:true,hasTouch:true});
context.on('page',page=>page.on('pageerror',e=>errors.push(e.message)));
const page = await context.newPage();
page.setDefaultTimeout(13000);
const capture = async (name) => {
    await page.waitForTimeout(650);
    await page.screenshot({path:'storage/logs/instant-'+name+'.jpg',quality:90,fullPage:true});
};
const download = async (link) => {
    const [file] = await Promise.all([page.waitForEvent('download'), link.click()]);
    const bytes = await readFile(await file.path());
    assert.equal(bytes.subarray(0,2).toString(),'PK');
    assert.ok(bytes.includes('Play.html'));
    assert.match(file.suggestedFilename(), /^neon-ronin-v1\.0\.0\.zip$/);
    return bytes;
};
try {
    await page.goto('/games/neon-ronin');
    await page.click('.details .zip-btn');
    await page.waitForURL('**/login');
    await page.fill('[name=email]','user@gamezone.test');
    await page.fill('[name=password]','User123!');
    const checks=[];
    page.on('request',r=>{if(r.url().endsWith('/status')) checks.push(Date.now())});
    await page.click('.auth-box button');
    await page.waitForURL('**/games/neon-ronin');
    await page.click('.details .zip-btn');
    await page.waitForSelector('.qr-frame img');
    const order=new URL(page.url()).pathname;
    assert.match(order,/^\/orders\/\d+$/);
    assert.equal(await page.locator('input[type=file]').count(),0);
    assert.match(await page.locator('.pay-qr').innerText(), /Waiting for Payment/);
    assert.match(await page.locator('.pay-qr').innerText(), /\$1\.00/);
    await capture('qr');
    await page.waitForResponse(r=>r.url().endsWith(order+'/status'));
    await page.waitForResponse(r=>r.url().endsWith(order+'/status'));
    const interval=checks.at(-1)-checks.at(-2);
    assert.ok(interval>2300&&interval<4200,'Polling interval '+interval);
    console.log('QR displayed, status poll interval',interval,'ms');
    const observer=await context.newPage();
    await observer.goto(order);
    await page.click('button:has-text("Simulate Payment Success")');
    await page.waitForURL('**/success');
    await page.waitForSelector('.pay-check');
    assert.match(await page.locator('main').innerText(),/Payment Successful!/);
    await capture('success');
    await observer.waitForURL('**/success');
    await observer.close();
    const first=await download(page.locator('.pay-product [data-download-game]'));
    await page.click('.pay-links a[href="/account/library"]');
    const card=page.locator('.library-card').filter({hasText:'Neon Ronin'});
    await card.waitFor();
    assert.deepEqual(await download(card.locator('[data-download-game]')),first);
    await page.goto('/games/neon-ronin');
    assert.equal(await page.locator('.details [name=buy]').count(),0);
    assert.match(await page.locator('.details').innerText(),/Download/);
    assert.deepEqual(errors,[]);
    console.log('Guest Buy Now, login, test QR, payment redirect, ownership, ZIP, library and repeat download passed.');
} finally {
    await browser.close();
}
