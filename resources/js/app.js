import { setupViewer } from "./trailers";
import "./payments";
import Alpine from "alpinejs";
import {
    createIcons,
    Menu,
    ChevronDown,
    Search,
    Globe,
    Heart,
    ShoppingCart,
    X,
    Zap,
    Play,
    Monitor,
    Star,
    ChevronLeft,
    ChevronRight,
    Pause,
    Flame,
    TrendingUp,
    Trophy,
    Sparkles,
    ArrowRight,
    Swords,
    Compass,
    Gauge,
    Skull,
    Tent,
    Crosshair,
    Shield,
    Plane,
    Castle,
    LayoutGrid,
    MessagesSquare,
    List,
    Trash2,
    Check,
    Copy,
    Package,
    Gamepad2,
    Users,
    KeyRound,
    ReceiptText,
    QrCode,
    CircleDollarSign,
    ChartColumn,
    Settings,
    Tags,
    Images,
    Bell,
    LayoutDashboard,
    Store,
    ArrowLeft,
    Plus,
    LogOut,
    Calendar,
    Clock,
    Download,
    Pencil,
    StarHalf,
    Ticket,
    Percent,
    Boxes,
    ShieldCheck,
    Infinity as InfinityIcon,
    Library,
    HardDrive,
    RefreshCw,
    Upload,
    Archive,
    FolderDown,
    ArrowUp,
    ArrowDown,
    GripVertical,
    Eye,
    EyeOff,
} from "lucide";
import Swiper from "swiper";
import { Autoplay, EffectFade } from "swiper/modules";
const icons = {
    QrCode,
    Menu,
    ChevronDown,
    Search,
    Globe,
    Heart,
    ShoppingCart,
    X,
    Zap,
    Play,
    Monitor,
    Star,
    ChevronLeft,
    ChevronRight,
    Pause,
    Flame,
    TrendingUp,
    Trophy,
    Sparkles,
    ArrowRight,
    Swords,
    Compass,
    Gauge,
    Skull,
    Tent,
    Crosshair,
    Shield,
    Plane,
    Castle,
    LayoutGrid,
    MessagesSquare,
    List,
    Trash2,
    Check,
    Copy,
    Package,
    Gamepad2,
    Users,
    KeyRound,
    ReceiptText,
    CircleDollarSign,
    ChartColumn,
    Settings,
    Tags,
    Images,
    Bell,
    LayoutDashboard,
    Store,
    ArrowLeft,
    Plus,
    LogOut,
    Calendar,
    Clock,
    Download,
    Pencil,
    StarHalf,
    Ticket,
    Percent,
    Boxes,
    ShieldCheck,
    Infinity: InfinityIcon,
    Library,
    HardDrive,
    RefreshCw,
    Upload,
    Archive,
    FolderDown,
    ArrowUp,
    ArrowDown,
    GripVertical,
    Eye,
    EyeOff,
};
const paint = (root = document) => createIcons({ icons, root });
const $ = (s, root = document) => root.querySelector(s);
const all = (s, root = document) => [...root.querySelectorAll(s)];
const reduced = matchMedia("(prefers-reduced-motion: reduce)").matches;
const desktop =
    !reduced &&
    matchMedia("(pointer:fine) and (min-width: 900px)").matches &&
    (navigator.hardwareConcurrency || 4) >= 4 &&
    !navigator.connection?.saveData;
window.Alpine = Alpine;
Alpine.start();
paint();
let toastTimer;
const kmToasts = {
    "Added to cart ✓": "បានដាក់ក្នុងកន្ត្រក ✓",
    "Key copied": "បានចម្លងលេខកូដ",
    "Saved to wishlist": "បានរក្សាទុកក្នុងបញ្ជីចង់បាន",
    "Removed from wishlist": "បានលុបពីបញ្ជីចង់បាន",
    "Could not update results": "មិនអាចធ្វើបច្ចុប្បន្នភាពលទ្ធផល",
    "Search unavailable": "មិនអាចស្វែងរកបានទេ",
    "Preparing download…": "កំពុងរៀបចំការទាញយក…",
    "Could not prepare download": "មិនអាចរៀបចំការទាញយកបានទេ",
};
function toast(text) {
    if (document.documentElement.lang === "km") text = kmToasts[text] || text;
    const el = $("#toast");
    if (!el) return;
    el.textContent = text;
    el.classList.add("show");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.remove("show"), 3400);
}
if ($("#toast")?.dataset.message) toast($("#toast").dataset.message);
const notice = $(".notice.error");
if (notice) {
    notice.onclick = () => notice.remove();
    setTimeout(() => notice.remove(), 7000);
}
const nav = $("#navbar");
if (nav)
    addEventListener(
        "scroll",
        () => nav.classList.toggle("scrolled", scrollY > 20),
        { passive: true },
    );
const intro = $(".intro");
try {
    if (intro && desktop && !sessionStorage.getItem("intro")) {
        sessionStorage.setItem("intro", "1");
        intro.style.display = "flex";
        intro.animate(
            [{ opacity: 1 }, { opacity: 1, offset: 0.45 }, { opacity: 0 }],
            { duration: 620, fill: "forwards" },
        );
        setTimeout(() => intro.remove(), 690);
    }
} catch {
    intro?.remove();
}
const hero = $(".hero");
let slider,
    userPaused = reduced;
if (hero) {
    const progress = $(".track div");
    const thumbs = all(".thumbs button");
    const pause = $(".pause");
    const displaySlide = (swiper) => {
        thumbs.forEach((btn, i) =>
            btn.classList.toggle("selected", i === swiper.activeIndex),
        );
        if ($("#slide-number"))
            $("#slide-number").textContent = String(
                swiper.activeIndex + 1,
            ).padStart(2, "0");
        const slide = swiper.slides[swiper.activeIndex];
        swiper.slides.forEach((item) => (item.inert = item !== slide));
        if (!slide || reduced) return;
        all(".hero-copy > *", slide).forEach((el, i) =>
            el.animate(
                [
                    { opacity: 0, translate: "0 14px" },
                    { opacity: 1, translate: "0 0" },
                ],
                {
                    duration: 420,
                    delay: i * 42,
                    easing: "ease-out",
                    fill: "backwards",
                },
            ),
        );
        $(".scene", slide)
            .getAnimations()
            .forEach((animation) => animation.cancel());
        $(".scene", slide).animate(
            [{ transform: "scale(1.01)" }, { transform: "scale(1.075)" }],
            { duration: 11000, fill: "forwards" },
        );
    };
    slider = new Swiper(hero, {
        modules: [Autoplay, EffectFade],
        effect: "fade",
        fadeEffect: { crossFade: true },
        speed: reduced ? 0 : 700,
        rewind: true,
        autoplay:
            reduced || !progress
                ? false
                : { delay: 10000, disableOnInteraction: false },
        on: {
            init: displaySlide,
            slideChange: displaySlide,
            autoplayTimeLeft(s, t, p) {
                if (progress)
                    progress.style.transform = "scaleX(" + (1 - p) + ")";
            },
        },
    });
    if (pause) {
        const render = () => {
            pause.innerHTML = userPaused
                ? '<i data-lucide="play"></i>'
                : '<i data-lucide="pause"></i>';
            pause.setAttribute(
                "aria-label",
                userPaused ? "Play slideshow" : "Pause slideshow",
            );
            paint(pause);
        };
        render();
        pause.onclick = () => {
            userPaused = !userPaused;
            userPaused ? slider.autoplay.stop() : slider.autoplay.start();
            render();
        };
        thumbs.forEach((btn, i) => (btn.onclick = () => slider.slideTo(i)));
        $(".next").onclick = () => slider.slideNext();
        $(".prev").onclick = () => slider.slidePrev();
    }
}
all(".rail-nav").forEach((nav) => {
    const rail = $(".rail", nav.closest(".shelf"));
    const scroll = (d) => {
        const last = rail.scrollWidth - rail.clientWidth;
        const step =
            rail.firstElementChild.offsetWidth +
            parseFloat(getComputedStyle(rail).gap);
        const left =
            d > 0 && rail.scrollLeft >= last - 2
                ? 0
                : d < 0 && rail.scrollLeft < 2
                  ? last
                  : rail.scrollLeft + step * d;
        rail.scrollTo({ left, behavior: reduced ? "instant" : "smooth" });
    };
    $(".back", nav).onclick = () => scroll(-1);
    $(".forward", nav).onclick = () => scroll(1);
});
setupViewer($("#viewer"), paint, () => slider?.autoplay.stop(), () => {
    if (!userPaused && slider && $(".pause")) slider.autoplay.start();
});
document.addEventListener("click", async (e) => {
    const copy = e.target.closest(".copy");
    if (copy) {
        const code = copy.previousElementSibling;
        try {
            await navigator.clipboard.writeText(code.textContent);
            toast("Key copied");
        } catch {
            const range = document.createRange();
            range.selectNodeContents(code);
            getSelection().removeAllRanges();
            getSelection().addRange(range);
            toast("Key selected · press Ctrl+C");
        }
    }
    const downloadTrigger = e.target.closest("[data-download-game]");
    if (downloadTrigger) {
        e.preventDefault();
        if (downloadTrigger.dataset.busy) return;
        const gameId = downloadTrigger.dataset.downloadGame;
        downloadTrigger.dataset.busy = "1";
        downloadTrigger.classList.add("waiting");
        try {
            const csrf =
                document.querySelector('meta[name="csrf-token"]')?.content ||
                "";
            const claim = downloadTrigger.closest("form[data-free-download]");
            const res = await fetch(
                claim?.action ?? `/library/${encodeURIComponent(gameId)}/download-link`,
                {
                    method: "POST",
                    headers: {
                        Accept: "application/json",
                        "X-CSRF-TOKEN": csrf,
                    },
                },
            );
            if (res.status === 401 || res.status === 419) {
                location.assign("/login");
                return;
            }
            const json = await res.json();
            if (!res.ok || !json.url)
                throw new Error(json.message || "Could not prepare download");

            // Only an attachment response should start a download. A forced
            // download also tries to save login pages and HTTP error bodies.
            toast("Preparing download…");
            location.assign(json.url);
            if (!json.hosted && document.querySelector('[data-dl-count="' + gameId + '"]')) {
                refreshDownloadStats(gameId);
            }
        } catch (err) {
            toast(err.message || "Could not prepare download");
        } finally {
            downloadTrigger.classList.remove("waiting");
            delete downloadTrigger.dataset.busy;
        }
        return;
    }
    const button = e.target.closest(".btn");
    if (button && !reduced) {
        const dot = document.createElement("span"),
            rect = button.getBoundingClientRect();
        dot.className = "ripple";
        dot.style.left = e.clientX - rect.left + "px";
        dot.style.top = e.clientY - rect.top + "px";
        button.append(dot);
        setTimeout(() => dot.remove(), 550);
    }
});
function bounce(el) {
    if (el && !reduced)
        el.animate([{ scale: 1 }, { scale: 1.4 }, { scale: 1 }], {
            duration: 380,
        });
}
function fly(form) {
    if (!desktop) return;
    const img = $(
        "img",
        form.closest(".game-card,.swiper-slide,.details") || document,
    );
    if (!img) return;
    const rect = img.getBoundingClientRect(),
        dest = $(".cart-icon").getBoundingClientRect(),
        ghost = img.cloneNode();
    Object.assign(ghost.style, {
        position: "fixed",
        zIndex: 99,
        width: "68px",
        height: "68px",
        objectFit: "cover",
        borderRadius: "12px",
        pointerEvents: "none",
        top: "0",
        left: "0",
    });
    document.body.append(ghost);
    ghost
        .animate(
            [
                {
                    transform:
                        "translate(" + rect.left + "px," + rect.top + "px)",
                },
                {
                    transform:
                        "translate(" +
                        dest.left +
                        "px," +
                        dest.top +
                        "px) scale(.1)",
                    opacity: 0,
                },
            ],
            { duration: 530, easing: "ease-in" },
        )
        .finished.then(() => ghost.remove());
}
document.addEventListener("submit", async (e) => {
    if (e.defaultPrevented) return;
    const form = e.target,
        button = e.submitter;
    if (form.matches("[data-zip-checkout]")) {
        if (form.dataset.busy) {
            e.preventDefault();
            return;
        }
        form.dataset.busy = "1";
        button?.setAttribute("aria-busy", "true");
    }
    if (form.dataset.confirm && !confirm(form.dataset.confirm)) {
        e.preventDefault();
        return;
    }
    if (
        !form.matches("[data-add],[data-wish],[data-update]") ||
        button?.name === "buy"
    ) {
        if (button && form.method === "post") button.classList.add("waiting");
        return;
    }
    e.preventDefault();
    if (form.dataset.pending) return;
    form.dataset.pending = "yes";
    button?.classList.add("waiting");
    const data = new FormData(form, button || undefined);
    try {
        const res = await fetch(form.action, {
            method: "POST",
            body: data,
            headers: { Accept: "application/json" },
        });
        if (res.status === 401) {
            location.assign("/login");
            return;
        }
        const json = await res.json();
        if (!res.ok)
            throw new Error(json.message || "Please refresh and try again");
        if (form.hasAttribute("data-wish")) {
            all('[data-heart="' + json.id + '"]').forEach((heart) => {
                heart.classList.toggle("saved", json.saved);
                bounce(heart);
            });
            if (!json.saved && location.pathname === "/wishlist")
                location.reload();
            toast(json.saved ? "Saved to wishlist" : "Removed from wishlist");
            return;
        }
        if (form.hasAttribute("data-add")) {
            fly(form);
            toast("Added to cart ✓");
        }
        if (data.get("quantity") === "0" && !reduced)
            await form
                .closest(".cart-line")
                .animate(
                    [
                        { opacity: 1 },
                        { opacity: 0, transform: "translateX(40px)" },
                    ],
                    { duration: 180 },
                ).finished;
        const basket = $("#basket");
        basket.innerHTML = json.html;
        paint(basket);
        $("#quantity").textContent = json.count;
        bounce($("#quantity"));
        bounce($(".total", basket));
        if (["/cart", "/checkout"].includes(location.pathname))
            location.reload();
        else if (form.hasAttribute("data-add"))
            setTimeout(
                () => dispatchEvent(new CustomEvent("open-cart")),
                desktop ? 440 : 0,
            );
    } catch (err) {
        toast(err.message);
    } finally {
        button?.classList.remove("waiting");
        delete form.dataset.pending;
    }
});
function debounce(fn) {
    let timer;
    return () => {
        clearTimeout(timer);
        timer = setTimeout(fn, 250);
    };
}
const input = $("#suggest"),
    filters = $("#filters");
let suggestions, catalog;
input?.addEventListener(
    "input",
    debounce(async () => {
        suggestions?.abort();
        suggestions = new AbortController();
        const dest = $("#matches");
        dest.replaceChildren();
        if (!input.value.trim()) return;
        try {
            const response = await fetch("/search?q=" + encodeURIComponent(input.value), {
                signal: suggestions.signal,
                headers: { "X-Requested-With": "XMLHttpRequest" },
                cache: "no-store",
            });
            if (!response.ok) throw new Error("Search unavailable");
            const matches = document.createRange().createContextualFragment(await response.text());
            dest.replaceChildren(matches);
            paint(dest);
        } catch (err) {
            if (err.name !== "AbortError") toast("Search unavailable");
        }
    }),
);
if (filters) {
    const update = debounce(async () => {
        if (!filters.checkValidity()) return;
        catalog?.abort();
        catalog = new AbortController();
        const params = new URLSearchParams(new FormData(filters));
        const url = "/store?" + params,
            results = $("#catalog");
        results.classList.add("busy");
        try {
            const response = await fetch(url, {
                signal: catalog.signal,
                headers: { "X-Requested-With": "XMLHttpRequest" },
            });
            if (!response.ok) throw new Error();
            results.innerHTML = await response.text();
            paint(results);
            history.replaceState(null, "", url);
        } catch (err) {
            if (err.name !== "AbortError") toast("Could not update results");
        } finally {
            results.classList.remove("busy");
        }
    });
    filters.oninput = update;
    filters.onsubmit = (e) => {
        e.preventDefault();
        update();
    };
}
all("[data-end]").forEach((clock) => {
    const offset = clock.dataset.serverTime ? Number(clock.dataset.serverTime) - Date.now() / 1000 : 0;
    const tick = () => {
        const t = Math.max(0, Math.ceil(clock.dataset.end - Date.now() / 1000 - offset));
        clock.textContent = [
            Math.floor(t / 3600),
            Math.floor(t / 60) % 60,
            t % 60,
        ]
            .map((n) => String(n).padStart(2, "0"))
            .join(" : ");
        if (!reduced)
            clock.animate([{ opacity: 0.66 }, { opacity: 1 }], {
                duration: 260,
            });
        if (t > 0) setTimeout(tick, 1000);
        else if (clock.closest(".flash")) clock.closest(".flash").hidden = true;
    };
    tick();
});
if (!reduced) import("./motion").then((m) => m.start(desktop)).catch(() => {});
if (desktop && hero)
    setTimeout(
        () => import("./particles").then((m) => m.start(hero)).catch(() => {}),
        1200,
    );
if ($("[data-chart]")) import("./charts");
if ($("[data-game-editor]")) import("./game-editor");
if ($("[data-banners]")) import("./banners").then((m) => m.setup(paint, toast));

// Check the result recorded by the server without buffering a large ZIP in browser memory.
async function refreshDownloadStats(id) {
    const counter = document.querySelector('[data-dl-count="' + id + '"]');
    const previous = Number(counter?.textContent);
    for (const delay of [450, 1100, 2400]) {
        await new Promise((resolve) => setTimeout(resolve, delay));
        try {
            const response = await fetch("/library/" + id + "/stats", {
                headers: { Accept: "application/json" },
            });
            if (!response.ok) return;
            const stats = await response.json();
            if (stats.count <= previous) continue;
            counter.textContent = stats.count;
            if (document.querySelector("[data-library-total]")) {
                document.querySelector(
                    '[data-dl-last="' + id + '"]',
                ).textContent = stats.last;
                document.querySelector("[data-library-total]").textContent =
                    stats.total;
                document.querySelector("[data-library-updates]").textContent =
                    stats.updates;
            }
            if (!stats.updated) {
                document
                    .querySelector('[data-update-badge="' + id + '"]')
                    ?.remove();
            }
            bounce(counter);
            return;
        } catch {
            // The library will also refresh on the next page load.
        }
    }
}

window.addEventListener("pageshow", () => {
    for (const form of document.querySelectorAll("[data-zip-checkout][data-busy]")) {
        delete form.dataset.busy;
        const button = form.querySelector("button");
        button.classList.remove("waiting");
        button.removeAttribute("aria-busy");
    }
});
