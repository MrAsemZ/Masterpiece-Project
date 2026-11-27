import { createContext } from 'react';

export interface ToastAction { label: string; run: () => void | Promise<void> }
export interface ToastMessage { id: number; title: string; detail?: string; tone: 'success' | 'error' | 'info'; action?: ToastAction }
export interface ToastContextValue { toast: (message: Omit<ToastMessage, 'id'>) => void }
export const ToastContext = createContext<ToastContextValue | null>(null);
