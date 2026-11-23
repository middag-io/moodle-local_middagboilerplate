/**
 * Render gate for middag-io/ui: a real Moodle page built only from the OSS
 * stack (middag-io/moodle + framework + ui, @middag-io/react).
 *
 * For the plugin page it checks that
 *  - the shared props and the PageContract the server emits validate against
 *    the ui JSON schemas, on the first (HTML) visit and on an Inertia (JSON) visit;
 *  - @middag-io/react renders the contract: page title, navigation and blocks
 *    are on screen, there is no "Invalid page contract." panel and no page error.
 */
import { expect, test, type Page } from "@playwright/test";
import {
  APP_ID,
  CONTRACT_VERSION,
  REACT_SCHEMA_DIR,
  UI_SCHEMA_DIR,
  embeddedPage,
  pageContractErrors,
  readSchema,
  sharedPropsErrors,
  type InertiaPage,
} from "./contract";

const PAGE_PATH = "/local/middagboilerplate/index.php";
const FLASH_PATH = `${PAGE_PATH}/flash`;

const ADMIN_USER = process.env.MOODLE_ADMIN_USER ?? "admin";
const ADMIN_PASS = process.env.MOODLE_ADMIN_PASS ?? "";

/** Texts the plugin emits (lang/en and HomeController). */
const PAGE_TITLE = "MIDDAG render gate";
/** Group and section labels of the NavigationTree (Bootstrap::navigation()); the free BasicShell renders two levels. */
const NAV_LABELS = ["Boilerplate", "Pages"];
const FLASH_MESSAGE = "Flash message delivered through the Moodle session.";
const INVALID_CONTRACT = "Invalid page contract.";

const SHARED_KEYS = ["auth", "theme", "errors", "navigation"] as const;

async function login(page: Page): Promise<void> {
  expect(ADMIN_PASS, "MOODLE_ADMIN_PASS must be set").not.toBe("");
  await page.goto("/login/index.php");
  await page.locator("#username").fill(ADMIN_USER);
  await page.locator("#password").fill(ADMIN_PASS);
  await page.locator("#loginbtn").click();
  await expect(page).not.toHaveURL(/\/login\/index\.php/);
}

/** Page errors (uncaught exceptions) raised while the test ran. */
function collectPageErrors(page: Page): string[] {
  const errors: string[] = [];
  page.on("pageerror", (error) => errors.push(error.message));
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
  await expect(root.getByText("Moodle release")).toBeVisible();
  await expect(root.getByText(INVALID_CONTRACT)).toHaveCount(0);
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
    const pageErrors = collectPageErrors(page);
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
    expect(pageErrors, "uncaught page errors").toEqual([]);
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
    const pageErrors = collectPageErrors(page);
    await page.goto(FLASH_PATH);
    // The redirect targets the "index" route, generated as index.php/.
    await expect(page).toHaveURL(new RegExp(`${PAGE_PATH.replace(/\./g, "\\.")}/?$`));

    const inertia = await embeddedPage(page);
    expectValidWire(inertia);
    expect(inertia.props.flash).toEqual({ success: FLASH_MESSAGE });
    await expectRendered(page);
    expect(pageErrors, "uncaught page errors").toEqual([]);

    await page.reload();
    expect((await embeddedPage(page)).props).not.toHaveProperty("flash");
  });
});
