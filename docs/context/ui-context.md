# UI Context

## Design System Foundations (Blueprint: `base-nova`)

- **Configuration**: [components.json](../../components.json) (`style: "base-nova"`, `baseColor: "neutral"`, `iconLibrary: "lucide"`).
- **Font**: `@fontsource-variable/geist` (`Geist Variable`) configured via `@theme inline` in `resources/css/app.css`.
- **Semantic Tokens**: Defined in `:root` and `.dark` inside `resources/css/app.css` (`--background: #f7f8fa`, `--card: #ffffff`, `--primary: #315bb5`, `--sidebar: #f4f6f9`, `--border`, `--input`, `--ring`, `--destructive`) plus shared Web surface rules in `resources/css/web-theme.css` (`.web-appbar`, `main.web-content`, compact control height `2rem`, table density).
- **Theme Switching**: `ThemeProvider` (`next-themes`) + `Toaster` (`sonner`) mounted at root in `resources/js/app.tsx`.

## Layouts & Primitives

- **`AppLayout` (`resources/js/layouts/app-layout.tsx`)**: Authenticated workspace shell with `SidebarProvider`, `AppSidebar`, `SidebarInset`, `.web-appbar` (`SidebarTrigger`, dynamic `Breadcrumb`, `NavUser`), `AppErrorBoundary`, and flash toast notifications.
- **`AuthLayout` (`resources/js/layouts/auth-layout.tsx`)**: Centered `Card` layout (`max-w-md`) for guest/security flows (`login`, `register`, `forgot-password`, `reset-password`, `confirm-password`, `two-factor-challenge`).
- **UI Primitives (`resources/js/components/ui/`)**: `Button`, `Input`, `Label`, `Field` (`FieldLabel`, `FieldError`, ...), `Card`, `Badge`, `Breadcrumb`, `Separator`, `Sheet`, `Skeleton`, `Sonner`, `Tooltip`, `Avatar`, `DropdownMenu`, `Collapsible`, `Popover`, `Table`, `Sidebar`.
- **Shared Composites (`resources/js/components/`)**: `FormField`, `PageHeader`, `SummaryCard`, `StatusBadge`, `TableState`, `AppErrorBoundary`, and `sidebar/*` (`AppSidebar`, `NavMain`, `NavUser`, `sidebar-navigation.ts`).

## UI Rules

- Always reuse `@/components/ui/*` and shared composites before creating new UI primitives; install missing shadcn components with `bunx shadcn@latest add <name>`.
- Every interactive control must have an accessible label, visible focus ring, and disabled/loading state.
- Use `main.web-content` and semantic tokens (`bg-card`, `text-foreground`, `text-muted-foreground`, `text-primary`) instead of hardcoded hex colors inside page components.
- Keep Inertia page components in `resources/js/pages/` using kebab-case filenames matching `Inertia::render(...)` paths.
