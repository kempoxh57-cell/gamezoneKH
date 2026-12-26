const checkout = document.querySelector("[data-payment-status]");
if (checkout) {
    const warning = checkout.querySelector("[data-connection-warning]");
    const deadline = performance.now() + (Number(checkout.dataset.expiry) - Number(checkout.dataset.serverTime)) * 1000;
    const hasQr = Boolean(checkout.querySelector(".qr-frame img"));
    let checking = false;
    const check = async () => {
        if (checking) return;
        checking = true;
        const expired = performance.now() >= deadline;
        if (expired)
            checkout
                .querySelectorAll("[data-qr-session]")
                .forEach((el) => (el.hidden = true));
        try {
            const res = await fetch(checkout.dataset.paymentStatus, {
                cache: "no-store",
                headers: { Accept: "application/json" },
                signal: AbortSignal.timeout?.(12000),
            });
            if ([401, 403].includes(res.status)) {
                clearInterval(timer);
                location.reload();
                return;
            }
            if (!res.ok) throw new Error("Payment status unavailable");
            const state = await res.json();
            if (state.status === "paid") {
                clearInterval(timer);
                location.replace(state.redirect);
            } else if (state.status !== "pending" || (!hasQr && state.qr_ready)) {
                clearInterval(timer);
                location.reload();
            } else {
                warning.hidden = state.available && state.qr_ready && !expired;
            }
        } catch {
            warning.hidden = false;
        } finally {
            checking = false;
        }
    };
    const timer = setInterval(check, 3000);
    window.addEventListener("online", check);
    document.addEventListener("visibilitychange", () => {
        if (!document.hidden) check();
    });
    window.addEventListener("pageshow", (event) => {
        if (event.persisted) location.reload();
    });
}

const confetti = document.querySelector(".pay-confetti");
if (
    confetti &&
    !matchMedia("(prefers-reduced-motion: reduce)").matches &&
    Element.prototype.animate
) {
    const palette = ["#45eda0", "#a78bfa", "#00d4ff", "#fcd34d", "#f472b6"];
    const count = innerWidth < 640 ? 25 : 56;
    for (let i = 0; i < count; i++) {
        const piece = document.createElement("i");
        piece.style.backgroundColor = palette[i % palette.length];
        confetti.appendChild(piece);
        const x =
            (i % 2 ? 1 : -1) *
            (0.14 + Math.random() * 0.36) *
            confetti.clientWidth;
        const height = 28 + Math.random() * 54;
        const frames = Array.from({ length: 18 }, (_, step) => {
            const t = step / 17;
            const y = -4 * height * t * (1 - t) + 172 * t * t;
            return {
                transform:
                    "translate3d(" +
                    x * t +
                    "px," +
                    y +
                    "px,0) rotate(" +
                    (t * 630 + i * 17) +
                    "deg) rotateY(" +
                    t * 440 +
                    "deg)",
                opacity: Math.min(1, (1 - t) * 4),
            };
        });
        piece
            .animate(frames, {
                delay: 90 + Math.random() * 260,
                duration: 1150 + Math.random() * 750,
                fill: "forwards",
            })
            .finished.then(() => piece.remove());
    }
}
