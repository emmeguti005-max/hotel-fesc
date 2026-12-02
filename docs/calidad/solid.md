# Principios SOLID aplicados (ítem B3)

Fragmentos reales del repositorio. Se indica también dónde un principio **no** se aplica y por qué,
para no forzar abstracciones que el tamaño del proyecto no justifica.

## S — Responsabilidad única

Cada servicio de `app/Services` encapsula una sola parte del negocio y los controladores solo
validan, delegan y responden:

| Clase | Única responsabilidad |
|-------|-----------------------|
| `Recepcion` | Ciclo de vida de la reserva: crear, check-in, check-out, cancelar |
| `Facturador` | Armar facturas (ítems, descuento, IVA, totales) |
| `Cocina` | Máquina de estados de los pedidos del restaurante |
| `Housekeeping` | Tareas de aseo y liberación de la habitación |
| `Support\Tarifa` | Regla del descuento por estadía larga (CE-01) |
| `Support\Dinero` | IVA y formato de pesos |

```php
// app/Http/Controllers/ReservaController.php — el controlador no sabe facturar
public function __construct(private Recepcion $recepcion) {}

public function checkout(Reserva $reserva, Request $request): RedirectResponse
{
    $formaPago = $request->validate([
        'forma_pago' => ['required', Rule::in(['efectivo', 'tarjeta', 'transferencia'])],
    ])['forma_pago'];

    $factura = $this->recepcion->checkOut($reserva, $formaPago, Auth::id());

    return redirect()->route('panel.facturas.show', $factura)->with('status', '…');
}
```

El refactor M-01 (`e9efec9`) reforzó el principio dentro de `Cocina::crearPedido`: se separaron
`reservaACargar()`, `productosDisponibles()` y `agregarItems()` (CCN 11 → 5).

## O — Abierto/cerrado

La regla de descuento (CE-01) se extiende **por configuración**, sin modificar el código:

```php
// config/hotel.php
'descuentos_estadia' => [14 => 15, 7 => 10],   // agregar [30 => 20] no toca Tarifa

// app/Support/Tarifa.php
$tramos = config('hotel.descuentos_estadia', []);
krsort($tramos);
foreach ($tramos as $minimo => $porcentaje) {
    if ($noches >= $minimo) { return (int) $porcentaje; }
}
```

Lo mismo con el IVA (`config('hotel.iva')`, variable `HOTEL_IVA`) y con la matriz de permisos: un rol nuevo se agrega en
la ruta (`middleware('rol:recepcion,mantenimiento')`) sin cambiar `EnsureRol`.

## L — Sustitución de Liskov

Se cumple en los dobles de prueba: un `Mockery::mock(Facturador::class)` o un *spy* se entregan donde
se espera un `Facturador` y `Recepcion`/`Cocina` funcionan igual (`RecepcionCheckOutUnitTest`,
`CocinaDoblesTest`). No hay jerarquías propias de clases de dominio; los modelos heredan de
`Eloquent\Model` sin alterar su contrato.

## I — Segregación de interfaces

Los Form Requests son pequeños y específicos (12 en `app/Http/Requests`: `PisoRequest`,
`EvidenciaRequest`, `PosicionEquipoRequest`…): cada formulario depende solo de las reglas que usa.
No se crearon interfaces PHP porque cada servicio tiene una sola implementación (decisión YAGNI).

## D — Inversión de dependencias

Las dependencias se **inyectan por constructor** y las resuelve el contenedor de Laravel; ningún
servicio hace `new Facturador()`:

```php
// app/Services/Recepcion.php y app/Services/Cocina.php
public function __construct(private Facturador $facturador) {}
```

Gracias a esto las pruebas reemplazan la dependencia sin tocar el código de producción:

```php
// tests/Unit/RecepcionCheckOutUnitTest.php
$facturadorDoble = Mockery::mock(Facturador::class);
$facturadorDoble->shouldReceive('facturarEstadia')->once()->…;
$recepcion = new Recepcion($facturadorDoble);
```

Mejora pendiente (registrada como deuda técnica): introducir una interfaz `FacturadorContrato` si
algún día hay una segunda forma de facturar (por ejemplo, factura electrónica DIAN).
