import { expect, type Page } from "@playwright/test";
export const PASS = "Demo-pass-2026";
export async function signIn(page: Page, email: string, next = "/account") {
  await page.goto(`/login?next=${next}`);
  await page.getByLabel("Email").fill(email);
  await page.getByLabel("Password", { exact: true }).fill(PASS);
  await page.locator("main form").getByRole("button", { name: "Sign in" }).click();
  await page.waitForURL((u) => u.pathname === next); // not a pattern: the login address ends with ?next=/account too
  await page.waitForLoadState("networkidle");
}
/** Fails the test if the page throws or the API answers with a server error. */
export function watch(page: Page) {
  const bad: string[] = [];
  page.on("pageerror", (e) => bad.push(`page error: ${e.message}`));
  page.on("response", (r) => r.status() >= 500 && bad.push(`${r.status()} ${r.url()}`));
  return () => expect(bad).toEqual([]);
}
