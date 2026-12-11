import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import './index.css'
import './ledger.css'
import App from './App.jsx'
import { AuthProvider } from './features/auth/AuthProvider'
import { ToastProvider } from './components/ui/ToastProvider'
import ThemeProvider from './features/theme/ThemeProvider'
import { applyTheme, readThemePreference } from './features/theme/preference'

const queryClient = new QueryClient({ defaultOptions: { queries: { staleTime: 30_000, retry: 1, refetchOnWindowFocus: false } } })
applyTheme(readThemePreference())

createRoot(document.getElementById('root')).render(
  <StrictMode>
    <QueryClientProvider client={queryClient}>
      <BrowserRouter>
        <ThemeProvider><ToastProvider><AuthProvider><App /></AuthProvider></ToastProvider></ThemeProvider>
      </BrowserRouter>
    </QueryClientProvider>
  </StrictMode>,
)
