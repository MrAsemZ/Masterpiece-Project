import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import './index.css'
import './ledger.css'
import './studio.css'
import './workspace-currency.css'
import App from './App.jsx'
import { AuthProvider } from './features/auth/AuthProvider'
import ThemeProvider from './features/theme/ThemeProvider'
import { applyMotion, readMotion, applyTheme, readThemePreference } from './features/theme/preference'

const queryClient = new QueryClient({ defaultOptions: { queries: { staleTime: 30_000, retry: 1, refetchOnWindowFocus: false } } })
applyTheme(readThemePreference())
applyMotion(readMotion())

createRoot(document.getElementById('root')).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <BrowserRouter>
        <ThemeProvider><AuthProvider><App /></AuthProvider></ThemeProvider>
      </BrowserRouter>
    </QueryClientProvider>
  </StrictMode>,
)
