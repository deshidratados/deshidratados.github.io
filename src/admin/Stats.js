import { useEffect, useMemo, useState } from 'react';
import { DATA_SOURCE, supabase } from '../data/supabase';
import { getStats } from '../data/api';
import { useShop } from '../data/shop';
import { ORDER_STATUS, STATUS_CLASS, dayKey, fmtDate } from './helpers';

// ============================================================
// Estadísticas de la tienda
//
// Todo se calcula en el navegador a partir de los pedidos del
// período. No hay migración de base de datos ni servicios externos.
//
// Criterios acordados:
//   · Ingresos = pedidos NO cancelados.
//   · Cobrado  = payment_status "pagado" o estado "Completado".
//   · Pedidos  = todos los pedidos del período (incluye cancelados).
//   · Ticket promedio y unidades = solo pedidos no cancelados.
// ============================================================

const CURRENCY = {
  CUP: { symbol: '$', decimals: 0, label: 'CUP' },
  USD: { symbol: 'US$', decimals: 2, label: 'USD' },
  EUR: { symbol: '€', decimals: 2, label: 'EUR' }
};

const PAY_METHOD = {
  whatsapp: { label: 'WhatsApp', icon: '💬' },
  transfermovil: { label: 'Transfermóvil', icon: '📱' },
  enzona: { label: 'Enzona', icon: '💳' },
  qvapay: { label: 'QvaPay', icon: '⚡' }
};

const PRESETS = [
  ['30d', 'Últimos 30 días'],
  ['today', 'Hoy'],
  ['yesterday', 'Ayer'],
  ['7d', 'Últimos 7 días'],
  ['month', 'Este mes'],
  ['lastMonth', 'Mes pasado'],
  ['year', 'Este año'],
  ['custom', 'Rango libre']
];

const MS_DAY = 24 * 60 * 60 * 1000;

const startOfDay = (d) => new Date(d.getFullYear(), d.getMonth(), d.getDate(), 0, 0, 0, 0);
const endOfDay = (d) => new Date(d.getFullYear(), d.getMonth(), d.getDate(), 23, 59, 59, 999);

const addDays = (d, n) => {
  const x = new Date(d);
  x.setDate(x.getDate() + n);
  return x;
};

const dateInputValue = (d) => {
  const mm = String(d.getMonth() + 1).padStart(2, '0');
  const dd = String(d.getDate()).padStart(2, '0');
  return `${d.getFullYear()}-${mm}-${dd}`;
};

const parseDateInput = (value) => {
  if (!value) return null;
  const [y, m, d] = value.split('-').map(Number);
  if (!y || !m || !d) return null;
  const date = new Date(y, m - 1, d);
  return Number.isNaN(date.getTime()) ? null : date;
};

const shortDateYear = (d) => d.toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' });

// Construye el período actual, el anterior (misma duración) y la
// granularidad del gráfico (día / semana / mes).
function buildRange(preset, from, to, now = new Date()) {
  let start;
  let end;

  switch (preset) {
    case 'today':
      start = startOfDay(now);
      end = endOfDay(now);
      break;
    case 'yesterday': {
      const d = addDays(now, -1);
      start = startOfDay(d);
      end = endOfDay(d);
      break;
    }
    case '7d':
      start = startOfDay(addDays(now, -6));
      end = endOfDay(now);
      break;
    case 'month':
      start = startOfDay(new Date(now.getFullYear(), now.getMonth(), 1));
      end = endOfDay(now);
      break;
    case 'lastMonth':
      start = startOfDay(new Date(now.getFullYear(), now.getMonth() - 1, 1));
      end = endOfDay(new Date(now.getFullYear(), now.getMonth(), 0));
      break;
    case 'year':
      start = startOfDay(new Date(now.getFullYear(), 0, 1));
      end = endOfDay(now);
      break;
    case 'custom': {
      const s = parseDateInput(from);
      const e = parseDateInput(to);
      start = startOfDay(s || addDays(now, -29));
      end = endOfDay(e || now);
      if (end < start) end = endOfDay(start);
      break;
    }
    case '30d':
    default:
      start = startOfDay(addDays(now, -29));
      end = endOfDay(now);
      break;
  }

  const days = Math.max(1, Math.round((startOfDay(end) - startOfDay(start)) / MS_DAY) + 1);
  const prevStart = startOfDay(addDays(start, -days));
  const prevEnd = new Date(start.getTime() - 1);
  const presetEntry = PRESETS.find(([id]) => id === preset) || PRESETS[0];
  const rangeLabel = `${shortDateYear(start)} – ${shortDateYear(end)}`;

  return {
    key: `${start.toISOString()}|${end.toISOString()}`,
    start,
    end,
    startISO: start.toISOString(),
    endISO: end.toISOString(),
    prevStart,
    prevEnd,
    prevStartISO: prevStart.toISOString(),
    prevEndISO: prevEnd.toISOString(),
    days,
    granularity: days <= 31 ? 'day' : days <= 120 ? 'week' : 'month',
    label: preset === 'custom' ? rangeLabel : presetEntry[1],
    rangeLabel,
    prevLabel: `${shortDateYear(prevStart)} – ${shortDateYear(prevEnd)}`
  };
}

// Lee una tabla por páginas. Supabase limita las filas por petición
// (1000 por defecto), así que no basta con un .limit() grande.
async function fetchAllRows(table, columns, configure) {
  const pageSize = 1000;
  const maxRows = 20000;
  const rows = [];
  let offset = 0;

  while (offset < maxRows) {
    let query = supabase.from(table).select(columns);
    if (configure) query = configure(query);
    query = query.range(offset, offset + pageSize - 1);

    const { data, error } = await query;
    if (error) throw error;

    const batch = data || [];
    rows.push(...batch);
    if (batch.length < pageSize) break;
    offset += pageSize;
  }

  return rows;
}

async function fetchCatalog() {
  const [all, active, variants] = await Promise.all([
    supabase.from('products').select('*', { count: 'exact', head: true }),
    supabase.from('products').select('*', { count: 'exact', head: true }).eq('active', true),
    supabase.from('variants').select('*', { count: 'exact', head: true })
  ]);

  if (all.error) throw all.error;
  return {
    products: all.count || 0,
    active: active.count || 0,
    variants: variants.count || 0
  };
}

const isCancelled = (o) => o.status === 'Cancelado';
const isCollected = (o) => o.payment_status === 'pagado' || o.status === 'Completado';

const sumTotal = (orders) => orders.reduce((s, o) => s + (Number(o.total) || 0), 0);

const orderItems = (o) => (
  Array.isArray(o.items) ? o.items.filter(it => it && typeof it === 'object') : []
);

const orderUnits = (o) => orderItems(o).reduce((s, it) => s + (Number(it.quantity) || 0), 0);

const sumUnits = (orders) => orders.reduce((s, o) => s + orderUnits(o), 0);

const itemVariant = (it) => (it && it.variant && typeof it.variant === 'object' ? it.variant : null);
const itemVariantLabel = (it) => {
  const v = it && it.variant;
  if (v && typeof v === 'object') return v.label || '';
  return typeof v === 'string' ? v : '';
};
const itemPrice = (it) => {
  const v = itemVariant(it);
  if (!v || v.price === undefined || v.price === null || v.price === '') return NaN;
  const n = Number(v.price);
  return Number.isFinite(n) ? n : NaN;
};

const pctChange = (current, previous) => {
  if (!previous) return current ? null : 0;
  return ((current - previous) / previous) * 100;
};

const pctLabel = (value) => {
  if (value === null) return 'nuevo';
  if (!Number.isFinite(value)) return '—';
  if (Math.abs(value) < 0.05) return '0.0%';
  return `${value > 0 ? '+' : ''}${value.toFixed(1)}%`;
};

const compactNumber = (n) => {
  const abs = Math.abs(n);
  if (abs >= 1000000) return `${(n / 1000000).toFixed(1)}M`;
  if (abs >= 1000) return `${(n / 1000).toFixed(1)}k`;
  return String(Math.round(n));
};

function Delta({ value, goodWhenUp = true }) {
  if (value === null) return <span className="adm-stats-delta new">nuevo</span>;
  if (!Number.isFinite(value)) return null;

  const up = value > 0;
  const flat = Math.abs(value) < 0.05;
  const good = flat ? true : goodWhenUp ? up : !up;

  return (
    <span className={`adm-stats-delta ${flat ? 'flat' : good ? 'up' : 'down'}`}>
      {flat ? '=' : up ? '▲' : '▼'} {Math.abs(value).toFixed(1)}%
    </span>
  );
}

function Kpi({ label, value, hint, delta, goodWhenUp = true }) {
  return (
    <div className="adm-stat adm-stats-kpi">
      <b>{value}</b>
      <span>{label}</span>
      <div className="adm-stats-kpi-foot">
        <Delta value={delta} goodWhenUp={goodWhenUp} />
        {hint && <span className="adm-stats-kpi-hint">{hint}</span>}
      </div>
    </div>
  );
}

function bucketKey(date, granularity) {
  const d = new Date(date);
  if (granularity === 'month') {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
  }
  if (granularity === 'week') {
    const x = new Date(d.getFullYear(), d.getMonth(), d.getDate());
    const day = (x.getDay() + 6) % 7; // lunes = 0
    x.setDate(x.getDate() - day);
    return dayKey(x);
  }
  return dayKey(d);
}

function bucketLabel(key, granularity) {
  if (granularity === 'month') {
    const [y, m] = key.split('-').map(Number);
    return new Date(y, m - 1, 1).toLocaleDateString('es-MX', { month: 'short', year: '2-digit' });
  }
  const [y, m, d] = key.split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString('es-MX', { day: '2-digit', month: 'short' });
}

function buildBuckets(orders, range) {
  const keys = [];

  if (range.granularity === 'month') {
    const d = new Date(range.start.getFullYear(), range.start.getMonth(), 1);
    const end = new Date(range.end.getFullYear(), range.end.getMonth(), 1);
    while (d <= end) {
      keys.push(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`);
      d.setMonth(d.getMonth() + 1);
    }
  } else if (range.granularity === 'week') {
    const d = new Date(range.start);
    const end = new Date(range.end);
    const seen = new Set();
    while (d <= end) {
      const key = bucketKey(d, 'week');
      if (!seen.has(key)) {
        seen.add(key);
        keys.push(key);
      }
      d.setDate(d.getDate() + 1);
    }
  } else {
    const d = new Date(range.start);
    const end = new Date(range.end);
    while (d <= end) {
      keys.push(dayKey(d));
      d.setDate(d.getDate() + 1);
    }
  }

  const map = {};
  keys.forEach(key => {
    map[key] = {
      key,
      label: bucketLabel(key, range.granularity),
      revenue: 0,
      orders: 0,
      units: 0
    };
  });

  orders.forEach(o => {
    const key = bucketKey(new Date(o.created_at), range.granularity);
    const row = map[key];
    if (!row) return;
    row.orders += 1;
    if (!isCancelled(o)) {
      row.revenue += Number(o.total) || 0;
      row.units += orderUnits(o);
    }
  });

  return keys.map(key => map[key]);
}

export default function Stats() {
  const { shop } = useShop();
  const [preset, setPreset] = useState('30d');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [refreshKey, setRefreshKey] = useState(0);
  const [now, setNow] = useState(() => new Date());
  const [chartMetric, setChartMetric] = useState('revenue');
  const [displayCurrency, setDisplayCurrency] = useState('CUP');
  const [data, setData] = useState({
    orders: [],
    reviews: [],
    subscribers: [],
    catalog: null,
    key: null
  });
  const [loading, setLoading] = useState(true);
  const [err, setErr] = useState('');
  const [loadedAt, setLoadedAt] = useState(null);

  const range = useMemo(
    () => buildRange(preset, from, to, now),
    [preset, from, to, now]
  );

  const loaded = data.key === range.key;
  const startMs = range.start.getTime();
  const endMs = range.end.getTime();
  const prevStartMs = range.prevStart.getTime();

  useEffect(() => {
    let alive = true;
    setLoading(true);
    setErr('');

    const run = async () => {
      // API propia: el servidor devuelve de una vez pedidos del rango,
      // reseñas, suscriptores y conteos del catálogo.
      if (DATA_SOURCE === 'api') {
        const res = await getStats(range.prevStartISO, range.endISO);
        if (!alive) return;
        setData({
          orders: res.orders || [],
          reviews: res.reviews || [],
          subscribers: res.subscribers || [],
          catalog: res.catalog || null,
          key: range.key
        });
        setLoadedAt(new Date());
        return;
      }

      const [ordersRes, reviewsRes, subscribersRes, catalogRes] = await Promise.allSettled([
        fetchAllRows(
          'orders',
          'id, created_at, status, status_updated_at, payment_status, payment_method, total, items, customer_name, phone, paid_at',
          q => q
            .gte('created_at', range.prevStartISO)
            .lte('created_at', range.endISO)
            .order('created_at', { ascending: false })
            .order('id', { ascending: false })
        ),
        fetchAllRows(
          'reviews',
          'id, rating, status, created_at',
          q => q.order('created_at', { ascending: false }).order('id', { ascending: false })
        ),
        fetchAllRows(
          'subscribers',
          'id, created_at',
          q => q.order('created_at', { ascending: false }).order('id', { ascending: false })
        ),
        fetchCatalog()
      ]);

      if (!alive) return;
      if (ordersRes.status === 'rejected') throw ordersRes.reason;

      setData({
        orders: ordersRes.value,
        reviews: reviewsRes.status === 'fulfilled' ? reviewsRes.value : [],
        subscribers: subscribersRes.status === 'fulfilled' ? subscribersRes.value : [],
        catalog: catalogRes.status === 'fulfilled' ? catalogRes.value : null,
        key: range.key
      });
      setLoadedAt(new Date());
    };

    run()
      .catch(e => {
        if (alive) setErr(e && e.message ? e.message : 'No se pudieron cargar las estadísticas.');
      })
      .finally(() => {
        if (alive) setLoading(false);
      });

    return () => { alive = false; };
  }, [range.key, range.prevStartISO, range.endISO, refreshKey]);

  const currentOrders = useMemo(() => {
    if (!loaded) return [];
    return data.orders.filter(o => {
      const t = new Date(o.created_at).getTime();
      return t >= startMs && t <= endMs;
    });
  }, [data.orders, loaded, startMs, endMs]);

  const previousOrders = useMemo(() => {
    if (!loaded) return [];
    return data.orders.filter(o => {
      const t = new Date(o.created_at).getTime();
      return t >= prevStartMs && t < startMs;
    });
  }, [data.orders, loaded, prevStartMs, startMs]);

  const metrics = useMemo(() => {
    const valid = currentOrders.filter(o => !isCancelled(o));
    const prevValid = previousOrders.filter(o => !isCancelled(o));
    const collected = currentOrders.filter(isCollected);
    const prevCollected = previousOrders.filter(isCollected);
    const revenue = sumTotal(valid);
    const prevRevenue = sumTotal(prevValid);

    return {
      revenue,
      prevRevenue,
      orders: currentOrders.length,
      prevOrders: previousOrders.length,
      ticket: valid.length ? revenue / valid.length : 0,
      prevTicket: prevValid.length ? prevRevenue / prevValid.length : 0,
      units: sumUnits(valid),
      prevUnits: sumUnits(prevValid),
      collectedRevenue: sumTotal(collected),
      prevCollectedRevenue: sumTotal(prevCollected),
      collectedCount: collected.length,
      prevCollectedCount: prevCollected.length,
      cancelled: currentOrders.filter(isCancelled).length,
      prevCancelled: previousOrders.filter(isCancelled).length
    };
  }, [currentOrders, previousOrders]);

  const buckets = useMemo(
    () => buildBuckets(currentOrders, range),
    [currentOrders, range]
  );

  const topProducts = useMemo(() => {
    const map = new Map();
    let missingPrice = 0;

    currentOrders.filter(o => !isCancelled(o)).forEach(o => {
      const items = orderItems(o);
      items.forEach(it => {
        const qty = Number(it.quantity) || 0;
        const price = itemPrice(it);
        const revenue = Number.isFinite(price) ? qty * price : 0;
        if (!Number.isFinite(price)) missingPrice += 1;

        const key = it.id || it.name || 'sin-producto';
        const row = map.get(key) || {
          key,
          name: it.name || 'Producto sin nombre',
          units: 0,
          revenue: 0
        };
        row.units += qty;
        row.revenue += revenue;
        map.set(key, row);
      });
    });

    const list = [...map.values()].sort((a, b) => b.revenue - a.revenue || b.units - a.units);
    const totalRevenue = list.reduce((s, r) => s + r.revenue, 0);

    return {
      list: list.slice(0, 10),
      totalRevenue,
      missingPrice,
      totalProducts: list.length
    };
  }, [currentOrders]);

  const topPresentations = useMemo(() => {
    const map = new Map();

    currentOrders.filter(o => !isCancelled(o)).forEach(o => {
      const items = orderItems(o);
      items.forEach(it => {
        const label = itemVariantLabel(it) || 'Sin presentación';
        const qty = Number(it.quantity) || 0;
        const price = itemPrice(it);
        const revenue = Number.isFinite(price) ? qty * price : 0;
        const row = map.get(label) || { label, units: 0, revenue: 0 };
        row.units += qty;
        row.revenue += revenue;
        map.set(label, row);
      });
    });

    return [...map.values()]
      .sort((a, b) => b.units - a.units || b.revenue - a.revenue)
      .slice(0, 6);
  }, [currentOrders]);

  const paymentRows = useMemo(() => {
    const map = new Map();

    currentOrders.forEach(o => {
      const key = o.payment_method || 'sin-metodo';
      const row = map.get(key) || { key, count: 0, revenue: 0 };
      row.count += 1;
      if (!isCancelled(o)) row.revenue += Number(o.total) || 0;
      map.set(key, row);
    });

    return [...map.values()].sort((a, b) => b.count - a.count);
  }, [currentOrders]);

  const statusRows = useMemo(
    () => ORDER_STATUS.map(status => ({
      status,
      count: currentOrders.filter(o => o.status === status).length
    })),
    [currentOrders]
  );

  const reviewStats = useMemo(() => {
    const reviews = loaded ? data.reviews : [];
    const total = reviews.length;
    const avg = total ? reviews.reduce((s, r) => s + (Number(r.rating) || 0), 0) / total : 0;
    const pending = reviews.filter(r => r.status === 'pending').length;
    const inRange = reviews.filter(r => {
      const t = new Date(r.created_at).getTime();
      return t >= startMs && t <= endMs;
    }).length;

    return { total, avg, pending, inRange };
  }, [data.reviews, loaded, startMs, endMs]);

  const subscriberStats = useMemo(() => {
    const subscribers = loaded ? data.subscribers : [];
    const inRange = subscribers.filter(r => {
      const t = new Date(r.created_at).getTime();
      return t >= startMs && t <= endMs;
    }).length;

    return { total: subscribers.length, inRange };
  }, [data.subscribers, loaded, startMs, endMs]);

  const catalog = loaded ? data.catalog : null;

  const base = (shop.currencyBase || 'CUP').toUpperCase();
  const rateCUP = Number(shop.rateCUP) || 0;
  const rateEUR = Number(shop.rateEUR) || 0;
  const meta = CURRENCY[displayCurrency] || CURRENCY.CUP;

  const convertAmount = (amount) => {
    const value = Number(amount) || 0;
    if (displayCurrency === base) return value;

    const toUsd = base === 'USD'
      ? value
      : base === 'CUP'
        ? (rateCUP ? value / rateCUP : value)
        : base === 'EUR'
          ? (rateEUR ? value / rateEUR : value)
          : value;

    if (displayCurrency === 'USD') return toUsd;
    if (displayCurrency === 'CUP') return rateCUP ? toUsd * rateCUP : toUsd;
    if (displayCurrency === 'EUR') return rateEUR ? toUsd * rateEUR : toUsd;
    return toUsd;
  };

  const fmtMoney = (amount) => {
    const n = new Intl.NumberFormat('es-MX', {
      minimumFractionDigits: meta.decimals,
      maximumFractionDigits: meta.decimals
    }).format(convertAmount(amount));
    return `${meta.symbol}${n}`;
  };

  const fmtAxis = (amount) => (
    chartMetric === 'revenue'
      ? `${meta.symbol}${compactNumber(convertAmount(amount))}`
      : String(Math.round(amount))
  );

  const chartValues = buckets.map(b => (chartMetric === 'revenue' ? b.revenue : b.orders));
  const chartMax = Math.max(1, ...chartValues);
  const chartTotal = chartValues.reduce((s, v) => s + v, 0);
  const chartLabelEvery = Math.max(1, Math.ceil(buckets.length / 8));

  const maxPaymentCount = Math.max(1, ...paymentRows.map(r => r.count));
  const maxStatusCount = Math.max(1, ...statusRows.map(r => r.count));
  const maxPresentationUnits = Math.max(1, ...topPresentations.map(p => p.units));

  const exportCsv = () => {
    if (!loaded) return;

    const esc = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const line = (...cols) => cols.map(esc).join(',');
    const csvAmount = (amount) => {
      const factor = Math.pow(10, meta.decimals);
      return Math.round(convertAmount(amount) * factor) / factor;
    };

    const rows = [];
    rows.push(line('Estadísticas', shop.name || 'Salud & Vida'));
    rows.push(line('Generado', fmtDate(new Date().toISOString())));
    rows.push(line('Período', range.rangeLabel));
    rows.push(line('Comparación', range.prevLabel));
    rows.push(line('Moneda', displayCurrency));
    rows.push('');
    rows.push(line('Métrica', 'Actual', 'Anterior', 'Variación'));
    rows.push(line('Ingresos', csvAmount(metrics.revenue), csvAmount(metrics.prevRevenue), pctLabel(pctChange(metrics.revenue, metrics.prevRevenue))));
    rows.push(line('Pedidos', metrics.orders, metrics.prevOrders, pctLabel(pctChange(metrics.orders, metrics.prevOrders))));
    rows.push(line('Ticket promedio', csvAmount(metrics.ticket), csvAmount(metrics.prevTicket), pctLabel(pctChange(metrics.ticket, metrics.prevTicket))));
    rows.push(line('Unidades', metrics.units, metrics.prevUnits, pctLabel(pctChange(metrics.units, metrics.prevUnits))));
    rows.push(line('Cobrado', csvAmount(metrics.collectedRevenue), csvAmount(metrics.prevCollectedRevenue), pctLabel(pctChange(metrics.collectedRevenue, metrics.prevCollectedRevenue))));
    rows.push(line('Pedidos cobrados', metrics.collectedCount, metrics.prevCollectedCount, pctLabel(pctChange(metrics.collectedCount, metrics.prevCollectedCount))));
    rows.push(line('Cancelados', metrics.cancelled, metrics.prevCancelled, pctLabel(pctChange(metrics.cancelled, metrics.prevCancelled))));
    rows.push('');
    rows.push(line('Top productos', 'Unidades', `Ingresos (${displayCurrency})`, '% del total'));
    topProducts.list.forEach(p => {
      const share = topProducts.totalRevenue ? (p.revenue / topProducts.totalRevenue) * 100 : 0;
      rows.push(line(p.name, p.units, csvAmount(p.revenue), `${share.toFixed(1)}%`));
    });
    rows.push('');
    rows.push(line('Presentaciones', 'Unidades', `Ingresos (${displayCurrency})`));
    topPresentations.forEach(p => rows.push(line(p.label, p.units, csvAmount(p.revenue))));
    rows.push('');
    rows.push(line('Métodos de pago', 'Pedidos', `Ingresos (${displayCurrency})`));
    paymentRows.forEach(r => rows.push(line((PAY_METHOD[r.key] || {}).label || r.key, r.count, csvAmount(r.revenue))));
    rows.push('');
    rows.push(line('Estados', 'Pedidos'));
    statusRows.forEach(r => rows.push(line(r.status, r.count)));
    rows.push('');
    rows.push(line('Reseñas', 'Valor'));
    rows.push(line('Total', reviewStats.total));
    rows.push(line('Promedio', reviewStats.avg.toFixed(1)));
    rows.push(line('Pendientes', reviewStats.pending));
    rows.push(line('Nuevas en el período', reviewStats.inRange));
    rows.push(line('Suscriptores', subscriberStats.total));
    rows.push(line('Suscriptores nuevos', subscriberStats.inRange));
    rows.push(line('Productos activos', catalog ? catalog.active : ''));
    rows.push(line('Productos totales', catalog ? catalog.products : ''));
    rows.push(line('Variantes', catalog ? catalog.variants : ''));
    rows.push('');
    rows.push(line('Pedidos del período'));
    rows.push(line('Fecha', 'Cliente', 'Teléfono', 'Estado', 'Estado de pago', 'Método', `Total (${displayCurrency})`, 'Unidades', 'Productos'));
    currentOrders.forEach(o => {
      const items = orderItems(o);
      rows.push(line(
        fmtDate(o.created_at),
        o.customer_name || '',
        o.phone || '',
        o.status || '',
        o.payment_status || '',
        (PAY_METHOD[o.payment_method] || {}).label || o.payment_method || '',
        csvAmount(o.total),
        orderUnits(o),
        items.map(it => `${Number(it.quantity) || 0}× ${it.name || 'Producto'}${itemVariantLabel(it) ? ` (${itemVariantLabel(it)})` : ''}`).join(' | ')
      ));
    });

    const blob = new Blob(['\uFEFF' + rows.join('\n')], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `estadisticas-${dateInputValue(range.end)}.csv`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  };

  const choosePreset = (id) => {
    setPreset(id);
    if (id === 'custom' && (!from || !to)) {
      setFrom(dateInputValue(range.start));
      setTo(dateInputValue(range.end));
    }
  };

  return (
    <section className="adm-stats">
      <header className="adm-head">
        <div>
          <h2>Estadísticas</h2>
          <p>Ventas y actividad de la tienda · {range.rangeLabel}</p>
        </div>
        <div className="adm-head-actions adm-stats-actions">
          <label className="adm-stats-currency">
            Moneda
            <select
              value={displayCurrency}
              onChange={e => setDisplayCurrency(e.target.value)}
              aria-label="Moneda de las estadísticas"
            >
              {Object.keys(CURRENCY).map(code => <option key={code} value={code}>{code}</option>)}
            </select>
          </label>
          <button className="adm-btn ghost" onClick={() => { setNow(new Date()); setRefreshKey(k => k + 1); }} disabled={loading}>Actualizar</button>
          <button className="adm-btn ghost" onClick={exportCsv} disabled={!loaded}>Exportar CSV</button>
          <button className="adm-btn ghost" onClick={() => window.print()} disabled={!loaded}>Imprimir / PDF</button>
        </div>
      </header>

      {err && <p className="adm-err">{err}</p>}

      <div className="adm-filters adm-stats-filters">
        {PRESETS.map(([id, label]) => (
          <button
            key={id}
            className={'adm-chip' + (preset === id ? ' on' : '')}
            onClick={() => choosePreset(id)}
          >
            {label}
          </button>
        ))}
      </div>

      {preset === 'custom' && (
        <div className="adm-filters adm-date-row">
          <label className="adm-date-label">
            desde
            <input
              className="adm-date-input"
              type="date"
              value={from}
              max={to || undefined}
              onChange={e => { setFrom(e.target.value); setPreset('custom'); }}
              aria-label="Fecha inicial"
            />
          </label>
          <label className="adm-date-label">
            hasta
            <input
              className="adm-date-input"
              type="date"
              value={to}
              min={from || undefined}
              onChange={e => { setTo(e.target.value); setPreset('custom'); }}
              aria-label="Fecha final"
            />
          </label>
        </div>
      )}

      <div className="adm-stats-compare">
        <span>Comparado con <b>{range.prevLabel}</b></span>
        <span className="adm-muted small">
          {loading ? 'Actualizando…' : loadedAt ? `Actualizado ${fmtDate(loadedAt.toISOString())}` : ''}
        </span>
      </div>

      {!loaded && !err && <p className="adm-muted">Cargando estadísticas…</p>}

      {loaded && (
        <>
          {currentOrders.length === 0 && (
            <p className="adm-muted">No hay pedidos en este período. Las tarjetas muestran cero.</p>
          )}

          <div className="adm-cards adm-stats-kpis">
            <Kpi
              label="Ingresos"
              value={fmtMoney(metrics.revenue)}
              hint={displayCurrency === base ? `${base} · no cancelados` : `Convertido desde ${base}`}
              delta={pctChange(metrics.revenue, metrics.prevRevenue)}
            />
            <Kpi
              label="Pedidos"
              value={metrics.orders}
              hint="incluye cancelados"
              delta={pctChange(metrics.orders, metrics.prevOrders)}
            />
            <Kpi
              label="Ticket promedio"
              value={fmtMoney(metrics.ticket)}
              hint="no cancelados"
              delta={pctChange(metrics.ticket, metrics.prevTicket)}
            />
            <Kpi
              label="Unidades"
              value={metrics.units}
              hint="no cancelados"
              delta={pctChange(metrics.units, metrics.prevUnits)}
            />
            <Kpi
              label="Cobrado"
              value={fmtMoney(metrics.collectedRevenue)}
              hint={`${metrics.collectedCount} pedidos pagados/completados`}
              delta={pctChange(metrics.collectedRevenue, metrics.prevCollectedRevenue)}
            />
            <Kpi
              label="Cancelados"
              value={metrics.cancelled}
              hint="pedidos"
              delta={pctChange(metrics.cancelled, metrics.prevCancelled)}
              goodWhenUp={false}
            />
          </div>

          <div className="adm-card adm-stats-chart-card">
            <div className="adm-stats-card-head">
              <div>
                <h3>Evolución de {chartMetric === 'revenue' ? 'ingresos' : 'pedidos'}</h3>
                <p className="adm-muted small">
                  Agrupado por {range.granularity === 'day' ? 'día' : range.granularity === 'week' ? 'semana' : 'mes'} · {range.rangeLabel}
                </p>
              </div>
              <div className="adm-stats-toggle">
                <button className={'adm-chip' + (chartMetric === 'revenue' ? ' on' : '')} onClick={() => setChartMetric('revenue')}>Ingresos</button>
                <button className={'adm-chip' + (chartMetric === 'orders' ? ' on' : '')} onClick={() => setChartMetric('orders')}>Pedidos</button>
              </div>
            </div>

            {chartTotal === 0 ? (
              <p className="adm-muted">No hay {chartMetric === 'revenue' ? 'ingresos' : 'pedidos'} en este período.</p>
            ) : (
              <div className="adm-stats-chart-wrap">
                <svg className="adm-stats-chart" viewBox="0 0 760 240" role="img" aria-label={`Evolución de ${chartMetric === 'revenue' ? 'ingresos' : 'pedidos'}`}>
                  {[0, chartMax / 2, chartMax].map((value, i) => {
                    const y = 18 + 186 - (value / chartMax) * 186;
                    return (
                      <g key={i}>
                        <line className="adm-stats-gridline" x1="56" x2="746" y1={y} y2={y} />
                        <text className="adm-stats-axis" x="48" y={y + 4} textAnchor="end">{fmtAxis(value)}</text>
                      </g>
                    );
                  })}
                  {buckets.map((b, i) => {
                    const value = chartMetric === 'revenue' ? b.revenue : b.orders;
                    const h = (value / chartMax) * 186;
                    const slot = 690 / Math.max(buckets.length, 1);
                    const barW = Math.max(3, Math.min(34, slot * 0.62));
                    const x = 56 + i * slot + (slot - barW) / 2;
                    const y = 18 + 186 - h;
                    return (
                      <g key={b.key}>
                        <rect
                          className={'adm-stats-bar' + (chartMetric === 'orders' ? ' orders' : '')}
                          x={x}
                          y={y}
                          width={barW}
                          height={Math.max(0, h)}
                          rx="3"
                        >
                          <title>{`${b.label}: ${chartMetric === 'revenue' ? fmtMoney(b.revenue) : `${b.orders} pedidos`}`}</title>
                        </rect>
                        {i % chartLabelEvery === 0 && (
                          <text className="adm-stats-axis" x={56 + i * slot + slot / 2} y="228" textAnchor="middle">{b.label}</text>
                        )}
                      </g>
                    );
                  })}
                </svg>
              </div>
            )}
          </div>

          <div className="adm-stats-grid">
            <div className="adm-card">
              <div className="adm-stats-card-head">
                <div>
                  <h3>Productos más vendidos</h3>
                  <p className="adm-muted small">
                    {topProducts.totalProducts} producto{topProducts.totalProducts !== 1 ? 's' : ''} con ventas · top 10
                  </p>
                </div>
              </div>
              {topProducts.list.length === 0 ? (
                <p className="adm-muted">Aún no hay ventas de productos en este período.</p>
              ) : (
                <div className="adm-table-wrap">
                  <table className="adm-table adm-stats-table">
                    <thead>
                      <tr>
                        <th>Producto</th>
                        <th>Unidades</th>
                        <th>Ingresos</th>
                        <th>%</th>
                      </tr>
                    </thead>
                    <tbody>
                      {topProducts.list.map(p => {
                        const share = topProducts.totalRevenue ? (p.revenue / topProducts.totalRevenue) * 100 : 0;
                        return (
                          <tr key={p.key}>
                            <td>{p.name}</td>
                            <td>{p.units}</td>
                            <td>{fmtMoney(p.revenue)}</td>
                            <td>{share.toFixed(1)}%</td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              )}
              {topProducts.missingPrice > 0 && (
                <p className="adm-stats-note">
                  ⚠ {topProducts.missingPrice} línea(s) de pedido antiguas no guardan el precio; sus ingresos por producto aparecen en 0.
                </p>
              )}
            </div>

            <div className="adm-card">
              <div className="adm-stats-card-head">
                <div>
                  <h3>Presentaciones</h3>
                  <p className="adm-muted small">Top 6 por unidades</p>
                </div>
              </div>
              {topPresentations.length === 0 ? (
                <p className="adm-muted">Aún no hay datos de presentaciones.</p>
              ) : (
                <ul className="adm-stats-rank">
                  {topPresentations.map(p => (
                    <li key={p.label}>
                      <div className="adm-stats-rank-head">
                        <span>{p.label}</span>
                        <b>{p.units} u.</b>
                      </div>
                      <div className="adm-stats-meter">
                        <span style={{ width: `${(p.units / maxPresentationUnits) * 100}%` }} />
                      </div>
                      <span className="adm-muted small">{fmtMoney(p.revenue)}</span>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </div>

          <div className="adm-stats-grid">
            <div className="adm-card">
              <h3>Métodos de pago</h3>
              {paymentRows.length === 0 ? (
                <p className="adm-muted">Aún no hay pedidos en este período.</p>
              ) : (
                <ul className="adm-stats-rank">
                  {paymentRows.map(r => {
                    const pm = PAY_METHOD[r.key] || { label: r.key, icon: '•' };
                    return (
                      <li key={r.key}>
                        <div className="adm-stats-rank-head">
                          <span>{pm.icon} {pm.label}</span>
                          <b>{r.count}</b>
                        </div>
                        <div className="adm-stats-meter">
                          <span style={{ width: `${(r.count / maxPaymentCount) * 100}%` }} />
                        </div>
                        <span className="adm-muted small">{fmtMoney(r.revenue)}</span>
                      </li>
                    );
                  })}
                </ul>
              )}
            </div>

            <div className="adm-card">
              <h3>Pedidos por estado</h3>
              <ul className="adm-stats-rank">
                {statusRows.map(r => (
                  <li key={r.status}>
                    <div className="adm-stats-rank-head">
                      <span className={'adm-badge ' + STATUS_CLASS(r.status)}>{r.status}</span>
                      <b>{r.count}</b>
                    </div>
                    <div className="adm-stats-meter">
                      <span style={{ width: `${(r.count / maxStatusCount) * 100}%` }} />
                    </div>
                  </li>
                ))}
              </ul>
            </div>
          </div>

          <div className="adm-cards adm-stats-secondary">
            <div className="adm-stat">
              <b>{reviewStats.total ? reviewStats.avg.toFixed(1) : '—'}</b>
              <span>Promedio de reseñas</span>
              <div className="adm-stats-kpi-foot">
                <span className="adm-stats-kpi-hint">{reviewStats.total} reseña(s) · {reviewStats.pending} pendiente(s)</span>
              </div>
            </div>
            <div className="adm-stat">
              <b>{reviewStats.inRange}</b>
              <span>Reseñas nuevas</span>
              <div className="adm-stats-kpi-foot">
                <span className="adm-stats-kpi-hint">en el período</span>
              </div>
            </div>
            <div className="adm-stat">
              <b>{subscriberStats.total}</b>
              <span>Suscriptores</span>
              <div className="adm-stats-kpi-foot">
                <span className="adm-stats-kpi-hint">+{subscriberStats.inRange} en el período</span>
              </div>
            </div>
            <div className="adm-stat">
              <b>{catalog ? catalog.active : '—'}</b>
              <span>Productos activos</span>
              <div className="adm-stats-kpi-foot">
                <span className="adm-stats-kpi-hint">
                  {catalog ? `${catalog.products} en total · ${catalog.variants} variantes` : 'Sin datos'}
                </span>
              </div>
            </div>
          </div>

          {displayCurrency !== 'CUP' && (
            <p className="adm-stats-note">
              Importes convertidos desde {base} con las tasas manuales de Configuración. La tienda guarda los pedidos en {base}.
            </p>
          )}
          <p className="adm-stats-note">
            Los pedidos cancelados no suman a ingresos ni unidades. «Cobrado» incluye pedidos con pago marcado como pagado o estado Completado.
          </p>
        </>
      )}
    </section>
  );
}



