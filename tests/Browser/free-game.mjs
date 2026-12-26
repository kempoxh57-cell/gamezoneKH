// Use only the isolated test server in drive-router.php.
import assert from "node:assert/strict";
import { chromium } from "playwright";
import { signInAdmin } from "./admin-login.mjs";

const baseURL = "http://127.0.0.1:8015";
const browser = await chromium.launch({
    channel: process.env.BROWSER_CHANNEL || "chrome",
});
try {
    const admin = await browser.newPage({ baseURL });
    const page = await browser.newPage({
        baseURL,
        viewport: { width: 375, height: 840 },
    });
    const errors = [];
    for (const p of [admin, page]) {
        p.setDefaultTimeout(10000);
        p.on("pageerror", (e) => errors.push(e.message));
    }

    await admin.goto("/login");
    await signInAdmin(admin);
    const form = admin.locator("[data-game-editor]");
    const upcoming = form.locator("[name=is_coming_soon]");
    const date = form.locator("[name=release_date]");
    const waitForEditor = () => admin.waitForFunction(
        () => document.querySelector("[data-game-editor]")?.noValidate,
    );
    await admin.goto("/admin/games/create");
    await waitForEditor();
    assert.equal(await date.evaluate((field) => field.required), true);
    await upcoming.check();
    assert.equal(await date.evaluate((field) => field.required), false);

    await admin.goto("/admin/games?q=Minecraft");
    await admin.click('a[href$="#download-settings"]');
    await waitForEditor();
    const editUrl = admin.url();
    const releaseDate = await date.inputValue();
    await upcoming.check();
    await date.fill("");
    await form.locator("button[type=submit]").click();
    await admin.waitForURL("**/admin/games");
    await page.goto("/store?q=Minecraft");
    const teaser = page.locator("#catalog .coming-soon");
    assert.equal((await teaser.innerText()).trim(), "Coming Soon");
    assert.equal(await page.locator("#catalog .zip-missing").count(), 0);
    await teaser.click();
    await page.waitForSelector(".details .coming-soon");
    assert.match(await page.locator(".facts").innerText(), /To be announced/);
    assert.equal(await page.locator(".details .zip-btn, .details [data-add]").count(), 0);
    for (const width of [768, 1024, 1440, 1920, 375]) {
        await page.setViewportSize({ width, height: 840 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    }
    await page.goto("/locale/km");
    await page.goto("/store?q=Minecraft");
    assert.equal((await teaser.innerText()).trim(), "មកដល់ឆាប់ៗនេះ");
    await page.goto("/locale/en");
    console.log("Coming Soon, date, Khmer label and five viewport sizes passed.");

    await admin.goto(editUrl);
    await waitForEditor();
    assert.ok(await upcoming.isChecked());
    await upcoming.uncheck();
    await date.fill(releaseDate);
    await form
        .locator("[name=download_url]")
        .fill(
            "https://drive.google.com/file/d/QA_drive-file/view?usp=sharing&resourcekey=abc",
        );
    await form.locator("[name=is_free]").check();
    await form.locator("[name=authorized]").check();
    assert.equal(await form.locator("[name=price]").inputValue(), "0");
    assert.equal(await form.locator("[name=is_available]").isDisabled(), true);
    await form.locator("button[type=submit]").click();
    await admin.waitForURL("**/admin/games");

    let downloads = 0;
    page.on("download", () => downloads++);
    page.on("request", (request) => {
        const url = new URL(request.url());
        if (/drive\.google|googleapis\.com|QA_drive-file/.test(url.href))
            errors.push("Drive request or file ID exposed to the browser");
    });
    const download = async (selector) => {
        const [file] = await Promise.all([
            page.waitForEvent("download"),
            page.locator(selector).first().click(),
        ]);
        assert.equal(new URL(file.url()).origin, baseURL);
        assert.match(new URL(file.url()).pathname, /^\/downloads\/file\//);
        assert.equal(file.suggestedFilename(), "qa-file.zip");
        assert.equal(await file.failure(), null);
    };
    await page.goto("/store?q=Minecraft");
    assert.match(await page.locator("#catalog").innerText(), /Free/);
    const freeLink = page.locator("#catalog [data-game-link]");
    assert.equal((await freeLink.innerText()).trim(), "Download");
    await freeLink.click();
    await page.waitForURL("**/games/minecraft-java-bedrock-edition-for-pc");
    assert.equal(downloads, 0);
    await page.locator(".details [data-free-download]").getByRole("button", { name: "Download" }).click();
    await page.waitForURL("**/login");
    await page.fill("[name=email]", "user@gamezone.test");
    await page.fill("[name=password]", "User123!");
    await page.click(".auth-box button");
    await page.waitForURL("**/games/minecraft-java-bedrock-edition-for-pc");
    assert.equal(await page.locator(".details [data-add]").count(), 0);
    await download(".details .zip-btn");
    await page.goto("/store?q=Minecraft");
    assert.equal((await freeLink.innerText()).trim(), "Download");
    await freeLink.click();
    await page.waitForSelector(".details .owned-badge");
    assert.equal(downloads, 1);
    assert.equal(await page.locator(".details [data-zip-checkout]").count(), 0);
    await page.goto("/account/library?q=Minecraft");
    assert.equal(await page.locator(".library-card").count(), 1);
    await download(".library-card .zip-btn");
    assert.equal(downloads, 2);
    assert.deepEqual(errors, []);
    console.log(
        "Admin free setting, guest login, mobile download and library re-download passed.",
    );
} finally {
    await browser.close();
}
