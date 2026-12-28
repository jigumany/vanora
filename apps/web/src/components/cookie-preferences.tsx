'use client';

import { useEffect, useState } from 'react';

type Preferences = { analytics: boolean; marketing: boolean };
const cookieName = 'vanora_cookie_preferences';

export function CookiePreferences() {
  const [visible, setVisible] = useState(false);
  const [ready, setReady] = useState(false);
  const [hasSavedPreferences, setHasSavedPreferences] = useState(false);
  const [preferences, setPreferences] = useState<Preferences>({ analytics: false, marketing: false });

  useEffect(() => {
    const openPreferences = () => setVisible(true);
    window.addEventListener('vanora:open-cookie-preferences', openPreferences);
    const timer = window.setTimeout(() => {
      const saved = document.cookie.split('; ').find((cookie) => cookie.startsWith(`${cookieName}=`));
      if (saved) {
        try {
          const parsed = JSON.parse(decodeURIComponent(saved.slice(cookieName.length + 1))) as Partial<Preferences>;
          setPreferences({ analytics: parsed.analytics === true, marketing: parsed.marketing === true });
          setHasSavedPreferences(true);
        } catch {
          setPreferences({ analytics: false, marketing: false });
          setVisible(true);
        }
      } else {
        setVisible(true);
      }
      setReady(true);
    }, 0);
    return () => {
      window.clearTimeout(timer);
      window.removeEventListener('vanora:open-cookie-preferences', openPreferences);
    };
  }, []);

  function save(value: Preferences) {
    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${cookieName}=${encodeURIComponent(JSON.stringify(value))}; Path=/; Max-Age=15552000; SameSite=Lax${secure}`;
    setPreferences(value);
    setHasSavedPreferences(true);
    setVisible(false);
  }

  if (!ready || (!visible && hasSavedPreferences)) return null;
  if (!visible) return null;

  return <aside aria-label="Cookie preferences" className="fixed inset-x-3 bottom-3 z-50 mx-auto max-w-3xl rounded-xl border border-slate-300 bg-white p-4 text-slate-900 shadow-xl sm:p-5" role="dialog" aria-modal="false" aria-labelledby="cookie-preferences-title">
    <h2 id="cookie-preferences-title" className="text-lg font-semibold">Cookie preferences</h2>
    <p className="mt-1 text-sm">Essential cookies support sign-in and secure requests. Optional analytics and marketing cookies stay off unless you choose them. You can change this choice at any time.</p>
    <div className="mt-3 flex flex-wrap gap-4 text-sm">
      <label className="flex items-center gap-2"><input type="checkbox" checked={preferences.analytics} onChange={(event) => setPreferences((current) => ({ ...current, analytics: event.target.checked }))} /> Analytics</label>
      <label className="flex items-center gap-2"><input type="checkbox" checked={preferences.marketing} onChange={(event) => setPreferences((current) => ({ ...current, marketing: event.target.checked }))} /> Marketing</label>
    </div>
    <div className="mt-4 flex flex-wrap gap-2">
      <button type="button" onClick={() => save(preferences)} className="rounded bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Save preferences</button>
      <button type="button" onClick={() => save({ analytics: false, marketing: false })} className="rounded border px-4 py-2 text-sm font-semibold">Reject optional cookies</button>
    </div>
  </aside>;
}

export function CookieSettingsTrigger() {
  return <button type="button" className="mva-cookie-footer-link" onClick={() => window.dispatchEvent(new Event('vanora:open-cookie-preferences'))}>Cookie settings</button>;
}
