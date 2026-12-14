import { useEffect, useState } from 'react';
import { useSearchParams, Link } from 'react-router-dom';
import { useCart } from '../context/CartContext';
import { DATA_SOURCE } from '../data/supabase';
import { confirmEnzonaPayment } from '../data/api';

const SUPABASE_URL = process.env.REACT_APP_SUPABASE_URL;
const SUPABASE_ANON = process.env.REACT_APP_SUPABASE_ANON_KEY;

const pageStyle = {
  maxWidth: '680px',
  margin: '40px auto',
  padding: '40px 20px',
  textAlign: 'center'
};

const titleStyle = { fontSize: '28px', marginBottom: '12px', color: '#1E2410' };
const textStyle = { fontSize: '16px', color: '#5D6850', marginBottom: '24px', lineHeight: '1.6' };
const buttonStyle = {
  display: 'inline-block',
  background: '#7CB121',
  color: '#fff',
  padding: '12px 28px',
  borderRadius: '8px',
  textDecoration: 'none',
  fontWeight: '600'
};

function OrderNumber({ orderId }) {
  if (!orderId) return null;
  return (
    <p style={{ fontSize: '13px', color: '#5D6850', marginBottom: '24px' }}>
      Número de pedido:{' '}
      <code style={{ background: '#ECEEE0', padding: '4px 8px', borderRadius: '4px' }}>{orderId}</code>
    </p>
  );
}

export default function PaymentResult({ type }) {
  const [params] = useSearchParams();
  // Enzona no añade parámetros al volver: el pedido viaja en la return_url
  // (#/pago/exito?order=...) y el UUID se recupera del pedido en el servidor.
  // Aun así aceptamos transaction_uuid por si llega desde otra pasarela.
  // Puede quedar dentro del hash o antes del hash; leemos ambos casos.
  const rawParams = new URLSearchParams(window.location.search);
  const transactionUuid =
    params.get('transaction_uuid') ||
    params.get('transactionUuid') ||
    rawParams.get('transaction_uuid') ||
    rawParams.get('transactionUuid') ||
    '';
  const orderFromUrl =
    params.get('order') ||
    params.get('orderId') ||
    rawParams.get('order') ||
    rawParams.get('orderId') ||
    '';

  const { clearCart } = useCart();
  const [cleared, setCleared] = useState(false);
  const [orderId, setOrderId] = useState(orderFromUrl);
  const canConfirm = Boolean(transactionUuid || orderFromUrl);
  // idle | checking | paid | pending
  const [verify, setVerify] = useState(
    type === 'exito' && canConfirm ? 'checking' : 'idle'
  );

  // La canasta se vacía solo cuando el pago está confirmado. Antes se vaciaba
  // al abrir cualquier resultado, incluido «cancelado», y el cliente perdía
  // los productos sin haber pagado.
  useEffect(() => {
    if (verify === 'paid' && !cleared) {
      try { clearCart(); } catch {}
      setCleared(true);
    }
  }, [verify, cleared, clearCart]);

  // Al volver de Enzona, cerramos la transacción y marcamos el pedido como pagado.
  useEffect(() => {
    if (type !== 'exito' || !canConfirm) return;

    // La función de Supabase necesita el identificador de Enzona. La API
    // propia también puede confirmar solo con el número de pedido.
    if (DATA_SOURCE !== 'api' && !transactionUuid) {
      setVerify('idle');
      return;
    }

    let cancelled = false;

    (async () => {
      try {
        const data = DATA_SOURCE === 'api'
          ? await confirmEnzonaPayment(transactionUuid, orderFromUrl)
          : await (async () => {
              const resp = await fetch(`${SUPABASE_URL}/functions/v1/enzona-confirm`, {
                method: 'POST',
                headers: {
                  'Content-Type': 'application/json',
                  'apikey': SUPABASE_ANON,
                  'Authorization': `Bearer ${SUPABASE_ANON}`
                },
                body: JSON.stringify({ transaction_uuid: transactionUuid })
              });
              return resp.json().catch(() => ({}));
            })();

        if (cancelled) return;

        if (data.orderId) setOrderId(data.orderId);
        setVerify(data.paid ? 'paid' : 'pending');
      } catch {
        // Si falla la verificación, no asustamos al cliente: el pedido queda
        // pendiente y lo confirmamos manualmente.
        if (!cancelled) setVerify('pending');
      }
    })();

    return () => { cancelled = true; };
  }, [type, transactionUuid, orderFromUrl, canConfirm]);

  if (type === 'exito') {
    const checking = verify === 'checking';
    const paid = verify === 'paid';
    const unknown = verify === 'idle' && !canConfirm;

    return (
      <section style={pageStyle}>
        <div style={{ fontSize: '64px', marginBottom: '16px' }}>
          {checking ? '⏳' : paid ? '✅' : '🕒'}
        </div>
        <h1 style={titleStyle}>
          {checking ? 'Verificando tu pago…' : paid ? '¡Pago recibido!' : unknown ? 'No pudimos identificar el pago' : 'Pago en proceso'}
        </h1>
        <p style={textStyle}>
          {checking ? (
            <>Estamos confirmando el pago con Enzona. Espera un momento…</>
          ) : paid ? (
            <>
              Gracias por tu compra. Hemos recibido tu pago correctamente.<br />
              Te contactaremos por WhatsApp o teléfono para coordinar la entrega.
            </>
          ) : unknown ? (
            <>
              No encontramos los datos de la transacción en el enlace.<br />
              Si ya pagaste, escríbenos por WhatsApp con tu número de pedido y lo verificamos.
            </>
          ) : (
            <>
              Estamos confirmando tu pago con Enzona. Si ya pagaste, el pedido se
              marcará como pagado en breve.<br />
              Te contactaremos por WhatsApp o teléfono para coordinar la entrega.
            </>
          )}
        </p>
        <OrderNumber orderId={orderId} />
        <Link to="/" style={buttonStyle}>Volver a la tienda</Link>
      </section>
    );
  }

  if (type === 'cancelado') {
    return (
      <section style={pageStyle}>
        <div style={{ fontSize: '64px', marginBottom: '16px' }}>⚠️</div>
        <h1 style={titleStyle}>Pago cancelado</h1>
        <p style={textStyle}>
          Has cancelado el proceso de pago. Tu pedido sigue guardado pero <strong>no ha sido pagado</strong>.<br />
          Puedes intentarlo de nuevo o elegir pagar por WhatsApp.
        </p>
        <OrderNumber orderId={orderId} />
        <div style={{ display: 'flex', gap: '12px', justifyContent: 'center', flexWrap: 'wrap' }}>
          <Link to="/" style={buttonStyle}>Volver a la tienda</Link>
        </div>
      </section>
    );
  }

  return (
    <section style={pageStyle}>
      <div style={{ fontSize: '64px', marginBottom: '16px' }}>❌</div>
      <h1 style={titleStyle}>Pago no completado</h1>
      <p style={textStyle}>
        No se ha podido completar el pago. Puedes volver a intentarlo o contactar con nosotros por WhatsApp.
      </p>
      <Link to="/" style={buttonStyle}>Volver a la tienda</Link>
    </section>
  );
}
