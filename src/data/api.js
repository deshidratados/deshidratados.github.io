// ============================================================
// Capa de datos de la API PHP propia.
//
// Se usa cuando REACT_APP_DATA_SOURCE=api. Mantiene las mismas
// formas de datos que Supabase (snake_case) para no tocar la UI.
// ============================================================

const BASE = (process.env.REACT_APP_API_URL || '/api').replace(/\/$/, '');

let csrfToken = null;

export function setCsrfToken(token) {
  csrfToken = token || null;
}

function buildQuery(params) {
  if (!params) return '';
  const pairs = Object.keys(params)
    .filter(k => params[k] !== undefined && params[k] !== null && params[k] !== '')
    .map(k => encodeURIComponent(k) + '=' + encodeURIComponent(params[k]));
  return pairs.length ? '?' + pairs.join('&') : '';
}

async function request(path, { method = 'GET', body, formData } = {}) {
  const headers = {};
  const options = {
    method,
    credentials: 'same-origin',
    headers,
  };

  if (formData) {
    options.body = formData;
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
    options.body = JSON.stringify(body);
  }

  if (csrfToken && method !== 'GET' && method !== 'HEAD') {
    headers['X-CSRF-Token'] = csrfToken;
  }

  let res;
  try {
    res = await fetch(BASE + path, options);
  } catch (e) {
    const err = new Error('No se pudo conectar con el servidor. Revisa tu conexión.');
    err.cause = e;
    throw err;
  }

  const data = await res.json().catch(() => null);
  if (!res.ok) {
    const err = new Error((data && data.error) || `Error ${res.status}`);
    err.status = res.status;
    err.data = data;
    throw err;
  }
  return data;
}

// ---------------- Tienda pública ----------------

export async function getCatalog() {
  return request('/catalog.php');
}

export async function createOrder(payload) {
  const data = await request('/orders.php', { method: 'POST', body: payload });
  return data.order;
}

export async function getOrderStatus(orderId, phone) {
  return request('/order-status.php', {
    method: 'POST',
    body: { order_id: orderId, phone },
  });
}

// ---------------- Pagos ----------------

export async function createEnzonaPayment(orderId, returnUrl, cancelUrl) {
  return request('/payments/enzona-create.php', {
    method: 'POST',
    body: { order_id: orderId, return_url: returnUrl, cancel_url: cancelUrl },
  });
}

export async function confirmEnzonaPayment(transactionUuid, orderId) {
  return request('/payments/enzona-confirm.php', {
    method: 'POST',
    body: { transaction_uuid: transactionUuid, order: orderId },
  });
}

export async function subscribe(email, source = 'footer') {
  return request('/subscribe.php', { method: 'POST', body: { email, source } });
}

export async function getReviewsPublic() {
  const data = await request('/reviews.php');
  return data.reviews;
}

export async function createReview(payload) {
  const data = await request('/reviews.php', { method: 'POST', body: payload });
  return data.review;
}

export async function getPublicSetting(key) {
  const data = await request('/settings.php' + buildQuery({ key }));
  const row = (data.settings || [])[0];
  return row ? row.value : null;
}

// ---------------- Sesión del panel ----------------

export async function getSession() {
  const data = await request('/admin/session.php');
  setCsrfToken(data.csrf);
  return data;
}

export async function login(email, password) {
  const data = await request('/admin/login.php', {
    method: 'POST',
    body: { email, password },
  });
  setCsrfToken(data.csrf);
  return data;
}

export async function logout() {
  try {
    await request('/admin/logout.php', { method: 'POST' });
  } finally {
    setCsrfToken(null);
  }
}

export async function changePassword(currentPassword, newPassword) {
  return request('/admin/password.php', {
    method: 'POST',
    body: { current_password: currentPassword, new_password: newPassword },
  });
}

// ---------------- Productos y variantes ----------------

export async function getProducts() {
  return request('/admin/products.php');
}

export async function getProduct(slug) {
  return request('/admin/products.php' + buildQuery({ slug }));
}

export async function createProduct(payload) {
  const data = await request('/admin/products.php', { method: 'POST', body: payload });
  return data.product;
}

export async function updateProduct(id, payload) {
  const data = await request('/admin/products.php' + buildQuery({ id }), {
    method: 'PATCH',
    body: payload,
  });
  return data.product;
}

export async function deleteProduct(id) {
  return request('/admin/products.php' + buildQuery({ id }), { method: 'DELETE' });
}

export async function saveVariants(productId, variants) {
  const data = await request('/admin/variants.php', {
    method: 'PUT',
    body: { product_id: productId, variants },
  });
  return data.variants;
}

// ---------------- Categorías ----------------

export async function getCategories() {
  const data = await request('/admin/categories.php');
  return data.categories;
}

export async function createCategory(payload) {
  return request('/admin/categories.php', { method: 'POST', body: payload });
}

export async function updateCategory(id, payload) {
  return request('/admin/categories.php' + buildQuery({ id }), { method: 'PATCH', body: payload });
}

export async function deleteCategory(id) {
  return request('/admin/categories.php' + buildQuery({ id }), { method: 'DELETE' });
}

// ---------------- Presentaciones ----------------

export async function getPresentations() {
  const data = await request('/admin/presentations.php');
  return data.presentations;
}

export async function createPresentation(payload) {
  return request('/admin/presentations.php', { method: 'POST', body: payload });
}

export async function updatePresentation(id, payload) {
  return request('/admin/presentations.php' + buildQuery({ id }), { method: 'PATCH', body: payload });
}

export async function deletePresentation(id) {
  return request('/admin/presentations.php' + buildQuery({ id }), { method: 'DELETE' });
}

// ---------------- Pedidos ----------------

export async function getOrders() {
  const data = await request('/admin/orders.php');
  return data.orders;
}

export async function updateOrder(id, payload) {
  return request('/admin/orders.php' + buildQuery({ id }), { method: 'PATCH', body: payload });
}

export async function deleteOrder(id) {
  return request('/admin/orders.php' + buildQuery({ id }), { method: 'DELETE' });
}

// ---------------- Reseñas ----------------

export async function getReviews() {
  const data = await request('/admin/reviews.php');
  return data.reviews;
}

export async function updateReview(id, payload) {
  return request('/admin/reviews.php' + buildQuery({ id }), { method: 'PATCH', body: payload });
}

export async function deleteReview(id) {
  return request('/admin/reviews.php' + buildQuery({ id }), { method: 'DELETE' });
}

// ---------------- Suscriptores ----------------

export async function getSubscribers() {
  const data = await request('/admin/subscribers.php');
  return data.subscribers;
}

export async function getSubscriberCount() {
  const data = await request('/admin/subscribers.php?count=1');
  return data.count;
}

export async function deleteSubscriber(id) {
  return request('/admin/subscribers.php' + buildQuery({ id }), { method: 'DELETE' });
}

export async function clearSubscribers() {
  return request('/admin/subscribers.php?all=1', { method: 'DELETE' });
}

// ---------------- Ajustes, estadísticas e imágenes ----------------

export async function getSettings() {
  const data = await request('/admin/settings.php');
  return data.settings;
}

export async function saveSettings(rows) {
  return request('/admin/settings.php', { method: 'PUT', body: { settings: rows } });
}

export async function getStats(prevStartISO, endISO) {
  return request('/admin/stats.php' + buildQuery({ prev_start: prevStartISO, end: endISO }));
}

// ---------------- Boletín ----------------

export async function getNewsletterHistory() {
  const data = await request('/admin/newsletter.php');
  return data.history;
}

export async function deleteNewsletterHistoryItem(id) {
  return request('/admin/newsletter.php' + buildQuery({ id }), { method: 'DELETE' });
}

export async function clearNewsletterHistory() {
  return request('/admin/newsletter.php?all=1', { method: 'DELETE' });
}

export async function sendNewsletterApi(subject, html) {
  return request('/admin/newsletter.php', { method: 'POST', body: { subject, html } });
}

export async function getDashboard() {
  return request('/admin/dashboard.php');
}

export async function uploadImage(file, slug) {
  const form = new FormData();
  form.append('file', file);
  form.append('slug', slug || 'general');
  return request('/admin/uploads.php', { method: 'POST', formData: form });
}
