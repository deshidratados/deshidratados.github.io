import { useEffect, useRef, useState } from 'react';
import { useShop, submitOrder } from '../data/shop';
import { useCurrency } from '../data/currency';
import { DATA_SOURCE } from '../data/supabase';
import { createEnzonaPayment } from '../data/api';

// Países con su código ISO, prefijo telefónico y bandera.
// Cuba va primero: es el mercado principal y el punto de entrega siempre.
// min/max = dígitos nacionales (lo que escribe el cliente, sin prefijo).
const COUNTRIES = [
  { region: 'CU', dial: '53',   flag: '🇨🇺', name: 'Cuba',           min: 8,  max: 8 },
  { region: 'MX', dial: '52',   flag: '🇲🇽', name: 'México',         min: 10, max: 10 },
  { region: 'US', dial: '1',    flag: '🇺🇸', name: 'Estados Unidos', min: 10, max: 10 },
  { region: 'ES', dial: '34',   flag: '🇪🇸', name: 'España',         min: 9,  max: 9 },
  { region: 'GT', dial: '502',  flag: '🇬🇹', name: 'Guatemala',      min: 8,  max: 8 },
  { region: 'SV', dial: '503',  flag: '🇸🇻', name: 'El Salvador',    min: 8,  max: 8 },
  { region: 'HN', dial: '504',  flag: '🇭🇳', name: 'Honduras',       min: 8,  max: 8 },
  { region: 'NI', dial: '505',  flag: '🇳🇮', name: 'Nicaragua',      min: 8,  max: 8 },
  { region: 'CR', dial: '506',  flag: '🇨🇷', name: 'Costa Rica',     min: 8,  max: 8 },
  { region: 'PA', dial: '507',  flag: '🇵🇦', name: 'Panamá',         min: 8,  max: 8 },
  { region: 'DO', dial: '1809', flag: '🇩🇴', name: 'R. Dominicana',  min: 7,  max: 7 },
  { region: 'CO', dial: '57',   flag: '🇨🇴', name: 'Colombia',       min: 10, max: 10 },
  { region: 'VE', dial: '58',   flag: '🇻🇪', name: 'Venezuela',      min: 10, max: 10 },
  { region: 'EC', dial: '593',  flag: '🇪🇨', name: 'Ecuador',        min: 9,  max: 9 },
  { region: 'PE', dial: '51',   flag: '🇵🇪', name: 'Perú',           min: 9,  max: 9 },
  { region: 'BO', dial: '591',  flag: '🇧🇴', name: 'Bolivia',        min: 8,  max: 8 },
  { region: 'CL', dial: '56',   flag: '🇨🇱', name: 'Chile',          min: 9,  max: 9 },
  { region: 'AR', dial: '54',   flag: '🇦🇷', name: 'Argentina',      min: 10, max: 10 },
  { region: 'UY', dial: '598',  flag: '🇺🇾', name: 'Uruguay',        min: 8,  max: 8 },
  { region: 'PY', dial: '595',  flag: '🇵🇾', name: 'Paraguay',       min: 9,  max: 9 },
  { region: 'BR', dial: '55',   flag: '🇧🇷', name: 'Brasil',         min: 10, max: 11 },
  { region: 'CA', dial: '1',    flag: '🇨🇦', name: 'Canadá',         min: 10, max: 10 },
  { region: 'PT', dial: '351',  flag: '🇵🇹', name: 'Portugal',       min: 9,  max: 9 },
  { region: 'FR', dial: '33',   flag: '🇫🇷', name: 'Francia',        min: 9,  max: 9 },
  { region: 'DE', dial: '49',   flag: '🇩🇪', name: 'Alemania',       min: 10, max: 11 },
  { region: 'IT', dial: '39',   flag: '🇮🇹', name: 'Italia',         min: 9,  max: 10 },
  { region: 'GB', dial: '44',   flag: '🇬🇧', name: 'Reino Unido',    min: 10, max: 10 },
  { region: 'IE', dial: '353',  flag: '🇮🇪', name: 'Irlanda',        min: 9,  max: 9 },
  { region: 'NL', dial: '31',   flag: '🇳🇱', name: 'Países Bajos',   min: 9,  max: 9 },
  { region: 'BE', dial: '32',   flag: '🇧🇪', name: 'Bélgica',        min: 9,  max: 9 },
  { region: 'CH', dial: '41',   flag: '🇨🇭', name: 'Suiza',          min: 9,  max: 9 },
  { region: 'SE', dial: '46',   flag: '🇸🇪', name: 'Suecia',         min: 9,  max: 9 },
  { region: 'NO', dial: '47',   flag: '🇳🇴', name: 'Noruega',        min: 8,  max: 8 },
  { region: 'PL', dial: '48',   flag: '🇵🇱', name: 'Polonia',        min: 9,  max: 9 },
  { region: 'GR', dial: '30',   flag: '🇬🇷', name: 'Grecia',         min: 10, max: 10 },
  { region: 'MA', dial: '212',  flag: '🇲🇦', name: 'Marruecos',      min: 9,  max: 9 },
  { region: 'AE', dial: '971',  flag: '🇦🇪', name: 'Emiratos Árabes',min: 9,  max: 9 },
  { region: 'IL', dial: '972',  flag: '🇮🇱', name: 'Israel',         min: 9,  max: 9 },
  { region: 'IN', dial: '91',   flag: '🇮🇳', name: 'India',          min: 10, max: 10 },
  { region: 'JP', dial: '81',   flag: '🇯🇵', name: 'Japón',          min: 10, max: 10 },
  { region: 'AU', dial: '61',   flag: '🇦🇺', name: 'Australia',      min: 9,  max: 9 },
  { region: 'NZ', dial: '64',   flag: '🇳🇿', name: 'Nueva Zelanda',  min: 8,  max: 10 },
  { region: 'ZA', dial: '27',   flag: '🇿🇦', name: 'Sudáfrica',      min: 9,  max: 9 }
];

function phoneError(digits, country) {
  const min = country.min || 6;
  const max = country.max || 12;
  if (!digits) return 'Escribe tu número de teléfono.';
  if (digits.length < min || digits.length > max) {
    if (min === max) {
      return `Para ${country.name} el número debe tener ${min} dígitos (sin el +${country.dial}).`;
    }
    return `Para ${country.name} el número debe tener entre ${min} y ${max} dígitos (sin el +${country.dial}).`;
  }
  return '';
}

// Detecta el país del navegador (ej. "es-CU" → CU, "es-ES" → ES) y regresa su código.
// Si no reconoce el país, deja Cuba: es el mercado principal de la tienda.
function detectRegion() {
  try {
    const loc = (navigator.language || '').toUpperCase();
    const region = loc.split('-')[1];
    if (region && COUNTRIES.some(c => c.region === region)) return region;
  } catch { /* sin navegador */ }
  return 'CU';
}

// El mensaje va en la moneda en que el comprador ve la tienda, y aclara que
// el envío es siempre a Cuba (aunque el comprador esté en el exterior).
function buildWaUrl(shop, items, total, customer, buyer, fmt) {
  const lines = [
    `¡Hola ${shop.name}! ☀️ Quiero hacer este pedido:`,
    ...items.map(i => `• ${i.quantity}× ${i.name} (${i.variant.label}) — ${fmt(i.quantity * i.variant.price)}`),
    ` Total: ${fmt(total)}`,
    '',
    `Comprador: ${customer.name}${customer.phone ? ' · ' + customer.phone : ''}`,
    'Entrega en Cuba · dirección a confirmar'
  ];
  if (buyer && buyer.region !== 'CU') lines.push(`(Hiciste el pedido desde ${buyer.name})`);
  lines.push('', '¿Me confirman disponibilidad, dirección de entrega y forma de pago? ¡Gracias!');
  return `https://wa.me/${shop.whatsapp}?text=${encodeURIComponent(lines.join('\n'))}`;
}

export default function CheckoutForm({ items, total, onPlaced, onClose, isOpen }) {
  const { shop } = useShop();
  const { fmt } = useCurrency();
  const [name, setName] = useState('');
  const [region, setRegion] = useState(detectRegion);
  const [phone, setPhone] = useState('');
  const [paymentMethod, setPaymentMethod] = useState('whatsapp'); // 'whatsapp' | 'transfermovil' | 'enzona'
  const [state, setState] = useState('idle'); // idle | saving | done | error | redirecting
  const [note, setNote] = useState('');
  const [enzonaEnabled] = useState(true); // Se puede controlar desde settings más adelante
  // Pedido ya creado para un intento de Enzona. Si falla la pasarela y el
  // cliente reintenta con la misma canasta, reutilizamos el pedido en vez de
  // duplicarlo.
  const pendingOrder = useRef(null);

  // Al cerrar la canasta se limpia el resultado del último pedido. Sin esto,
  // el formulario seguía mostrando «Pedido registrado» en la siguiente compra
  // y nunca volvían a aparecer los métodos de pago.
  useEffect(() => {
    if (!isOpen && (state === 'done' || state === 'error' || state === 'redirecting')) {
      setState('idle');
      setNote('');
    }
  }, [isOpen, state]);

  const digits = phone.replace(/\D/g, '');
  const buyer = COUNTRIES.find(c => c.region === region) || COUNTRIES[0];
  const phoneIssue = phoneError(digits, buyer);

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (state === 'saving' || state === 'redirecting') return;
    const phoneIssueNow = phoneError(digits, buyer);
    if (phoneIssueNow) {
      setState('error');
      setNote(phoneIssueNow);
      return;
    }
    if (paymentMethod === 'enzona' && !enzonaEnabled) {
      setState('error');
      setNote('El pago con Enzona no está disponible en este momento.');
      return;
    }
    if (paymentMethod === 'qvapay') {
      setState('error');
      setNote('El pago con QvaPay estará disponible próximamente. Por ahora usa WhatsApp, Transfermóvil o Enzona.');
      return;
    }
    setState('saving');
    setNote('');

    const customer = { name: name.trim(), phone: `+${buyer.dial}${digits}` };

    if (paymentMethod === 'whatsapp') {
      const waUrl = buildWaUrl(shop, items, total, customer, buyer, fmt);
      // Abrimos la pestaña antes del await: si se abre después, el navegador
      // puede considerarla una ventana emergente y bloquearla.
      const waWindow = window.open('about:blank', '_blank');

      const res = await submitOrder({
        customerName: customer.name || 'Cliente sin nombre',
        phone: customer.phone,
        items: items.map(i => ({ id: i.id, name: i.name, variant: i.variant, quantity: i.quantity })),
        total,
        paymentMethod: 'whatsapp',
        paymentStatus: 'pendiente'
      });

      if (waWindow) {
        try {
          waWindow.opener = null;
          waWindow.location.replace(waUrl);
        } catch {
          waWindow.close();
          window.location.href = waUrl;
        }
      } else {
        window.location.href = waUrl;
      }

      if (res.ok) {
        setState('done');
        pendingOrder.current = null;
        onPlaced();
      } else {
        // El mensaje de WhatsApp ya está preparado, pero no vaciamos la
        // canasta: el cliente puede reintentar guardar el pedido.
        setState('error');
        setNote(res.error || 'No pudimos guardar tu pedido en línea, pero tu mensaje de WhatsApp ya está listo.');
      }
      return;
    }

    if (paymentMethod === 'transfermovil') {
      const res = await submitOrder({
        customerName: customer.name || 'Cliente sin nombre',
        phone: customer.phone,
        items: items.map(i => ({ id: i.id, name: i.name, variant: i.variant, quantity: i.quantity })),
        total,
        paymentMethod: 'transfermovil',
        paymentStatus: 'pendiente'
      });

      if (!res.ok) {
        setState('error');
        setNote(res.error || 'No pudimos guardar tu pedido. Inténtalo de nuevo.');
        return;
      }

      setState('done');
      setNote('Pedido registrado. Te contactaremos por WhatsApp para darte los datos de Transfermóvil y confirmar tu pago.');
      pendingOrder.current = null;
      onPlaced();
      return;
    }

    // Flujo Enzona
    if (paymentMethod === 'enzona') {
      const signature = JSON.stringify({
        items: items.map(i => [i.id, i.variant.id, i.quantity]),
        total
      });

      try {
        let orderId = pendingOrder.current && pendingOrder.current.signature === signature
          ? pendingOrder.current.orderId
          : null;

        if (!orderId) {
          const res = await submitOrder({
            customerName: customer.name || 'Cliente sin nombre',
            phone: customer.phone,
            items: items.map(i => ({ id: i.id, name: i.name, variant: i.variant, quantity: i.quantity })),
            total,
            paymentMethod: 'enzona',
            paymentStatus: 'pendiente'
          });

          if (!res.ok || !res.data?.id) {
            setState('error');
            setNote(res.error || 'No pudimos crear el pedido para Enzona. Inténtalo de nuevo o elige pagar por WhatsApp.');
            return;
          }

          orderId = res.data.id;
          pendingOrder.current = { signature, orderId };
        }

        setState('redirecting');
        const origin = window.location.origin;
        const basePath = window.location.pathname.replace(/\/$/, '');
        // Enzona no añade nada al volver: el número de pedido tiene que ir en
        // la propia URL para poder confirmar el pago al regresar.
        const orderParam = `order=${encodeURIComponent(orderId)}`;
        const returnUrl = `${origin}${basePath}/#/pago/exito?${orderParam}`;
        const cancelUrl = `${origin}${basePath}/#/pago/cancelado?${orderParam}`;

        const resp = DATA_SOURCE === 'api'
          ? await createEnzonaPayment(orderId, returnUrl, cancelUrl)
          : await (async () => {
              const r = await fetch(`${process.env.REACT_APP_SUPABASE_URL}/functions/v1/create-enzona-payment`, {
                method: 'POST',
                headers: {
                  'Content-Type': 'application/json',
                  'apikey': process.env.REACT_APP_SUPABASE_ANON_KEY,
                  'Authorization': `Bearer ${process.env.REACT_APP_SUPABASE_ANON_KEY}`
                },
                body: JSON.stringify({
                  orderId,
                  returnUrl,
                  cancelUrl
                })
              });
              const data = await r.json();
              if (!r.ok) throw new Error(data.error || 'No se pudo generar el enlace de pago');
              return data;
            })();

        if (!resp.paymentUrl) {
          throw new Error(resp.error || 'No se pudo generar el enlace de pago');
        }

        onPlaced();
        window.location.href = resp.paymentUrl;
        return;
      } catch (err) {
        // El pedido ya puede existir. No vaciamos la canasta: así el cliente
        // puede reintentar el pago (se reutiliza el mismo pedido) sin perder
        // los productos.
        setState('error');
        setNote(err.message || 'Error al conectar con Enzona. Prueba a pagar por WhatsApp.');
        return;
      }
    }
  };

  if (state === 'done') {
    return (
      <div className="co-done">
        <p className="co-ok">☀ ¡Pedido registrado!</p>
        <p>{note || 'Te contactaremos para coordinar el pago y la entrega.'}</p>
        <button type="button" className="wa-btn" onClick={onClose}>
          Volver a la tienda
        </button>
      </div>
    );
  }

  if (state === 'redirecting') {
    return (
      <div className="co-done">
        <p className="co-ok">Redirigiendo a la pasarela...</p>
        <p>Espera un momento, te estamos llevando al sitio de pago.</p>
      </div>
    );
  }

  return (
    <form className="co-form" onSubmit={handleSubmit}>
      <p className="co-hint">
        El pedido se entrega en <b>Cuba</b>. Deja tu contacto y elige cómo quieres pagar.
      </p>
      <div className="co-row">
        <input
          value={name}
          onChange={e => setName(e.target.value)}
          placeholder="Tu nombre"
          aria-label="Tu nombre"
          required
          maxLength={80}
        />
      </div>
      <div className="co-phone">
        <select value={region} onChange={e => setRegion(e.target.value)} aria-label="País">
          {COUNTRIES.map(c => (
            <option key={c.region} value={c.region}>{c.flag} +{c.dial} {c.name}</option>
          ))}
        </select>
        <input
          value={phone}
          onChange={e => {
            const max = (buyer.max || 12) + 2;
            const next = e.target.value.replace(/[^\d\s-]/g, '').slice(0, max + 4);
            setPhone(next);
          }}
          placeholder={buyer.region === 'CU' ? '5 123 4567' : 'Número de teléfono'}
          aria-label="Tu teléfono"
          inputMode="tel"
          required
          maxLength={(buyer.max || 12) + 4}
        />
      </div>
      {buyer.region !== 'CU' && (
        <p className="co-hint co-from">
          🌍 Comprando desde {buyer.name}. El envío se entrega en Cuba; lo coordinamos por WhatsApp.
        </p>
      )}

      <div style={{ marginTop: '14px', marginBottom: '12px' }}>
        <p style={{ fontSize: '13px', fontWeight: '600', marginBottom: '10px', color: '#2a1f14' }}>Método de pago</p>
        <div style={{ display: 'flex', flexDirection: 'column', gap: '8px' }}>
          <label style={{ display: 'flex', alignItems: 'center', gap: '10px', padding: '10px 12px', border: paymentMethod === 'whatsapp' ? '1.5px solid #25D366' : '1px solid #e7e2dc', borderRadius: '10px', cursor: 'pointer', background: paymentMethod === 'whatsapp' ? '#f6fff9' : '#fff' }}>
            <input
              type="radio"
              name="paymentMethod"
              value="whatsapp"
              checked={paymentMethod === 'whatsapp'}
              onChange={(e) => setPaymentMethod(e.target.value)}
            />
            <img src={process.env.PUBLIC_URL + '/payments/WhatSapp.jpg'} alt="WhatsApp" width="26" height="26" style={{ borderRadius: '6px' }} />
            <div style={{ display: 'flex', flexDirection: 'column', lineHeight: '1.2' }}>
              <span style={{ fontWeight: '600', fontSize: '14px' }}>Pagar por WhatsApp</span>
              <span style={{ fontSize: '12px', color: '#5D6850' }}>Confirmar pedido por mensaje</span>
            </div>
          </label>

          <label style={{ display: 'flex', alignItems: 'center', gap: '10px', padding: '10px 12px', border: paymentMethod === 'transfermovil' ? '1.5px solid #0066cc' : '1px solid #e7e2dc', borderRadius: '10px', cursor: 'pointer', background: paymentMethod === 'transfermovil' ? '#f0f7ff' : '#fff' }}>
            <input
              type="radio"
              name="paymentMethod"
              value="transfermovil"
              checked={paymentMethod === 'transfermovil'}
              onChange={(e) => setPaymentMethod(e.target.value)}
            />
            <img src={process.env.PUBLIC_URL + '/payments/Transfermovil.png'} alt="Transfermóvil" width="26" height="26" style={{ borderRadius: '6px' }} />
            <div style={{ display: 'flex', flexDirection: 'column', lineHeight: '1.2' }}>
              <span style={{ fontWeight: '600', fontSize: '14px' }}>Transfermóvil</span>
              <span style={{ fontSize: '12px', color: '#5D6850' }}>Transferencia desde Cuba</span>
            </div>
          </label>

          {enzonaEnabled && (
            <label style={{ display: 'flex', alignItems: 'center', gap: '10px', padding: '10px 12px', border: paymentMethod === 'enzona' ? '1.5px solid #0066CC' : '1px solid #e7e2dc', borderRadius: '10px', cursor: 'pointer', background: paymentMethod === 'enzona' ? '#f7faff' : '#fff' }}>
              <input
                type="radio"
                name="paymentMethod"
                value="enzona"
                checked={paymentMethod === 'enzona'}
                onChange={(e) => setPaymentMethod(e.target.value)}
              />
              <img src={process.env.PUBLIC_URL + '/payments/enzona.png'} alt="Enzona" width="26" height="26" style={{ borderRadius: '6px' }} />
              <div style={{ display: 'flex', flexDirection: 'column', lineHeight: '1.2' }}>
                <span style={{ fontWeight: '600', fontSize: '14px' }}>Pagar con Enzona</span>
                <span style={{ fontSize: '12px', color: '#5D6850' }}>Pago online seguro</span>
              </div>
            </label>
          )}

          <label style={{ display: 'flex', alignItems: 'center', gap: '10px', padding: '10px 12px', border: '1px solid #e7e2dc', borderRadius: '10px', cursor: 'not-allowed', background: '#fafafa', opacity: .65 }}>
            <input
              type="radio"
              name="paymentMethod"
              value="qvapay"
              disabled
            />
            <img src={process.env.PUBLIC_URL + '/payments/QvaPay.png'} alt="QvaPay" width="26" height="26" style={{ borderRadius: '6px' }} />
            <div style={{ display: 'flex', flexDirection: 'column', lineHeight: '1.2' }}>
              <span style={{ fontWeight: '600', fontSize: '14px' }}>Pagar con QvaPay</span>
              <span style={{ fontSize: '12px', color: '#5D6850' }}>Próximamente</span>
            </div>
          </label>
        </div>
      </div>

      {state === 'error' && note && <p className="co-warn">{note}</p>}
      <button className="wa-btn" type="submit" disabled={state === 'saving' || state === 'redirecting'}>
        {state === 'saving' ? 'Procesando…' : state === 'redirecting' ? 'Redirigiendo…' : paymentMethod === 'enzona' ? 'Pagar con Enzona →' : paymentMethod === 'qvapay' ? 'Pagar con QvaPay →' : paymentMethod === 'transfermovil' ? 'Confirmar pedido con Transfermóvil →' : 'Registrar y pedir por WhatsApp →'}
      </button>
    </form>
  );
}
