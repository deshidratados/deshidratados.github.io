# Solaria · Deshidratados

Tienda en línea de frutas y verduras deshidratadas. El frontend es **React
(Create React App)**; la producción usa **PHP 7.3 + MariaDB 10.3** en el
hosting compartido de ETECSA. El código conserva un **modo Supabase** de
respaldo para desarrollo.

- Tienda: `/`
- Panel: `/#/admin`
- API: `/api/…`

## Modelo de negocio

- **El pedido siempre se entrega en Cuba.**
- **El comprador puede estar en cualquier lugar del mundo**: muchos clientes piden desde el exterior para sus familias en la isla.
- **Pago por WhatsApp** (Transfermóvil, depósito BPA/BANMET, tarjeta MLC, efectivo, remesa, cripto). Enzona/QvaPay están previstos en el esquema y el panel, pendientes de credenciales y pruebas en sandbox.

## Arquitectura

```
public/      build de React (DocumentRoot)
api/         endpoints PHP; /api es un Alias de Apache
config/      config.php con credenciales (fuera de public/)
db/          esquema MariaDB idempotente + guía
```

- La API usa **sesiones PHP** + tabla `admin_users`; no hay Supabase Auth en producción.
- El navegador solo conoce `/api`; las credenciales de base de datos viven en `config/config.php`.
- Los pedidos se recalculan en el servidor desde `variants.price`; el navegador no puede alterar el total ni el estado de pago.
- Las imágenes se guardan en `public/uploads/products/` y la base solo almacena rutas (`/uploads/products/...`).

Guía de despliegue paso a paso: [`docs/DESPLIEGUE_ETECSA.md`](docs/DESPLIEGUE_ETECSA.md).

## Características

- Catálogo con categorías, búsqueda y precios por presentación (gramos).
- **Multi-moneda**: precios en **CUP, USD o EUR**. Detección por idioma y selector manual; los tipos de cambio se fijan desde el panel.
- Carrito con resumen, total convertido y aviso de envío gratis.
- Checkout corto (nombre + teléfono de 44 países, Cuba por defecto): registra el pedido en la base y abre WhatsApp con el pedido armado.
- Reseñas de clientes: se publican al enviarse y el panel puede eliminarlas.
- Boletín: suscriptores únicos en la base, borradores, envío e historial.
- **Páginas legales** editables desde el panel: envíos y pagos, términos, privacidad y cookies.
- Panel de administración con productos (galería por presentación), categorías, presentaciones, pedidos, reseñas, suscriptores, estadísticas y configuración.
- Sin base de datos disponible, la tienda arranca con el catálogo de demostración de `src/data/products.js`.

### Páginas legales

| Ruta | Documento |
|---|---|
| `/#/doc/envios` | Envíos y pagos (zonas, plazos, métodos de pago) |
| `/#/doc/terminos` | Términos y condiciones |
| `/#/doc/privacidad` | Aviso de privacidad |
| `/#/doc/cookies` | Aviso de cookies (solo `localStorage`, sin terceros) |

El texto por defecto vive en [`src/data/legalContent.js`](src/data/legalContent.js).
**Configuración → Documentos legales** permite reescribirlo; vaciar un campo
restaura el texto original. El Markdown se escapa antes de renderizar, así que
no se puede inyectar HTML.

## Puesta en marcha

### Producción (ETECSA)

1. Importa [`db/schema.mariadb.sql`](db/schema.mariadb.sql) en MariaDB.
2. Crea el administrador en `admin_users` (ver [`db/README.md`](db/README.md)).
3. Copia `config/config.example.php` a `config/config.php` y rellena la base.
4. Compila con `REACT_APP_DATA_SOURCE=api` y sube `build/`, `api/` y `config/`
   por FTPES.
5. Verifica `/api/health.php`, la portada y `/#/admin`.

Detalles, variantes de DocumentRoot y solución de problemas:
[`docs/DESPLIEGUE_ETECSA.md`](docs/DESPLIEGUE_ETECSA.md).

### Desarrollo local con la API

El modo API espera que web y API compartan dominio (ruta `/api`). La forma
probada es servir el **build** con Apache/PHP, igual que en el hosting:

```bash
npm ci
npm run build
# sirve build/ como DocumentRoot y api/ como Alias /api
```

Abre `http://localhost:8080` y `http://localhost:8080/#/admin`.

### Variables de entorno

Copia [`.env.example`](.env.example) a `.env.local`:

```dotenv
REACT_APP_DATA_SOURCE=api
REACT_APP_API_URL=/api

# Solo para el modo de respaldo:
REACT_APP_SUPABASE_URL=https://xxxx.supabase.co
REACT_APP_SUPABASE_ANON_KEY=tu-clave-anon
```

- `REACT_APP_DATA_SOURCE=api` → API PHP + MariaDB.
- `REACT_APP_DATA_SOURCE=supabase` (o sin definir) → Supabase.
- `.env.local` está en `.gitignore`; no se sube al repositorio.

### Modo Supabase (respaldo)

El código de cada pantalla conserva la rama Supabase. Para usarlo:

1. Ejecuta [`supabase/schema.sql`](supabase/schema.sql) en un proyecto nuevo
   (o `supabase/upgrade-2026-10-24.sql` en una base anterior).
2. Define `REACT_APP_SUPABASE_URL` y `REACT_APP_SUPABASE_ANON_KEY`.
3. Crea el usuario del panel en **Authentication → Users**.
4. El correo del boletín sigue usando las Edge Functions descritas en
   [`supabase/NEWSLETTER_SETUP.md`](supabase/NEWSLETTER_SETUP.md).

## API

| Método | Ruta | Uso |
|---|---|---|
| GET | `/api/health.php` | Estado de PHP y de la base |
| GET | `/api/catalog.php` | Categorías, presentaciones, productos, variantes y ajustes |
| POST | `/api/orders.php` | Crear pedido (total recalculado en servidor) |
| POST | `/api/subscribe.php` | Alta en el boletín |
| GET/POST | `/api/reviews.php` | Reseñas públicas |
| GET | `/api/settings.php?key=…` | Ajustes públicos y textos legales |
| POST | `/api/payments/enzona-create.php` | Crear pago Enzona y obtener enlace |
| GET/POST | `/api/payments/enzona-confirm.php` | Confirmar pago al volver de Enzona |
| GET | `/api/payments/enzona-mock.php` | Pasarela simulada (solo modo mock local) |
| POST | `/api/admin/login.php` | Login (sesión + CSRF) |
| GET | `/api/admin/session.php` | Sesión y token CSRF |
| POST | `/api/admin/logout.php` | Cerrar sesión |
| POST | `/api/admin/password.php` | Cambiar la contraseña del panel |
| CRUD | `/api/admin/{products,variants,categories,presentations,orders,reviews,subscribers,settings}.php` | Panel |
| GET | `/api/admin/stats.php` | Pedidos, reseñas, suscriptores y catálogo |
| GET | `/api/admin/dashboard.php` | Resumen del panel |
| POST | `/api/admin/uploads.php` | Subida de imágenes |
| CRUD | `/api/admin/newsletter.php` | Historial y envío de boletines |

Los endpoints de administración exigen sesión; las escrituras exigen además la
cabecera `X-CSRF-Token`. Todos devuelven JSON y las fechas en ISO 8601 UTC.

## Pagos con Enzona

El flujo vive entero en PHP; el navegador nunca ve las credenciales.

1. El checkout crea el pedido con `payment_method=enzona`.
2. `POST /api/payments/enzona-create.php` pide el token, crea el pago en
   Enzona, guarda `payment_ref`/`payment_url` y devuelve el enlace.
3. Enzona devuelve al cliente a `/#/pago/exito?order=…` (el número de pedido
   viaja en la `return_url` porque Enzona no añade parámetros).
4. `enzona-confirm.php` consulta la transacción, comprueba que la moneda, el
   importe y `merchant_op_id` coinciden con el pedido y solo entonces llama a
   `complete`. El pedido se marca `pagado` únicamente si el estado final es
   **1111 (aceptada)**; `1116` (confirmada por el comprador) sigue pendiente
   hasta que se cobra. `1112/1114/1115/1117` se guardan como `fallido`.

Configúralo en `config/config.php`:

```php
'payments' => [
    'enzona' => [
        'enabled'         => true,
        'mock'            => false,       // true solo en local (env != production)
        'env'             => 'sandbox',   // sandbox | production
        'consumer_key'    => '…',
        'consumer_secret' => '…',
        'merchant_uuid'   => '…',
        'terminal_id'     => '',
        'api_base'        => '',
    ],
],
```

`mock=true` simula el pago sin llamar a Enzona. El checkout redirige a
`api/payments/enzona-mock.php`, una pasarela de prueba con botones para aprobar
o cancelar. Solo se activa si `env` es `local`, `development` o `testing`; en
cualquier otro entorno (incluido `production`) se ignora.

## Scripts

- `npm start` — app en modo desarrollo (sin proxy; para API usa el build con Apache).
- `npm run build` — build de producción en `build/`.
- `npm test` — pruebas.

## Estructura relevante

- `api/` — API PHP (pública y de administración).
- `db/schema.mariadb.sql` — esquema completo, semilla e índices (idempotente).
- `config/config.example.php` — plantilla de configuración de producción.
- `src/data/api.js` — cliente de la API PHP.
- `src/data/supabase.js` — interruptor `DATA_SOURCE`, cliente Supabase de respaldo y utilidades de imagen.
- `src/data/shop.js` — catálogo global y `submitOrder` (API o Supabase).
- `src/data/currency.js` — multi-moneda.
- `src/admin/` — panel de administración.
- `docs/DESPLIEGUE_ETECSA.md` — despliegue en hosting compartido.
