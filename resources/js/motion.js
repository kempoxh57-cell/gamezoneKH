import gsap from "gsap";
import ScrollTrigger from "gsap/ScrollTrigger";
export function start(desktop) {
    gsap.registerPlugin(ScrollTrigger);
    if (document.querySelector(".auth-box,main>.page"))
        gsap.from(".auth-box,main>.page", {
            duration: 0.45,
            y: 12,
            opacity: 0,
            clearProps: "all",
        });
    const libCards = document.querySelectorAll(".library-card");
    if (libCards.length) {
        gsap.from(libCards, {
            y: 20,
            opacity: 0,
            duration: 0.45,
            stagger: 0.055,
            ease: "power2.out",
            clearProps: "opacity,transform",
        });
    }
    const celebration = document.querySelector(".pay-delivery");
    if (celebration) {
        gsap.from(celebration, {
            scale: 0.94,
            opacity: 0,
            duration: 0.5,
            ease: "back.out(1.4)",
            clearProps: "all",
        });
    }
    document.querySelectorAll(".shelf").forEach((el) => {
        if (el.getBoundingClientRect().top < innerHeight) return;
        const cards = el.querySelectorAll(".game-card");
        gsap.from(cards.length ? cards : el, {
            y: 23,
            opacity: 0,
            duration: 0.48,
            stagger: 0.045,
            clearProps: "opacity,transform",
            scrollTrigger: { trigger: el, start: "top 96%", once: true },
        });
    });
    document.querySelectorAll("[data-counter]").forEach((el) => {
        const n = Number(el.dataset.counter);
        gsap.fromTo(
            el,
            { textContent: 0 },
            {
                textContent: n,
                duration: 0.95,
                snap: { textContent: 1 },
                onUpdate: () => {
                    el.textContent = Math.round(Number(el.textContent));
                },
            },
        );
    });
    if (!desktop) return;
    const hero = document.querySelector(".hero");
    if (hero)
        gsap.to(".pan", {
            yPercent: 13,
            ease: "none",
            scrollTrigger: {
                trigger: hero,
                start: "top top",
                end: "bottom top",
                scrub: true,
            },
        });
    document.addEventListener("pointermove", (e) => {
        const target = e.target.closest(".game-card,.btn.primary");
        if (!target) return;
        const bounds = target.getBoundingClientRect();
        const x = (e.clientX - bounds.left) / bounds.width - 0.5,
            y = (e.clientY - bounds.top) / bounds.height - 0.5;
        if (target.matches(".game-card")) {
            target.style.setProperty("--rx", -y * 7 + "deg");
            target.style.setProperty("--ry", x * 9 + "deg");
        } else target.style.translate = x * 7 + "px " + y * 6 + "px";
    });
    document.addEventListener("pointerout", (e) => {
        const t = e.target.closest?.(".game-card,.btn.primary");
        if (!t || t.contains(e.relatedTarget)) return;
        t.style.removeProperty("--rx");
        t.style.removeProperty("--ry");
        t.style.translate = "";
    });
}
