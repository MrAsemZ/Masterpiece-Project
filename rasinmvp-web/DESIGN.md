# Admin dashboard visual system

- **Color:** preserve the Rasin tokens in `src/index.css`: warm off-white canvas, white surfaces, dark evergreen primary, and restrained gold for sample/attention labels. Text and control contrast must meet WCAG AA; never communicate state by color alone.
- **Type:** Inter/system sans. Scale: 12px metadata, 14px body/table, 16px section heading, 20px page subheading, 28px page title, 32px KPI. Use tabular numerals for counts and money.
- **Spacing:** 4px base scale: 4, 8, 12, 16, 20, 24, 32, 40, 48px. Use 24px page gutters on desktop, 16px on phones; 16px card padding; 12px table rows (compact: 8px).
- **Shape and elevation:** 8px standard radius, 6px controls, pill badges. Cards use a quiet 1px border and a soft `0 1px 2px rgb(0 0 0 / 5%)` shadow; dialogs use a larger, stronger shadow. Avoid heavy outlines and gradients.
- **Badges:** small, rounded, readable text; status includes an icon and its label. Green means active/success, amber means sample/attention, red means suspended/error, neutral means informational. Keep text/icons meaningful in grayscale.
- **Tables:** comfortable density by default; compact is a user preference persisted in localStorage. Clear sortable controls only for complete in-memory datasets. Paginated/server-filtered columns state “Sorting: waiting for API”. On phones, rows become labeled stacked cards without page-level horizontal scrolling.
- **Icons:** Lucide, normally 16–18px, consistent stroke. Icon-only controls require an accessible name and tooltip/title.
- **Motion:** functional transitions only, 150–200ms; skeleton shimmer is subtle. Honor `prefers-reduced-motion` by removing nonessential transitions and animation.
- **Focus and dialogs:** visible evergreen focus ring, keyboard-operable controls, Radix dialogs for Escape handling and focus return. Toasts announce through a live region.
