import '@testing-library/jest-dom';
import { render, screen, waitFor, fireEvent } from '@testing-library/react';
import Stats from './Stats';

jest.mock('../data/shop', () => ({
  useShop: () => ({
    shop: { name: 'Salud & Vida', currencyBase: 'CUP', rateCUP: '800', rateEUR: '0.92' }
  })
}));

jest.mock('../data/supabase', () => {
  const daysAgo = (n, h = 12) => {
    const d = new Date();
    d.setDate(d.getDate() - n);
    d.setHours(h, 0, 0, 0);
    return d.toISOString();
  };

  const orders = [
    {
      id: 'a', created_at: daysAgo(0), status: 'Nuevo', payment_status: 'pendiente',
      payment_method: 'whatsapp', total: 100, customer_name: 'Ana', phone: '555',
      items: [{ id: 'p1', name: 'Mango', quantity: 2, variant: { label: '250 g', price: 50 } }]
    },
    {
      id: 'b', created_at: daysAgo(1), status: 'Completado', payment_status: 'pagado',
      payment_method: 'enzona', total: 200, customer_name: 'Beto', phone: '556',
      items: [{ id: 'p2', name: 'Piña', quantity: 1, variant: { label: '500 g', price: 200 } }]
    },
    {
      id: 'c', created_at: daysAgo(0), status: 'Cancelado', payment_status: 'pendiente',
      payment_method: 'whatsapp', total: 999, customer_name: 'Caro', phone: '557', items: []
    },
    {
      id: 'd', created_at: daysAgo(40), status: 'Nuevo', payment_status: 'pendiente',
      payment_method: 'transfermovil', total: 300, customer_name: 'Dani', phone: '558', items: []
    },
    {
      id: 'e', created_at: daysAgo(70), status: 'Nuevo', payment_status: 'pendiente',
      payment_method: 'whatsapp', total: 500, customer_name: 'Eva', phone: '559', items: []
    }
  ];

  const builder = (result) => {
    const q = {
      select: () => q,
      gte: () => q,
      lte: () => q,
      order: () => q,
      eq: () => q,
      range: () => q,
      then: (ok, bad) => Promise.resolve(result).then(ok, bad)
    };
    return q;
  };

  return {
    supabase: {
      from: (table) => {
        if (table === 'orders') return builder({ data: orders, error: null });
        if (table === 'products') return builder({ data: [], count: 4, error: null });
        return builder({ data: [], error: null });
      }
    }
  };
});

const clickChip = (label) => fireEvent.click(screen.getByRole('button', { name: label }));

describe('Stats', () => {
  beforeEach(() => {
    global.URL.createObjectURL = jest.fn(() => 'blob:stats');
    global.URL.revokeObjectURL = jest.fn();
    window.print = jest.fn();
  });

  test('calcula los KPI del período y compara con el anterior', async () => {
    render(<Stats />);

    expect((await screen.findAllByText('Ingresos')).length).toBeGreaterThan(0);
    await waitFor(() => expect(screen.queryByText('Cargando estadísticas…')).toBeNull());

    // Ingresos = 100 + 200 (el cancelado no suma), cobrado = 200.
    expect(screen.getByText('$300')).toBeInTheDocument();
    expect(screen.getAllByText('$150').length).toBeGreaterThan(0);
    expect(screen.getAllByText('$200').length).toBeGreaterThan(0);
    expect(screen.getAllByText('3').length).toBeGreaterThan(0); // pedidos (incluye cancelado)

    // Comparación: 300 anterior → 0.0%
    expect(document.querySelector('.adm-stats-delta.flat')).toBeTruthy();

    // Productos y presentaciones
    expect(screen.getByText('Mango')).toBeInTheDocument();
    expect(screen.getByText('Piña')).toBeInTheDocument();
    expect(screen.getByText('250 g')).toBeInTheDocument();
    expect(screen.getByText('500 g')).toBeInTheDocument();

    // Gráfico presente
    expect(document.querySelector('.adm-stats-chart')).toBeTruthy();
  });

  test('cambia de período y exporta CSV sin fallar', async () => {
    render(<Stats />);
    await screen.findAllByText('Ingresos');
    await waitFor(() => expect(screen.queryByText('Cargando estadísticas…')).toBeNull());

    clickChip('Hoy');
    await waitFor(() => expect(screen.queryByText('Cargando estadísticas…')).toBeNull());
    // Hoy: solo el pedido de 100 (el cancelado no suma).
    expect(screen.getAllByText('$100').length).toBeGreaterThan(0);
    expect(screen.getAllByText('2').length).toBeGreaterThan(0);

    fireEvent.click(screen.getByRole('button', { name: 'Exportar CSV' }));
    expect(global.URL.createObjectURL).toHaveBeenCalledTimes(1);

    fireEvent.click(screen.getByRole('button', { name: 'Imprimir / PDF' }));
    expect(window.print).toHaveBeenCalledTimes(1);
  });
});
