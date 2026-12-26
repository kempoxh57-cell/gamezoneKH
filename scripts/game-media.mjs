// Only transcode the publisher files selected in the game's source manifest.
import { readFile, writeFile, mkdir, stat } from "node:fs/promises";
import sharp from "sharp";

const manifest = JSON.parse(
    await readFile("database/seeders/game-media.json", "utf8"),
);
const tasks = Object.entries(manifest).flatMap(([id, assets]) =>
    Object.entries(assets).map(([key, url]) => ({ id, key, url })),
);
let passed = 0;
async function processImage({ id, key, url }) {
    const root = "public/games/real/" + id;
    await mkdir(root, { recursive: true });
    const target = root + "/" + key;
    if (
        !process.argv.includes("--refresh") &&
        (await stat(target + ".webp").catch(() => null)) &&
        (await stat(target + "-sm.webp").catch(() => null))
    ) {
        passed++;
        return;
    }
    for (let attempt = 1; attempt <= 3; attempt++) {
        try {
            const response = await fetch(url, {
                signal: AbortSignal.timeout(25000),
            });
            if (!response.ok) throw Error("HTTP " + response.status);
            const bytes = Buffer.from(await response.arrayBuffer());
            const info = await sharp(bytes).metadata();
            if (!info.width || info.width < 460 || info.height < 230)
                throw Error(
                    "Invalid resolution " + info.width + "x" + info.height,
                );
            const widths =
                key === "cover"
                    ? [660, 360]
                    : key === "banner"
                      ? [2160, 1080]
                      : [1680, 560];
            for (const [index, width] of widths.entries()) {
                const output = await sharp(bytes)
                    .resize({ width, withoutEnlargement: true })
                    .webp({ quality: index ? 82 : 87, effort: 4 })
                    .toBuffer();
                await writeFile(
                    target + (index ? "-sm" : "") + ".webp",
                    output,
                );
            }
            passed++;
            return;
        } catch (error) {
            if (attempt === 3) {
                console.error(id, key, error.message);
                process.exitCode = 1;
            } else await new Promise((r) => setTimeout(r, 1000 * attempt));
        }
    }
}
async function worker() {
    while (tasks.length) await processImage(tasks.shift());
}
await Promise.all(Array.from({ length: 6 }, worker));
console.log(passed + " source images verified and encoded at two sizes.");
