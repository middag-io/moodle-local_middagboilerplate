/**
 * React entry of local_middagboilerplate.
 *
 * Mounts Inertia on the element middag-io/moodle emits
 * (`<div id="middag-app">` + `<script type="application/json" data-page="middag-app">`)
 * and renders every page through @middag-io/react's ContractPage, which
 * validates the PageContract and resolves shell, layout and blocks from the
 * registries below. The id must match Bootstrap::APP_ID on the PHP side.
 *
 * The adapter renders the mount with the `middag-root` class, which the
 * library's stylesheet uses to isolate the app from Moodle's unlayered theme
 * CSS; keep it on the mount element. amd/src/inertia_app.js appends the
 * stylesheet at the end of the page head, after the theme sheets.
 *
 * Portaled content (toasts, dialogs, menus) renders into `#middag-portals`,
 * which @middag-io/react looks up once, on the first portal, and otherwise
 * falls back to document.body, outside the isolation. The adapter does not
 * emit that container, so this entry appends it to the body, with the
 * `middag-root` class, before the app mounts.
 */
import { createRoot } from "react-dom/client";
import { createInertiaApp, usePage } from "@inertiajs/react";
import {
  ActionGridBlock,
  BasicShell,
  ContractPage,
  I18nProvider,
  MarkdownPanelBlock,
  MetricCardBlock,
  ProgressProvider,
  StackLayout,
  registerBlock,
  registerDefaultIcons,
  registerLayout,
  registerShell,
} from "@middag-io/react";
import type { BasicShellProps, PageContract } from "@middag-io/react";
import "@middag-io/react/style.css";

const APP_ID = "middag-app";
const PORTAL_ID = "middag-portals";

if (!document.getElementById(PORTAL_ID)) {
  const portals = document.createElement("div");
  portals.id = PORTAL_ID;
  portals.className = "middag-root";
  document.body.appendChild(portals);
}

/**
 * BasicShell embedded in Moodle's page layout. Moodle already renders the
 * page h1 and its own skip link, so the shell title is an h2 and the shell
 * skip link is off.
 */
function EmbeddedShell(props: BasicShellProps) {
  return <BasicShell {...props} titleAs="h2" skipLink={false} />;
}

// Register only what the page contract uses: one shell, one layout, three blocks.
registerShell("basic", EmbeddedShell);
registerLayout("stack", StackLayout);
registerBlock("action_grid", ActionGridBlock);
registerBlock("metric_card", MetricCardBlock);
registerBlock("markdown_panel", MarkdownPanelBlock);
registerDefaultIcons();

/** Every Inertia component renders the `contract` prop (the PHP side always sends "Page"). */
function Page() {
  const { props } = usePage<{ contract: PageContract }>();
  return <ContractPage contract={props.contract} />;
}

createInertiaApp({
  id: APP_ID,
  resolve: () => ({ default: Page }),
  setup({ el, App, props }) {
    createRoot(el).render(
      <ProgressProvider>
        <App {...props}>
          {({ Component, props: pageProps, key }) => (
            <I18nProvider>
              <Component key={key} {...pageProps} />
            </I18nProvider>
          )}
        </App>
      </ProgressProvider>,
    );
  },
});
