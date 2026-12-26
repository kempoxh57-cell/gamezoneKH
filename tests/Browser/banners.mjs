import assert from "node:assert/strict";
import { chromium } from "playwright";
import { signInAdmin } from "./admin-login.mjs";

// Run only against the isolated, freshly seeded SQLite test server.
const baseURL = process.env.QA_URL;
assert.equal(baseURL, "http://127.0.0.1:8018");
assert.equal(process.env.DB_CONNECTION, "sqlite");
assert.match(process.env.DB_DATABASE, /testing[\\/]banners-[a-f0-9]+[\\/]test\.sqlite$/);
const browser = await chromium.launch({ channel: process.env.BROWSER_CHANNEL || "chrome" });
const page = await browser.newPage({ baseURL, reducedMotion: "reduce" });
const errors = [];
page.on("pageerror", (e) => errors.push(e.message));
page.on("response", (r) => {
    if (r.url().startsWith(baseURL) && r.status() >= 400) errors.push(r.status() + " " + r.url());
});
page.setDefaultTimeout(9000);
const rows = page.locator("[data-row]");
const first = rows.first();
const picker = page.locator("[data-picker-button]");
const preview = page.locator("[data-banner-preview]");
const submit = page.locator("[data-banner-form] button[type=submit]");
const path = "/admin/banners";
async function checkLayout(width, lang) {
    await page.setViewportSize({ width, height: 980 });
    await page.evaluate(() => document.fonts.ready);
    const overflow = await page.evaluate(() => [...document.querySelectorAll(
        ".banner-editor, .banner-row, .banner-controls, .banner-manager, .banner-upload"
    )].filter((el) => el.scrollWidth > el.clientWidth + 1).map((el) => el.className));
    assert.deepEqual(overflow, [], "Layout overflow " + lang + " " + width + " " + overflow);
    if (width === 375 || width === 1440) {
        await page.screenshot({ path: "storage/logs/qa-banners-" + lang + "-" + width + ".png" });
    }
}
try {
    await page.goto("/login");
    await signInAdmin(page);
    await page.goto(path);
    await picker.waitFor();
    assert.equal(await rows.count(), 5);
    for (const lang of ["en", "km"]) {
        if (lang === "km") {
            await page.locator('[href="/locale/km"]').click();
            await page.locator('[data-banners][lang="km"]').waitFor();
        }
        for (const width of [375, 768, 1024, 1920, 1440]) await checkLayout(width, lang);
    }
    await page.locator('[href="/locale/en"]').click();
    await page.setViewportSize({ width: 375, height: 812 });
    await picker.click();
    await page.locator("#banner-options input").fill("minecraft");
    await page.locator("[data-choices] button:visible").first().click();
    assert.match(await preview.locator("h2").innerText(), /Minecraft/i);
    await page.setViewportSize({ width: 1440, height: 980 });
    await picker.click();
    const search = page.locator("#banner-options input");
    await search.fill("unlisted name");
    assert.ok(await page.locator("#banner-options small").isVisible());
    await search.fill("minecraft");
    await search.press("Enter");
    const name = await preview.locator("h2").innerText();
    assert.match(name, /Minecraft/i);
    const upload = page.locator("input[name=image]");
    const [chooser] = await Promise.all([
        page.waitForEvent("filechooser"),
        page.locator(".banner-upload .btn").click(),
    ]);
    await chooser.setFiles("public/art/0.webp");
    assert.match(await preview.locator("img").getAttribute("src"), /^blob:/);
    await page.locator("[data-clear]").click();
    assert.doesNotMatch(await preview.locator("img").getAttribute("src"), /^blob:/);
    await upload.setInputFiles("public/art/0.webp");
    await page.locator("input[name=position]").check();
    await submit.click();
    await page.waitForSelector("[data-row]:nth-child(6)");
    assert.equal(await first.locator("strong").innerText(), name);
    const added = await first.getAttribute("data-row");
    const row = page.locator('[data-row="' + added + '"]');
    const art = await row.locator("img").getAttribute("src");
    assert.match(art, /^\/storage\/banners\//);
    const home = await browser.newPage({ baseURL, reducedMotion: "reduce" });
    await home.goto("/");
    assert.equal(await home.locator(".scene").first().getAttribute("src"), art);
    assert.ok(await home.locator(".scene").first().evaluate((img) => img.naturalWidth > 0));
    await row.locator(".banner-status").click();
    await row.locator('[aria-pressed="false"]').waitFor();
    await home.reload();
    assert.ok(!(await home.locator(".hero h1").allInnerTexts()).includes(name));
    await row.locator(".banner-status").click();
    await row.locator('[aria-pressed="true"]').waitFor();
    await row.locator("[data-move] button").last().click();
    await page.locator('[data-row="' + added + '"]:nth-child(2)').waitFor();
    await row.locator("[data-grip]").dragTo(first);
    await page.locator('[data-row="' + added + '"]:first-child').waitFor();
    await page.reload();
    assert.equal(await first.getAttribute("data-row"), added);
    await first.locator('a.icon').click();
    await picker.waitFor();
    await page.locator("input[name=reset_image]").check();
    assert.notEqual(await preview.locator("img").getAttribute("src"), art);
    await submit.click();
    await page.waitForURL(baseURL + path);
    await home.reload();
    assert.notEqual(await home.locator(".scene").first().getAttribute("src"), art);
    await page.setViewportSize({ width: 375, height: 800 });
    await row.locator("[data-move] button").last().click();
    await page.locator('[data-row="' + added + '"]:nth-child(2)').waitFor();
    page.once("dialog", (d) => d.dismiss());
    await row.locator("[data-confirm] button").click();
    assert.equal(await rows.count(), 6);
    page.once("dialog", (d) => d.accept());
    await row.locator("[data-confirm] button").click();
    await row.waitFor({ state: "detached" });
    assert.equal(await rows.count(), 5);
    assert.deepEqual(errors, []);
    console.log("Banners passed in Chrome · EN/KM, 5 widths, search, upload, show/hide, arrows, drag, homepage, reset and remove.");
} catch (error) {
    await page.screenshot({ path: "storage/logs/qa-banners-error.png" });
    console.error(errors, page.url());
    throw error;
} finally {
    await browser.close();
}
