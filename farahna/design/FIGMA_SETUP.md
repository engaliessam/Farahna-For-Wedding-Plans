# Farahna — Figma Setup Guide

This folder gets the Farahna design system **into Figma in minutes** and connects Figma to the codebase.

> Note: programmatic Figma file creation is disabled on Figma **Starter** plans (the connector returns "Invalid planKey"), so this guide uses the **Tokens Studio** plugin — which works on every plan — to import the full design system. Once imported, the Dev Mode / MCP connector workflow (below) is fully available.

## Files

- **`figma_design_tokens.json`** — the complete design system (colour, typography, spacing, radii, shadows) in **Tokens Studio for Figma** format. Mirrors Deliverable 1 §3 and `frontend/src/assets/tokens.css` exactly.

## A. Import the design system (5 minutes)

1. In Figma, create a file: **`Farahna — Foundations`**.
2. Open **Plugins → Tokens Studio for Figma** (install the free plugin if needed).
3. In the plugin: **⚙ → Import / Load** → paste or upload `figma_design_tokens.json` (single-file, "global" set).
4. Click **Create / Update** → choose **Styles** (and **Variables** if on a plan that supports them). This generates:
   - Colour styles: `primary/700`, `secondary/500`, `ink/900`, availability colours, etc.
   - Text styles: `h1`, `h2`, `h3`, `body`, `label`.
   - Spacing, radius and shadow tokens.
5. Publish the file as a **team library** so product files can consume it.

Fonts: install **Poppins** (display) and **Inter** (body); for Arabic add **Tajawal** + **Cairo** (Deliverable 1 §3.2).

## B. Build the component library & screens

With styles in place, build the components from Deliverable 1 §4 (Button, VendorCard, FilterBar, RatingStars, AvailabilityCalendar, …) using the imported styles and Auto Layout. The Vue implementations in `../frontend/src/components/` are 1:1 references for anatomy, variants, and states.

Recommended Figma file structure (Deliverable 1 §9):

```
Farahna (project)
├── Farahna — Foundations   (this import: variables, styles, icons)
├── Farahna — Components     (component library + variants)
├── Farahna — Product        (screens: discovery, profiles, inquiry, dashboards)
└── Farahna — Flows          (prototype + FigJam user flows)
```

## C. Connect Figma ⇄ code (Dev Mode + MCP)

This works on Starter plans:

1. Engineers open frames in **Dev Mode** to inspect token-bound spacing/colour/type and copy values.
2. Use the **Figma MCP / Dev Mode connector** to pull a selected component/frame into the IDE and scaffold a Vue SFC (one component at a time), then refine against the spec.
3. Author **Code Connect** mappings so Dev Mode shows real usage (e.g. `<VendorCard :vendor="…" />`). Mapping table in Deliverable 1 §10.4.

## D. Round-trip with the token pipeline

`figma_design_tokens.json` is the shared source of truth. Keep it in sync with `frontend/src/assets/tokens.css` via Style Dictionary (Deliverable 1 §10.2) so a design-token change propagates to both Figma and code through one PR.
