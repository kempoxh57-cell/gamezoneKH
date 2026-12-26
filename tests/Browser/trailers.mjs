// Opt-in integration test. Loads real third-party streams, so this needs Internet access.
import { chromium } from "playwright";
import assert from "node:assert/strict";
import fs from "node:fs";

const baseURL = process.env.APP_URL || "http://127.0.0.1:8000";
assert.ok(["127.0.0.1", "localhost"].includes(new URL(baseURL).hostname));
const games = JSON.parse(
    fs.readFileSync("database/seeders/real-games.json", "utf8"),
);
const browser = await chromium.launch({
    channel: process.env.BROWSER_CHANNEL || "chrome",
});
const page = await browser.newPage({
    baseURL,
    viewport: { width: 1120, height: 850 },
    reducedMotion: "reduce",
});
const results = [];
page.setDefaultTimeout(12000);

async function play(selector, expected) {
    await page.click(selector);
    const embed = page.locator("#viewer iframe");
    await embed.waitFor();
    const src = await embed.getAttribute("src");
    assert.equal(new URL(src).pathname, "/embed/" + expected);
    assert.equal(
        await page.locator("#viewer footer a").getAttribute("href"),
        "https://www.youtube.com/watch?v=" + expected,
    );
    const frame = page.frameLocator("#viewer iframe");
    await frame.locator("video").first().waitFor({ state: "attached" });
    for (let n = 0; n < 24; n++) {
        const playing = await frame
            .locator("video")
            .first()
            .evaluate(
                (v) => v.currentTime > 0.25 && !v.paused && v.readyState >= 2,
            );
        if (playing) return;
        await page.waitForTimeout(500);
    }
    throw new Error(
        (await frame.locator("body").innerText()).slice(0, 150) ||
            "No playback",
    );
}

try {
    for (const game of games) {
        const id = new URL(game.trailer_url).searchParams.get("v");
        if (
            process.env.VIDEO_IDS &&
            !process.env.VIDEO_IDS.split(",").includes(id)
        )
            continue;
        try {
            await page.goto("/store?q=" + encodeURIComponent(game.title));
            await page.locator(".card-title").first().click();
            const comparison = ["H4rYVsJ4v9Y", "QYAMp13Yi04"].includes(id);
            await play(
                ".details [data-video]",
                comparison ? "D71cBUeAL58" : id,
            );
            if (comparison) await play("#viewer [data-compare]", id);
            console.log("Playing", id, game.title);
            results.push({ id, playing: true });
        } catch (error) {
            const message = error.message.slice(0, 190);
            console.log("Check", id, message);
            results.push({ id, playing: false, message });
        } finally {
            if (await page.locator("#viewer[open]").count())
                await page.locator("#viewer > button").click();
            fs.writeFileSync(
                "storage/logs/trailers.json",
                JSON.stringify(results, null, 2),
            );
        }
    }
    assert.equal(results.filter((r) => !r.playing).length, 0);
} finally {
    await browser.close();
}
