import { useSyncExternalStore } from 'react';
type Theme = 'light' | 'dark';
let selected: Theme = 'light';
const listeners = new Set<() => void>();
export function setThemePreference(value: Theme) { selected = value; listeners.forEach(listener => listener()); }
export function useThemePreference(): Theme {
  return useSyncExternalStore(listener => { listeners.add(listener); return () => { listeners.delete(listener); }; }, () => selected, () => 'light' as const);
}
