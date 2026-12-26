// Use a disposable, freshly seeded local QA database, launched on port 8011.
import { chromium } from "playwright";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
const browser = await chromium.launch({
    channel: process.env.BROWSER_CHANNEL || "chrome",
    headless: true,
});
const errors = [];
const signIn = async (email, password, width) => {
    const context = await browser.newContext({
        viewport: { width, height: 900 },
        baseURL: "http://127.0.0.1:8011",
        reducedMotion: "reduce",
    });
    const p = await context.newPage();
    p.on("pageerror", (e) => errors.push(e.message));
    p.on("response", (r) => {
        if (r.status() >= 400) errors.push(r.status() + " " + r.url());
    });
    p.setDefaultTimeout(8000);
    await p.goto("/login");
    await p.fill("[name=email]", email + "@gamezone.test");
    await p.fill("[name=password]", password);
    await p.click(".auth-box button");
    await p.waitForURL(email === "admin" ? "**/admin" : "**/account");
    return p;
};
try {
    const customer = await signIn("user", "User123!", 375);
    const admin = await signIn("admin", "Admin123!", 1440);
    admin.on("dialog", (dialog) => dialog.accept());
    await admin.goto("/admin/downloads?q=Ashen");
    const previousDownloads = await admin.locator("article.panel").count();
    await customer.goto("/games/ashen-crown");
    await customer.click("button[name=buy]");
    await customer.waitForURL("**/orders/*");
    const order = new URL(customer.url()).pathname;
    await customer.waitForSelector(".qr-frame img");
    assert.match(await customer.innerText("main"), /Waiting for Payment/);
    assert.equal(await customer.locator("input[type=file]").count(), 0);
    assert.equal(await customer.locator("[data-download-game]").count(), 0);
    await customer.waitForResponse(
        (r) => r.url().endsWith(order + "/status") && r.ok(),
    );
    const observer = await customer.context().newPage();
    await observer.goto(customer.url());
    const checkLayout = async (step) => {
        for (const width of [1920, 1440, 1024, 768, 375]) {
            await customer.setViewportSize({ width, height: 930 });
            await customer.waitForTimeout(200);
            assert.equal(
                await customer.evaluate(
                    () => document.documentElement.scrollWidth,
                ),
                width,
                step + " overflow " + width,
            );
            if ([375, 1440].includes(width))
                await customer.screenshot({
                    path: "storage/logs/" + step + width + ".jpg",
                    quality: 85,
                });
        }
    };
    await checkLayout("qr");
    await customer.click('button:has-text("Simulate Payment Success")');
    await customer.waitForURL("**/success");
    await observer.waitForURL("**/success", { timeout: 12000 });
    await observer.close();
    await customer.waitForSelector(".pay-product");
    assert.match(await customer.innerText("main"), /Payment Successful!/);
    await checkLayout("success");
    await customer.click(".pay-keys summary");
    assert.match(await customer.innerText("main code"), /^DEMO-/);
    console.log(
        "Direct purchase, polling, simulation, automatic redirect, responsive QR and success pages passed",
    );
    const invoice = await customer.request.get(order + "/invoice");
    assert.equal(invoice.status(), 200);
    assert.equal((await invoice.body()).subarray(0, 4).toString(), "%PDF");
    const getZip = async (page, locator) => {
        const [file] = await Promise.all([
            page.waitForEvent("download"),
            locator.click(),
        ]);
        const buffer = await readFile(await file.path());
        assert.equal(buffer.subarray(0, 2).toString(), "PK");
        assert.ok(buffer.includes("Play.html"));
        return { buffer, name: file.suggestedFilename() };
    };
    const first = await getZip(
        customer,
        customer.locator(".pay-product [data-download-game]"),
    );
    assert.match(first.name, /^ashen-crown-v[\d.]+\.zip$/);
    await customer.goto("/account/notifications");
    assert.match(await customer.innerText("main"), /Purchase confirmed/);
    await admin.goto("/admin/games?q=Ashen");
    await admin.click('a[href$="/edit"]');
    const form = admin.locator('form[action$="/version"]');
    const version = "2." + Date.now();
    await form.locator("[name=version]").fill(version);
    await form
        .locator("[name=game_zip]")
        .setInputFiles({ ...first, mimeType: "application/zip" });
    await form.locator("[name=release_notes]").fill("QA release");
    await form.locator("button").click();
    await admin.waitForSelector("text=published and owners notified");
    const returning = await signIn("user", "User123!", 1440);
    await returning.goto("/account/notifications");
    await returning
        .locator("a.panel", { hasText: "New update available" })
        .first()
        .click();
    await returning.waitForSelector("[data-update-badge]");
    assert.match(await returning.innerText(".library-card"), /QA release/);
    await admin.goto("/admin/games?q=Ashen");
    await admin.click('form[action$="/archive"] button');
    await admin.waitForSelector("button:has-text('Restore')");
    await returning.goto("/account/library?filter=updates&q=Ashen");
    await returning.waitForSelector(".badge-archived");
    const count = Number(
        await returning.locator("[data-dl-count]").innerText(),
    );
    const latest = await getZip(
        returning,
        returning.locator(".library-card [data-download-game]"),
    );
    assert.equal(latest.name, "ashen-crown-v" + version + ".zip");
    await returning.waitForFunction(
        (expected) =>
            Number(document.querySelector("[data-dl-count]")?.textContent) ===
            expected,
        count + 1,
    );
    assert.equal(await returning.locator("[data-update-badge]").count(), 0);
    await returning.click(".library-actions .secondary");
    await returning.waitForSelector(".owned-badge");
    assert.equal(await returning.locator("#platform-order").count(), 0);
    await admin.goto("/admin/downloads?q=Ashen");
    assert.equal(
        await admin.locator("article.panel").count(),
        previousDownloads + 2,
    );
    await admin.goto("/admin/ownerships?q=user%40gamezone.test");
    await admin
        .locator('a[href="/admin' + order + '"]')
        .first()
        .click();
    await admin.check("[name=verified]");
    await admin.fill("[name=note]", "QA fixture refund");
    await admin.click("button:has-text('Record refund')");
    await admin.waitForSelector("text=KHQR · refunded");
    await customer.goto("/account/library?q=Ashen");
    assert.equal(await customer.locator(".library-card").count(), 0);
    await admin.goto("/admin/games?q=Ashen");
    await admin.click("button:has-text('Restore')");
    await admin.waitForSelector("button:has-text('Archive')");
    console.log(
        "Mobile download, update notice, fresh login, archived re-download, admin history and full refund passed",
    );
    assert.deepEqual(errors, []);
    console.log(
        "Instant fulfillment, test key, notification and PDF delivery passed",
    );
} finally {
    await browser.close();
}
