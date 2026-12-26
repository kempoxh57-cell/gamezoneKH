import { chromium } from "playwright";
import assert from "node:assert/strict";
import { signInAdmin } from "./admin-login.mjs";

const browser = await chromium.launch({
    channel: process.env.BROWSER_CHANNEL || "chrome",
    headless: true,
});
const baseURL = process.env.APP_URL || "http://127.0.0.1:8000";
assert.ok(["127.0.0.1", "localhost"].includes(new URL(baseURL).hostname));
const errors = [];
const watch = (p) => {
    p.on("pageerror", (e) => errors.push(e.message));
    p.on("response", (r) => {
        if (r.url().startsWith(baseURL) && r.status() >= 400)
            errors.push(r.status() + " " + r.url());
    });
    p.setDefaultTimeout(14000);
};
try {
    const page = await browser.newPage({
        baseURL,
        viewport: { width: 1440, height: 900 },
    });
    watch(page);
    await page.goto("/");
    await page.waitForTimeout(2000);
    await page.click(".pause");
    await page.click(".thumbs button:nth-child(2)");
    await page.waitForSelector(
        '.swiper-slide-active h1:has-text("Red Dead Redemption 2")',
    );
    await page.waitForTimeout(850);
    await page.click(".swiper-slide-active .watch");
    const viewer = page.locator("#viewer");
    await viewer.locator("iframe").waitFor();
    assert.match(
        await viewer.locator("iframe").getAttribute("src"),
        /g-WKpapqVU8.*autoplay=1/,
    );
    assert.match(
        await viewer.locator("footer a").getAttribute("href"),
        /g-WKpapqVU8/,
    );
    await page.keyboard.press("Escape");
    await viewer.locator("iframe").waitFor({ state: "detached" });
    await page.click(".search-trigger");
    await page.fill("#suggest", "Forza Horizon 5");
    await page.click("#matches [data-game-link]");
    await page.waitForSelector(".details");
    await page.waitForSelector(".actions .zip-btn");
    assert.equal(await page.locator(".gallery button").count(), 4);
    await page.click(".gallery button:first-child");
    await viewer.locator("img").waitFor();
    await viewer.locator("button").first().click();
    await page.goto("/store");
    await page.fill("#filters input[type=search]", "Cyberpunk");
    await page.waitForFunction(
        () => document.querySelectorAll(".game-card").length === 1,
    );
    await page.locator(".game-card [data-preview]").first().click();
    await viewer.locator("[data-video]").click();
    await viewer.locator("iframe").waitFor();
    assert.match(
        await viewer.locator("iframe").getAttribute("src"),
        /BO8lX3hDU30/,
    );
    await viewer.locator("button").first().click();
    await page.click("label.option:last-of-type");
    await page.waitForSelector(".listing");
    await page.locator(".listing [data-game-link]").first().click();
    await page.waitForURL("**/games/cyberpunk-2077");
    await page.waitForSelector(".details");
    await page.goto("/");
    await page.waitForTimeout(2000);
    const performanceSample = await page.evaluate(async () => {
        const intervals = [],
            end = performance.now() + 1800;
        await new Promise((done) => {
            let prev;
            function sample(time) {
                if (prev) intervals.push(time - prev);
                prev = time;
                if (time < end) requestAnimationFrame(sample);
                else done();
            }
            requestAnimationFrame(sample);
        });
        return {
            fps: Math.round(
                (1000 * intervals.length) /
                    intervals.reduce((a, b) => a + b, 0),
            ),
            p95Ms: Math.round(
                intervals.sort((a, b) => a - b)[
                    Math.floor(0.95 * intervals.length)
                ],
            ),
            webGL: !!document.querySelector("#particles canvas"),
        };
    });
    console.log("Headless animation sample", performanceSample);
    const mobile = await browser.newPage({
        baseURL,
        viewport: { width: 375, height: 812 },
        isMobile: true,
        hasTouch: true,
        reducedMotion: "reduce",
    });
    watch(mobile);
    await mobile.goto("/");
    await mobile.tap(".mobile-toggle");
    await mobile.waitForSelector(".links.expanded");
    await mobile.tap('.links a[href="/store"]');
    await mobile.waitForSelector("#filters");
    const admin = await browser.newPage({ baseURL, reducedMotion: "reduce" });
    watch(admin);
    await admin.goto("/admin");
    await admin.waitForURL("**/login");
    await signInAdmin(admin);
    await admin.waitForSelector("[data-chart]");
    await admin.goto("/admin/games?q=Forza+Horizon+5");
    await admin.click('a[href$="/edit"]');
    await admin.waitForSelector("[data-trailer-preview] iframe");
    await admin.fill("input[name=trailer]", "https://youtu.be/g-WKpapqVU8");
    await admin.waitForSelector(
        '[data-trailer-preview] iframe[src*="g-WKpapqVU8"]',
    );
    await mobile.tap(".game-card .card-play");
    await mobile.waitForSelector("#viewer iframe");
    await mobile.tap("#viewer > button");
    const customer = await browser.newPage({
        baseURL,
        reducedMotion: "reduce",
    });
    watch(customer);
    await customer.goto("/login");
    assert.equal(await customer.locator('a[href$="/admin/login"]').count(), 0);
    await customer.fill("input[name=email]", "user@gamezone.test");
    await customer.fill("input[name=password]", "User123!");
    await customer.click(".auth-box button");
    await customer.waitForURL("**/account");
    for (const width of [375, 768, 1024, 1440, 1920]) {
        for (const [p, path] of [
            [page, "/"],
            [page, "/store"],
            [page, "/games/grand-theft-auto-v-enhanced"],
            [admin, "/admin"],
            [admin, "/admin/ownerships"],
            [admin, "/admin/downloads"],
            [admin, "/admin/versions"],
            [customer, "/account/library"],
            [customer, "/games/grand-theft-auto-v-enhanced"],
            [customer, "/"],
        ]) {
            await p.setViewportSize({ width, height: 925 });
            await p.goto(path);
            await p.waitForTimeout(420);
            assert.equal(
                await p.evaluate(() => document.documentElement.scrollWidth),
                width,
                path + " overflow at " + width,
            );
            assert.equal(
                await p.evaluate(
                    () => document.querySelectorAll('img[src=""]').length,
                ),
                0,
            );
            if (path === "/account/library") {
                assert.equal(
                    await p
                        .locator(".tabs a")
                        .evaluateAll((tabs) =>
                            tabs.some(
                                (tab) => tab.scrollWidth > tab.clientWidth + 1,
                            ),
                        ),
                    false,
                );
            }
            if (
                p === customer &&
                path === "/games/grand-theft-auto-v-enhanced"
            ) {
                await p.waitForSelector(".actions .zip-btn");
                assert.equal(await p.locator(".actions a[target=_blank]").count(), 0);
            }
        }
        console.log("Layout OK", width);
    }
    assert.deepEqual(errors, []);
    console.log("Store interactions passed");
} finally {
    await browser.close();
}
