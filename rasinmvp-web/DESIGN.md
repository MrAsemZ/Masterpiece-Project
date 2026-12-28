# Admin dashboard visual system

## Customer app

The customer shell uses the same ledger palette, ruled surfaces, tabular money and double-underlined totals. Review Queue is the primary working screen: transaction, suggestion/confidence, then explicit category and approval controls. Keep actions as text buttons. On phones, stack review cards and put Profile, Help and Log out in a separate quiet navigation row. Keep Chart of Accounts in the main navigation.

Keep Appearance beside the profile avatar in the workspace header. Give the current page a visible selection and the current-page accessibility state in both menus. In Chart of Accounts, nest accounts within their type and show expandable branches with the search match’s ancestors. The amount beside each account shows its own posted balance.

Label fixtures as Sample data at each endpoint-backed section. Display API cents as dollars; do not derive monetary totals or tax. Empty dashboards guide customers through connecting a bank or uploading a CSV, reviewing transactions, and viewing an estimate. In impersonation, keep navigation available and disable customer action buttons with the shared read-only reason; Exit remains available in the banner. Customer dialogs use Radix for Escape and focus return. New customer styles are scoped to their screen or shell.

Bank connections is the primary entry to import transactions. Keep CSV one link away. Distinguish linking, waiting for a sync, connected, and reconnect states with text. Show the last successful sync time and explain that new activity depends on the bank feed. The connection screen uses the current ledger colors so the onboarding flow can inform the shared light and dark theme work later.

Light, Dark, and System are browser preferences shared by sign-in, customer navigation, and admin settings. Use the same ledger rules and typography in both palettes. Dark surfaces use evergreen neutrals with a lighter primary action, while amber still signals attention. Profile shows independent daily email and SMS sign-in sections. Keep provider availability visible, show only a masked phone after enrollment, and focus the code input when sign-in moves to verification.

- **Color:** preserve the Rasin tokens in `src/index.css`: warm off-white canvas, white surfaces, dark evergreen primary, and amber reserved for items that need attention. Text and control contrast must meet WCAG AA; never communicate state by color alone.
- **Type:** existing system sans stack with Inter as an optional local face. The app does not ship or fetch Inter. Scale: 12px metadata, 14px body/table, 16px section heading, 20px page subheading, 28px page title, 32px KPI. Use tabular numerals throughout.
- **Spacing:** 4px base scale: 4, 8, 12, 16, 20, 24, 32, 40, 48px. Use 24px page gutters on desktop, 16px on phones; 16px card padding; 12px table rows (compact: 8px).
- **Shape and elevation:** 8px standard radius, 6px controls, pill badges. Cards use a quiet 1px border and a soft `0 1px 2px rgb(0 0 0 / 5%)` shadow; dialogs use a larger, stronger shadow. Avoid heavy outlines and gradients.
- **Badges:** small, rounded, readable text; status includes an icon and its label. Green means active/success, amber means needs attention, red means suspended/error, neutral means informational or sample data. Keep text/icons meaningful in grayscale.
- **Tables:** comfortable density by default; compact is a user preference persisted in localStorage. Clear sortable controls only for complete in-memory datasets. Paginated/server-filtered columns state “Sorting: waiting for API”. On phones, rows become labeled stacked cards without page-level horizontal scrolling.
- **Icons:** Lucide, normally 16–18px, consistent stroke. Icon-only controls require an accessible name and tooltip/title.
- **Motion:** functional transitions only, 150–200ms; skeleton shimmer is subtle. Honor `prefers-reduced-motion` by removing nonessential transitions and animation.
- **Focus and dialogs:** visible evergreen focus ring, keyboard-operable controls, Radix dialogs for Escape handling and focus return. Toasts announce through a live region.

## Wave 1 direction

**Personality:** Calm, precise, warm.

Use the existing sans stack. Set titles at 28px on desktop and 24px on phones, section headings at 16px, body and table text at 14px, metadata at 12px, and KPIs at 32px (28px on phones). Use tabular numerals throughout and align comparable values.

Use a 4px spacing scale, 24px desktop gutters, 16px phone gutters, and 16px card padding. Use 8px card and dialog corners, 6px controls, and pill badges. Keep comfortable table rows at 12px vertical padding and compact rows at 8px. Wrap long labels and keep copy controls beside their values.

Keep the warm off-white Rasin canvas and white working surfaces. Use a subtle ledger-paper tone on page headers, hairline ruled dividers, and an accounting double underline beneath totals. Give cards quiet borders and a subtle shadow. Reserve stronger elevation for menus and dialogs. Use evergreen for navigation, focus and primary controls, amber for items that need attention, red for errors and suspension, and neutral tones for sample data and closed accounts. Meet WCAG AA and pair state colors with text and icons.

Keep the desktop sidebar fixed with a clear active item. Put settings in the same header row as mobile navigation. Use tables with restrained rules on desktop and labeled row cards at 640px and below. Place the user's status next to their name and group account facts on one calm surface. Keep suspend controls in the Account Status card. Make the Changes dialog fill the phone viewport with stacked Before and After values, a visible close control, and focus returned to the trigger after dismissal.

Use 150–200ms transitions for state changes. Honor reduced motion with static skeletons and no decorative animation.

Signature touches:

1. A small evergreen ledger mark beside the Rasin wordmark in both shells.
2. KPI cards with tabular values and compact trend chips or sparklines on sample cards. Real counts show only real values. Give mocked metrics separate cards with a neutral Sample data label beside each value. Keep sample trends and sparklines off real values.
3. One small inline SVG ledger illustration for reusable empty states.
4. A subdued skeleton shimmer aligned to the content it replaces.

## Public site and workspace redesign

The public landing page pairs an evergreen clothbound ledger photograph with a working sample review. Public headings use the installed Georgia or generic serif face. Navigation, forms, controls and tables keep the system sans stack. The same serif headings, evergreen navigation and ruled financial statements identify the customer and admin workspaces.

Use the API’s signed monthly figures around a shared zero baseline. Keep exact values accessible in a table. Account distribution uses counts by type. Selecting a type filters the account directory. Empty, unavailable and demo responses must remain distinguishable from business results.

Appearance stores theme, table density and higher contrast on this device. At phone and tablet widths, customer navigation opens from the workspace header. Authenticated forms, chart labels and confirmation controls must remain usable at every density.

Contact opens a draft in the visitor’s email app when the frontend build has a public `VITE_CONTACT_EMAIL`. With that setting empty, visitors can copy their message. Privacy and Terms use excerpts from the existing drafts pending publication approval.
