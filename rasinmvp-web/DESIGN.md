# Rasin visual system

## Customer app

The customer shell uses the same ledger palette, ruled surfaces, tabular money and double-underlined totals. In Review Queue, open the first transaction with a usable category when one is visible. Keep one main action in view. For an ordinary purchase, show the category and both account paths above approval. For a blocked item or possible match, show its reason and the relevant action first. Keep the suggestion reason and less common actions available on demand. Put filters and batch operations behind labeled controls. On phones, put the selected transaction first and open the list in a dialog. Keep Chart of Accounts in the main navigation. Group Profile, Help and Log out separately.

Keep Appearance beside the profile avatar in the workspace header. Give the current page a visible selection and the current-page accessibility state in both menus. In Chart of Accounts, use the full-width tree as the main view. Draw branch guides, show the path on nested rows, and expand search matches without changing the normal disclosure state. Label each account’s own balance separately from the type total. Keep Add subaccount and Move account in the row actions.

Label fixtures as Sample data at each endpoint-backed section. Display API cents as dollars; do not derive monetary totals or tax. Empty dashboards guide customers through connecting a bank or uploading a CSV, reviewing transactions, and viewing an estimate. In impersonation, keep navigation available and disable customer action buttons with the shared read-only reason; Exit remains available in the banner. Customer dialogs use Radix for Escape and focus return. New customer styles are scoped to their screen or shell.

Bank connections is the primary entry to import transactions. Keep CSV one link away. Distinguish linking, waiting for a sync, connected, and reconnect states with text. Show the last successful sync time and explain that new activity depends on the bank feed. The connection screen uses the current ledger colors in both themes.

Use one Rules page for category suggestions and auto-approval. In the shared editor, show the fields for the action the customer chooses. Each saved rule states its conditions, its action, and whether it is enabled or paused. Auto-approval rules start paused and pause again after edits. Repeat the conditions before the customer enables a rule. Keep Pause beside the enabled status and show rule-approved purchases in Transactions. Keep possible duplicates and bank corrections available for manual review.

Light, Dark, and System are browser preferences shared by sign-in, customer navigation, and admin settings. Use the same ledger rules and typography in both palettes. Dark surfaces use evergreen neutrals with a lighter primary action, while amber still signals attention. Profile shows independent daily email and SMS sign-in sections. Keep provider availability visible, show only a masked phone after enrollment, and focus the code input when sign-in moves to verification.

- **Color:** preserve the Rasin tokens in `src/index.css`: warm off-white canvas, white surfaces, dark evergreen primary, and amber reserved for items that need attention. Text and control contrast must meet WCAG AA; never communicate state by color alone.
- Display headings use Georgia with serif fallbacks. Workspace page titles scale from 32 to 48 px. Use 22–28 px for section headings and 14–16 px for table and body text. Use tabular figures throughout. Inter remains an optional local face on the system sans stack.
- Follow the 4 px grid, with 16 px phone gutters and 24–32 px desktop gutters. Admin tables use 12 px vertical cell padding in comfortable mode and 8 px in compact mode.
- Use a 5 px radius for working cards, 6 px for controls and 8 px for dialogs. A continuous statement has square corners. Reserve the strongest shadows for menus and dialogs.
- **Badges:** small, rounded, readable text; status includes an icon and its label. Green means active/success, amber means needs attention, red means suspended/error, neutral means informational or sample data. Keep text/icons meaningful in grayscale.
- **Tables:** comfortable density by default; compact is a user preference persisted in localStorage. Clear sortable controls only for complete in-memory datasets. Paginated/server-filtered columns state “Sorting: waiting for API”. On phones, rows become labeled stacked cards without page-level horizontal scrolling.
- **Icons:** Lucide, normally 16–18px, consistent stroke. Icon-only controls require an accessible name and tooltip/title.
- Use 150–200 ms transitions in workspaces. Reserve the longer ink stroke and paper reveal for the public home page.
- **Focus and dialogs:** visible evergreen focus ring, keyboard-operable controls, Radix dialogs for Escape handling and focus return. Toasts announce through a live region.

## Studio Ledger

**Personality:** Calm, precise, warm.

Wrap long labels and keep copy controls beside their values.

Keep the warm off-white Rasin canvas and white working surfaces. Use a subtle ledger-paper tone on page headers, hairline ruled dividers, and an accounting double underline beneath totals. Give cards quiet borders and a subtle shadow. Reserve stronger elevation for menus and dialogs. Use evergreen for navigation, focus and primary controls, amber for items that need attention, red for errors and suspension, and neutral tones for sample data and closed accounts. Meet WCAG AA and pair state colors with text and icons.

Keep the desktop sidebar fixed with a clear active item. Put settings in the same header row as mobile navigation. Use tables with restrained rules on desktop and labeled row cards at 640px and below. Place the user's status next to their name and group account facts on one calm surface. Keep suspend controls in the Account Status card. Make the Changes dialog fill the phone viewport with stacked Before and After values, a visible close control, and focus returned to the trigger after dismissal.

Use 150–200ms transitions for state changes. Honor reduced motion with static skeletons and no decorative animation.

### Signature touches

1. A small evergreen ledger mark beside the Rasin wordmark in both shells.
2. KPI cards with tabular values and compact trend chips or sparklines on sample cards. Real counts show only real values. Give mocked metrics separate cards with a neutral Sample data label beside each value. Keep sample trends and sparklines off real values.
3. One small inline SVG ledger illustration for reusable empty states.
4. A subdued skeleton shimmer aligned to the content it replaces.

## Public site and workspace redesign

The public landing page pairs an evergreen clothbound ledger photograph with a working sample review. Public headings use the installed Georgia or generic serif face. Navigation, forms, controls and tables keep the system sans stack. The same serif headings, evergreen navigation and ruled financial statements identify the customer and admin workspaces.

The landing page uses dollar-green ink and warm paper. The original stippled American flag sits behind the hero ledger, and an engraved dollar seal sits behind pricing. Keep both illustrations decorative and let the foreground photograph keep its full aspect ratio. Set the transaction review below the hero so the artwork never covers the book or the review controls.

Use the dollar-green palette in the customer and admin navigation, warm paper in light mode, and deep green surfaces in dark mode. Fade stippling across the dashboard headers and remove it in higher contrast. Use solid surfaces for cards, tables, charts, and controls. Align dashboard figures with tabular numerals and use a quiet green surface to emphasize net profit, paying users, and recurring revenue. Keep status and chart colors tied to their existing meanings.

Use the API’s signed monthly figures around a shared zero baseline. Keep exact values accessible in a table. Selecting a type filters the account directory. Empty, unavailable and demo responses must remain distinguishable from business results.

Appearance stores theme, motion, table density and higher contrast on this device. At phone and tablet widths, customer navigation opens from the workspace header. Authenticated forms, chart labels and confirmation controls must remain usable at every density.

Contact opens a draft in the visitor’s email app when the frontend build has a public `VITE_CONTACT_EMAIL`. With that setting empty, visitors can copy their message. Privacy and Terms use excerpts from the existing drafts pending publication approval.

## Interaction and charts

The public sample uses the Layout App purchase. Show the original suggestion and its reason beside the selected category. After approval, show the debit and credit in separate columns with equal totals. The product tour uses the same selection and approval state. Its monthly chart uses fixed sample values and exposes each exact amount in the chart control. These interactions run locally. Keep the plan price and a direct route to sign-up or the current workspace visible.

Motion defaults to System. The browser follows the current device setting, including changes while a page is open. Full and Reduced are explicit overrides. Apply the resolved value to the root before React mounts. Reduced removes animations and smooth scrolling. Full limits skeleton shimmer to two cycles. Feedback, focus and final numbers are available independently of animation timing.

Use the light and dark chart colors in `src/studio.css`. Gains rise in teal. Losses use coral hatching below zero. Show a marker for zero and label unavailable data separately. Use blue for information and violet for assistance. On a monthly chart, pointer or arrow keys preview values, activation pins a month and Escape clears it. History respects the UTC statement bounds. Keep an exact-value table available.

On desktop the monthly figures table and admin tables use 12/8 px vertical cell padding, recent activity uses 14/7 px and transaction history uses 16/7 px for comfortable/compact. The transaction rows accommodate the merchant-rule control. Preserve the mobile layout and the full amount at either density.

Review keeps the active purchase and draft choice stable through late suggestions. A high confidence score never approves a transaction on its own. One bulk action counts eligible high-confidence suggestions across the current Review filters and shows the selected rows before posting. During submission, lock duplicate actions. Announce the receipt only after confirmation, move focus to the next purchase or cleared queue, and keep a failed read retry separate from the write. Keep the assistant's provider and limitations beside the draft. Example prompts remain editable until Send.

The admin approval chart uses the API percentage and counts. Users can expand the model and confidence rows to read the underlying counts. Display no percentage when there have been no approvals.
