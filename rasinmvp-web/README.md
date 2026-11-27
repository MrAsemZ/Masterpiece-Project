# Rasin admin dashboard

React, TypeScript, Vite, React Router, TanStack Query, Tailwind CSS v4, and Radix-based UI components.

## Run locally

From this directory:

```sh
npm install
npm run dev
```

Set `VITE_API_URL` in `.env.local` to the Laravel server base URL. The app uses the existing Sanctum cookie flow and real API endpoints for authentication and endpoints already implemented by the API. Set `VITE_APP_URL` to the user's app URL if it differs from `/`.

To show sample data for endpoints not yet implemented, set this in `.env.local`:

```dotenv
VITE_USE_MOCKS=true
```

The mock endpoint map is `src/features/admin/mockConfig.ts`. Only the endpoints marked there are mocked; existing API endpoints remain real. Mock-backed values show a **Sample data** badge. Turn mocks off to see the unavailable-state for those API gaps.

Build for production with `npm run build`.
