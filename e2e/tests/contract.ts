/**
 * Wire-contract helpers: the middag-io/ui JSON schemas and the Inertia page object.
 *
 * The schemas are read from the PHP package the plugin installed
 * (vendor/middag-io/ui/schema), so the gate checks the server's output against
 * the exact ui version Composer resolved. UI_SCHEMA_DIR overrides the folder.
 */
import { readFileSync } from "node:fs";
import { dirname, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import type { Page } from "@playwright/test";
import Ajv2020Module from "ajv/dist/2020.js";
import type { ErrorObject, ValidateFunction } from "ajv";

const HERE = dirname(fileURLToPath(import.meta.url));
const PLUGIN_ROOT = resolve(HERE, "../..");

export const UI_SCHEMA_DIR = process.env.UI_SCHEMA_DIR ?? resolve(PLUGIN_ROOT, "vendor/middag-io/ui/schema");
export const REACT_SCHEMA_DIR =
  process.env.REACT_SCHEMA_DIR ?? resolve(PLUGIN_ROOT, "ui/node_modules/@middag-io/react/docs/public/schemas");

/** Mount id shared by Bootstrap::APP_ID (PHP) and ui/src/main.tsx. */
export const APP_ID = "middag-app";

/** Wire contract version this gate expects on both sides. */
export const CONTRACT_VERSION = "2";

export type JsonSchema = Record<string, unknown> & { "x-contract-version"?: string };

/** Flash levels of the ui `$defs/FlashMessages`; each level carries a list of messages. */
export type FlashLevel = "success" | "error" | "info" | "warning";

/**
 * Shared props the gate reads by name. Wire keys are camelCase, as the ui
 * `$defs/SharedProps` declares them (`csrfToken`, not `csrf_token`).
 */
export type SharedProps = {
  auth: { name: string; capabilities: string[] };
  csrfToken: string;
  errors: Record<string, string | string[]>;
  flash?: Partial<Record<FlashLevel, string[]>>;
  navigation: { activeKey: string };
};

export type InertiaPage = {
  component: string;
  props: Record<string, unknown> & { contract?: unknown };
  url: string;
  version: string | null;
};

export function readSchema(dir: string, name: string): JsonSchema {
  return JSON.parse(readFileSync(resolve(dir, name), "utf8")) as JsonSchema;
}

// ajv ships CommonJS; under ESM the class is on `.default`.
const Ajv2020 = (Ajv2020Module as unknown as { default?: typeof Ajv2020Module }).default ?? Ajv2020Module;

function compile(schema: JsonSchema): ValidateFunction {
  // strict: false only because of the vendor keyword `x-contract-version`.
  const ajv = new Ajv2020({ strict: false, allErrors: true });
  return ajv.compile(schema);
}

const sharedPropsSchema = readSchema(UI_SCHEMA_DIR, "shared-props.json");
const sharedProps = compile(sharedPropsSchema);
const pageContract = compile(readSchema(UI_SCHEMA_DIR, "page-contract.json"));

/** One definition of a schema, e.g. `$defs/FormErrors`, resolved inside that schema. */
function compileDef(schema: JsonSchema, def: string): ValidateFunction {
  const ajv = new Ajv2020({ strict: false, allErrors: true });
  ajv.addSchema(schema);
  const validate = ajv.getSchema(`${String(schema.$id)}#/$defs/${def}`);
  if (validate === undefined) {
    throw new Error(`No $defs/${def} in ${String(schema.$id)}`);
  }
  return validate;
}

const formErrors = compileDef(sharedPropsSchema, "FormErrors");

function describe(errors: ErrorObject[] | null | undefined): string {
  return (errors ?? []).map((e) => `${e.instancePath || "/"} ${e.message ?? ""} ${JSON.stringify(e.params)}`).join("\n");
}

/** Validation errors of the shared props, or "" when valid. */
export function sharedPropsErrors(props: unknown): string {
  return sharedProps(props) ? "" : describe(sharedProps.errors);
}

/** Validation errors of an `errors` prop against `$defs/FormErrors`, or "" when valid. */
export function formErrorsErrors(errors: unknown): string {
  return formErrors(errors) ? "" : describe(formErrors.errors);
}

/** Validation errors of the PageContract, or "" when valid. */
export function pageContractErrors(contract: unknown): string {
  return pageContract(contract) ? "" : describe(pageContract.errors);
}

/** The Inertia page object the adapter embedded in the first-visit HTML. */
export async function embeddedPage(page: Page): Promise<InertiaPage> {
  const json = await page.locator(`script[type="application/json"][data-page="${APP_ID}"]`).textContent();
  if (json === null) {
    throw new Error(`No <script data-page="${APP_ID}"> on ${page.url()}`);
  }
  return JSON.parse(json) as InertiaPage;
}
