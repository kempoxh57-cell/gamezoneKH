import assert from "node:assert/strict";

export async function signInAdmin(page) {
    assert.equal(new URL(page.url()).pathname, "/login");
    const form = page.locator(".auth-box form");
    assert.equal(await form.count(), 1);
    assert.equal(await form.getAttribute("action"), "/login");
    const email = form.locator('input[name="email"]');
    const password = form.locator('input[name="password"]');
    assert.equal(await email.inputValue(), "");
    assert.equal(await password.inputValue(), "");
    await email.fill("admin@gamezone.test");
    await password.fill("Admin123!");
    await form.locator('button[type="submit"]').click();
    await page.waitForURL("**/admin");
}
