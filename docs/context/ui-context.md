# UI Context

## Design System Foundations

- **Font**: `Instrument Sans` (weights 400, 500, 600) bundled via `laravel-vite-plugin/fonts` (`@fonts` in `resources/views/app.blade.php` and `--font-sans` in `resources/css/app.css`).
- **Color Palette**: Tailwind CSS v4 `neutral` surfaces (`bg-neutral-50` / `dark:bg-neutral-950`, cards `bg-white` / `dark:bg-neutral-900`, borders `border-neutral-200` / `dark:border-neutral-800`).
- **Dark Mode**: System-aware via Tailwind v4 defaults.

## Layouts & Primitives

- **`AuthLayout` (`resources/js/layouts/auth-layout.tsx`)**: Centered card container (`max-w-md`) for guest/security flows (`login`, `register`, `forgot-password`, `reset-password`, `confirm-password`, `two-factor-challenge`).
- **`AppLayout` (`resources/js/layouts/app-layout.tsx`)**: Authenticated top-bar shell (`max-w-5xl`) with primary nav and POST `<Link href="/logout" method="post" as="button">`.
- **`FormField` (`resources/js/components/form-field.tsx`)**: Accessible input primitive with paired `<label htmlFor>`, `aria-invalid`, `aria-describedby`, focus ring, and inline error rendering.
- **`PrimaryButton` (`resources/js/components/primary-button.tsx`)**: Full-width primary submit button with disabled/processing state.

## UI Rules

- Every interactive control must have a visible label or accessible name, keyboard focus ring (`focus-visible:ring-2`), and clear disabled/loading state.
- Every Inertia screen must handle mobile (`px-4`), tablet (`sm:px-6`), and desktop widths cleanly without horizontal overflow.
- Keep Inertia page components in `resources/js/pages/` using kebab-case filenames matching route `Inertia::render(...)` paths.
