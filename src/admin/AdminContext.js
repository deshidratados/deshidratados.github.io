import { createContext, useContext, useEffect, useState } from 'react';
import { DATA_SOURCE, supabase, configured } from '../data/supabase';
import { getSession, logout as apiLogout } from '../data/api';

const AdminContext = createContext({ session: null, ready: false, signOut: () => {}, refresh: async () => {} });

export function useAdmin() {
  return useContext(AdminContext);
}

export function AdminProvider({ children }) {
  const [session, setSession] = useState(null);
  const [ready, setReady] = useState(!configured);

  useEffect(() => {
    if (!configured) {
      setReady(true);
      return;
    }

    let alive = true;

    // API propia: la sesión vive en una cookie PHP.
    if (DATA_SOURCE === 'api') {
      getSession()
        .then(data => {
          if (!alive) return;
          if (data && data.admin) {
            setSession({ user: { email: data.admin.email, name: data.admin.name } });
          }
          setReady(true);
        })
        .catch(() => {
          if (alive) setReady(true);
        });
      return () => { alive = false; };
    }

    if (!supabase) {
      setReady(true);
      return;
    }

    supabase.auth.getSession().then(({ data }) => {
      if (!alive) return;
      setSession(data.session);
      setReady(true);
    });
    const { data: sub } = supabase.auth.onAuthStateChange((_event, s) => {
      if (alive) setSession(s);
    });
    return () => {
      alive = false;
      if (sub && sub.subscription) sub.subscription.unsubscribe();
    };
  }, []);

  const refresh = async () => {
    if (DATA_SOURCE !== 'api') return;
    try {
      const data = await getSession();
      setSession(data && data.admin ? { user: { email: data.admin.email, name: data.admin.name } } : null);
    } catch (e) {
      setSession(null);
    }
  };

  const signOut = async () => {
    if (DATA_SOURCE === 'api') {
      try {
        await apiLogout();
      } catch (e) {
        /* la sesión local se limpia igual */
      }
      setSession(null);
      return;
    }
    if (supabase) await supabase.auth.signOut();
    setSession(null);
  };

  return (
    <AdminContext.Provider value={{ session, ready, signOut, refresh }}>
      {children}
    </AdminContext.Provider>
  );
}
