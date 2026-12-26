function setupPicker(form, select, preview) {
    const picker = form.querySelector("[data-picker]");
    const trigger = picker.querySelector("[data-picker-button]");
    const panel = picker.querySelector("#banner-options");
    const search = panel.querySelector("input");
    const choices = panel.querySelector("[data-choices]");
    const upload = form.elements.image;
    const clear = form.querySelector("[data-clear]");
    const reset = form.elements.reset_image;
    const fileLabel = form.querySelector("[data-file]");
    const hint = fileLabel.textContent;
    const defaultPreview = preview.cloneNode(true);
    const save = form.querySelector('[type="submit"]');
    let localImage;

    function refresh() {
        const option = select.selectedOptions[0];
        const custom = select.value === form.dataset.game && form.dataset.custom;
        const file = upload.files[0];
        trigger.querySelector("span").textContent = option.text;
        save.disabled = !select.value;
        clear.hidden = !file;
        fileLabel.textContent = file?.name || hint;
        form.querySelector("[data-reset]").hidden = !custom || !!file;
        if (localImage) URL.revokeObjectURL(localImage);
        localImage = file && URL.createObjectURL(file);
        if (!file && !select.value) {
            preview.replaceChildren(...defaultPreview.cloneNode(true).childNodes);
            return;
        }
        const image = preview.querySelector("img");
        image.src = localImage || (custom && !reset.checked ? custom : option.dataset.art);
        image.hidden = false;
        preview.querySelector("h2").textContent = option.text;
        const label = preview.querySelector("[data-preview-label]");
        label.textContent = label.dataset.label;
    }

    function filter() {
        const term = search.value.trim().toLowerCase();
        for (const button of choices.children) {
            button.hidden = !button.textContent.toLowerCase().includes(term);
        }
        panel.querySelector("small").hidden = !!choices.querySelector("button:not([hidden])");
    }

    function toggle(open) {
        panel.hidden = !open;
        trigger.setAttribute("aria-expanded", String(open));
        if (open) {
            search.value = "";
            filter();
            choices.scrollTop = 0;
            search.focus();
        }
    }

    for (const option of select.options) {
        if (!option.value) continue;
        const button = document.createElement("button");
        button.type = "button";
        const image = document.createElement("img");
        image.alt = "";
        image.loading = "lazy";
        image.src = option.dataset.art;
        button.append(image, option.text);
        button.onclick = () => {
            if (select.value && select.value !== option.value) {
                upload.value = "";
                reset.checked = false;
            }
            select.value = option.value;
            refresh();
            toggle(false);
            trigger.focus();
        };
        choices.append(button);
    }
    trigger.onclick = () => toggle(panel.hidden);
    search.oninput = filter;
    picker.onkeydown = (event) => {
        if (event.key === "Escape") {
            toggle(false);
            trigger.focus();
        }
        if (panel.hidden) return;
        if (event.key === "Enter" && event.target === search) {
            event.preventDefault();
            choices.querySelector("button:not([hidden])")?.click();
        }
        if (["ArrowDown", "ArrowUp"].includes(event.key)) {
            event.preventDefault();
            const items = [search, ...choices.querySelectorAll("button:not([hidden])")];
            items[items.indexOf(event.target) + (event.key === "ArrowDown" ? 1 : -1)]?.focus();
        }
    };
    document.addEventListener("click", (event) => {
        if (!picker.contains(event.target)) toggle(false);
    });
    picker.onfocusout = (event) => {
        if (event.relatedTarget && !picker.contains(event.relatedTarget)) toggle(false);
    };
    upload.onchange = reset.onchange = refresh;
    clear.onclick = () => {
        upload.value = "";
        refresh();
    };
    select.hidden = true;
    select.required = false;
    picker.hidden = false;
    refresh();

    return (next) => {
        defaultPreview.replaceChildren(...next.childNodes);
        if (!upload.files.length && !select.value) refresh();
    };
}

export function setup(paint, toast) {
    const root = document.querySelector("[data-banners]");
    const editor = root.querySelector("[data-banner-form]");
    const list = root.querySelector("[data-banner-list]");
    const preview = root.querySelector("[data-banner-preview]");
    const updatePreview = editor.elements.game_id
        ? setupPicker(editor, editor.elements.game_id, preview)
        : (next) => preview.replaceChildren(...next.childNodes);

    // Refresh the ordered list without losing scroll position or an unsaved upload.
    async function update(form, data, button) {
        if (list.hasAttribute("aria-busy")) return;
        list.setAttribute("aria-busy", "true");
        const row = form.closest("[data-row]").dataset.row;
        const index = [...form.querySelectorAll("button")].indexOf(button);
        try {
            const response = await fetch(form.action, { method: "POST", body: data });
            const page = new DOMParser().parseFromString(await response.text(), "text/html");
            const next = page.querySelector("[data-banner-list]");
            if (!response.ok || !next) {
                if (response.redirected && !next) return location.assign(response.url);
                throw new Error();
            }
            const error = page.querySelector(".notice.error");
            if (error) return toast(error.textContent);
            list.replaceChildren(...next.childNodes);
            if (!editor.dataset.game) {
                const nextPreview = page.querySelector("[data-banner-preview]");
                paint(nextPreview);
                updatePreview(nextPreview);
            }
            const updated = list.querySelector('[data-row="' + row + '"]');
            if (row === editor.dataset.gameRow && !form.hasAttribute("data-move")) {
                editor.querySelector('[type="checkbox"][name="active"]').checked = updated.classList.contains("live");
            }
            if (button && updated) {
                const controls = updated.querySelectorAll(form.hasAttribute("data-move")
                    ? "[data-move] button" : ".banner-status");
                const target = controls[index]?.disabled ? [...controls].find((b) => !b.disabled) : controls[index];
                target?.focus({ preventScroll: true });
                updated.scrollIntoView({ block: "nearest" });
            }
            paint(list);
            const message = page.querySelector("#toast")?.dataset.message;
            if (message) toast(message);
        } catch {
            toast(root.dataset.failure);
        } finally {
            list.removeAttribute("aria-busy");
        }
    }
    list.addEventListener("submit", (event) => {
        if (!event.target.matches("[data-quick]")) return;
        event.preventDefault();
        update(event.target, new FormData(event.target, event.submitter), event.submitter);
    });

    let dragging;
    function clearDrag() {
        list.querySelectorAll(".dragging,.target").forEach((row) => row.classList.remove("dragging", "target"));
        dragging = null;
    }
    list.addEventListener("dragstart", (event) => {
        if (!event.target.matches("[data-grip]")) return;
        dragging = event.target.closest("[data-row]");
        event.dataTransfer.effectAllowed = "move";
        event.dataTransfer.setData("text/plain", dragging.dataset.row);
        event.dataTransfer.setDragImage(dragging, 30, 30);
        dragging.classList.add("dragging");
    });
    list.addEventListener("dragover", (event) => {
        if (!dragging) return;
        event.preventDefault();
        const target = event.target.closest("[data-row]");
        list.querySelector(".target")?.classList.remove("target");
        if (target && target !== dragging) target.classList.add("target");
    });
    list.addEventListener("drop", (event) => {
        if (!dragging) return;
        event.preventDefault();
        const target = event.target.closest("[data-row]");
        if (target && target !== dragging) {
            const form = dragging.querySelector("[data-move]");
            const data = new FormData(form);
            data.set("position", [...target.parentNode.children].indexOf(target));
            update(form, data);
        }
        clearDrag();
    });
    list.addEventListener("dragend", clearDrag);
}
