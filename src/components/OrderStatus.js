import { useState } from 'react';
import { useSearchParams, Link } from 'react-router-dom';
import { DATA_SOURCE } from '../data/supabase';
import { getOrderStatus } from '../data/api';

const PAYMENT = { pagado: 'Pagado', pendiente: 'Pendiente', fallido: 'Fallido' };

export default function OrderStatus() {
  const [params] = useSearchParams();
  const [orderId, setOrderId] = useState(params.get('order') || '');
  const [phone, setPhone] = useState('');
  const [state, setState] = useState('idle'); // idle | loading | done | error
  const [note, setNote] = useState('');
  const [order, setOrder] = useState(null);

  const onSubmit = async (e) => {
    e.preventDefault();
    if (DATA_SOURCE !== 'api') {
      setState('error');
      setNote('La consulta de pedidos está disponible en la tienda en línea.');
      return;
    }
    const digits = phone.replace(/\D/g, '');
    if (orderId.trim().length < 6 || digits.length < 7) {
      setState('error');
      setNote('Escribe el número de pedido y el teléfono usado al comprar.');
      return;
    }
    setState('loading');
    setNote('');
    setOrder(null);
    try {
      const fullPhone = phone.trim().startsWith('+') ? phone.trim() : `+${digits}`;
      const res = await getOrderStatus(orderId.trim(), fullPhone);
      setOrder(res.order);
      setState('done');
    } catch (err) {
      setState('error');
      setNote(err.message || 'No encontramos un pedido con esos datos.');
    }
  };

  return (
    <section className="section" style={{ paddingTop: '40px', minHeight: '60vh' }}>
      <div className="wrap" style={{ maxWidth: 760 }}>
        <p className="eyebrow">Pedido</p>
        <h2>Consultar estado del pedido</h2>
        <p style={{ color: '#5D6850', marginTop: 8, marginBottom: 20 }}>
          Ingresa tu número de pedido y el teléfono que usaste al comprar.
        </p>

        <form onSubmit={onSubmit} style={{ display: 'grid', gap: 12, maxWidth: 520 }}>
          <label style={{ display: 'grid', gap: 6 }}>
            <span style={{ fontSize: 13, fontWeight: 600 }}>Número de pedido</span>
            <input
              value={orderId}
              onChange={e => setOrderId(e.target.value)}
              placeholder="Ej. 183a91e3-..."
              required
              style={{ padding: '12px 14px', borderRadius: 10, border: '1px solid #d8d2ca' }}
            />
          </label>
          <label style={{ display: 'grid', gap: 6 }}>
            <span style={{ fontSize: 13, fontWeight: 600 }}>Teléfono (con prefijo)</span>
            <input
              value={phone}
              onChange={e => setPhone(e.target.value)}
              placeholder="Ej. +53 51234567"
              inputMode="tel"
              required
              style={{ padding: '12px 14px', borderRadius: 10, border: '1px solid #d8d2ca' }}
            />
          </label>
          {state === 'error' && note && <p className="co-warn">{note}</p>}
          <button className="btn" type="submit" disabled={state === 'loading'} style={{ width: 'fit-content' }}>
            {state === 'loading' ? 'Consultando…' : 'Consultar pedido'}
          </button>
        </form>

        {order && (
          <div style={{ marginTop: 28, padding: 20, border: '1px solid #e7e2dc', borderRadius: 16, background: '#fff' }}>
            <p style={{ fontSize: 13, color: '#5D6850', marginBottom: 8 }}>Número de pedido</p>
            <code style={{ background: '#ECEEE0', padding: '4px 8px', borderRadius: 4 }}>{order.id}</code>

            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: 14, marginTop: 18 }}>
              <div><div style={{ fontSize: 12, color: '#5D6850' }}>Estado del pedido</div><div style={{ fontWeight: 700 }}>{order.status || '—'}</div></div>
              <div><div style={{ fontSize: 12, color: '#5D6850' }}>Pago</div><div style={{ fontWeight: 700 }}>{PAYMENT[order.payment_status] || order.payment_status || '—'}</div></div>
              <div><div style={{ fontSize: 12, color: '#5D6850' }}>Total</div><div style={{ fontWeight: 700 }}>${Number(order.total || 0).toFixed(2)}</div></div>
            </div>

            {Array.isArray(order.items) && order.items.length > 0 && (
              <div style={{ marginTop: 18 }}>
                <div style={{ fontSize: 12, color: '#5D6850', marginBottom: 8 }}>Productos</div>
                <ul style={{ margin: 0, paddingLeft: 18 }}>
                  {order.items.map((it, i) => (
                    <li key={i}>{it.quantity}× {it.name}{it.variant ? ` (${it.variant})` : ''}</li>
                  ))}
                </ul>
              </div>
            )}
          </div>
        )}

        <p style={{ marginTop: 24 }}>
          <Link to="/" className="link">← Volver a la tienda</Link>
        </p>
      </div>
    </section>
  );
}
