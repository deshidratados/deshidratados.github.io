import '@testing-library/jest-dom';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import CheckoutForm from './CheckoutForm';
import { submitOrder } from '../data/shop';
import { createEnzonaPayment } from '../data/api';

jest.mock('../data/shop', () => ({
  useShop: () => ({ shop: { name: 'Salud & Vida', whatsapp: '5355555555' } }),
  submitOrder: jest.fn()
}));

jest.mock('../data/currency', () => ({
  useCurrency: () => ({ fmt: n => `${n} CUP` })
}));

jest.mock('../data/supabase', () => ({
  DATA_SOURCE: 'api'
}));

jest.mock('../data/api', () => ({
  createEnzonaPayment: jest.fn()
}));

const items = [{
  id: 'p1',
  name: 'Mango',
  variant: { id: 'v1', label: '50 g', price: 10 },
  quantity: 2
}];

function setup() {
  const onPlaced = jest.fn();
  const onClose = jest.fn();
  const view = render(
    <CheckoutForm
      items={items}
      total={20}
      onPlaced={onPlaced}
      onClose={onClose}
      isOpen
    />
  );
  fireEvent.change(screen.getByLabelText('Tu nombre'), { target: { value: 'Ana' } });
  fireEvent.change(screen.getByLabelText('País'), { target: { value: 'CU' } });
  fireEvent.change(screen.getByLabelText('Tu teléfono'), { target: { value: '51234567' } });
  return { ...view, onPlaced, onClose };
}

beforeEach(() => {
  jest.clearAllMocks();
});

// jsdom no implementa la navegación real; interceptamos location para poder
// comprobar la redirección a Enzona sin errores en la salida de las pruebas.
const originalLocation = window.location;
beforeAll(() => {
  Object.defineProperty(window, 'location', {
    configurable: true,
    writable: true,
    value: { origin: 'http://localhost', pathname: '/', href: '' }
  });
});
afterAll(() => {
  Object.defineProperty(window, 'location', {
    configurable: true,
    writable: true,
    value: originalLocation
  });
});

test('vuelve a mostrar los métodos de pago tras cerrar y abrir la canasta', async () => {
  submitOrder.mockResolvedValue({ ok: true, data: { id: 'o1' } });
  const { rerender, onPlaced, onClose } = setup();

  fireEvent.click(screen.getByRole('radio', { name: /Transfermóvil/i }));
  fireEvent.click(screen.getByRole('button', { name: /Confirmar pedido con Transfermóvil/i }));

  expect(await screen.findByText(/¡Pedido registrado!/)).toBeInTheDocument();
  expect(onPlaced).toHaveBeenCalledTimes(1);

  // Cerrar la canasta debe limpiar el resultado del pedido anterior.
  rerender(
    <CheckoutForm items={[]} total={0} onPlaced={onPlaced} onClose={onClose} isOpen={false} />
  );
  await waitFor(() =>
    expect(screen.queryByText(/¡Pedido registrado!/)).not.toBeInTheDocument()
  );

  // Al volver a abrirla, el formulario y los métodos de pago deben reaparecer.
  rerender(
    <CheckoutForm items={items} total={20} onPlaced={onPlaced} onClose={onClose} isOpen />
  );
  expect(screen.getByText('Método de pago')).toBeInTheDocument();
  expect(screen.getByRole('button', { name: /Confirmar pedido con Transfermóvil/i })).toBeInTheDocument();
});

test('si falla Enzona no vacía la canasta y deja reintentar', async () => {
  submitOrder.mockResolvedValue({ ok: true, data: { id: 'o2' } });
  createEnzonaPayment.mockRejectedValue(new Error('Enzona no disponible'));
  const { onPlaced } = setup();

  fireEvent.click(screen.getByRole('radio', { name: /Pagar con Enzona/i }));
  fireEvent.click(screen.getByRole('button', { name: /Pagar con Enzona/i }));

  expect(await screen.findByText('Enzona no disponible')).toBeInTheDocument();
  expect(onPlaced).not.toHaveBeenCalled();
  expect(screen.getByText('Método de pago')).toBeInTheDocument();
  expect(screen.getByRole('button', { name: /Pagar con Enzona/i })).toBeInTheDocument();
});

test('el retorno de Enzona incluye el pedido para poder confirmarlo', async () => {
  submitOrder.mockResolvedValue({ ok: true, data: { id: 'o3' } });
  createEnzonaPayment.mockResolvedValue({ paymentUrl: 'https://pay.example/x' });
  setup();

  fireEvent.click(screen.getByRole('radio', { name: /Pagar con Enzona/i }));
  fireEvent.click(screen.getByRole('button', { name: /Pagar con Enzona/i }));

  await waitFor(() => expect(createEnzonaPayment).toHaveBeenCalledTimes(1));
  const [orderId, returnUrl, cancelUrl] = createEnzonaPayment.mock.calls[0];
  expect(orderId).toBe('o3');
  expect(returnUrl).toContain('/#/pago/exito?order=o3');
  expect(cancelUrl).toContain('/#/pago/cancelado?order=o3');
});
