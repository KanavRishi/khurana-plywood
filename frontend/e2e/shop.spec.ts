import { expect, test } from "@playwright/test";
import { signIn, watch } from "./helpers";

test("a guest finds a sheet, changes its size, and orders with cash on delivery", async ({ page }) => {
  const clean = watch(page);
  await page.goto("/");
  await page.getByRole("radio", { name: "12 mm" }).click();
  await page.getByRole("combobox", { name: "Search" }).fill("bwp 19mm");
  await page.locator("#suggest").getByRole("link", { name: /Aranya BWP/ }).click();
  await page.waitForURL("**/p/aranya-bwp-plywood");
  await page.getByRole("button", { name: "12 mm", exact: true }).click();
  await page.getByRole("button", { name: "7 × 4 ft" }).click();
  await expect(page.getByText("₹2,445").first()).toBeVisible();
  await page.getByRole("button", { name: "Quantity +" }).click();
  await page.getByRole("button", { name: "Add to cart" }).click();
  await page.getByRole("link", { name: "View cart" }).click();
  await expect(page.getByText("₹4,890").first()).toBeVisible();
  await page.getByPlaceholder("Coupon code").fill("welcome5");
  await page.getByRole("button", { name: "Apply" }).click();
  await expect(page.getByText("−₹244.50")).toBeVisible();
  await page.getByRole("link", { name: "Go to checkout" }).click();
  await page.getByLabel("Full name").first().fill("E2E Guest");
  await page.getByLabel("Mobile number").first().fill("9876501234");
  await page.getByLabel("Email").fill(`guest${Date.now()}@example.test`);
  const a = page.locator("section", { has: page.getByRole("heading", { name: "Delivery address" }) });
  await a.getByLabel("Full name").fill("E2E Guest");
  await a.getByLabel("Mobile number").fill("9876501234");
  await a.getByLabel("House, street").fill("1 Test Road");
  await a.getByLabel("Pincode").fill("140001");
  await a.getByLabel("City").fill("Testpur");
  await a.getByLabel("State").selectOption("Punjab");
  await expect(page.getByText("₹5,295.50")).toBeVisible(); // 4890 − 244.50 + 650
  await page.getByText("Cash on delivery").click();
  await page.getByRole("button", { name: "Place order" }).click();
  await expect(page.getByText(/Thank you, E2E Guest/)).toBeVisible();
  const number = (await page.getByRole("heading", { level: 1 }).innerText()).replace("Order ", "");
  await page.goto("/track");
  await page.getByLabel("Order number").fill(number);
  await page.getByLabel("Mobile number").fill("9876501234");
  await page.getByRole("button", { name: "Find order" }).click();
  await expect(page.getByRole("heading", { name: `Order ${number}` })).toBeVisible();
  await page.getByRole("button", { name: "Cancel order" }).click();
  await page.getByRole("button", { name: "Cancel order" }).last().click();
  await expect(page.getByText("Cancelled").first()).toBeVisible();
  clean();
});

test("the whole shop works in Hindi and Punjabi", async ({ page, isMobile }) => {
  const clean = watch(page);
  await page.goto("/p/aranya-marine-plywood");
  await page.locator("footer").getByRole("link", { name: "हिन्दी" }).click();
  await page.waitForURL("**/hi/p/aranya-marine-plywood");
  await expect(page.locator("html")).toHaveAttribute("lang", "hi");
  await expect(page.getByRole("heading", { level: 1 })).toHaveText("आरण्या मरीन प्लाईवुड");
  await page.getByRole("button", { name: "कार्ट में डालें" }).click();
  await page.getByRole("link", { name: "कार्ट देखें" }).click();
  await page.waitForURL("**/hi/cart");
  await expect(page.getByRole("heading", { level: 1 })).toHaveText("कार्ट");
  await page.locator("footer").getByRole("link", { name: "ਪੰਜਾਬੀ" }).click();
  await page.waitForURL("**/pa/cart");
  await expect(page.getByRole("link", { name: "ਆਰਣਿਆ ਮਰੀਨ ਪਲਾਈਵੁੱਡ" }).first()).toBeVisible();
  await page.goto("/pa/shop?q=" + encodeURIComponent("ਪਲਾਈਵੁੱਡ"));
  await expect(page.getByRole("article").first()).toBeVisible();
  if (isMobile) expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(0);
  clean();
});

test("filters narrow the list and stay in the address", async ({ page, isMobile }) => {
  test.skip(isMobile, "the same filters sit in a full-screen panel on phones");
  await page.goto("/c/plywood");
  const total = await page.getByText(/^\d+ products$/).first().innerText();
  await page.getByRole("checkbox", { name: /^16 mm/ }).check();
  await expect(page).toHaveURL(/thickness/);
  await expect(page.getByText(/^\d+ products$/).first()).not.toHaveText(total);
  await page.reload();
  await expect(page.getByRole("checkbox", { name: /^16 mm/ })).toBeChecked();
});

test("a dealer sees wholesale prices and a shopper never does", async ({ page }) => {
  await page.goto("/p/aranya-commercial-plywood");
  await expect(page.getByText("Your wholesale price")).toHaveCount(0);
  await signIn(page, "gupta@demo.test");
  await page.goto("/p/aranya-commercial-plywood");
  await expect(page.getByText(/Your wholesale price/).first()).toBeVisible();
  await page.goto("/bulk-order");
  await page.getByLabel("SKU and quantity, one per line").fill("APC-9-74 12\nNOPE-1 4");
  await page.getByRole("button", { name: "Add to cart" }).click();
  await expect(page.getByText("NOPE-1")).toBeVisible();
  await page.getByRole("link", { name: "View cart" }).click();
  await expect(page.getByText("Wholesale price applied")).toBeVisible();
  await page.getByRole("button", { name: "Remove" }).first().click();
  await expect(page.getByText("Your cart is empty").first()).toBeVisible();
});
