# Tarea: análisis de aplicabilidad de Greenter 5.5 y la RS 000048-2026/SUNAT para mis clientes

Entrega un INFORME + PLAN. No edites ningún archivo del código, salvo el informe indicado al final.

## 1. Contexto

Mis clientes emiten comprobantes electrónicos en el mercado interno, y venden y compran productos y servicios sencillos. Mi arquitectura es:
- Cliente WinForms (DevExpress) -> backend ASP.NET Core (.NET 9) -> Lycet (PHP/Symfony + Greenter) -> SUNAT directo u OSE (por ejemplo Nubefact), según el cliente.
- Lycet está en C:\laragon\www\lycet, en la rama local chore/update-greenter-5.5. Tiene cambios sin commit: Greenter 5.5.0 y arreglos en FormattedSigner, SeeFactory, services.yaml y el test FormattedSignerTest. NO hagas commit ni push.
- El SDK .NET está en D:\Source\KhillayPeru\aspnet-core\src\Lycet.Sdk (.NET 9, System.Text.Json con camelCase y nulos omitidos). Lee primero su CLAUDE.md. Lo consumen LycetDocumentFactory y ElectronicBillingVentaAppService, que están fuera de este SDK. Solo léelo, no lo modifiques.
- Los servidores de los clientes usan PHP 8.3 o superior.

Lo que ya está establecido (no lo re-investigues, solo úsalo):
- La RS 000048-2026/SUNAT (26-mar-2026) rige desde el 1-ago-2026, y algunos artículos desde el 1-nov-2026. URL: https://www.sunat.gob.pe/legislacion/superin/2026/000048-2026.pdf. El PDF NO incluye los Anexos I a XXII.
- La resolución crea el DAE-SEAE (aeroportuario) y el DOAE (documento de atribución, solo para operadores de consorcio). Ninguno aplica a mis clientes: quedan fuera del análisis.
- Lo que sí aplica a mi perfil: plazos de envío (factura y notas hasta 3 días calendario; baja y resumen diario hasta 7), regla de contingencia solo con papel o imprenta autorizada (art. 8.1 de la RS 300-2014), y la modificación de los Anexos 1, 2, 3, 4, 5-A, 6, 8, 9, 9-A y 10 de la RS 097-2012 y de los Anexos B y C de la RS 117-2017 (OSE). Esas modificaciones llegaron para dar más información a las propuestas del SIRE.
- Greenter v5.5.0 (27-nov-2026) dice alinearse al Excel de validaciones de SUNAT publicado el 26-ago-2026. Sus PRs relevantes están en github.com/thegreenter/greenter: #285 (ICBPER), #286, #287, #288 (Incoterm), #289 (detracción de transporte de carga), #290 (contrato de colaboración y participantes, reglas 3497, 3498 y 3499), #291 (BVME ferroviario), #292 y #295 (guía de remisión), #293 (Zofratacna).
- Los modelos nuevos de Greenter 5.5 NO están mapeados todavía en config/serializer/*.yml ni en public/swagger.yaml de Lycet.

Perfil de mis clientes (usa esto para decidir aplicabilidad):
- Emiten: factura, boleta, nota de crédito y de débito, guía de remisión (GRE), resumen diario, comunicación de baja, retención y percepción.
- No tienen: exportaciones ni Incoterm, transporte de carga ni ferroviario, zonas francas (Zofratacna), consorcios o joint ventures, ni operaciones aeroportuarias.
- Trata cada punto como "no aplica" salvo que encuentres una regla que lo vuelva obligatorio para este perfil.

## 2. Qué debes verificar

A) Para cada uno de estos seis puntos, responde: ¿aplica a mi perfil? ¿Es obligatorio, condicional u opcional? ¿Qué regla o código de error de SUNAT lo exige? ¿Lycet lo expone hoy?
  1. Contrato de colaboración y participantes
  2. Incoterm
  3. Detracción de transporte de carga
  4. Medio de pago del BVME ferroviario
  5. Dirección de destino en Zofratacna
  6. Autorizaciones y contenedores en guía de remisión
  Verifica además los cambios de #292 y #295 (guía de remisión) que no sean de esos dos conceptos, como georreferencia, GTIN y número MTC vacío.

B) Cambios de Greenter 5.5 y de SUNAT que SÍ pueden afectar a mi perfil aunque no sean campos "especiales":
  - Retención y percepción (#287): urbanización, nombre comercial, domicilio, redondeo, error ERR-2548.
  - Resumen diario (#287): nodo del adquirente, razón social, operaciones gratuitas del Catálogo 11 (códigos 06 a 09), IGV de gratuitas. Revisa también la derogación del ítem 5 del Catálogo 11 que hace la RS 48.
  - ICBPER (#285), si vendo bolsas plásticas.
  - Cualquier campo que el Excel de validaciones del 26-ago-2026 haya vuelto OBLIGATORIO para factura, boleta, notas, resumen, baja, retención, percepción o guía con respecto a lo que hoy acepta Lycet.
  Aquí está lo más importante: ¿hay algo que, sin que yo cambie nada, haría que SUNAT u OSE rechacen mis documentos actuales?

C) Plazos que debo respetar, con su fuente (artículo, resolución). Cubre al menos:
  - factura y notas
  - boleta y resumen diario
  - comunicación de baja
  - retención y percepción, y sus reversiones
  - guía de remisión remitente y transportista (GRE API)
  - diferencias entre SUNAT directo y OSE
  - la contingencia con papel o imprenta autorizada
  Indica qué plazos cambiaron por la RS 48 y cuáles solo están reproducidos en su texto. Si no puedes distinguirlo, dilo.

D) "Últimas modificaciones de SUNAT": busca en línea otras resoluciones y novedades de 2026 sobre el SEE, la GRE, las validaciones, los catálogos y la versión de UBL que puedan afectar a mi perfil. Revisa:
  - el portal de SUNAT (sección de facturación electrónica: validaciones, catálogos, anexos)
  - el Excel de reglas de validación del 26-ago-2026
  - los releases y PRs de thegreenter/greenter y thegreenter/lycet
  - las notas del OSE Nubefact, si están publicadas

## 3. Método

1. Antes de nada: `git status` y `git branch --show-current` en Lycet. Confirma que estás en chore/update-greenter-5.5 y no toques .env, consulta-recepcion-guia-remision.md ni lycet.code-workspace.
2. Lee el código local, no solo los PRs:
   - vendor/greenter/core (modelos), vendor/greenter/xml/src/Xml/Templates (plantillas Twig), el validador de Greenter,
   - config/serializer/*.yml, public/swagger.yaml,
   - los JSON de ejemplo de tests/Resources/documents,
   - D:\Source\KhillayPeru\aspnet-core\src\Lycet.Sdk\Model y Api.
3. Prueba por evidencia, no solo por lectura: genera XML con los endpoints /xml (o con tests de PHPUnit) usando los JSON de ejemplo de mi perfil mínimo (factura, boleta, notas, resumen, baja, retención, percepción y GRE). Comprueba qué campos exige hoy el validador, qué cambia en el XML entre Greenter 5.4 y 5.5 (puedes comparar contra el composer.lock de master en un worktree o carpeta temporal fuera del repo), y si el XML sigue validando contra el XSD.
4. Para cada campo nuevo, determina el nombre de la propiedad en JSON según el mapeo JMS de Lycet y si el SDK de .NET ya la tiene. Como el SDK omite nulos, una propiedad nueva y opcional no debería romper el envío. Compruébalo en lugar de suponerlo.
5. PHP: usa C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64 y C:\laragon\bin\composer en el PATH. Si necesitas ejecutar tests de Lycet, usa `php bin/phpunit` y limpia la caché con `php bin/console cache:clear --env=test`. Si los tests fallan por vendor/bin/.phpunit, recrea la junction a vendor/symfony/phpunit-bridge.
6. Usa fuentes primarias (SUNAT, repos de Greenter) y cita siempre: URL, resolución y artículo, regla o código de error, PR. Si no puedes verificar algo, escribe "NO VERIFICADO" y explica qué hace falta para confirmarlo. No inventes reglas ni campos.
7. No modifiques composer.json, composer.lock, config, src, tests, public/swagger.yaml ni el SDK. Esta tarea es solo de análisis.

## 4. Entregable

Crea un único archivo: docs/analisis-sunat-greenter-5.5.md (no hagas commit). Con estas secciones:
1. Veredicto en 10 líneas o menos: ¿qué es NECESARIO y qué es SUFICIENTE cambiar en Lycet y en Lycet.Sdk? ¿Hay algo que rompa mis documentos actuales?
2. Tabla de los seis puntos (A): aplica, obligatoriedad (obligatorio, condicional u opcional), regla o código, expuesto en Lycet, impacto en el SDK.
3. Tabla de otros cambios que sí pueden afectarme (B): campo o regla, desde cuándo, documento afectado, qué hace Lycet hoy, qué hay que cambiar.
4. Tabla de plazos (C): documento, plazo, fuente, SUNAT directo y OSE, estado de verificación.
5. Cambios necesarios en Lycet (archivos concretos y su motivo) y los que NO son necesarios, con justificación.
6. Cambios en Lycet.Sdk: modelo por modelo, propiedad, tipo C# nullable, nombre JSON. Si la respuesta es "ningún cambio es necesario", demuéstralo con evidencia.
7. Riesgos de la actualización de dependencias (xmldsig 6.0.0, bacon-qr-code 3.x, twig 3.31, PHP) y cómo verificarlos antes de desplegar.
8. Lo NO verificado y cómo cerrarlo (por ejemplo, qué anexo o Excel descargar de SUNAT).
9. Plan ordenado de cambios, con pruebas para cada uno.

Al terminar, responde en el chat con un resumen de 15 líneas como máximo y espera mi aprobación antes de editar cualquier cosa.
