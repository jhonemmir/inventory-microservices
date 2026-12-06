# Inventory Forecast — Design System Master

> **LOGIC:** When building a specific page, first check
> `design-system/inventorymicroservices/pages/[page-name].md`. If it exists, its
> rules override this file. If not, follow the rules below.

---

**Project:** InventoryMicroservices
**Direction:** Warehouse Control Room — light industrial / editorial
**Frontend:** `backend/resources/views/welcome.blade.php`,
`backend/resources/views/auth/login.blade.php`,
`backend/public/css/dashboard.css`, `backend/public/js/dashboard.js`
**Constraints:** Laravel Blade + vanilla JS + ApexCharts + SweetAlert2. No build
step for the dashboard, no SPA, no emojis as icons.

---

## Global Rules

### Color Palette

| Role | Hex | CSS Variable |
|------|-----|--------------|
| Ink | `#171717` | `--ink` |
| Paper | `#F3EFE6` | `--paper` |
| Surface | `#FFFCF5` | `--surface` |
| Surface (soft) | `#FAF6EC` | `--surface-2` |
| Surface (muted) | `#F5F0E5` | `--surface-3` |
| Border | `#DAD2C3` | `--border` |
| Border strong | `#B8AD9A` | `--border-strong` |
| Muted text | `#6B6459` | `--muted` |
| Safety orange | `#EA580C` | `--orange` |
| Orange strong | `#C2410C` | `--orange-strong` |
| Orange soft | `#FFF1E6` | `--orange-soft` |
| Stock green | `#047857` | `--green` |
| Green soft | `#ECFDF5` | `--green-soft` |
| Destructive | `#B91C1C` | `--red` |
| Destructive soft | `#FEF2F2` | `--red-soft` |
| Warning | `#B45309` | `--amber` |

**Notes:** Warm paper background with an ink-plus-safety-orange industrial
accent. Green is reserved for stock health, connected services and restock
actions. Red is reserved for destructive actions and critical forecast states.

### Typography

- **Display / headings:** Space Grotesk 500–700
- **Body / UI:** Inter 400–600
- **Labels / data / terminal:** JetBrains Mono 400–600
- **Google Fonts:** `Space Grotesk`, `Inter`, `JetBrains Mono`

```css
--font-display: "Space Grotesk", ui-sans-serif, system-ui, sans-serif;
--font-body: "Inter", ui-sans-serif, system-ui, sans-serif;
--font-mono: "JetBrains Mono", ui-monospace, monospace;
```

Use mono for `kicker` labels, SKU/price, stock values, statuses, chart axes and
the terminal. Use display type only for headings and large numbers.

### Spacing & Radius

| Token | Value | Usage |
|-------|-------|-------|
| `--space-xs` | `4px` | Tight gaps |
| `--space-sm` | `8px` | Icon gaps |
| `--space-md` | `16px` | Standard padding |
| `--space-lg` | `24px` | Panel padding |
| `--space-xl` | `32px` | Section spacing |
| `--radius` | `16px` | Panels |
| `--radius-sm` | `10px` | Buttons, fields |

### Elevation

| Token | Value | Usage |
|-------|-------|-------|
| `--shadow-card` | `0 1px 0 rgba(23,23,23,.04)` | Panels |
| `--shadow-lift` | `8px 8px 0 rgba(23,23,23,.08)` | Login card |

No soft floating shadows. The visual language is flat paper with borders and a
single hard offset shadow for the login card.

---

## Component Specs

### Buttons

```css
.btn {
  min-height: 2.6rem;
  padding: 0.65rem 0.9rem;
  border: 1px solid transparent;
  border-radius: 10px;
  font: 600 0.8rem/1 Inter, sans-serif;
  cursor: pointer;
}

.btn-primary,
.btn-sell {
  border-color: #171717;
  background: #ea580c;
  color: #171717;
}

.btn-secondary {
  border-color: #b8ad9a;
  background: #fffcf5;
  color: #171717;
}

.btn-restock {
  border-color: #065f46;
  background: #047857;
  color: #ffffff;
}

.btn-danger {
  border-color: #fecaca;
  background: #fef2f2;
  color: #b91c1c;
}
```

### Panels

```css
.panel {
  border: 1px solid #dad2c3;
  border-radius: 16px;
  background: #fffcf5;
  box-shadow: 0 1px 0 rgba(23, 23, 23, 0.04);
}
```

### Fields

```css
.field {
  min-height: 2.65rem;
  padding: 0.65rem 0.75rem;
  border: 1px solid #b8ad9a;
  border-radius: 10px;
  background: #fffcf5;
  color: #171717;
}

.field:focus {
  border-color: #c2410c;
  outline: none;
  box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.15);
}
```

### Stock gauge

- Track: `#E8E1D4` with `#DAD2C3` border.
- Fill: green (`#047857`) for healthy stock, amber (`#B45309`) for low stock,
  red (`#B91C1C`) for critical stock.
- Label thresholds: `< 15` critical, `< 30` low, `>= 30` healthy.

### Forecast card

- Pending: orange left rule and orange-soft background.
- Normal: green left rule and green-soft background.
- Critical: red left rule and red-soft background.

### Terminal

- Ink background (`#171717`), near-black log surface (`#0A0A0A`).
- Mono text. Info blue, success green, warning amber, error red.
- Never use the terminal as the only place where an error is communicated.

---

## Page Pattern

### Login

- Split layout: dark ink brand panel + paper form panel.
- Brand panel contains the value proposition, architecture chips and pipeline
  proof.
- Form panel is a single bordered card with demo credentials and a clear
  production warning.
- On mobile the two columns stack; the brand panel becomes a compact header.

### Dashboard

1. Sticky top bar: brand, pipeline status, user, logout, reset demo.
2. Page heading: operational context, large statement, last sync, live badge.
3. Left column: product selector, CRUD actions, stock gauge, forecast, sell and
   restock actions, infrastructure status.
4. Right column: stock trend chart and terminal event stream.
5. Footer: stack and architecture guarantees.

The layout is server-rendered. JavaScript only updates the existing DOM; it does
not replace the page structure.

---

## Anti-Patterns

- ❌ Emojis as icons — use inline SVG (Lucide/Heroicons style).
- ❌ Generic indigo/purple dashboard gradients.
- ❌ Floating card shadows everywhere.
- ❌ Hiding important status text behind color alone.
- ❌ Hover states that shift layout.
- ❌ Animating stock/chart changes without respecting `prefers-reduced-motion`.

---

## Pre-Delivery Checklist

- [ ] No emojis in UI or dynamic JavaScript labels.
- [ ] All interactive controls are keyboard reachable and have visible focus.
- [ ] Text contrast is at least 4.5:1 on paper and surface backgrounds.
- [ ] Status is conveyed by text plus color (connected/down, stock state).
- [ ] Sell/restock actions preserve their icon while updating their label.
- [ ] Buttons use `type="button"` unless they submit the login/logout form.
- [ ] `prefers-reduced-motion` disables chart animation and CSS transitions.
- [ ] Responsive at 375px, 768px, 1024px and 1440px.
- [ ] No page-level horizontal scroll on mobile.
- [ ] Chart has an accessible label and a no-data message.
- [ ] Demo credentials and production warnings remain visible on the login page.
