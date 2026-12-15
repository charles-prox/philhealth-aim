---
name: reusable-components
description: >-
  Project standard for PhilHealth AIM requiring all UI elements (selects, icons,
  buttons, date pickers, pagination, modals, skeletons, and alerts) to use the
  custom reusable Blade components in resources/views/components/ instead of raw
  browser HTML controls.
---

# PhilHealth AIM Reusable Blade Components Standard

When building or editing any UI in `resources/views/`, **always** use the project's custom reusable Blade components instead of raw native browser inputs or inconsistent inline markup.

## Component Reference

| UI Need | Standard Component | Key Props / Notes |
| :--- | :--- | :--- |
| **Dropdown / Select** | `<x-form-select>` | **Never use raw `<select>`.** Supports `size="sm"` (compact toolbars/filters), `size="md"` (forms), `searchable`, `wrap`, `multiple`, `icon`, `disabledOptions`, `disabledHint`, `name` + `:autoSubmit="true"` for GET forms. |
| **Icons** | `<x-icon name="..." />` | Backed strictly by `public/icons/<name>.svg`. Download missing icons first via `./sail artisan aim:icon <name>`. Never use icon CDNs. |
| **Buttons** | `<x-primary-button>`, `<x-secondary-button>`, `<x-danger-button>`, `<x-icon-button>` | Prefer standard button components for consistent styling, hover states, and tooltips. |
| **Text Inputs** | `<x-form-input>`, `<x-text-input>`, `<x-input-label>`, `<x-input-error>` | Use standard form input components for labeled form fields. |
| **Date Pickers** | `<x-event-date-picker>`, `<x-date-range-picker>` | Use `<x-event-date-picker>` for single, range, or multiple non-consecutive dates. |
| **Loading States** | `<x-skeleton>`, `<x-page-loader />` | Use `<x-skeleton>` on tables and sub-panels (`wire:loading`); global `<x-page-loader />` handles full page loads. |
| **Dialogs & Toasts** | `<x-confirm-modal>`, `<x-modal>`, `<x-toast>`, `<x-alert>` | Never use browser `alert()`, `confirm()`, or `wire:confirm`. |
| **Status Badges** | `<x-status-badges :folder="$folder" />` | Compact, document-color-coded pills (`PR`, `RFQ`, `AOC`, `APR`, `PO`/`JO`) with icons, office directions, multi-badge concurrent track support, and teleported hover tooltips. |
| **Pagination** | `<x-pagination>` | Standard pagination bar with custom `<x-form-select>` per-page selector. |

## Verification Checklist
Before finishing any UI change:
1. Run `grep -rn "<select" resources/views/` and verify **zero** raw `<select>` elements remain.
2. Verify no external icon CDNs or `<span class="material-symbols-outlined">` were introduced.
3. Never place `<x-...>` tags inside HTML comments (`<!-- ... -->`) and always use `x-bind:class` on Blade components.
