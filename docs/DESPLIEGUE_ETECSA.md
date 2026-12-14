# Despliegue en el hosting de ETECSA

Guía para publicar **Salud & Vida** en el hosting compartido (Apache 2.4,
PHP 7.3, MariaDB 10.3, sin SSH). Todo se sube por **FTPES** y la base se
importa por **phpMyAdmin**.

## 1. Arquitectura

```
DocumentRoot  →  public/      build de React (index.html, static/, uploads/)
Alias /api    →  api/         endpoints PHP
                 config/      config.php (fuera de public/, nunca se sirve)
```

La API calcula la raíz de la aplicación como el directorio **padre de `api/`**.
Por eso `api/` y `config/` deben ser hermanos:

```
deshidratados/
├── public/          ← DocumentRoot
│   ├── index.html
│   ├── static/
│   └── uploads/     ← imágenes subidas desde el panel (se conservan)
├── api/
│   ├── bootstrap.php
│   ├── catalog.php
│   ├── admin/
│   └── ...
└── config/
    └── config.php
```

### Si el panel no permite cambiar el DocumentRoot

ETECSA suele fijar `public_html/` como raíz del dominio. Hay dos salidas:

1. **Pedir al soporte** que apunte el dominio a `.../deshidratados/public`.
   Es la opción recomendada.
2. **Usar `public_html/` como `public/`.** Sube el build directamente a
   `public_html/` y coloca `api/` y `config/` un nivel arriba (fuera de
   `public_html/`). Si el FTP está enjaulado y no permite salir de
   `public_html/`, crea la app en `public_html/app/` y sube el build a
   `public_html/`; entonces la API queda en `https://tudominio/app/api/` y hay
   que ajustar `REACT_APP_API_URL` antes de compilar.

En cualquier caso, `config/` **nunca** debe quedar accesible por HTTP. El
archivo `config/.htaccess` ya lo bloquea, pero lo correcto es mantenerlo fuera
del DocumentRoot.

## 2. Preparar la base de datos

1. En el panel de ETECSA crea la base y el usuario (anota host, nombre, usuario
   y contraseña).
2. Abre **phpMyAdmin → Importar** y sube [`db/schema.mariadb.sql`](../db/schema.mariadb.sql).
   Es idempotente: se puede repetir sin duplicar datos.
3. Crea el administrador del panel. En **phpMyAdmin → SQL**:

   ```sql
   INSERT INTO admin_users (email, password_hash, name)
   VALUES (
     'admin',
     '$2y$10$...hash...',
     'admin'
   );
   ```

   Genera el hash donde tengas PHP:

   ```bash
   php -r 'echo password_hash("MiClaveSegura", PASSWORD_BCRYPT), PHP_EOL;'
   ```

   En el hosting no hay SSH: puedes generar el hash en tu equipo (PHP o el
   script de [db/README.md](../db/README.md)) y pegar el resultado.

4. Revisa en `settings` el nombre de la tienda, WhatsApp, correo, monedas y
   tipos de cambio. También se editan luego desde **/admin → Configuración**.

## 3. Configurar la API

Copia [`config/config.example.php`](../config/config.example.php) como
`config/config.php` y rellena:

```php
return [
    'env' => 'production',
    'db'  => [
        'host'    => 'localhost',
        'name'    => 'usuario_base',
        'user'    => 'usuario_base',
        'pass'    => 'CLAVE_REAL',
        'charset' => 'utf8mb4',
    ],
    'uploads'     => dirname(__DIR__) . '/public/uploads',
    'uploads_url' => '/uploads',
    'payments' => [
        'enzona' => [
            'enabled'         => false, // true cuando tengas credenciales
            'mock'            => false, // solo pruebas locales
            'env'             => 'sandbox',
            'consumer_key'    => '',
            'consumer_secret' => '',
            'merchant_uuid'   => '',
            'terminal_id'     => '',
            'api_base'        => '',
        ],
    ],
];
```

- `env` debe ser `production` en el hosting. Así el modo `mock` queda
  desactivado aunque se olvide cambiarlo.
- Rellena `payments.enzona` con las credenciales del panel de Enzona y prueba
  primero en `sandbox`.

- Si el layout es `public_html/` + `api/` + `config/`, `uploads` debe apuntar a
  la carpeta real del build: `dirname(__DIR__) . '/public_html/uploads'`.
- `config.php` se sube una sola vez y **no** se sobrescribe en cada despliegue.
- Permisos: el usuario de PHP necesita **escritura** en `uploads/` y en el
  directorio de sesiones (lo normal en hosting compartido). Carpetas `755` o
  `775`; archivos `644`.

## 4. Compilar el frontend

En tu equipo:

```bash
# .env.local
REACT_APP_DATA_SOURCE=api
REACT_APP_API_URL=/api

npm ci
npm run build
```

El resultado está en `build/`. Si la API no vive en `/api`, cambia
`REACT_APP_API_URL` **antes** de compilar (por ejemplo `/app/api`) y ajusta el
Alias de Apache.

## 5. Subir por FTPES

Con FileZilla (o similar), protocolo **FTPES / FTP explícito sobre TLS**:

1. Sube **el contenido** de `build/` a `public/` (o `public_html/`).
   - `index.html`, `static/`, `robots.txt`, `sitemap.xml`, imágenes…
   - **No borres `uploads/`**: contiene las imágenes de los productos.
2. Sube `api/` completa, conservando subcarpetas y `.htaccess`.
3. Sube `config/config.php`.
4. Crea `public/uploads/products/` si no existe, con permisos de escritura.

> Los `.htaccess` son imprescindibles: bloquean `bootstrap.php`, `guard.php`,
> la carpeta `config/` y la ejecución de PHP dentro de `uploads/`.

## 6. Verificar el despliegue

```bash
curl -i https://tudominio/api/health.php
curl -i https://tudominio/api/catalog.php
curl -i https://tudominio/            # debe devolver el index.html
```

`health.php` responde `200` con `{"ok":true,"database":"ok"}`. Si devuelve
`500`, revisa `config/config.php` y los permisos; si devuelve `404`, el Alias
`/api` no está configurado (pide soporte o usa la variante `public_html/app`).

Prueba también:

- Portada, catálogo, carrito y checkout.
- `/#/admin`: login, guardar un producto, subir una imagen, cambiar un pedido.
- Una reseña y una suscripción desde la tienda.
- Las páginas legales (`/#/doc/envios`, etc.).

## 7. Pendientes de integración

- **Correo del boletín:** la API registra los envíos y usa `mail()` del
  hosting. Para entregabilidad real hay que configurar SMTP autenticado
  (Brevo u otro) y sustituir el envío en `api/admin/newsletter.php`.
- **Enzona:** los endpoints PHP ya están implementados
  (`api/payments/enzona-create.php` y `enzona-confirm.php`). Para activarlos,
  rellena `payments.enzona` en `config/config.php`, pon `enabled=true` y prueba
  en `sandbox` antes de cambiar `env` a `production`. La confirmación consulta
  el pago, verifica importe/moneda/operación y solo marca `pagado` con estado
  **1111**; `1116` se queda pendiente hasta cerrar la transacción. El modo
  `mock` solo funciona con `env` igual a `local`, `development` o `testing`; en
  ese caso el checkout pasa por la pasarela simulada
  `api/payments/enzona-mock.php`.
- **QvaPay:** el esquema y el panel ya guardan el método, pero el checkout
  todavía lo muestra como «próximamente».
- **Copia de seguridad:** programa exportaciones de phpMyAdmin y descarga
  periódica de `public/uploads/`.

## 8. Notas de seguridad

- TLS 1.2/1.3 lo gestiona el hosting; fuerza HTTPS en el panel si está
  disponible.
- ModSecurity puede estar en modo detección. Si bloquea el panel, revisa el
  log antes de desactivar reglas.
- No publiques `.env.local`, `config/config.php` ni volcados SQL.
- Cambia la contraseña del administrador tras la primera entrada.
