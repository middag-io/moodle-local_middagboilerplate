import { defineConfig, devices } from "@playwright/test";

/**
 * Render gate against a running Moodle with the plugin installed.
 *
 * The Moodle site is not started here: CI (and a developer) brings it up and
 * points MOODLE_URL at it. See README.md, "Run the render gate".
 */
export default defineConfig({
  testDir: "tests",
  forbidOnly: !!process.env.CI,
  retries: 0,
  workers: 1,
  timeout: 60_000,
  expect: { timeout: 15_000 },
  reporter: process.env.CI ? [["github"], ["list"], ["html", { open: "never" }]] : [["list"]],
  use: {
    baseURL: process.env.MOODLE_URL ?? "http://127.0.0.1:8000",
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
    ...devices["Desktop Chrome"],
  },
});
