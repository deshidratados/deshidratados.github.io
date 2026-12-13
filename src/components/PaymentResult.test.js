import '@testing-library/jest-dom';
import { render, screen, waitFor } from '@testing-library/react';
import PaymentResult from './PaymentResult';
import { confirmEnzonaPayment } from '../data/api';

const mockClearCart = jest.fn();

jest.mock('react-router-dom', () => ({
  useSearchParams: () => [new URLSearchParams('transaction_uuid=tx-1&order=order-1')],
  Link: ({ children, to, ...props }) => <a href={to} {...props}>{children}</a>
}));

jest.mock('../data/supabase', () => ({
  DATA_SOURCE: 'api'
}));

jest.mock('../data/api', () => ({
  confirmEnzonaPayment: jest.fn()
}));

jest.mock('../context/CartContext', () => ({
  useCart: () => ({ clearCart: mockClearCart })
}));

beforeEach(() => {
  jest.clearAllMocks();
});

test('vacía la canasta solo cuando el pago está confirmado', async () => {
  confirmEnzonaPayment.mockResolvedValue({ paid: true, orderId: 'order-1' });

  render(<PaymentResult type="exito" />);

  expect(await screen.findByText('¡Pago recibido!')).toBeInTheDocument();
  await waitFor(() => expect(mockClearCart).toHaveBeenCalledTimes(1));
});

test('no vacía la canasta al cancelar el pago', async () => {
  render(<PaymentResult type="cancelado" />);

  expect(await screen.findByText('Pago cancelado')).toBeInTheDocument();
  expect(mockClearCart).not.toHaveBeenCalled();
});
