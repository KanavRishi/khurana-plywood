import { defineConfig, devices } from "@playwright/test";
/** Needs the API and website running with the sample data (see docs/TESTING.md). */
export default defineConfig({
  testDir: "./e2e", timeout: 60_000, workers: 1, fullyParallel: false, retries: 0, reporter: "list",
  use: { baseURL: process.env.E2E_URL ?? "http://localhost:3000", trace: "retain-on-failure", launchOptions: process.env.CHROMIUM ? { executablePath: process.env.CHROMIUM } : {} },
  projects: [{ name: "desktop", use: { ...devices["Desktop Chrome"] } }, { name: "mobile", use: { ...devices["Pixel 7"] }, testMatch: /shop\.spec/ }],
});
