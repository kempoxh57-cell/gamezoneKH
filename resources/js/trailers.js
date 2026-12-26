function youtubeFrame(id, title, autoplay = false) {
    const frame = document.createElement("iframe");
    frame.title = title;
    frame.allow =
        "autoplay; encrypted-media; picture-in-picture; fullscreen; web-share";
    frame.allowFullscreen = true;
    frame.referrerPolicy = "strict-origin-when-cross-origin";
    frame.src =
        "https://www.youtube-nocookie.com/embed/" +
        id +
        "?playsinline=1&rel=0&autoplay=" +
        Number(autoplay);
    return frame;
}

function watchLink(id) {
    const link = document.createElement("a");
    link.href = "https://www.youtube.com/watch?v=" + id;
    link.target = "_blank";
    link.rel = "noopener noreferrer";
    link.className = "accent";
    link.textContent = "Open on YouTube";
    return link;
}

export function setupViewer(dialog, paint, onOpen, onClose) {
    if (!dialog) return;
    const body = dialog.querySelector("div");
    dialog.addEventListener("close", () => {
        body.replaceChildren();
        onClose();
    });
    document.addEventListener("click", (event) => {
        if (event.target === dialog) return dialog.close();
        const button = event.target.closest(
            "[data-video], [data-image], [data-preview]",
        );
        if (!button) return;
        const { video, image, title } = button.dataset;
        const preview = button.hasAttribute("data-preview");
        const name =
            title ||
            button.getAttribute("aria-label") ||
            button.querySelector("img")?.alt ||
            "Game preview";
        dialog.setAttribute("aria-label", name);
        dialog.classList.toggle("cinema", !!video);
        if (preview) {
            const source = button
                .closest("[data-card]")
                .querySelector("template[data-game-preview]");
            body.replaceChildren(source.content.cloneNode(true));
            paint(body);
        } else if (image) {
            const img = new Image();
            img.alt = name;
            img.src = image;
            body.replaceChildren(img);
        } else {
            const id =
                /^https:\/\/www\.youtube\.com\/watch\?v=([\w-]{11})$/.exec(
                    video,
                )?.[1];
            if (id) {
                // Rockstar published one shared trailer and individual comparison videos.
                const comparison = ["H4rYVsJ4v9Y", "QYAMp13Yi04"].includes(id);
                const current =
                    comparison && !button.dataset.compare ? "D71cBUeAL58" : id;
                const footer = document.createElement("footer");
                const caption = document.createElement("strong");
                caption.textContent = comparison
                    ? current === id
                        ? name + " · Comparison"
                        : "GTA Trilogy · Definitive Edition"
                    : name;
                footer.append(caption);
                if (comparison) {
                    const toggle = document.createElement("button");
                    toggle.dataset.video = video;
                    toggle.dataset.title = name;
                    toggle.className = "accent";
                    if (current !== id) toggle.dataset.compare = "1";
                    toggle.textContent =
                        current === id
                            ? "Watch trilogy trailer"
                            : "Watch game comparison";
                    footer.append(toggle);
                }
                footer.append(watchLink(current));
                body.replaceChildren(
                    youtubeFrame(current, caption.textContent, true),
                    footer,
                );
            } else {
                const local = document.createElement("video");
                local.controls = true;
                local.autoplay = true;
                local.playsInline = true;
                local.src = video;
                body.replaceChildren(local);
            }
        }
        if (!dialog.open) {
            dialog.showModal();
            onOpen();
        }
    });
}

const preview = document.querySelector("[data-trailer-preview]");
if (preview) {
    const input = document.querySelector('input[name="trailer"]');
    let timer, request;
    function change() {
        clearTimeout(timer);
        request?.abort();
        preview.replaceChildren();
        const trailer = input.value.trim();
        if (!trailer || /\.mp4(?:\?|$)/i.test(trailer)) return;
        preview.textContent = "Checking YouTube…";
        timer = setTimeout(async () => {
            request = new AbortController();
            try {
                const res = await fetch(
                    "/admin/trailer-preview?" +
                        new URLSearchParams({ trailer }),
                    {
                        signal: request.signal,
                        headers: { Accept: "application/json" },
                    },
                );
                const data = await res.json();
                if (!res.ok)
                    throw Error(data.message || "Unable to verify trailer.");
                const label = document.createElement("strong");
                label.textContent =
                    data.channel + " · " + data.title + " · " + data.id;
                preview.replaceChildren(
                    label,
                    youtubeFrame(data.id, data.title),
                    watchLink(data.id),
                );
            } catch (err) {
                if (err.name !== "AbortError")
                    preview.textContent = err.message;
            }
        }, 400);
    }
    input.addEventListener("input", change);
    // Avoid shifting the link editor when the trailer iframe appears above it.
    if (location.hash === "#download-settings")
        input.addEventListener("focus", change, { once: true });
    else change();
}
