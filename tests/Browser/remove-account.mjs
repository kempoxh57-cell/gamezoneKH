// Run against a seeded local QA database. Only remove the account created by this run.
import assert from "node:assert/strict";
import { randomUUID } from "node:crypto";
import { chromium } from "playwright";
import { signInAdmin } from "./admin-login.mjs";

const baseURL = "http://127.0.0.1:8017";
assert.equal(process.env.QA_URL, baseURL);
const browser = await chromium.launch({ channel: process.env.BROWSER_CHANNEL || "chrome" });
const email = "customer-" + randomUUID().slice(0, 8) + "@example.test";
const password = "LocalTest" + randomUUID() + "4";

try {
    const admin = await browser.newPage({ baseURL, reducedMotion: "reduce" });
    const customer = await browser.newPage({ baseURL, reducedMotion: "reduce" });
    const errors = [];
    for (const page of [admin, customer]) {
        page.setDefaultTimeout(8000);
        page.on("pageerror", (error) => errors.push(error.message));
    }
    await customer.goto("/register");
    const login = customer.locator(".auth-box form");
    await login.locator("[name=name]").fill("Dara Sok");
    await login.locator("[name=email]").fill(email);
    await login.locator("[name=password]").fill(password);
    await login.locator("[name=password_confirmation]").fill(password);
    await login.locator("button[type=submit]").click();
    await customer.waitForURL("**/email/verify");
    await admin.goto("/login");
    await signInAdmin(admin);
    await admin.goto("/admin/users");
    const row = admin.locator("article.panel").filter({ hasText: email });
    await row.waitFor();
    const remove = row.getByRole("link", { name: "Remove account for " + email });
    await remove.click();
    await admin.getByRole("link", { name: "Cancel" }).click();
    await row.waitFor();
    await customer.goto("/account");
    assert.equal(customer.url(), baseURL + "/account");

    for (const width of [1440, 1920, 1024, 768, 375]) {
        await admin.setViewportSize({ width, height: 900 });
        assert.equal(await admin.evaluate(() => document.documentElement.scrollWidth), width);
        if (width === 375 || width === 1440)
            await row.screenshot({ path: "storage/logs/qa-users-" + width + ".png" });
    }
    await remove.click();
    await admin.waitForURL("**/remove");
    const panel = admin.locator("main .panel");
    assert.ok((await panel.innerText()).includes(email));
    assert.equal(await admin.evaluate(() => document.documentElement.scrollWidth), 375);
    await panel.screenshot({ path: "storage/logs/qa-remove-confirm.png" });
    await panel.getByRole("button", { name: "Remove account" }).click();
    await admin.waitForURL("**/admin/users");
    assert.equal(await row.count(), 0);
    await customer.goto("/account");
    await customer.waitForURL("**/login");
    await login.locator("[name=email]").fill(email);
    await login.locator("[name=password]").fill(password);
    await login.locator("button[type=submit]").click();
    await login.locator("[role=alert]").waitFor();
    assert.deepEqual(errors, []);
    console.log("Registration, cancel, five widths, removal, session logout and blocked login passed.");
} finally {
    await browser.close();
}
