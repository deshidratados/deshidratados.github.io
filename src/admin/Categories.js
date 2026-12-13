import { useEffect, useState } from 'react';
import { DATA_SOURCE, supabase } from '../data/supabase';
import { getCategories, getProducts, createCategory, updateCategory, deleteCategory } from '../data/api';

const empty = () => ({ slug: '', label: '', sort_order: 99 });

export default function Categories() {
  const [rows, setRows] = useState([]);
  const [counts, setCounts] = useState({});
  const [form, setForm] = useState(empty());
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);

  const load = async () => {
    setErr('');
    let cats;
    let prods;
    try {
      if (DATA_SOURCE === 'api') {
        const [catsData, productsData] = await Promise.all([getCategories(), getProducts()]);
        cats = catsData;
        prods = productsData.products;
      } else {
        const [cRes, pRes] = await Promise.all([
          supabase.from('categories').select('*').order('sort_order'),
          supabase.from('products').select('category_id')
        ]);
        if (cRes.error) return setErr(cRes.error.message);
        cats = cRes.data;
        prods = pRes.data;
      }
    } catch (e) {
      return setErr(e.message);
    }
    const agg = {};
    (prods || []).forEach(p => { if (p.category_id) agg[p.category_id] = (agg[p.category_id] || 0) + 1; });
    setCounts(agg);
    setRows(cats || []);
  };

  useEffect(() => { load(); }, []);

  const submit = async (e) => {
    e.preventDefault();
    setErr('');
    if (!form.slug.trim() || !form.label.trim()) { setErr('Faltan etiqueta y nombre.'); return; }
    const payload = {
      slug: form.slug.trim().toLowerCase(),
      label: form.label.trim(),
      sort_order: Number(form.sort_order) || 99
    };
    try {
      if (DATA_SOURCE === 'api') {
        await createCategory(payload);
      } else {
        const { error } = await supabase.from('categories').insert([payload]);
        if (error) throw error;
      }
    } catch (e) {
      setErr(e.message);
      return;
    }
    setForm(empty());
    load();
  };

  const rename = async (row) => {
    const payload = { label: row.label, sort_order: Number(row.sort_order) || 99 };
    try {
      if (DATA_SOURCE === 'api') {
        await updateCategory(row.id, payload);
      } else {
        const { error } = await supabase.from('categories').update(payload).eq('id', row.id);
        if (error) throw error;
      }
    } catch (e) {
      setErr(e.message);
      return;
    }
    load();
  };

  const remove = async (row) => {
    if (counts[row.id] > 0) { setErr(`La categoría "${row.label}" tiene ${counts[row.id]} producto(s). Muévelos antes de eliminar.`); return; }
    if (!window.confirm(`¿Eliminar la categoría "${row.label}"?`)) return;
    setBusy(true);
    try {
      if (DATA_SOURCE === 'api') {
        await deleteCategory(row.id);
      } else {
        const { error } = await supabase.from('categories').delete().eq('id', row.id);
        if (error) throw error;
      }
    } catch (e) {
      setErr(e.message);
      setBusy(false);
      return;
    }
    setBusy(false);
    load();
  };

const setRow = (i, k) => (e) => {
    setRows(rs => rs.map((r, idx) => (idx === i ? { ...r, [k]: e.target.value } : r)));
  };

  return (
    <section>
      <header className="adm-head">
        <div><h2>Categorías</h2><p>Agrupan los productos en la tienda.</p></div>
      </header>
      {err && <p className="adm-err">{err}</p>}

      <form className="adm-card adm-form" onSubmit={submit}>
        <h3>Nueva categoría</h3>
        <div className="adm-grid three">
          <label>Etiqueta (slug)
            <input value={form.slug} onChange={e => setForm(f => ({ ...f, slug: e.target.value }))} placeholder="frutas" required />
          </label>
          <label>Nombre
            <input value={form.label} onChange={e => setForm(f => ({ ...f, label: e.target.value }))} placeholder="Frutas" required />
          </label>
          <label>Orden
            <input type="number" value={form.sort_order} onChange={e => setForm(f => ({ ...f, sort_order: e.target.value }))} />
          </label>
        </div>
        <button className="adm-btn" type="submit">Agregar</button>
      </form>

      <div className="adm-card">
        <h3>Categorías actuales</h3>
        {rows.length === 0 && <p className="adm-muted">Aún no hay categorías.</p>}
        <div className="adm-table-wrap">
          <table className="adm-table">
          <thead><tr><th>Nombre</th><th>Slug</th><th>Orden</th><th>Productos</th><th></th></tr></thead>
          <tbody>
            {rows.map((r, i) => (
              <tr key={r.id}>
                <td><input value={r.label} onChange={setRow(i, 'label')} /></td>
                <td className="adm-muted">{r.slug}</td>
                <td><input type="number" value={r.sort_order} onChange={setRow(i, 'sort_order')} /></td>
                <td>{counts[r.id] || 0}</td>
                <td>
                  <div className="adm-actions">
                    <button className="adm-linkbtn" onClick={() => rename(r)}>Guardar</button>
                    <button className="adm-linkbtn danger" onClick={() => remove(r)} disabled={busy}>Eliminar</button>
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
          </table>
        </div>
      </div>
    </section>
  );
}