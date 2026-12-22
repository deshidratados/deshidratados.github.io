import { useCallback, useEffect, useRef, useState } from 'react';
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
  const [copied, setCopied] = useState(false);
  if (!orderId) return null;

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(orderId);
      setCopied(true);
      setTimeout(() => setCopied(false), 1500);
    } catch {
      // Fallback simple para navegadores sin clipboard API.
      const el = document.createElement('textarea');
      el.value = orderId;
      document.body.appendChild(el);
      el.select();
      document.execCommand('copy');
      document.body.removeChild(el);
      setCopied(true);
      setTimeout(() => setCopied(false), 1500);
    }
  };

  return (
    <div style={{ marginBottom: '24px' }}>
      <p style={{ fontSize: '13px', color: '#5D6850', marginBottom: '8px' }}>
        Número de pedido:{' '}
        <code style={{ background: '#ECEEE0', padding: '4px 8px', borderRadius: '4px' }}>{orderId}</code>
      </p>
      <div style={{ display: 'flex', gap: '10px', justifyContent: 'center', flexWrap: 'wrap' }}>
        <button
          type="button"
          onClick={copy}
          style={{ background: 'none', border: '1px solid #d8d2ca', borderRadius: 8, padding: '6px 10px', cursor: 'pointer', fontSize: 12, color: '#5D6850' }}
        >
          {copied ? 'Copiado' : 'Copiar número'}
        </button>
        <Link
          to={`/pedido?order=${encodeURIComponent(orderId)}`}
          style={{ border: '1px solid #d8d2ca', borderRadius: 8, padding: '6px 10px', fontSize: 12, color: '#5D6850', textDecoration: 'none' }}
        >
          Consultar estado del pedido
        </Link>
      </div>
    </div>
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
  // idle | checking | paid | pending | failed
  const [verify, setVerify] = useState(
    type === 'exito' && canConfirm ? 'checking' : 'idle'
  );
  const [verifyBusy, setVerifyBusy] = useState(false);
  const autoTries = useRef(0);
  const MAX_AUTO_TRIES = 10;
  const AUTO_RETRY_MS = 6000;

  useEffect(() => {
    if (verify === 'paid' && !cleared) {
      try { clearCart(); } catch {}
      setCleared(true);
    }
  }, [verify, cleared, clearCart]);

  const runConfirm = useCallback(async () => {
    if (type !== 'exito' || !canConfirm) return 'idle';
    if (DATA_SOURCE !== 'api' && !transactionUuid) {
      setVerify('idle');
      return 'idle';
    }
    setVerifyBusy(true);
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

      if (data.orderId) setOrderId(data.orderId);
      const status = data.paid
        ? 'paid'
        : ((data.paymentStatus || '').toLowerCase() === 'fallido' ? 'failed' : 'pending');
      setVerify(status);
      return status;
    } catch {
      setVerify('pending');
      return 'pending';
    } finally {
      setVerifyBusy(false);
    }
  }, [type, transactionUuid, orderFromUrl, canConfirm]);

  useEffect(() => {
    if (type !== 'exito' || !canConfirm) return;
    let cancelled = false;
    let timer = null;

    const attempt = async () => {
      if (cancelled) return;
      const status = await runConfirm();
      if (cancelled) return;
      // Reintento automático mientras siga pendiente (p. ej. 1116/401 temporal).
      // Se detiene al quedar pagado/fallido o al agotar intentos.
      if (status === 'pending' && autoTries.current < MAX_AUTO_TRIES) {
        autoTries.current += 1;
        timer = setTimeout(attempt, AUTO_RETRY_MS);
      }
    };

    attempt();
    return () => { cancelled = true; if (timer) clearTimeout(timer); };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [type, transactionUuid, orderFromUrl, canConfirm]);

  if (type === 'exito') {
    const checking = verify === 'checking' || verifyBusy;
    const paid = verify === 'paid';
    const failed = verify === 'failed';
    const unknown = verify === 'idle' && !canConfirm;

    return (
      <section style={pageStyle}>
        <div style={{ fontSize: '64px', marginBottom: '16px' }}>
          {checking ? '⏳' : paid ? '✅' : failed ? '⚠️' : '🕒'}
        </div>
        <h1 style={titleStyle}>
          {checking
            ? 'Verificando tu pago…'
            : paid
              ? '¡Pago recibido!'
              : failed
                ? 'Pago no completado'
                : unknown
                  ? 'No pudimos identificar el pago'
                  : 'Pago en proceso'}
        </h1>
        <p style={textStyle}>
          {checking ? (
            <>Estamos confirmando el pago con Enzona. Espera un momento…</>
          ) : paid ? (
            <>
              Gracias por tu compra. Hemos recibido tu pago correctamente.<br />
              Te contactaremos por WhatsApp o teléfono para coordinar la entrega.
            </>
          ) : failed ? (
            <>
              El pago fue cancelado o rechazado en Enzona. Si quieres, puedes intentar
              nuevamente desde la tienda.
            </>
          ) : unknown ? (
            <>
              No encontramos los datos de la transacción en el enlace.<br />
              Si ya pagaste, escríbenos por WhatsApp con tu número de pedido y lo verificamos.
            </>
          ) : (
            <>
              Estamos confirmando tu pago con Enzona automáticamente. Si ya pagaste, el pedido se
              marcará como pagado en breve.<br />
              Te contactaremos por WhatsApp o teléfono para coordinar la entrega.
            </>
          )}
        </p>
        <OrderNumber orderId={orderId} />
        {!checking && !paid && canConfirm && (
          <div style={{ marginBottom: '16px' }}>
            <button
              type="button"
              style={{ ...buttonStyle, border: 'none', cursor: verifyBusy ? 'not-allowed' : 'pointer' }}
              onClick={runConfirm}
              disabled={verifyBusy}
            >
              {verifyBusy ? 'Verificando...' : 'Volver a verificar'}
            </button>
          </div>
        )}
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
