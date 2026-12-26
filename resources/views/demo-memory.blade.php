<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} · GameZone KH demo</title>
<style>
    * {box-sizing:border-box}
    body {margin:0; min-height:100svh; display:grid; place-items:center; color:#f8fafc; font:16px system-ui;
        background:linear-gradient(100deg,#070a12f5,#101522dd),url({{ $coverFile ?? 'cover.webp' }}) center/cover fixed #070a12}
    main {width:min(94vw,510px); padding:24px; background:#0a0f23ed; border:1px solid #a186ff66; border-radius:24px}
    small {letter-spacing:.13em; color:#93ecff; font-weight:700}
    h1 {margin:.4em 0}
    section {display:grid; grid-template-columns:repeat(4,1fr); gap:9px}
    button {color:white; font:inherit; border:1px solid #8b5cf6aa; border-radius:14px; background:#221f47; cursor:pointer}
    section button {aspect-ratio:1; font-size:clamp(22px,7vw,38px)}
    section button:enabled:hover,button:focus-visible {background:#6841c8}
    button:disabled {background:#463795}
    button.pair {background:#0d4350; color:#93ecff; border-color:#00d4ff}
    #reset {margin-top:20px; padding:12px 20px; background:#7648da}
</style>
<main>
    <small>GAMEZONE KH · MEMORY DEMO</small>
    <h1>{{ $title }}</h1>
    <p id="result" aria-live="polite"></p>
    <section aria-label="Match eight pairs"></section>
    <button id="reset">Shuffle and play again</button>
</main>
<script>
    const board = document.querySelector("section"), result = document.querySelector("#result");
    function start() {
        const cards = Array.from("★☀☾♟◆♣♠♥".repeat(2));
        for (let i = cards.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [cards[i], cards[j]] = [cards[j], cards[i]];
        }
        board.replaceChildren();
        let first, locked = false, pairs = 0, moves = 0;
        result.textContent = "Flip two tiles at a time to find eight pairs.";
        for (const face of cards) {
            const tile = document.createElement("button");
            tile.textContent = "?";
            tile.onclick = () => {
                if (locked || tile.disabled) return;
                tile.textContent = face;
                tile.disabled = true;
                if (!first) { first = tile; return; }
                moves++;
                if (first.textContent === face) {
                    first.className = tile.className = "pair";
                    first = null;
                    pairs++;
                } else {
                    locked = true;
                    setTimeout(() => {
                        first.textContent = tile.textContent = "?";
                        first.disabled = tile.disabled = locked = false;
                        first = null;
                    }, 750);
                }
                result.textContent = pairs === 8 ? "You won in " + moves + " moves!" : pairs + "/8 pairs · " + moves + " moves";
            };
            board.append(tile);
        }
    }
    document.querySelector("#reset").onclick = start;
    start();
</script>
</html>
