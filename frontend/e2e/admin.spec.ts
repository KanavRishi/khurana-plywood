import { expect, test } from "@playwright/test";
import { signIn, watch } from "./helpers";

const SCREENS = ["", "insights", "reports", "orders", "returns", "quotations", "customers", "support", "products", "products/new", "products/import", "categories", "brands", "attributes", "reviews", "stock", "movements", "purchases", "purchases/new", "suppliers", "locations", "price-lists", "price-tiers", "promotions", "coupons", "banners", "settings", "delivery-zones", "staff", "roles", "audit"];

test("every admin screen opens without errors", async ({ page }) => {
  test.setTimeout(180_000);
  await signIn(page, "owner@demo.test", "/admin");
  const clean = watch(page);
  for (const s of SCREENS) {
    await page.goto(`/admin/${s}`);
    await expect(page.locator("main h1").first(), s).toBeVisible();
    await expect(page.locator("main [aria-busy=true]"), s).toHaveCount(0);
    await expect(page.locator("main .text-bad", { hasText: /could not|went wrong|not allow/i }), s).toHaveCount(0);
  }
  clean();
});

test("an order goes from received to delivered and paid, and stock moves with it", async ({ page }) => {
  const clean = watch(page);
  await signIn(page, "asha@demo.test");
  await page.goto("/p/jodi-bond-silicone-sealant");
  await page.getByRole("button", { name: "Buy now" }).click();
  await page.waitForURL("**/checkout");
  await page.getByText("Cash on delivery").click();
  await page.getByRole("button", { name: "Place order" }).click();
  await page.waitForURL("**/order/**");
  const number = (await page.getByRole("heading", { level: 1 }).innerText()).replace("Order ", "");
  await page.context().clearCookies();
  await signIn(page, "owner@demo.test", "/admin");
  await page.goto(`/admin/orders?q=${number}`);
  await page.getByRole("link", { name: number }).click();
  await page.getByRole("button", { name: "Confirm order" }).click();
  await page.getByRole("button", { name: "Mark as packed" }).click();
  await page.getByRole("button", { name: "Dispatch goods" }).click();
  await page.getByLabel("Vehicle number").fill("PB00 TEST");
  await page.getByRole("button", { name: "Dispatch", exact: true }).click();
  await page.getByRole("button", { name: "Mark as delivered" }).click();
  await page.getByRole("button", { name: "Record payment" }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Record payment" }).click();
  await expect(page.getByText("Paid", { exact: true })).toBeVisible();
  await page.goto("/admin/movements?type=sale");
  await expect(page.getByText(`Dispatched for ${number}`)).toBeVisible();
  clean();
});

test("a new product with many sizes is published, priced and found", async ({ page }) => {
  const clean = watch(page), n = Date.now() % 1e6;
  await signIn(page, "owner@demo.test", "/admin");
  await page.goto("/admin/products/new");
  await page.getByLabel("Product name").fill(`Trial Ply ${n}`);
  await page.getByLabel("Category").selectOption({ label: "\u2003BWR Plywood" });
  await page.getByRole("button", { name: "Add many at once" }).click();
  await page.getByLabel("Thickness (mm)").last().fill("9, 18");
  await page.getByLabel("Size", { exact: true }).last().fill("8 × 4 ft, 6 × 4 ft");
  await page.getByLabel("Start of SKU").fill(`T${n}`);
  await page.getByRole("button", { name: "Add 4 rows" }).click();
  for (let i = 1; i <= 4; i++) { await page.getByLabel(`mrp, row ${i}`).fill("2000"); await page.getByLabel(`price, row ${i}`, { exact: true }).fill(String(1000 + i)); }
  await page.locator("section [lang=hi]").getByLabel("Name").fill(`परीक्षण प्लाई ${n}`);
  await page.getByRole("button", { name: "Save and publish" }).click();
  await expect(page.getByText("Product published")).toBeVisible();
  await page.goto(`/hi/p/trial-ply-${n}`);
  await expect(page.getByRole("heading", { level: 1 })).toHaveText(`परीक्षण प्लाई ${n}`);
  await expect(page.getByText("स्टॉक में नहीं").first()).toBeVisible();
  await page.goto(`/admin/products?q=trial+ply+${n}`);
  await page.getByRole("link", { name: new RegExp(`Trial Ply ${n}`) }).click();
  await page.getByRole("button", { name: "Delete product" }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Delete product" }).click();
  await page.waitForURL("**/admin/products");
  clean();
});

test("a role without a permission cannot see or reach the screen", async ({ page }) => {
  await signIn(page, "inventory@demo.test", "/admin");
  await expect(page.getByRole("link", { name: "Coupons" })).toHaveCount(0);
  await expect(page.getByText("Gross profit estimate")).toHaveCount(0);
  await page.goto("/admin/staff");
  await expect(page.getByText("Your role does not include this page")).toBeVisible();
  expect((await page.request.get("/api/v1/admin/staff")).status()).toBe(403);
});
