// Use a dedicated fresh QA database in test mode on port 8011.
import { chromium } from "playwright";
import { readFile } from "node:fs/promises";
import assert from "node:assert/strict";
import { signInAdmin } from "./admin-login.mjs";
const baseURL = process.env.QA_URL || "http://127.0.0.1:8011";
assert.match(baseURL, /^http:\/\/127\.0\.0\.1:801[135]$/);
const drive = baseURL.endsWith(":8015");
const host = drive
    ? "https://drive.google.com/file/d/QA_drive-file/view"
    : "https://files.example.invalid/forza/qa-file.zip?asset=a%2Bb&version=1";
const browser = await chromium.launch({
    channel: process.env.BROWSER_CHANNEL || "chrome",
});
const page = await browser.newPage({
    baseURL,
    viewport: { width: 1440, height: 950 },
    reducedMotion: "reduce",
});
const errors = [];
page.setDefaultTimeout(11000);
page.on("pageerror", (e) => errors.push(e.message));
page.on("request", (r) => {
    if (drive && /drive\.google|googleapis\.com|QA_drive-file/.test(r.url()))
        errors.push("Drive request or file ID exposed to the browser");
    if (
        r.isNavigationRequest() &&
        r.frame() === page.mainFrame() &&
        new URL(r.url()).origin !== baseURL &&
        r.url() !== host
    )
        errors.push(r.url());
});
async function inspectGameLinks(scope, label, owned = false) {
    const links = await page.locator(scope + " [data-game-link]").evaluateAll((nodes) =>
        nodes.map((link) => ({
            label: link.textContent.trim(),
            url: link.href,
            unavailable: !!link.parentElement.querySelector(".zip-missing"),
            titleUrl: link.closest(".game-card, .swiper-slide, .zip-suggestion")
                ?.querySelector(".card-title, h1 a, .cart-line")?.href,
        })),
    );
    assert.ok(links.length, label);
    for (const link of links) {
        if (new URL(link.url).pathname === "/games/forza-horizon-5") {
            assert.equal(link.label, owned ? "Download" : "Buy Now");
        } else if (link.unavailable) {
            assert.equal(link.label, "Buy Now");
        } else {
            assert.ok(["Buy Now", "Download"].includes(link.label));
        }
        assert.equal(new URL(link.url).origin, baseURL);
        assert.match(new URL(link.url).pathname, /^\/games\/[^/]+$/);
        if (link.titleUrl) assert.equal(link.url, link.titleUrl);
    }
    assert.equal(await page.locator(scope + " [data-zip-game]").count(), 0);
    console.log(label, links.length, "game links");
}
async function inspect(scope, label) {
    const controls = await page
        .locator(scope + " [data-zip-game]")
        .evaluateAll((nodes) =>
            nodes.map((el) => {
                const button = el.querySelector(".zip-btn");
                const id = el.dataset.zipGame;
                const destination = button.href || button.form?.action;
                return {
                    id,
                    label: button.textContent.trim(),
                    target: destination,
                    disabled: button.disabled || false,
                };
            }),
        );
    assert.ok(controls.length, label);
    for (const c of controls) {
        const expected = c.disabled ? "Unavailable"
            : c.target.includes("/library/") ? "Download" : "Buy Now";
        assert.equal(c.label, expected);
        if (!c.disabled)
            assert.ok(
                [
                    baseURL + "/games/" + c.id + "/download",
                    baseURL + "/library/" + c.id + "/download",
                ].includes(c.target),
                JSON.stringify(c),
            );
    }
    assert.equal(
        await page
            .locator(
                'a[href*="steampowered.com"],a[href*="minecraft.net"],.store-link',
            )
            .count(),
        0,
    );
    console.log(label, controls.length, "ZIP buttons");
}
async function file(selector) {
    const [download] = await Promise.all([
        page.waitForEvent("download"),
        page.locator(selector).first().click(),
    ]);
    const bytes = await readFile(await download.path());
    if (drive) {
        assert.equal(new URL(download.url()).origin, baseURL);
        assert.match(new URL(download.url()).pathname, /^\/downloads\/file\/\d+\/\d+\/[a-z0-9-]+\.zip$/);
    }
    assert.equal(download.suggestedFilename(), "qa-file.zip");
    assert.equal(bytes.subarray(0, 2).toString(), "PK");
    assert.equal(bytes.length, 22);
    return bytes;
}
try {
    const admin = await browser.newPage({ baseURL });
    await admin.goto("/login");
    await signInAdmin(admin);
    await admin.goto("/admin/games?q=Forza+Horizon+5");
    await admin.click('a[href$="#download-settings"]');
    const form = admin.locator("[data-game-editor]");
    await admin.waitForFunction(
        () => document.querySelector("[data-game-editor]")?.noValidate,
    );
    await form.locator("input[name=download_url]").fill(host);
    assert.equal(
        await form.locator("select[name=delivery_type]").inputValue(),
        "link",
    );
    if (drive) {
        const release = admin.locator("[data-version-editor]");
        assert.equal(await release.locator("[name=download_url]").inputValue(), host);
        await release.locator("[name=version]").fill("2.0");
        await release.locator("[name=authorized]").check();
        await release.locator("button[type=submit]").click();
        await admin.waitForSelector("text=published and owners notified");
        await admin.waitForFunction(
            () => document.querySelector("[data-game-editor]")?.noValidate,
        );
        assert.equal(await form.locator("[name=download_url]").inputValue(), host);
        assert.match(await release.innerText(), /reuse the current file/);
        console.log("Published a private Drive ZIP version without a local upload.");
    }
    await form.locator("input[name=price]").fill("8.50");
    await form.locator("[name=is_available]").check();
    await form.locator("[name=authorized]").check();
    await form.locator("button[type=submit]").click();
    await admin.waitForURL("**/admin/games");
    await admin.close();

    // Intercept the external file host locally. No real game file is involved.
    await page.route("https://files.example.invalid/**", async (route) => {
        assert.equal(route.request().url(), host);
        await route.fulfill({
            contentType: "application/zip",
            headers: {
                "Content-Disposition": 'attachment; filename="qa-file.zip"',
            },
            body: Buffer.concat([
                Buffer.from([80, 75, 5, 6]),
                Buffer.alloc(18),
            ]),
        });
    });
    await page.goto("/");
    assert(!(await page.content()).includes("files.example.invalid"));
    await inspectGameLinks(".hero", "hero");
    await inspectGameLinks(".shelf", "shelves");
    const hero = page.locator(".swiper-slide-active [data-game-link]");
    const heroUrl = await hero.getAttribute("href");
    await hero.click();
    await page.waitForURL(baseURL + heroUrl);
    await page.waitForSelector(".details");
    await page.goto("/store");
    await inspectGameLinks("#catalog", "store");
    await page.goto("/store?page=2");
    await inspectGameLinks("#catalog", "store second page");
    await page.click(".search-trigger");
    await page.fill("#suggest", "Forza Horizon 5");
    await page.waitForSelector("#matches [data-game-link]");
    await inspectGameLinks("#matches", "search");
    await page.click("#matches [data-game-link]");
    await page.waitForURL("**/games/forza-horizon-5");
    await page.locator(".details").getByRole("button", { name: "Buy Now" }).click();
    await page.waitForURL("**/login");
    await page.fill("[name=email]", "user@gamezone.test");
    await page.fill("[name=password]", "User123!");
    await page.click(".auth-box button");
    await page.waitForURL("**/games/forza-horizon-5");
    await inspect(".details", "selected game");
    await inspect(".shelf", "related games");
    await page.click(".details [data-wish] button");
    await page.waitForSelector(".details [data-heart].saved");
    await page.goto("/wishlist");
    await inspect("main", "wishlist");
    await page
        .locator(".game-card")
        .filter({ hasText: "Forza Horizon 5" })
        .locator(".zip-btn")
        .click();
    await page.waitForSelector(".qr-frame img");
    assert.match(await page.innerText("main"), /\$8\.50/);
    await page.click('button:has-text("Simulate Payment Success")');
    await page.waitForURL("**/success");
    const bytes = await file(".pay-product .zip-btn");
    await page.goto("/account/library?q=Forza+Horizon+5");
    await inspect("main", "library");
    assert.deepEqual(await file(".library-actions .zip-btn"), bytes);
    await page.goto("/games/forza-horizon-5");
    assert.deepEqual(await file(".details .zip-btn"), bytes);
    await page.goto("/store?q=Forza+Horizon+5");
    await inspectGameLinks("#catalog", "owned game", true);
    await page.locator("[data-preview]").first().click();
    await inspectGameLinks("dialog", "game preview", true);
    await page.click("dialog [data-game-link]");
    await page.waitForURL("**/games/forza-horizon-5");
    await page.waitForSelector(".details .owned-badge");
    assert.deepEqual(await file(".details .zip-btn"), bytes);
    if (drive) {
        // A rejected signed link should render an error, never save the response as a file.
        let unexpectedDownloads = 0;
        const onDownload = () => unexpectedDownloads++;
        page.on("download", onDownload);
        await page.route("**/library/*/download-link", async (route) => {
            const response = await route.fetch();
            const json = await response.json();
            json.url += "&invalid=1";
            await route.fulfill({ response, json });
        }, { times: 1 });
        await page.locator(".details .zip-btn").first().click();
        await page.getByRole("heading", { name: "Download unavailable" }).waitFor();
        assert.equal(unexpectedDownloads, 0);
        page.off("download", onDownload);
        await page.getByRole("link", { name: "Go to My Library" }).click();
        await page.waitForURL("**/account/library");
        assert.deepEqual(await file(".library-actions .zip-btn"), bytes);
        console.log("Rejected link displayed a retry page and a fresh download succeeded.");

        const manager = await browser.newPage({ baseURL });
        manager.setDefaultTimeout(10000);
        await manager.goto("/login");
        await signInAdmin(manager);
        await manager.goto("/admin/games?q=Forza+Horizon+5");
        const remove = manager.getByRole("button", { name: /Delete Forza Horizon 5/ });
        manager.once("dialog", (dialog) => dialog.dismiss());
        await remove.click();
        await remove.waitFor();
        manager.once("dialog", (dialog) => dialog.accept());
        await remove.click();
        await manager.getByText("No games found.").waitFor();
        await manager.getByRole("link", { name: "Trash", exact: true }).click();
        await manager.getByRole("button", { name: "Restore as archived" }).waitFor();
        await page.reload();
        assert.deepEqual(await file(".library-actions .zip-btn"), bytes);
        await manager.getByRole("button", { name: "Restore as archived" }).click();
        await manager.goto("/admin/games?q=Forza+Horizon+5");
        await manager.locator("h3 .tag", { hasText: "Archived" }).waitFor();
        await manager.getByRole("button", { name: "Restore", exact: true }).click();
        await manager.getByRole("link", { name: "View in store" }).waitFor();
        await manager.close();
        console.log("Delete cancellation, Trash, paid Drive re-download and restore passed.");
    }
    assert.deepEqual(errors, []);
    console.log(
        "Guest return, QR, success, preview and repeated ZIP downloads passed.",
    );
} finally {
    await browser.close();
}
