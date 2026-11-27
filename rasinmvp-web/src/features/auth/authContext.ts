import { createContext } from 'react';
import type { AuthUserResponse } from '../admin/types';

export interface AuthValue {
  auth: AuthUserResponse | null;
  loading: boolean;
  refresh: () => Promise<void>;
  signOut: () => Promise<void>;
}

export const AuthContext = createContext<AuthValue | null>(null);
