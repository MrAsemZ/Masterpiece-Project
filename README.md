# Rasin website (front end)

Rasin helps US freelancers, Small Businesses, and Solopreneurs sort bank transactions with AI and estimate their federal tax. **AI suggests. You approve.**

## Tech Stack

- **React 19** with **Vite 8**
- **JavaScript + JSDoc** for type hints (API contracts in `*.d.ts` files)
- **TanStack Query** for server state
- **React Router v7** for routing
- **Tailwind CSS v4** for styling
- **Radix UI** for accessible components
- **Axios** for API requests with Sanctum cookie auth

## Getting Started

```bash
cd rasinmvp-web
npm install
npm run dev
```

The dev server runs on **http://localhost:5173** (fixed port).
The API runs on **http://localhost:8000** (Laravel).

## Project Structure

```
rasinmvp-web/
├── src/
│   ├── lib/                    # Shared utilities (axios client)
│   ├── components/ui/          # Reusable UI primitives (Button, Card, Dialog, Toast, etc.)
│   ├── features/
│   │   ├── admin/              # Admin dashboard (overview, users, audit log, accuracy, subscriptions)
│   │   ├── app/                # Customer app (dashboard, import, review, transactions, tax, assistant, profile, help, accounts)
│   │   └── auth/               # Authentication (AuthProvider, LoginPage, Guards)
│   ├── App.jsx                 # Routes and layout
│   ├── main.jsx                # Entry point
│   └── index.css               # Global styles
├── index.html
├── vite.config.js
├── package.json
├── .oxlintrc.json
└── MIGRATION_SUMMARY.md
```

## Type System

This project uses **JavaScript with JSDoc** for type hints. TypeScript is not used at runtime.

- **API contracts** are preserved as `.d.ts` declaration files:
  - `src/features/admin/types.d.ts` — Laravel admin endpoints
  - `src/features/app/types.d.ts` — Customer app endpoints
- All other files are `.js`/`.jsx` with JSDoc annotations for IDE autocomplete
- No runtime validation libraries (zod, valibot, etc.)

## Scripts

```bash
npm run dev      # Start dev server (port 5173)
npm run build    # Production build
npm run lint     # Run oxlint
npm run preview  # Preview production build
```

## Key Patterns

- **API calls**: `appRequest(key, body, params)` in `features/app/client.js` and `adminApi` in `features/admin/api.js`
- **Data fetching**: `useAppData(key, params)` hook with TanStack Query
- **Auth**: `useAuth()` hook provides `auth`, `loading`, `refresh`, `signOut`
- **Read-only mode**: `useCustomer()` returns `{ readOnly, reason }` when impersonating
- **Keyboard shortcuts**: Admin layout registers global shortcuts (G then O/U/A, /, ?, Esc)
- **Toast notifications**: `useToast()` hook, auto-dismiss after 6.5s

## Port Configuration

Fixed ports (do not change):
- Frontend: **http://localhost:5173**
- API: **http://localhost:8000**

Sanctum cookie authentication depends on consistent hostnames. Use `localhost` for both.

## CI/CD Note

When updating CI/CD pipelines (GitHub Actions, GitLab CI, etc.):
- Remove the `tsc -b` step from build scripts
- The build now runs `vite build` only