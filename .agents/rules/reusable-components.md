---
trigger: always_on
---

# PhilHealth AIM — Standard Reusable Blade Components Rule

Always use the project's standard custom reusable Blade components in `resources/views/components/` instead of raw native browser HTML controls or ad-hoc inline markup:

1. **Select Dropdowns (`<x-form-select>`) — MANDATORY:**
   - **NEVER** use raw HTML `<select>` elements anywhere in Livewire or Blade views (forms, filter bars, modals, toolbars, pagination, or dashboards).
   - Always use `<x-form-select>` (use `size="sm"` for compact filter toolbars/headers, `searchable` for long lists like offices/employees/account codes, `wrap` for long multi-line labels, and `name` + `:autoSubmit="true"` for standard GET forms).
2. **Icons (`<x-icon>`) — MANDATORY:**
   - Always render icons with `<x-icon name="..." />` backed by local SVG files in `public/icons/`.
   - Never use external icon CDNs or `<span class="material-symbols-outlined">`. If an icon does not exist in `public/icons/`, download it first via `./sail artisan aim:icon <name>`.
3. **Date & Multi-Date Pickers:**
   - Use `<x-event-date-picker>` for event date selection (single, consecutive range, or multiple non-consecutive dates) and `<x-date-range-picker>` for date ranges instead of raw `<input type="date">` where applicable.
4. **Buttons & Action Controls:**
   - Prefer `<x-primary-button>`, `<x-secondary-button>`, `<x-danger-button>`, and `<x-icon-button>` for primary, secondary, destructive, and icon-only actions.
5. **KPI Cards, Status Badges, Loading States & Feedback:**
   - Use `<x-kpi-card>` for compact, minimal, space-saving KPI strips on all non-dashboard pages (`label`, `value`, `icon`, optional `sub` and `color`).
   - Use `<x-status-badges :folder="$folder" />` (or `:badges="$badges"`) for compact document-color-coded status pills with teleported hover tooltips instead of inline status spans and sub-text.
   - Use `<x-skeleton>` (`variant="table"`, `card`, etc.) for table/panel loading states and rely on the global `<x-page-loader />` for page transitions.
   - Use `<x-confirm-modal>` (via `$dispatch('confirm', ...)`) and `<x-toast>` instead of native browser `alert()`, `confirm()`, or `wire:confirm`.
   - Use `<x-pagination>` for paginated lists and `<x-alert>` for callout banners.
6. **Blade Component Safety:**
   - Never place `<x-...>` tags inside HTML comments `<!-- -->`.
   - Always use `x-bind:class` (never `:class`) for Alpine class bindings on Blade components.
