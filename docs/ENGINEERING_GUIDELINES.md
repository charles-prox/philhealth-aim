# PhilHealth-AIM Engineering Guidelines & Code Standards

To keep our application secure, lightweight, and maintainable, all developers must adhere to the **"Holy Trinity" of Clean Laravel Engineering**:

## 1. Blade Partials (HTML Separation)
*   **The 150-Line Rule:** If any single Blade file exceeds 150 lines of HTML markup, split it up. 
*   Move steps, modals, complex tables, and sidebars into a `/partials` sub-directory.
*   *Implementation:* Use `@include('livewire.procurement.partials.filename')` within the main file. Do not rewrite variables; `@include` natively inherits parent state.

## 2. Service Classes (Business Logic Isolation)
*   Livewire components and HTTP Controllers must remain lean.
*   **Never** write `DB::transaction`, run raw Eloquent loops, or manage files directly inside components.
*   *Implementation:* Inject a service class from `app/Services/` into your component methods and delegate the heavy operations there.

## 3. Form Objects (Form State & Validation Isolation)
*   Do not clutter the top of Livewire components with dozens of flat public variables.
*   *Implementation:* Create a dedicated Form Object via `php artisan make:form [FormName]`. Enclose properties and validation rule matrices inside the form class.

## ⚖️ Core Architectural Laws for Livewire & Volt Components

To prevent files from ballooning beyond our 500-line warning threshold, all new components must adhere to the following logic boundaries:

1.  **Component Class Limit:** Keep controllers under 300 lines of pure PHP. If you exceed this, you are likely writing business logic that belongs elsewhere.
2.  **No Raw Joins in Controllers:** Direct SQL joins, unions, or complex Eloquent builders belong in Eloquent Model **Query Scopes**.
3.  **No Financial/Routing Rule Checks in Components:** Signatory routing, cost thresholds, and approval matrices must live in model scopes or specialized service classes.
4.  **No Manual Mapping Loops:** Form properties and model database columns must be hydrated using Form Object `fill()` or custom hydrator methods.

## 🛠️ Custom Generator Command

To make scaffolding new modules easy and ensure directory structure compliance, run the custom generator command instead of manually creating files:
```bash
./sail artisan make:aim-module [ModuleName]
```
This scaffolds:
1. **Form Object:** `app/Livewire/Forms/[ModuleName]Form.php`
2. **Service Class:** `app/Services/[ModuleName]Service.php`
3. **Livewire Component:** `app/Livewire/Procurement/[ModuleName]Portal.php`
4. **Views & Partials Folder:** `resources/views/livewire/procurement/[module-name]/partials/`

## 🔔 Standard Reusable UI Components (Alerts, Confirmations & Pagination)

To maintain consistent Google Material Design 3 UX across the entire application, **never use native browser dialogs** (`window.alert()`, `window.confirm()`, or Livewire `wire:confirm`) or one-off custom pagination `<style>` hacks:

1. **Confirmation Dialogs (`<x-confirm-modal />`, mounted globally in `layouts/app` & `layouts/guest`):**
   - Trigger from Alpine/Blade: `$dispatch('confirm', { title, message, type: 'danger'|'warning'|'success'|'info', icon, confirmLabel, onConfirm: () => $wire.someAction() })` (or `window.aimConfirm({ ... })` inside `x-teleport="body"` menus).
2. **Blocking Modal Alerts (`<x-confirm-modal />` alert mode):**
   - Trigger via `$dispatch('alert', { title, message, type, confirmLabel: 'Understood' })` or `window.aimAlert({ ... })`.
3. **Toast Notifications (`<x-toast />`, mounted globally):**
   - Trigger from Livewire: `$this->dispatch('toast', ['type' => 'success'|'error'|'warning'|'info', 'title' => '...', 'message' => '...'])`, or from JS via `window.aimToast({ ... })`.
4. **Inline Page Alert Banners (`<x-alert>`):**
   - Use `<x-alert type="success|error|warning|info" title="..." dismissible>Message</x-alert>`.
5. **Pagination (`<x-pagination>`):**
   - Always use `<x-pagination :paginator="$items" label="items" />` (with optional `per-page-model="perPage"` and `variant="attached|card"`). Never call `->links()` directly in page views.
6. **Table Action Buttons (`<x-icon-button>`):**
   - Table row action buttons must always be **icon-only buttons with tooltips** using `<x-icon-button icon="..." variant="tertiary|secondary|danger-ghost|success-ghost|primary" size="sm" tooltip="..." />` — never inline text labels in table action columns.
7. **Local SVG Icons (`public/icons/` + `<x-icon>`):**
   - All icons MUST be stored locally as SVGs inside `public/icons/<icon_name>.svg` and rendered via `<x-icon name="<icon_name>" class="..." />` (or `icon="..."` props on standard components). **Never** load external icon font CDNs or use `<span class="material-symbols-outlined">`.
   - Whenever introducing a new icon, download it into `public/icons/` first using:
     ```bash
     ./sail artisan aim:icon <icon_name>
     ```
8. **Standard Reusable Loading States (`<x-page-loader />` & `<x-skeleton />`):**
   - **Page Loads & Navigation:** Handled globally by `<x-page-loader />` mounted in `layouts/app` and `layouts/guest` (listens to `livewire:navigating`, `livewire:navigated`, `beforeunload`, and custom `page-loading` events).
   - **Tables & Sub-Elements:** Always use `<x-skeleton variant="table|cards|list|calendar|detail" :rows="6" :cols="5" wire:loading wire:target="..." />` paired with `wire:loading.remove` on the data container (keeping search/filter inputs outside the hidden container). Do not add ad-hoc spinner overlays over tables.




