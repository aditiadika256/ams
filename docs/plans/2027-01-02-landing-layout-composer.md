# Landing Layout Composer Implementation Plan

> **For Claude:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Make the existing homepage sections, banners, program galleries, Content Page lists, announcement bar, popups, and footer configurable through Layout Page.

**Architecture:** Keep Content Page as the source for published static pages. Store an ordered, typed homepage block list in the existing `landing_sections` JSON data and keep announcement, popup, branding, and footer settings in `landing_layout_settings`. The public landing API resolves only published pages and visible programs; the web renderer uses the same defaults and registered block types as the admin editor.

**Tech Stack:** Laravel 11, Pest, Next.js 16, React, TypeScript, Node's built-in test runner.

---

## Agreed design decisions

- Content Page remains a collection of standalone static pages, including Privacy and Policy pages. It is not expanded into a separate blog/article system.
- Layout Page is the visual composer for the homepage and footer. Footer buttons can target published Content Pages.
- Existing homepage content becomes editable blocks. The editor supports one-, two-, and three-column placement, enable/disable, ordering, and preview.
- Hero gets three built-in layout presets with selectable motion. Banner gets square, landscape, and full-width presets. A content-columns block supports one or two editable columns.
- Program gallery selection is configured per block: latest public programs, filtered automatic programs (tag + newest/popular sort), or manually selected programs. The requested count is 4–10.
- Content Page sections support latest-published and manually selected pages. Draft pages never appear in the public homepage.
- Announcement bar, popups, and footer remain part of Layout Page settings.
- Custom HTML/CSS/JS is limited to custom-code blocks and remains inside the existing sandbox. There is no full-homepage source mode.
- Preserve the current public fallback while fixing admin hydration so an empty/unconfigured layout displays the same default blocks for editing.

## Implementation tasks

### Task 1: Lock down API shape, access, and public data resolution

**Files:**
- Modify: `apps/api/app/Domain/CMS/LandingLayoutController.php`
- Modify: `apps/api/app/Domain/CMS/PublicLandingController.php`
- Modify: `apps/api/routes/api.php`
- Create: `apps/api/app/Http/Requests/CMS/UpdateLandingLayoutRequest.php`
- Test: `apps/api/tests/Feature/PublicLandingContentTest.php`

1. Keep the editor response as a direct layout object under `data`; allow `manage_landing_layout` on the CMS routes.
2. Validate known block types, gallery modes/counts, selected page/program/tag IDs, and custom-code size at the request boundary.
3. Resolve Content Page section IDs to published pages only. Resolve program gallery modes to visible catalog programs only, preserving manual order and applying the configured sort/count.
4. Run `php artisan test --compact tests/Feature/PublicLandingContentTest.php`.

### Task 2: Share defaults and hydrate the admin composer safely

**Files:**
- Create: `apps/web/src/lib/landing-layout.ts`
- Modify: `apps/web/src/app/page.tsx`
- Modify: `apps/web/src/components/admin/views/LandingLayout/templates.ts`
- Modify: `apps/web/src/components/admin/views/LandingLayout/view.tsx`
- Test: `apps/web/tests/program-contract.test.mjs`

1. Move the current homepage defaults into one shared exported configuration.
2. Make homepage and admin use those defaults when no saved sections exist.
3. Apply the root API payload directly; never treat `payload.layout` as the stored layout.
4. Load published program options for the editor and present all gallery modes with a 4–10 count selector.
5. Run `node --test --test-name-pattern='Landing Layout' tests/program-contract.test.mjs`.

### Task 3: Add reusable visual blocks and templates

**Files:**
- Modify: `apps/web/src/lib/landing-layout.ts`
- Modify: `apps/web/src/components/admin/views/LandingLayout/templates.ts`
- Modify: `apps/web/src/components/admin/views/LandingLayout/view.tsx`
- Modify: `apps/web/src/app/page.tsx`
- Test: `apps/web/tests/program-contract.test.mjs`

1. Add three Hero presets, a configurable Banner block, and a one/two-column content block.
2. Add matching editor controls and preview output.
3. Render the same block data on the public homepage; keep image/link URLs passed through existing safe-URL helpers.
4. Keep custom code in the existing isolated iframe component.

### Task 4: Update menu documentation and verify the full flow

**Files:**
- Modify: `docs/plans/PRD-ams-admin-menus.md`
- Test: `apps/api/tests/Feature/PublicLandingContentTest.php`
- Test: `apps/web/tests/program-contract.test.mjs`

1. [x] Mark Layout Page Ready after local browser verification; record that deployment was not tested.
2. [x] Run the targeted API and web contract tests.
3. [x] Run PHP lint/Pint on changed API files and the web production build/type-check.
4. [x] Inspect the final diff and confirm existing uncommitted changes outside this isolated worktree remain untouched.

Local verification confirmed that edited block data survives the API update and appears on the public homepage. The editor permission gate also accepts `manage_landing_layout`. The browser test used an isolated temporary SQLite database; deployment remains unverified.
