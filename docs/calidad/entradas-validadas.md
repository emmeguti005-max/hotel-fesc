# Codificación defensiva: entradas validadas (ítem B4)

Toda entrada externa pasa por la validación de Laravel (`$request->validate()` o un `FormRequest`)
antes de llegar a los servicios. Las reglas de negocio que no son de formato se verifican en los
servicios y lanzan `DomainException`; un manejador global (`bootstrap/app.php`) las convierte en un
mensaje para el usuario (clave `operacion`) en vez de una página 500. Las excepciones de
programación (`InvalidArgumentException`) se dejan propagar.

| Entrada | Dónde | Regla | Respuesta ante error | Prueba |
|---------|-------|-------|----------------------|--------|
| `correo`, `password` (login) | AuthController::login | `required`, `email`; 5 intentos por minuto (`throttle:5,1`) | Vuelve al formulario: "Credenciales incorrectas." / cuenta deshabilitada; HTTP 429 al exceder | AutenticacionTest |
| `fecha_entrada`, `fecha_salida` | StoreReservaRequest | `date`, entrada `after_or_equal:today`, salida `after:fecha_entrada` | Error de validación en el campo | ReservaLimitesTest, ZonaHorariaTest |
| `adultos`, `ninos` | StoreReservaRequest + Recepcion::crear | `integer between:1,10` / `0,10`; adultos + niños ≤ capacidad | Error de campo / mensaje "admite máximo N personas" | ReservaLimitesTest |
| Choque de fechas | Recepcion::crear | Sin reservas activas que se crucen; `lockForUpdate` dentro de una transacción | "ya está reservada en esas fechas" | ReservaFlujoTest, Cypress |
| `huesped.tipo_documento`, `huesped.correo` | StoreReservaRequest | `in:CC,CE,PAS,NIT,TI`, `email` | Error de campo | ReservaFlujoTest |
| `forma_pago` del check-out | ReservaController::checkout | `in:efectivo,tarjeta,transferencia` | Error de campo | ReservasPanelTest |
| `cantidades.*` del pedido | PedidoController / PortalController + Cocina::crearPedido | `integer between:0,50` (panel) / `0,20` (QR); al menos 1 producto | "El pedido no tiene productos." | PedidosRestauranteTest, ClausulasDeGuardaTest |
| Producto agotado | Cocina::productosDisponibles | Todos los productos deben estar disponibles | "Algún producto del pedido ya no está disponible." (no se crea nada) | ClausulasDeGuardaTest |
| Cargo a la habitación | Cocina::reservaACargar | Solo con origen habitación y huésped hospedado | Mensaje de regla de negocio | CargoHabitacionTest, ClausulasDeGuardaTest |
| `tipo`, `descripcion` del reporte | PortalController::reportar, StoreSolicitudRequest | `in:` lista cerrada, `max:1000/2000`; equipo debe pertenecer al lugar | Error de campo | PortalHuespedTest, SolicitudPublicaTest |
| `foto` de evidencia, `plano` | EvidenciaRequest, PlanoPisoRequest | `image`, `mimes:jpg,jpeg,png,webp`, `max:5120` KB | Error de campo; no se guarda el archivo | PanelSolicitudTest, EstructuraHotelTest |
| `estado` de la habitación | HabitacionController::cambiarEstado | `in:` lista cerrada; no si está ocupada; "disponible" solo desde mantenimiento/bloqueada | Error de campo `estado` | CaminosBaseTest |
| `numero`, `capacidad`, `tarifa_noche` | HabitacionController::validar | `unique`, `between:1,10`, `numeric min:0` | Error de campo | HabitacionAdminTest |
| `pos_x`, `pos_y` | PosicionEquipoRequest | `numeric between:0,100` | Error de campo | ActivosTest |
| `numero` de piso | PisoRequest | `between:-1,8`; un solo sótano | Error de campo | EstructuraHotelTest |
| `password`, `rol` del personal | PersonalController::validar | `Password::min(8)`, `in:` roles; el admin no puede quitarse su rol | Error de campo `rol` | PersonalTest |
| Token del QR / factura / pedido | Rutas `{habitacion:token}` | Búsqueda por token aleatorio de 40 caracteres, nunca por id | HTTP 404 | PortalTokenTest, ReservasPanelTest |
| Check-in | Recepcion::checkIn | Reserva en estado `reservada` y habitación disponible | Mensaje; la reserva y la habitación no cambian | ClausulasDeGuardaTest |
| Tareas de aseo | Housekeeping::iniciar / terminar | Iniciar solo si está pendiente; terminar solo en proceso y por quien la inició | Mensaje; la habitación no cambia | AseoFlujoTest, ClausulasDeGuardaTest |
| Acceso por rol | Middleware EnsureRol / EnsureIsAdmin | Rol permitido para la ruta | HTTP 403 | PermisosPorRolTest (30 casos) |

## Otras medidas

- **Sin credenciales en el código**: `.env` en `.gitignore`; el CI genera `APP_KEY` en cada
  ejecución y no usa secretos. Escaneo con gitleaks sobre todo el historial en cada push
  (job "Escaneo de secretos") y escaneo local complementario
  (`docs/evidencias/escaneo-secretos-local.txt`): 0 secretos reales.
- **Transacciones y bloqueo** (`DB::transaction` + `lockForUpdate`) en check-in, check-out,
  avance de pedidos, aseo y toma de reportes, para evitar dobles operaciones concurrentes.
- **Cabeceras de seguridad** (`SecurityHeaders`): `X-Frame-Options: DENY`, `nosniff`,
  `Referrer-Policy`, `Permissions-Policy`.
- **CSV seguro**: la exportación de mantenimiento escapa comillas (`MantenimientoPanelTest`).
- **Auditoría** de cada acción con usuario (o "Huésped (portal QR)"), IP y fecha.
