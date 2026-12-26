const form = document.querySelector("[data-game-editor]");
const fields = form.elements;
const save = form.querySelector('button[type="submit"]');
const summary = form.querySelector("[data-game-errors]");
const creating = form.dataset.gameEditor === "create";
const sales = fields.is_available;
const free = fields.is_free;
const comingSoon = fields.is_coming_soon;
const dateRequired = form.querySelector("[data-date-required]");
const delivery = fields.delivery_type;
const downloadUrl = fields.download_url;
const versionUrl = document.querySelector(
    '[data-version-editor] [name="download_url"]',
);
const isDriveUrl = (url) =>
    /^https:\/\/(drive\.google\.com|drive\.usercontent\.google\.com|docs\.google\.com)\//i.test(url);
const usesLink = () =>
    delivery.value === "link" ||
    (["zip", "bundle"].includes(delivery.value) && isDriveUrl(downloadUrl.value.trim()));
const downloads = form.querySelector(
    'input[type="checkbox"][name="downloads_enabled"]',
);
const help = form.querySelector("[data-sales-help]");
const defaultHelp = help.cloneNode(true);
const finalPriceEl = form.querySelector("[data-final-price]");

function updateFinalPrice() {
    if (!finalPriceEl) return;
    if (free.checked) {
        finalPriceEl.textContent = "Final price: Free ($0)";
        return;
    }
    const raw = Number(fields.price.value || 0);
    const disc = Math.min(95, Math.max(0, Number(fields.discount.value || 0)));
    const cents = Math.round(raw * 100);
    const finalCents = Math.max(0, cents - Math.round((cents * disc) / 100));
    finalPriceEl.textContent = "Final price: $" + (finalCents / 100).toFixed(2);
}

function updateDelivery() {
    updateFinalPrice();
    fields.release_date.required = !comingSoon.checked;
    dateRequired.textContent = comingSoon.checked ? "(optional)" : "*";
    const listing = delivery.value === "external";
    const linked = usesLink();
    downloadUrl.required = linked;
    for (const group of form.querySelectorAll("[data-archive-field]")) {
        group.hidden = linked;
        for (const input of group.querySelectorAll("input, textarea"))
            input.disabled = linked;
    }
    const needsKeys = creating && ["bundle", "key"].includes(delivery.value);
    free.disabled = !["link", "zip"].includes(delivery.value);
    if (free.disabled) free.checked = false;
    fields.price.readOnly = free.checked;
    sales.disabled = listing || needsKeys || free.checked;
    if (sales.disabled) sales.checked = false;
    if (comingSoon.checked) {
        help.textContent =
            "Coming Soon pauses new purchases and free downloads. Existing owners keep access to enabled files. Choose Catalog listing only if you have no file yet.";
    } else if (free.checked) {
        help.textContent = downloads.checked
            ? "Signed-in customers can add the game to their library without payment. Confirm your distribution rights to save."
            : "Downloads are paused. Enable downloads to allow free access.";
    } else if (linked && delivery.value !== "bundle") {
        const steps = [];
        if (Number(fields.price.value) <= 0)
            steps.push("set a price greater than $0");
        if (!sales.checked) steps.push("enable sales");
        if (!downloads.checked) steps.push("enable downloads");
        if (!fields.authorized.checked)
            steps.push("confirm distribution rights");
        help.textContent = steps.length
            ? "Select Free for a $0 game. For paid downloads, " +
              steps.join(", ") +
              "."
            : "Customers can download after payment and return to their library for repeat downloads.";
    } else if (listing) {
        help.textContent =
            "Paste a download link or choose a delivery method to enable sales.";
    } else if (needsKeys) {
        help.textContent =
            "Save this game first, import keys, then edit it to enable sales.";
    } else {
        help.replaceChildren(...defaultHelp.cloneNode(true).childNodes);
    }
}
downloadUrl.addEventListener("input", () => {
    const url = downloadUrl.value.trim();
    if (url && (delivery.value !== "bundle" || !isDriveUrl(url)))
        delivery.value = "link";
    if (versionUrl && !versionUrl.dataset.edited) {
        versionUrl.value = isDriveUrl(url) ? url : "";
    }
    updateDelivery();
});
versionUrl?.addEventListener("input", () => {
    versionUrl.dataset.edited = "1";
});
delivery.addEventListener("change", () => {
    if (["external", "key"].includes(delivery.value) ||
        (delivery.value === "zip" && downloadUrl.value === downloadUrl.defaultValue)) {
        downloadUrl.value = "";
        if (versionUrl && !versionUrl.dataset.edited) versionUrl.value = "";
    }
    updateDelivery();
});
comingSoon.addEventListener("change", updateDelivery);
free.addEventListener("change", () => {
    if (free.checked) {
        fields.price.value = "0";
        sales.checked = false;
    }
    updateDelivery();
});
for (const field of [sales, downloads, fields.authorized, fields.price, fields.discount])
    field.addEventListener("input", updateDelivery);
updateDelivery();
if (location.hash === "#download-settings") {
    downloadUrl.focus({ preventScroll: true });
}

function checkInputs() {
    const errors = {};
    for (const input of fields) {
        if (input.willValidate && !input.validity.valid) {
            const label = input.labels?.[0]?.firstChild.textContent
                .replace("*", "")
                .trim();
            errors[input.name] = label
                ? label + " — " + input.validationMessage
                : input.validationMessage;
        }
    }
    if (!fields.summary.value.trim() && !fields.description.value.trim())
        errors.summary = "Enter a summary or description.";
    for (const group of ["categories", "platforms"]) {
        if (!form.querySelector('[name="' + group + '[]"]:checked'))
            errors[group] =
                group === "categories"
                    ? "Select at least one category."
                    : "Select at least one platform.";
    }
    const linked = usesLink();
    const zip = !linked && fields.game_zip?.files[0];
    const cloud = !linked && fields.cloud_file_id?.value.trim();
    if (linked && !/^https:\/\//i.test(downloadUrl.value.trim()))
        errors.download_url =
            "Paste an HTTPS link, or switch to Catalog listing only to remove the link.";
    if (sales.checked && !(Number(fields.price.value) > 0))
        errors.price = "Enter a price greater than $0 or turn off sales.";
    if ((sales.checked || free.checked || cloud) && !fields.authorized.checked)
        errors.authorized =
            "Confirm distribution rights to publish downloads or enable sales.";
    if (
        creating &&
        (sales.checked || free.checked) &&
        !linked &&
        !zip &&
        !cloud
    )
        errors.game_zip =
            "Choose a Google Drive ZIP link, private S3 file ID or ZIP upload, or turn off sales to save the listing.";
    if (zip && cloud)
        errors.cloud_file_id =
            "Use a ZIP upload or a private cloud ID, not both.";
    if (zip?.size > 2 * 1024 ** 3)
        errors.game_zip =
            "For files larger than 2 GB, use a private cloud file ID.";
    for (const name of ["cover", "banner", "screenshots[]"]) {
        const files = fields[name].files;
        if ([...files].some((file) => file.size > 5 * 1024 ** 2))
            errors[name] = "Each image must be 5 MB or smaller.";
        if (files.length > 6) errors[name] = "Select up to six screenshots.";
    }
    return errors;
}

function clearErrors() {
    summary.hidden = true;
    summary.replaceChildren();
    form.querySelectorAll(".game-field-error").forEach((node) => node.remove());
    form.querySelectorAll("[aria-invalid]").forEach((node) => {
        node.removeAttribute("aria-invalid");
        node.removeAttribute("aria-describedby");
    });
}

function showErrors(errors) {
    let index = 0;
    for (const [key, messages] of Object.entries(errors)) {
        const text = Array.isArray(messages) ? messages[0] : messages;
        const item = document.createElement("div");
        item.textContent = text;
        summary.append(item);
        const [field, part] = key.split(".");
        const name = field === "cart" ? "delivery_type" : field;
        const input =
            fields[part ? name + "[" + part + "]" : name] ||
            fields[name + "[]"];
        const control = input instanceof RadioNodeList ? input[0] : input;
        if (!control) continue;
        const parent =
            control.closest("[data-group]") || control.closest("label");
        if (!parent) continue;
        const details = control.closest("details");
        if (details) details.open = true;
        const message = document.createElement("small");
        message.textContent = text;
        message.className = "game-field-error";
        message.id = "game-error-" + ++index;
        parent.append(message);
        control.setAttribute("aria-invalid", "true");
        control.setAttribute("aria-describedby", message.id);
    }
    summary.hidden = false;
    const first = form.querySelector("[aria-invalid]") || summary;
    first.focus({ preventScroll: true });
    first.scrollIntoView({ block: "center" });
}

// Keep the file inputs mounted on a failed save so correcting one field never
// requires selecting the cover, screenshots and ZIP again.
form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (save.disabled) return;
    clearErrors();
    const errors = checkInputs();
    if (Object.keys(errors).length) return showErrors(errors);

    save.disabled = true;
    save.classList.add("waiting");
    save.textContent = "Saving game…";
    try {
        const response = await fetch(form.action, {
            method: "POST",
            headers: { Accept: "application/json" },
            body: new FormData(form),
        });
        const data = await response.json().catch(() => null);
        if (response.ok && data?.saved) {
            location.assign("/admin/games");
            return;
        }
        if (response.status === 422 && data?.errors) {
            showErrors(data.errors);
        } else {
            const message =
                {
                    401: "Sign in again as an administrator.",
                    403: "Only administrators can save games.",
                    413: "The upload exceeds the server limit. Try smaller images or a private cloud ZIP.",
                    419: "Your session expired. Refresh the page and sign in again.",
                }[response.status] ||
                "The server could not confirm the save. Check Games before trying again.";
            showErrors({ form: message });
        }
    } catch {
        showErrors({
            form: "Could not confirm the save. Check your connection and the games list before retrying.",
        });
    }
    save.classList.remove("waiting");
    save.disabled = false;
    save.textContent = "Save game";
});
form.noValidate = true;
