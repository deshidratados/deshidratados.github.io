# Base de datos (MariaDB 10.3)

Esquema propio de **Salud & Vida** para el hosting de ETECSA. Sustituye al
esquema de Supabase (`supabase/schema.sql`) manteniendo el mismo contrato de
datos que consume la tienda React.

- Archivo: [`schema.mariadb.sql`](schema.mariadb.sql)
- Motor: InnoDB · `utf8mb4` / `utf8mb4_unicode_ci`
- Requiere MariaDB 10.2+ (probado en 10.3.39)
- Idempotente: se puede importar varias veces; no duplica ni borra datos.

## Importar

Por SSH:

```bash
mysql -u deshidratados -p deshidratados < db/schema.mariadb.sql
```

Por phpMyAdmin (ETECSA): seleccionar la base → **Importar** →
elegir `schema.mariadb.sql` → Continuar.

## Tablas

| Tabla | Contenido |
|---|---|
| `categories` | Categorías del catálogo (`frutas`, `verduras`, `mixes`). |
| `presentations` | Presentaciones de venta (`rodaja`, `media lida`, `polvo`). |
| `products` | Productos. `images` es un array JSON de rutas/URLs. |
| `variants` | Precios por peso, ligados a producto y (opcional) presentación. |
| `reviews` | Reseñas; `status` ∈ `pending` / `approved` / `rejected`. |
| `subscribers` | Correos del boletín, únicos sin distinguir mayúsculas. |
| `newsletter_history` | Historial de envíos de boletines. |
| `orders` | Pedidos, estado, pago y detalle crudo de la pasarela. |
| `settings` | Configuración editable desde `/admin` (clave/valor). |
| `admin_users` | Cuentas del panel. Sustituye a Supabase Auth. |

## Convenciones

- **IDs**: `CHAR(36)` con `DEFAULT (UUID())`. La API los devuelve como string.
- **Fechas**: se guardan en **UTC** (`DATETIME` con `DEFAULT (UTC_TIMESTAMP())`).
  La API debe devolverlas en ISO 8601 con sufijo `Z`; el navegador las pasa a
  hora local. No usar `NOW()` para defaults: depende de la zona del servidor.
- **Arrays** (`products.images`, `variants.images`): `JSON` con `[]` por defecto.
- **Pedidos** (`orders.items`): array JSON con la forma
  `{ id, name, variant: { label, price, ... }, quantity }`.
- **Pagos**: `payment_status` ∈ `pendiente` / `pagado` / `fallido`;
  `payment_method` ∈ `whatsapp` / `transfermovil` / `enzona` / `qvapay`.
  `payment_detail` guarda la respuesta cruda de la pasarela (JSON).
- **`settings.key`** es palabra reservada: en SQL hay que escaparla con
  backticks.
- **Sin RLS**: la seguridad se aplica en la API PHP. El catálogo y los ajustes
  son públicos de lectura; pedidos, suscriptores y escritura del catálogo
  requieren sesión de administrador.

## Crear o cambiar la contraseña de un administrador

La contraseña se guarda con `password_hash()` (bcrypt). El identificador
(`email`) puede ser un correo o un usuario corto, por ejemplo `admin`.
Ejemplo por SSH:

```bash
HASH=$(php -r 'echo password_hash($argv[1], PASSWORD_BCRYPT);' 'MiClaveNueva')
mysql -u deshidratados -p deshidratados -e \
  "INSERT INTO admin_users (email, password_hash, name)
   VALUES ('admin', '$HASH', 'admin')
   ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash);"
```

## Copia de seguridad

```bash
mysqldump --single-transaction --routines --triggers \
  -u deshidratados -p deshidratados > copia-$(date +%F).sql
```

En ETECSA, usar la exportación de phpMyAdmin o el programador de copias del
panel.

## Diferencias con el esquema de Postgres

| Postgres | MariaDB |
|---|---|
| `uuid` | `CHAR(36) DEFAULT (UUID())` |
| `text[]` | `JSON` (array de strings) |
| `jsonb` | `JSON` |
| `timestamptz` | `DATETIME` en UTC |
| RLS + Supabase Auth | Sesiones PHP + `admin_users` |
| `numeric(2,1)` | `DECIMAL(2,1)` |

Las políticas RLS de Supabase **no se traducen**: la API PHP debe exigir sesión
para las escrituras y para leer pedidos/suscriptores.
