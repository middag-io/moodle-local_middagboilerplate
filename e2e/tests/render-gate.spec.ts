/**
 * Render gate for middag-io/ui: a real Moodle page built only from the OSS
 * stack (middag-io/moodle + framework + ui, @middag-io/react).
 *
 * For the plugin page it checks that
 *  - the shared props and the PageContract the server emits validate against
 *    the ui JSON schemas, on the first (HTML) visit and on an Inertia (JSON) visit;
 *  - the two form actions take POST only and need the CSRF token: without it
 *    the access gate answers 403 `csrf_token_mismatch`, with it a 303 back to
 *    the page; the page's own button sends the token from the XSRF-TOKEN cookie;
 *  - non-empty `flash` and `errors` props, set through the real session and
 *    validation paths, keep the ui shape;
 *  - @middag-io/react renders the contract: page title, navigation and the
 *    blocks are on screen, with no "Invalid page contract." panel, no alert
 *    panel (unknown shell, layout or block), no page error and no console error.
 */
import { expect, request, test, type APIResponse, type Browser, type Page } from "@playwright/test";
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
  type SharedProps,
} from "./contract";

const PAGE_PATH = "/local/middagboilerplate/index.php";
const FLASH_PATH = `${PAGE_PATH}/flash`;
const INVALID_PATH = `${PAGE_PATH}/invalid`;
const QUEUE_PATH = `${PAGE_PATH}/queue`;
/** The API entry point and its routes (ApiController). */
const API_STATUS_PATH = "/local/middagboilerplate/ajax.php/api/status";
const API_ECHO_PATH = "/local/middagboilerplate/ajax.php/api/echo";

const ADMIN_USER = process.env.MOODLE_ADMIN_USER ?? "admin";
const ADMIN_PASS = process.env.MOODLE_ADMIN_PASS ?? "";
/** A logged-in user without local/middagboilerplate:view (.github/scripts/seed-gate-user.php). */
const NOCAP_USER = process.env.MOODLE_NOCAP_USER ?? "gatenocap";
const NOCAP_PASS = process.env.MOODLE_NOCAP_PASS ?? "";

/** Texts the plugin emits (lang/en and HomeController). */
const PAGE_TITLE = "MIDDAG render gate";
/** Group and section labels of the NavigationTree (Bootstrap::navigation()); the free BasicShell renders two levels. */
const NAV_LABELS = ["Boilerplate", "Pages"];
const FLASH_MESSAGE = "Flash message delivered through the Moodle session.";
/** HomeController::QUEUE_MESSAGE. */
const QUEUE_MESSAGE = "Example command queued: cron runs it as an adhoc task.";
/** Block texts: the metric_card label and the start of the markdown_panel body (lang string pagebody). */
const METRIC_LABEL = "Plugin release";
const MARKDOWN_TEXT = "This page is a PageContract built by middag-io/ui";
/** HomeController::INVALID_MESSAGE and INVALID_ERRORS, as the kernel flashes them. */
const INVALID_MESSAGE = "The render gate form is invalid.";
const INVALID_ERRORS = {
  title: "Title is required.",
  tags: ["Pick at least one tag.", "Tags must be unique."],
};
const INVALID_CONTRACT = "Invalid page contract.";
/** Label of the flash button (lang string actionflash). */
const FLASH_BUTTON = "Leave a flash message";
/** Envelope code of a CSRF refusal. */
const CSRF_MISMATCH = "csrf_token_mismatch";
const INDEX_URL = new RegExp(`${PAGE_PATH.replace(/\./g, "\\.")}/?$`);

const SHARED_KEYS = ["auth", "theme", "errors", "csrfToken", "navigation"] as const;

async function login(page: Page, username = ADMIN_USER, password = ADMIN_PASS): Promise<void> {
  expect(password, `the password of ${username} must be set`).not.toBe("");
  await page.goto("/login/index.php");
  await page.locator("#username").fill(username);
  await page.locator("#password").fill(password);
  await page.locator("#loginbtn").click();
  await expect(page).not.toHaveURL(/\/login\/index\.php/);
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

/** The sesskey the page shares as `csrfToken`, read from a first visit. */
async function csrfToken(page: Page): Promise<string> {
  await page.goto(PAGE_PATH);
  const token = ((await embeddedPage(page)).props as unknown as SharedProps).csrfToken;
  expect(token, "csrfToken").not.toBe("");
  return token;
}

/** POST to a form action of the plugin, without following the redirect. */
async function postAction(page: Page, path: string, headers: Record<string, string> = {}): Promise<APIResponse> {
  return page.request.post(path, { headers, maxRedirects: 0 });
}

/** A refusal of the CSRF step: 403 with the envelope code. */
async function expectCsrfRefusal(response: APIResponse): Promise<void> {
  expect(response.status(), "status without a token").toBe(403);
  expect(await response.text()).toContain(CSRF_MISMATCH);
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
  await expect(root.getByRole("button", { name: FLASH_BUTTON })).toBeVisible();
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

    const props = inertia.props as unknown as SharedProps;
    expect(props.auth.name).toBe("Admin User");
    expect(typeof props.csrfToken, "csrfToken is a string").toBe("string");
    expect(props.csrfToken).not.toBe("");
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

  test("form actions take POST only", async ({ page }) => {
    for (const path of [FLASH_PATH, INVALID_PATH, QUEUE_PATH]) {
      const response = await page.request.get(path, { maxRedirects: 0 });
      expect(response.status(), `GET ${path}`).toBe(405);
      expect(response.headers()["allow"], `Allow of ${path}`).toBe("POST");
    }
  });

  test("CSRF: a POST without the token is refused with 403 csrf_token_mismatch", async ({ page }) => {
    await page.goto(PAGE_PATH);
    // A refused POST to the queue route queues nothing: the cron check still expects one task.
    for (const path of [FLASH_PATH, INVALID_PATH, QUEUE_PATH]) {
      await expectCsrfRefusal(await postAction(page, path, { Accept: "application/json" }));
      await expectCsrfRefusal(await postAction(page, path, { Accept: "application/json", "X-CSRF-Token": "not-the-sesskey" }));
    }
    // Nothing was flashed by the refused requests.
    await page.goto(PAGE_PATH);
    expect((await embeddedPage(page)).props.flash ?? {}).toEqual({});
  });

  test("flash round trip: POST with the token is a 303 and the flash prop is emitted, valid and consumed once", async ({ page }) => {
    const browserErrors = collectBrowserErrors(page);
    const token = await csrfToken(page);

    const response = await postAction(page, FLASH_PATH, { "X-CSRF-Token": token });
    expect(response.status(), "status with the token").toBe(303);
    const location = response.headers()["location"] ?? "";
    // The redirect targets the "index" route, generated as index.php/.
    expect(location).toMatch(INDEX_URL);

    await page.goto(location);
    const inertia = await embeddedPage(page);
    expectValidWire(inertia);
    expect((inertia.props as unknown as SharedProps).flash).toEqual({ success: [FLASH_MESSAGE] });
    await expectRendered(page);
    expect(browserErrors, "browser errors").toEqual([]);

    await page.reload();
    // Consumed once: the next render carries no message (an absent or empty map).
    expect((await embeddedPage(page)).props.flash ?? {}).toEqual({});
  });

  test("the page's button posts with the XSRF-TOKEN cookie as X-XSRF-TOKEN", async ({ page, context }) => {
    const browserErrors = collectBrowserErrors(page);
    await page.goto(PAGE_PATH);
    await expectRendered(page);
    const cookie = (await context.cookies()).find((c) => c.name === "XSRF-TOKEN");
    expect(cookie?.value ?? "", "XSRF-TOKEN cookie").not.toBe("");

    const posted = page.waitForRequest((r) => r.method() === "POST" && r.url().endsWith(FLASH_PATH));
    await page.getByRole("button", { name: FLASH_BUTTON }).click();

    const post = await posted;
    expect((await post.allHeaders())["x-xsrf-token"], "X-XSRF-TOKEN of the button's POST").toBe(cookie?.value);
    // The gate accepted the token: the answer is the 303 back to the page, not a 403.
    const answer = await post.response();
    expect(answer?.status(), "status of the button's POST").toBe(303);
    expect(new URL(answer?.headers()["location"] ?? "", page.url()).pathname).toMatch(INDEX_URL);
    expect(browserErrors, "browser errors").toEqual([]);
  });

  test("validation round trip: the kernel flashes field errors in the ui FormErrors shape", async ({ page, baseURL }) => {
    const browserErrors = collectBrowserErrors(page);
    const token = await csrfToken(page);
    const referer = new URL(PAGE_PATH, baseURL).toString();

    // The kernel redirects a failed validation back to the referer (303).
    const response = await postAction(page, INVALID_PATH, { "X-CSRF-Token": token, Referer: referer });
    expect(response.status(), "status with the token").toBe(303);
    expect(new URL(response.headers()["location"] ?? "", baseURL).toString()).toBe(referer);

    await page.goto(referer);
    const inertia = await embeddedPage(page);
    expectValidWire(inertia);
    // Hard checks on the non-empty errors slot, independent of the other props.
    expect(formErrorsErrors(inertia.props.errors), "errors vs ui $defs/FormErrors").toBe("");
    expect(inertia.props.errors).toEqual(INVALID_ERRORS);
    expect((inertia.props as unknown as SharedProps).flash).toEqual({ error: [INVALID_MESSAGE] });
    await expectRendered(page);
    expect(browserErrors, "browser errors").toEqual([]);

    // The errors are consumed once: the next render carries the empty map.
    await page.reload();
    expect.soft((await embeddedPage(page)).props.errors, "errors after reload").toEqual({});
  });
});

test.describe("API through ajax.php", () => {
  test("a caller who is not logged in gets a JSON 401", async ({ baseURL }) => {
    const anonymous = await request.newContext({ baseURL });
    const response = await anonymous.get(API_STATUS_PATH, { maxRedirects: 0 });

    expect(response.status()).toBe(401);
    expect(response.headers()["content-type"]).toContain("json");
    expect(await response.json()).toMatchObject({ success: false });
    await anonymous.dispose();
  });

  test("a logged-in user without the capability gets a JSON 403", async ({ browser }) => {
    const page = await userPage(browser, NOCAP_USER, NOCAP_PASS);
    const response = await page.request.get(API_STATUS_PATH, { headers: { Accept: "text/html" }, maxRedirects: 0 });

    expect(response.status()).toBe(403);
    expect(response.headers()["content-type"]).toContain("json");
    expect(await response.json()).toMatchObject({ success: false });
    await page.context().close();
  });

  test("a user with the capability gets 200 in the envelope", async ({ page }) => {
    await login(page);
    const response = await page.request.get(API_STATUS_PATH);

    expect(response.status()).toBe(200);
    expect(await response.json()).toMatchObject({ success: true, data: { component: "local_middagboilerplate" } });
  });

  test("POST maps and validates the JSON body, behind the CSRF check", async ({ page }) => {
    await login(page);
    const token = await csrfToken(page);
    const json = { "Content-Type": "application/json", Accept: "application/json" };

    await expectCsrfRefusal(await page.request.post(API_ECHO_PATH, { headers: json, data: { message: "hello" } }));

    const echoed = await page.request.post(API_ECHO_PATH, { headers: { ...json, "X-CSRF-Token": token }, data: { message: "hello" } });
    expect(echoed.status()).toBe(200);
    expect(await echoed.json()).toMatchObject({ success: true, data: { message: "hello" } });

    const invalid = await page.request.post(API_ECHO_PATH, { headers: { ...json, "X-CSRF-Token": token }, data: { message: "" } });
    expect(invalid.status(), "a body that fails #[Assert\\NotBlank]").toBe(422);
  });
});

test.describe("queue example", () => {
  // The workflow's cron step expects exactly one queued command: this is the
  // only test that posts to the queue route.
  test("POST /queue with the token is a 303 and leaves the queued message", async ({ page }) => {
    await login(page);
    const token = await csrfToken(page);

    const response = await postAction(page, QUEUE_PATH, { "X-CSRF-Token": token });
    expect(response.status()).toBe(303);

    await page.goto(response.headers()["location"] ?? PAGE_PATH);
    expect((await embeddedPage(page)).props.flash).toEqual({ success: [QUEUE_MESSAGE] });
  });
});

/** A page in a new browser context, logged in as another user. */
async function userPage(browser: Browser, username: string, password: string): Promise<Page> {
  const context = await browser.newContext();
  const page = await context.newPage();
  await login(page, username, password);
  return page;
}

