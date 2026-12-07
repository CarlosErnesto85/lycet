# Análisis: Greenter 5.5 y RS 000048-2026/SUNAT para clientes de ventas y servicios

Fecha del análisis: 29-nov-2026. Rama de Lycet analizada: `chore/update-greenter-5.5` (cambios sin commit).
Perfil: mercado interno, factura, boleta, notas, y opcionalmente resumen diario, baja y GRE. Sin consorcios, exportación, transporte de carga, ferroviario, zonas francas ni operaciones aeroportuarias.

## 0. Corrección importante sobre las fechas

En respuestas anteriores de esta sesión dije que la RS 000048-2026 "ya rige desde el 1-ago-2026". **Era incorrecto.** La RS 000143-2026/SUNAT (29-jul-2026) la pospuso:

| Norma | Fecha original | Fecha vigente |
|---|---|---|
| RS 000048-2026, entrada en vigor general | 1-ago-2026 | **1-ene-2027** |
| RS 000048-2026, arts. 4.3 y 4.4, 4.ª derogatoria, literal b) de la 8.ª derogatoria | 1-nov-2026 | **1-abr-2027** |
| Designación de emisores (aeroportuarios, atribución, Garantía de Red Principal) | 1-nov-2026 | **1-abr-2027** |

Fuente primaria: https://www.sunat.gob.pe/legislacion/superin/2026/000143-2026.pdf (arts. 3.1 a 3.6). Por eso la fecha que usted mencionó, "1.° de enero", es **1-ene-2027**: es la fecha que importa para su perfil.

## 1. Veredicto

1. **Con los payloads probados, nada rompe sus documentos.** Con Greenter 5.5 y un payload como el que envía su aplicación, factura, boleta, resumen, baja y guía generan XML válido (HTTP 200). Cambia solo la dirección del cliente (ver sección 7).
2. **Ninguno de los seis puntos consultados es obligatorio para su perfil.** Todos son condicionales a una operación específica. No hay que tocar `Lycet.Sdk` por ellos.
3. **El cambio necesario y real está en su aplicación, no en Lycet ni en el SDK:** desde el 1-ene-2027 el **Código de Producto SUNAT** (Catálogo 25, 8 dígitos) pasa de observación a **rechazo** (ERR-3496 / ERR-3506) en factura, boleta, NC y ND. `LycetDocumentFactory.MapDetails` no lo envía y la entidad `Articulo` no tiene dónde guardarlo.
4. **Lycet y el SDK ya soportan `codProdSunat`.** Para factura, boleta y notas **no hace falta** Greenter 5.5 ni cambios en el SDK.
5. **Greenter 5.5 solo es necesario si usted envía resumen diario** con operaciones gratuitas o con adquirente identificado: el código 05 de gratuitas se desactiva el 1-ene-2027 y se reemplaza por 06, 07, 08 y 09. Para eso Lycet necesita mapeo nuevo (dos YAML y Swagger) y, si el resumen sale por el SDK, el SDK necesita dos propiedades nuevas.
6. **En la aplicación que revisé solo se usa `IInvoiceApi`.** No encontré en `KhillayPeru.Core` ni `Application` llamadas a resumen, baja, nota, GRE, retención ni percepción. Si otro módulo o el cliente WinForms las usa, hay que revisarlas aparte.
7. **Riesgo real de la actualización:** Greenter 5.5 arrastra dependencias que exigen **PHP ≥ 8.1** (twig 3.31, bacon-qr-code 3, xmldsig 6). Su `composer.json` y el CI todavía dicen PHP 7.4.

## 2. Los seis puntos consultados

Fuente de los campos: PRs de Greenter 5.5 (#288, #289, #290, #291, #292, #293, #295), que citan las reglas de validación de SUNAT "publicadas al 26/08/2026" (guía de remisión: 06/11/2026). La obligatoriedad viene de esas reglas. **No pude abrir el Excel de SUNAT** (ver sección 8).

| # | Punto | Aplica a su perfil | Obligatoriedad | Regla SUNAT | Lycet 5.5 lo recibe hoy |
|---|---|---|---|---|---|
| 1 | Contrato de colaboración y participantes | **No** (sin consorcios) | Condicional: solo ventas del operador o de partícipes, o adquisiciones relacionadas con el contrato | ERR-3497 a ERR-3502 (vigencia 1-ene-2027) | No: HTTP 500 si se envía |
| 2 | Incoterm | **No** (sin exportación) | Condicional ("C"), tipo `an3`, **sin validación** | "SIN VALIDACIÓN" (campo 62 de Factura2_0, 61 de Boleta2_0) | No: HTTP 500 |
| 3 | Detracción de transporte de carga | **No** | Obligatorio solo con tipo de operación `1004` (si falta, SUNAT rechaza) | ERR-3116 a ERR-3126, ERR-3208, OBS-4200 y otras | No: HTTP 500 |
| 4 | Medio de pago del BVME ferroviario | **No** | Solo con tipo de operación `0302` | ERR-3156, ERR-3157, ERR-3173, ERR-3175 | No: HTTP 500 |
| 5 | Dirección de destino en Zofratacna | **No** | Solo boletas a usuarios de Zofratacna | Campo 20 de Boleta2_0 | No: HTTP 500 |
| 6 | Autorizaciones y contenedores en GRE | **No** (sin comercio exterior ni portuario) | Condicional. El precinto es obligatorio si hay contenedor (ERR-3422) | ERR-3353, 4394 a 4397, 3420 a 3423 | No: HTTP 500 |

**Conclusión de la sección:** ninguno es obligatorio para ventas y servicios en el mercado interno. No hay motivo para ampliar el SDK por ellos. Con Lycet, si algún cliente los enviara, Lycet respondería HTTP 500 en vez de ignorarlos (evidencia en la sección 7).

Otros cambios de guía de remisión (RS 000108-2026/SUNAT, en vigor desde el 1-jun-2026): el foco es comercio exterior y terminales portuarios. Para su perfil solo importa la **fecha de entrega de bienes al transportista**, que Greenter 5.3.0 y Lycet ya soportan (existe el test `testXmlIncludesFechaEntregaBienes`).

## 3. Otros cambios que sí pueden afectarle

| Campo o regla | Desde | Documento | Qué hace hoy su aplicación o Lycet | Qué hay que cambiar |
|---|---|---|---|---|
| **Código de Producto SUNAT obligatorio**, 8 dígitos y existente en el Catálogo 25 (ERR-3496, ERR-3506; reemplaza OBS-4332 y OBS-4337) | 1-ene-2027 | Factura, boleta, NC, ND | La aplicación **no lo envía**: `MapDetails` no asigna `CodProdSunat` y `Articulo` no tiene el campo. Lycet y el SDK sí lo soportan. | **Aplicación:** agregar el dato al artículo y mapearlo en `LycetDocumentFactory`. |
| Catálogo 11: se agregan 06, 07, 08, 09 y se **desactiva 05** | 1-ene-2027 | Resumen diario | `mtoOperGratuitas` envía el código 05. Lycet 5.5 no mapea el reemplazo. | **Solo si usa resumen:** mapear `gratuitas` en Lycet y el SDK. |
| IGV de operaciones gratuitas en el resumen (ERR-3504, OBS-4019 y otras) | 1-ene-2027 | Resumen diario | No existe en Lycet ni en el SDK. | Incluido en `gratuitas.mtoIgv`. |
| Tasa del IGV en el resumen para operaciones gravadas (ERR-2992, ERR-3504, ERR-3102) | 1-ene-2027 | Resumen diario | `porcentajeIgv` ya existe en Lycet y en el SDK (probado: HTTP 200). | Enviarlo siempre que haya gravadas. |
| Razón social del adquirente en el resumen (campo 10.3; Nubefact indica que ERR-2022 sería solo observación hasta fines de 2026, interpretación no verificada) | 1-ene-2027 | Resumen diario | No existe en Lycet ni en el SDK (`clienteNombre`: HTTP 500). | Mapear `clienteNombre` y enviarlo. Obligatoriedad exacta **no verificada**. |
| NC: los montos no pueden superar los del documento referenciado (ERR-3503 para 01 y 03); una sola nota por documento (ERR-3261 ampliada); para boletas, ERR-3286 reemplaza a OBS-4028 | 1-ene-2027 | Nota de crédito | Lycet no valida. SUNAT u OSE rechazarán. | **Aplicación:** controlar montos y duplicados antes de enviar. |
| ND "Penalidades" (código 13 del Catálogo 10) solo por operaciones inafectas (ERR-3507); NC con tipo 13 en vez de 03 (ERR-2524); cambios en descripciones de los Catálogos 09 y 10 | 1-ene-2027 | Notas | Depende de qué motivos use. | **Aplicación:** revisar los motivos usados. |
| Tasas "de 15%" en validaciones de IGV e IVAP (ERR-3291, ERR-3279, OBS-4310, ERR-3504) | 1-ene-2027 | Factura, boleta, NC, ND, resumen | Nubefact dice "por cambio de tasa de 15%". SUNAT indica que la tasa especial de MYPE de restaurantes y hoteles pasa a 15% (12% IGV + 3% IPM) en 2027. La tasa general sigue en 18%. | **Solo si tiene clientes MYPE de restaurantes u hoteles.** Interpretación **no verificada**. |
| Contingencia: si no puede emitir factura o boleta electrónica, solo puede emitir **impresa o por imprenta autorizada**, y debe presentar una declaración jurada informativa en 7 días | 1-ene-2027 | Todos | Es un proceso, no un campo. | **Operación:** actualizar el plan de contingencia. |
| ICBPER, factor 0.50 por defecto (PR #285 de Greenter) | Greenter 5.5 | Línea de venta | Su aplicación envía `FactorIcbper` desde `ImporteIcbPer`, así que no se ve afectada. | Ninguno. |
| Retención y percepción: urbanización, nombre comercial, domicilio y redondeo opcionales | Greenter 5.5 | Retención, percepción | Su aplicación no las usa. | Ninguno por ahora. |

## 4. Plazos

| Documento | Plazo | Fuente | SUNAT directo y OSE | Estado |
|---|---|---|---|---|
| Factura, DAE, recibo SP y sus notas | Fecha de emisión o hasta **3 días calendario** después | RS 097-2012 art. 12.1 a) (texto nuevo, RS 48 art. 9); OSE: RS 117-2017 art. 15.1 (RS 48 art. 11) | Ambos. En OSE, vencido el plazo no se valida y lo recibido pierde la calidad de comprobante. | Verificado en texto. **No pude determinar si antes eran otros días.** |
| Liquidación de compra | Fecha de emisión o día siguiente | RS 097-2012 art. 12.1 b) | Ambos | Verificado en texto. No aplica a su perfil. |
| Boleta y notas vinculadas (resumen diario) | Hasta **7 días calendario** desde el día siguiente a la generación | RS 097-2012 art. 14.2 b); OSE art. 17.4 | Ambos | Verificado en texto |
| Comunicación de baja | Hasta **7 días calendario** desde el día siguiente a la generación | RS 097-2012 art. 14.1 b); OSE art. 17.2 b); SFS art. 13.1 b) | Ambos | Verificado en texto |
| Baja de liquidaciones de compra | **5 días** (antes 7) | Nubefact, resumen diario, ERR-2958 | Ambos | Solo fuente secundaria. No aplica a su perfil. |
| Declaración jurada informativa por contingencia | Día de emisión o hasta **7 días** | RS 300-2014 art. 4-B (RS 48 art. 8.2) | SUNAT directo y OSE | Verificado en texto |
| Retención, percepción y reversiones | — | — | — | **NO VERIFICADO.** Su aplicación no las usa. |
| GRE remitente y transportista (API) | — | RS 000123-2022/SUNAT | — | **NO VERIFICADO** en esta sesión. |

## 5. Cambios necesarios en Lycet

**Para factura, boleta y notas: ninguno.** Lycet ya mapea `codProdSunat` (`config/serializer/Sale.SaleDetail.yml`) y Greenter 5.4 y 5.5 lo escriben igual (`cac:CommodityClassification`, probado con los dos XML).

**Si usa resumen diario** con gratuitas o con adquirente identificado (necesario antes del 1-ene-2027):

1. En `config/serializer/Summary.SummaryDetail.yml` agregar `clienteNombre` (string) y `gratuitas` (`Greenter\Model\Summary\SummaryGratuitas`).
2. Crear `config/serializer/Summary.SummaryGratuitas.yml` con `mtoGravadas`, `mtoExoneradas`, `mtoInafectas`, `mtoExportacion` y `mtoIgv` (float).
3. Actualizar `public/swagger.yaml` para `SummaryDetail` y el modelo nuevo.
4. Agregar una prueba en `tests/Service/SerializerMappingTest.php`.

**Cambios ya hechos en la rama** (no son opcionales con Greenter 5.5; sin ellos falla un test y se pierde el formato del XML):

- `config/services.yaml`: `Greenter\See` recibe `$signer: '@App\Service\Greenter\FormattedSigner'`. Con lite 5.5, `FeFactory::setSigner` se ignora y el XML salía sin indentar.
- `src/Service/SeeFactory.php`: se quitó el envoltorio del firmador.
- `src/Service/Greenter/FormattedSigner.php`: ahora reemplaza `#GreenterSign`. xml 5.5 cambió el URI de `#GREENTER-SIGN`.
- `src/Service/DocumentRequest.php`: `getFactory()->getLastXml()` pasó a `getLastXml()`.
- `tests/Service/FormattedSignerTest.php`: reescrito el test del firmador.

**No es necesario mapear** (porque ningún cliente lo usa): contrato, participantes, Incoterm, `direccionDestino`, `agenteVentas`, `medioPago`, `transporteCarga`, autorizaciones y contenedores de GRE, `redondeo` de retención y percepción, `nombreComercial` del cliente.

**Recomendado, no urgente:** subir `composer.json` a `"php": ">=8.1"` y el CI (`.github/workflows`, hoy PHP 7.4) a 8.1 o superior.

## 6. Cambios en Lycet.Sdk (`D:\Source\KhillayPeru\aspnet-core\src\Lycet.Sdk`)

**Factura, boleta y notas: ningún cambio.** `SaleDetail.CodProdSunat` (`codProdSunat`) y `SaleDetail.CodProdGS1` ya existen. El SDK omite los nulos (`JsonIgnoreCondition.WhenWritingNull`), así que una propiedad nueva y opcional no cambia lo que hoy se envía. El cambio de datos va en la aplicación.

**Aplicación `KhillayPeru.Core` (no en el SDK):**

| Dónde | Cambio |
|---|---|
| `Entities/Articulo.cs` y `VwVentaCpeDet` | Agregar el Código de Producto SUNAT (Catálogo 25) y exponerlo en la vista de detalle. |
| `ElectronicBilling/LycetDocumentFactory.cs` `MapDetails` | Asignar `CodProdSunat = det.CodigoProductoSunat`. |
| Carga de datos | Asignar el código a todos los artículos activos, incluidos servicios. |
| Validación previa al envío | Bloquear líneas sin código de 8 dígitos desde el 1-ene-2027. |

**Solo si usa resumen diario, en el SDK:**

| Modelo | Propiedad | Tipo C# | JSON |
|---|---|---|---|
| `SummaryDetail` | `ClienteNombre` | `string?` | `clienteNombre` |
| `SummaryDetail` | `Gratuitas` | `SummaryGratuitas?` | `gratuitas` |
| `SummaryGratuitas` (nuevo) | `MtoGravadas`, `MtoExoneradas`, `MtoInafectas`, `MtoExportacion`, `MtoIgv` | `float?` | `mtoGravadas`, `mtoExoneradas`, `mtoInafectas`, `mtoExportacion`, `mtoIgv` |

**Evidencia de que el SDK no necesita más:** `ModelClient` y las demás propiedades usadas no cambian, y los seis puntos de la sección 2 no son obligatorios.

## 7. Pruebas realizadas

Se renderizó XML con los endpoints `/api/v1/*/xml` de Lycet usando un script de prueba temporal fuera del repositorio, contra Greenter 5.4.0 (rama `master`, en un `git worktree` que luego se eliminó) y Greenter 5.5.0 (rama actual).

- **Mismo XML en 5.4 y 5.5** para boleta, resumen, baja y guía de remisión. La factura y la nota difieren en lo siguiente.
- **Diferencia 1:** la dirección del cliente ahora escribe `CityName`, `CountrySubentity` y `District` cuando vienen informados. Antes se omitían. `MapClient` solo envía `Direccion` y `CodigoPais`, así que **su aplicación no cambia**.
- **Diferencia 2:** la descripción del motivo de la nota de crédito pasa a ir en `CDATA`. No cambia el contenido.
- **Los campos nuevos de Greenter 5.5 no pasan por Lycet.** Enviarlos produce **HTTP 500** con "You must define a type for Greenter\Model\...::$campo". Se probaron `incoterm`, `contrato`, `participantes`, `direccionDestino`, `medioPago`, `agenteVentas`, `client.nombreComercial`, `transporteCarga` y, en el resumen, `clienteNombre` y `gratuitas`. `porcentajeIgv` del resumen sí funciona (HTTP 200).
- **Sin datos de producto:** el payload de ejemplo de Lycet no trae `codProdSunat`, por lo que Lycet no lo exige.
- **Suite de pruebas:** 102 pruebas, 285 aserciones, OK. `composer check-platform-reqs` OK con PHP 8.3.36.
- **Seguridad de dependencias:** `composer audit --no-dev` pasó de 57 avisos (12 paquetes) en `master` a 36 (11 paquetes).
- **No se validó el XML contra el XSD** ni se probó contra el entorno beta de SUNAT.

## 8. Lo no verificado y cómo cerrarlo

| Pendiente | Cómo cerrarlo |
|---|---|
| **Excel de reglas de validación** (versiones 26.08.2026 y 06.11.2026). `cpe.sunat.gob.pe` responde 403 a descargas automáticas. | Descargarlo a mano de https://cpe.sunat.gob.pe/guias-y-manuales y comparar las hojas Factura2_0, Boleta2_0, NotaCredito2_0, NotaDebito2_0 y Resumen. |
| **Anexos I a XXII de la RS 48** (no vienen en el PDF) | Descargarlos del portal de SUNAT. Sirven para confirmar si algún campo existente se volvió obligatorio. |
| Obligatoriedad exacta de `clienteNombre` en el resumen | Hoja de resumen diario del Excel, campo 10.3 y ERR-2022. |
| Si el plazo de 3 días para factura y notas cambió | Texto anterior de la RS 097-2012 art. 12. |
| Plazos de retención, percepción y GRE | RS 037-2002, RS 128-2002, RS 058-2006 y RS 000123-2022. |
| Interpretación de "tasa de 15%" | Hojas de reglas de IGV/IVAP. Confirmar si afecta a clientes MYPE de restaurantes u hoteles. |
| Prueba real | Emitir factura, boleta y nota en el beta de SUNAT y en el OSE con el Código de Producto SUNAT. |

Las fuentes para el Código de Producto SUNAT y para los cambios al Catálogo 11 son **secundarias** (OSE Nubefact, PeruSoftware, Nibble, GitHub de terceros). Coinciden entre sí, pero no son la hoja oficial.

## 9. Plan ordenado de cambios

| # | Cambio | Dónde | Prueba |
|---|---|---|---|
| 1 | Descargar el Excel de validaciones y los anexos de la RS 48; confirmar los puntos de la sección 8 | Manual | Revisión de las hojas de factura, boleta, nota y resumen |
| 2 | Agregar el Catálogo 25 al artículo y mapear `CodProdSunat` | `Articulo`, `VwVentaCpeDet`, `LycetDocumentFactory.MapDetails` | Test en `LycetDocumentFactory_Tests`: el JSON incluye `codProdSunat` de 8 dígitos |
| 3 | Cargar el código a todos los artículos activos y bloquear envíos sin él | Datos y capa de aplicación | Emitir en beta de SUNAT y del OSE; esperar CDR aceptada sin observaciones 4332 ni 4337 |
| 4 | Decidir si el resumen diario está en uso; si lo está, hacer el mapeo de la sección 5 y las propiedades de la sección 6 | Lycet y SDK | `SerializerMappingTest` y un resumen con una línea gratuita (códigos 06 a 09) en beta |
| 5 | Subir la dependencia mínima de PHP a 8.1 y el CI | `composer.json`, `.github/workflows` | Pipeline verde |
| 6 | Revisar controles de notas: montos contra el original, una nota por documento, motivos de los Catálogos 09 y 10 | Aplicación | Pruebas de NC mayor al original (debe fallar en origen) |
| 7 | Actualizar el plan de contingencia: solo papel o imprenta autorizada, con declaración jurada en 7 días | Operación | Procedimiento revisado |
| 8 | Confirmar con los clientes si alguno es MYPE de restaurante u hotel (tasa de 15%) | Negocio | Respuesta por cliente |
| 9 | Desplegar Lycet 5.5 en un entorno de pruebas antes de producción | Despliegue | Pruebas de la suite y de XML con un certificado real |

## 10. Fuentes

- RS 000048-2026/SUNAT: https://www.sunat.gob.pe/legislacion/superin/2026/000048-2026.pdf
- RS 000143-2026/SUNAT (posterga la RS 48): https://www.sunat.gob.pe/legislacion/superin/2026/000143-2026.pdf
- RS 000108-2026/SUNAT (GRE): https://www.sunat.gob.pe/legislacion/superin/2026/000108-2026.pdf
- RS 000124-2026/SUNAT (ticket de salida portuario): https://www.sunat.gob.pe/legislacion/superin/2026/000124-2026.pdf
- Greenter v5.5.0 y PRs #285 a #300: https://github.com/thegreenter/greenter/releases/tag/v5.5.0
- Nubefact, reglas aplazadas (27-jul-2026): https://www.nubefact.com/blog/actualizaciones-sunat/sunat-aplaza-algunas-reglas-de-validacion-para-comprobantes-electronicos-hasta-el-1-de-enero-de-2027
- Nubefact, reglas actualizadas al 25-nov-2026: https://www.nubefact.com/blog/actualizaciones-sunat/sunat-nuevas-reglas-de-validacion-para-comprobantes-electronicos-actualizado-al-25-11-2026
- Nubefact, reglas GRE desde el 1-jun-2026: https://www.nubefact.com/blog/actualizaciones-sunat/nuevas-reglas-de-validacion-para-guias-de-remision-electronica-gre-desde-el-1-de-junio-de-2026
- PeruSoftware, Código de Producto SUNAT 2027: https://perusoftware.net.pe/blog/codigo-producto-sunat-catalogo-25-enero-2027
- Nibble, aplazamiento del Código de Producto: http://nibble.pe/blog?post=actualizacion-sunat-aplaza-codigo-producto-enero-2027
- SUNAT, IGV de MYPE de restaurantes y hoteles: https://emprender.sunat.gob.pe/principales-impuestos/imp-general-las-ventas-igv/reduccion-igv-para-restaurantes-hoteles
- SUNAT, guías y manuales (Excel de validaciones): https://cpe.sunat.gob.pe/guias-y-manuales
