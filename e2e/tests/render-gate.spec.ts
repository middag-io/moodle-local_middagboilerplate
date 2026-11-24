/**
 * Render gate for middag-io/ui: a real Moodle page built only from the OSS
 * stack (middag-io/moodle + framework + ui, @middag-io/react).
 *
 * For the plugin page it checks that
 *  - the shared props and the PageContract the server emits validate against
 *    the ui JSON schemas, on the first (HTML) visit and on an Inertia (JSON) visit;
 *  - non-empty `flash` and `errors` props, set through the real session and
 *    validation paths, keep the ui shape;
 *  - @middag-io/react renders the contract: page title, navigation and both
 *    blocks are on screen, with no "Invalid page contract." panel, no alert
 *    panel (unknown shell, layout or block), no page error and no console error.
 */
import { expect, test, type Page } from "@playwright/test";
import {
  APP_ID,
  CONTRACT_VERSION,
  REACT_SCHEMA_DIR,
  UI_SCHEMA_DIR,
  embeddedPage,
  formErrorsErrors,
  pageContractErrors,
  readSchema,
  sharedPropsErrors,
  type InertiaPage,
} from "./contract";

const PAGE_PATH = "/local/middagboilerplate/index.php";
const FLASH_PATH = `${PAGE_PATH}/flash`;
const INVALID_PATH = `${PAGE_PATH}/invalid`;

const ADMIN_USER = process.env.MOODLE_ADMIN_USER ?? "admin";
const ADMIN_PASS = process.env.MOODLE_ADMIN_PASS ?? "";

/** Texts the plugin emits (lang/en and HomeController). */
const PAGE_TITLE = "MIDDAG render gate";
/** Group and section labels of the NavigationTree (Bootstrap::navigation()); the free BasicShell renders two levels. */
const NAV_LABELS = ["Boilerplate", "Pages"];
const FLASH_MESSAGE = "Flash message delivered through the Moodle session.";
/** Block texts: the metric_card label and the start of the markdown_panel body (lang string pagebody). */
const METRIC_LABEL = "Moodle release";
const MARKDOWN_TEXT = "This page is a PageContract built by middag-io/ui";
/** HomeController::INVALID_MESSAGE and INVALID_ERRORS, as the kernel flashes them. */
const INVALID_MESSAGE = "The render gate form is invalid.";
const INVALID_ERRORS = {
  title: "Title is required.",
  tags: ["Pick at least one tag.", "Tags must be unique."],
};
const INVALID_CONTRACT = "Invalid page contract.";

const SHARED_KEYS = ["auth", "theme", "errors", "navigation"] as const;

async function login(page: Page): Promise<void> {
  expect(ADMIN_PASS, "MOODLE_ADMIN_PASS must be set").not.toBe("");
  await page.goto("/login/index.php");
  await page.locator("#username").fill(ADMIN_USER);
  await page.locator("#password").fill(ADMIN_PASS);
  await page.locator("#loginbtn").click();
  await expect(page).not.toHaveURL(/\/login\/index\.php/);
  // Let the landing page (/my/) finish loading before the test navigates on.
  // On Moodle 5.1+ it pulls dozens of ES modules through r.php; leaving it
  // mid-load aborts those requests, and the single-process `php -S` of the CI
  // job dies on the aborted connections, failing every later request.
  await page.waitForLoadState("networkidle");
}

/**
 * Browser errors raised while the test ran: uncaught exceptions and
 * console.error output (React error boundaries report through the console).
 */
function collectBrowserErrors(page: Page): string[] {
  const errors: string[] = [];
  page.on("pageerror", (error) => errors.push(`pageerror: ${error.message}`));
  page.on("console", (message) => {
    if (message.type() === "error") {
      errors.push(`console.error: ${message.text()} (${message.location().url})`);
    }
  });
  return errors;
}

/**
 * Wire checks are soft: a schema violation fails the test but the render
 * checks after it still run, so one CI run reports both sides.
 */
function expectValidWire(inertia: InertiaPage): void {
  expect(inertia.component).toBe("Page");
  for (const key of SHARED_KEYS) {
    expect.soft(inertia.props, `shared prop "${key}"`).toHaveProperty(key);
  }
  expect.soft(sharedPropsErrors(inertia.props), "shared props vs ui schema").toBe("");
  expect.soft(pageContractErrors(inertia.props.contract), "PageContract vs ui schema").toBe("");
  expect.soft((inertia.props.contract as { version?: string }).version).toBe(CONTRACT_VERSION);
}

async function expectRendered(page: Page): Promise<void> {
  const root = page.locator(`#${APP_ID}`);
  await expect(root.getByText(PAGE_TITLE).first()).toBeVisible();
  for (const label of NAV_LABELS) {
    await expect(root.getByText(label, { exact: true }).first(), `navigation label "${label}"`).toBeVisible();
  }
  await expect(root.getByText(METRIC_LABEL)).toBeVisible();
  await expect(root.getByText(MARKDOWN_TEXT)).toBeVisible();
  await expect(root.getByText(INVALID_CONTRACT)).toHaveCount(0);
  // ContractPage shows role="alert" panels for an unknown shell, layout or
  // block and for a block that failed to render; the page has none of them.
  await expect(root.getByRole("alert")).toHaveCount(0);
}

test("ui schemas and @middag-io/react speak the same contract version", () => {
  for (const name of ["page-contract.json", "shared-props.json"]) {
    expect(readSchema(UI_SCHEMA_DIR, name)["x-contract-version"], `ui ${name}`).toBe(CONTRACT_VERSION);
    expect(readSchema(REACT_SCHEMA_DIR, name)["x-contract-version"], `react ${name}`).toBe(CONTRACT_VERSION);
  }
});

test.describe("plugin page as a logged-in user", () => {
  test.beforeEach(async ({ page }) => {
    await login(page);
  });

  test("first visit: valid wire and React renders the contract", async ({ page }) => {
    const browserErrors = collectBrowserErrors(page);
    await page.goto(PAGE_PATH);

    const inertia = await embeddedPage(page);
    expectValidWire(inertia);

    const props = inertia.props as {
      auth: { name: string; capabilities: string[] };
      navigation: { activeKey: string };
    };
    expect(props.auth.name).toBe("Admin User");
    expect(props.auth.capabilities).toContain("local/middagboilerplate:view");
    expect(props.navigation.activeKey).toBe("boilerplate.pages.home");

    await expectRendered(page);
    expect(browserErrors, "browser errors").toEqual([]);
  });

  test("Inertia visit: the JSON page object carries the same valid wire", async ({ page }) => {
    await page.goto(PAGE_PATH);
    const first = await embeddedPage(page);

    const response = await page.request.get(PAGE_PATH, {
      headers: {
        "X-Inertia": "true",
        "X-Inertia-Version": first.version ?? "",
        "X-Requested-With": "XMLHttpRequest",
        Accept: "text/html, application/xhtml+xml",
      },
    });
    expect(response.status()).toBe(200);
    expect(response.headers()["x-inertia"]).toBe("true");

    expectValidWire((await response.json()) as InertiaPage);
  });

  test("flash round trip: the flash prop is emitted, valid and consumed once", async ({ page }) => {
    const browserErrors = collectBrowserErrors(page);
    await page.goto(FLASH_PATH);
    // The redirect targets the "index" route, generated as index.php/.
    await expect(page).toHaveURL(new RegExp(`${PAGE_PATH.replace(/\./g, "\\.")}/?$`));

    const inertia = await embeddedPage(page);
    expectValidWire(inertia);
    expect(inertia.props.flash).toEqual({ success: FLASH_MESSAGE });
    await expectRendered(page);
    expect(browserErrors, "browser errors").toEqual([]);

    await page.reload();
    expect((await embeddedPage(page)).props).not.toHaveProperty("flash");
  });

  test("validation round trip: the kernel flashes field errors in the ui FormErrors shape", async ({ page, baseURL }) => {
    const browserErrors = collectBrowserErrors(page);
    // The kernel redirects a failed validation back to the referer (303).
    await page.goto(INVALID_PATH, { referer: new URL(PAGE_PATH, baseURL).toString() });
    await expect(page).toHaveURL(new RegExp(`${PAGE_PATH.replace(/\./g, "\\.")}$`));

    const inertia = await embeddedPage(page);
    expectValidWire(inertia);
    // Hard checks on the non-empty errors slot, independent of the other props.
    expect(formErrorsErrors(inertia.props.errors), "errors vs ui $defs/FormErrors").toBe("");
    expect(inertia.props.errors).toEqual(INVALID_ERRORS);
    expect(inertia.props.flash).toEqual({ error: INVALID_MESSAGE });
    await expectRendered(page);
    expect(browserErrors, "browser errors").toEqual([]);

    // The errors are consumed once: the next render carries the empty map.
    await page.reload();
    expect.soft((await embeddedPage(page)).props.errors, "errors after reload").toEqual({});
  });
});
