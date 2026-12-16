# Checklist de cierre — Enzona (producción)

Usar esta lista para validar la integración Enzona antes/durante el paso a producción en el hosting real.

## 1) Prueba end-to-end real
- [ ] Crear un pedido de prueba (monto pequeño).
- [ ] Completar el pago en el checkout de Enzona y volver a la tienda por el enlace de retorno.
- [ ] Confirmar en la tienda: mensaje **“Pago recibido”** (estado final).
- [ ] En admin: pedido con `payment_status = pagado` y `paid_at` asignado.
- [ ] En panel Enzona: operación en estado **Aceptada** (1111) con monto/referencias coherentes.
- [ ] Repetir al menos una prueba exitosa adicional.
- [ ] Hacer una prueba **cancelada/abandonada**: debe mostrarse **“Pago no completado”** (o equivalente) y el pedido **no** quedar pagado en admin.

## 2) Configuración en el servidor (VM / hosting)
Archivo: `config/config.php` (no versionado). Ruta típica en despliegue: `/var/www/deshidratados/config/config.php`.

- [ ] `payments.enzona.enabled = true`
- [ ] `payments.enzona.mock = false`
- [ ] `payments.enzona.env = 'production'` (y `api_base` vacío para usar `https://api.enzona.net`)
- [ ] `consumer_key`, `consumer_secret`, `merchant_uuid` correctos (coinciden con el panel/app Enzona)
- [ ] Si la cuenta exige `terminal_id`, definirlo; si no aplica, dejar vacío pero documentarlo
- [ ] No subir credenciales a Git; solo en el servidor

## 3) Coherencia de datos por pedido
- [ ] `orders.payment_ref` = transaction UUID de Enzona
- [ ] `payment_status`: `pagado` solo tras confirmación 1111
- [ ] `payment_detail` sin `verification_error`; montos, moneda y operación esperada alineados con Enzona
- [ ] En panel Enzona: `merchant_op_id` / factura / monto coinciden con el pedido

## 4) Fallos y observabilidad
- [ ] Ante “pago en proceso”: usar **“Volver a verificar”** en la página de resultado (o recargar tras unos segundos)
- [ ] Revisar logs del servidor: entradas `[enzona]` y `[enzona-confirm]`
- [ ] Revisar `payment_detail` del pedido (`last_status`, `state`, `complete_ok`, `verification_error`)
- [ ] (Opcional) Si hay muchos falsos “en proceso” por timing, valorar reintentos automáticos cortos en el front (limitados)

## 5) Seguridad y documentación
- [ ] Rotar `consumer_key`/`consumer_secret`/`merchant_uuid` si estuvieron expuestos fuera del servidor (chat, capturas, etc.)
- [ ] Documentar en `docs/DESPLIEGUE_ETECSA.md` (o notas internas): ruta de `config.php`, pasos de verificación Enzona, y regla “solo 1111 marca pagado”
- [ ] Mantener esta checklist actualizada si cambia el flujo (webhooks futuros, nuevos estados, etc.)

## Referencia rápida (códigos Enzona relevantes)
- **1111** Aceptada → marcar pedido como pagado
- **1113** Pendiente → no marcar pagado; puede requerir re-verificación
- **1112, 1114, 1115, 1117** Fallida/cancelada/reversada/reembolsada/cancelada → marcar fallido según lógica del backend (nunca pagado sin 1111)
- **1116** Confirmada por el comprador → el backend intenta `complete` y luego confirma estado final