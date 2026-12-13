import { useState } from 'react';
import { DATA_SOURCE, supabase } from '../data/supabase';
import { changePassword } from '../data/api';
import { useAdmin } from './AdminContext';
import Notice from './Notice';

export default function Account() {
  const { session } = useAdmin();
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const [repeat, setRepeat] = useState('');
  const [err, setErr] = useState('');
  const [ok, setOk] = useState('');
  const [busy, setBusy] = useState(false);

  const submit = async (e) => {
    e.preventDefault();
    setErr('');
    setOk('');

    if (next.length < 8) {
      setErr('La nueva contraseña debe tener al menos 8 caracteres.');
      return;
    }
    if (next !== repeat) {
      setErr('La confirmación no coincide con la nueva contraseña.');
      return;
    }
    if (next === current) {
      setErr('La nueva contraseña debe ser distinta de la actual.');
      return;
    }

    setBusy(true);
    try {
      if (DATA_SOURCE === 'api') {
        await changePassword(current, next);
      } else {
        // Supabase no pide la contraseña actual: la comprobamos reautenticando.
        const email = session && session.user && session.user.email;
        if (!email) throw new Error('No hay una sesión activa.');
        const { error: loginErr } = await supabase.auth.signInWithPassword({ email, password: current });
        if (loginErr) throw new Error('La contraseña actual no es correcta.');
        const { error } = await supabase.auth.updateUser({ password: next });
        if (error) throw new Error(error.message);
      }
      setCurrent('');
      setNext('');
      setRepeat('');
      setOk('Contraseña actualizada ☀');
    } catch (e2) {
      setErr(e2.message || 'No se pudo cambiar la contraseña.');
    }
    setBusy(false);
  };

  return (
    <section>
      <header className="adm-head">
        <div>
          <h2>Mi cuenta</h2>
          <p>Cambia la contraseña con la que entras al panel.</p>
        </div>
      </header>

      <form className="adm-card adm-form" onSubmit={submit}>
        <p className="adm-muted small" style={{ marginTop: 0 }}>
          Usuario: <strong>{session && session.user ? session.user.email : '—'}</strong>
        </p>

        <label>
          Contraseña actual
          <input
            type="password"
            value={current}
            onChange={e => setCurrent(e.target.value)}
            required
            autoComplete="current-password"
          />
        </label>

        <label>
          Nueva contraseña
          <input
            type="password"
            value={next}
            onChange={e => setNext(e.target.value)}
            required
            minLength={8}
            maxLength={72}
            autoComplete="new-password"
          />
          <span className="adm-muted small">Mínimo 8 caracteres.</span>
        </label>

        <label>
          Repite la nueva contraseña
          <input
            type="password"
            value={repeat}
            onChange={e => setRepeat(e.target.value)}
            required
            minLength={8}
            maxLength={72}
            autoComplete="new-password"
          />
        </label>

        <Notice kind="error" title="No se ha podido cambiar la contraseña." onDismiss={() => setErr('')}>
          {err}
        </Notice>
        <Notice kind="ok" onDismiss={() => setOk('')}>{ok}</Notice>

        <button className="adm-btn" type="submit" disabled={busy}>
          {busy ? 'Guardando…' : 'Cambiar contraseña'}
        </button>
      </form>
    </section>
  );
}
