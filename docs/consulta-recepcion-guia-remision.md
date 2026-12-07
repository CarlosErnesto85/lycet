# Envío y consulta de recepción de la guía de remisión (lycet + lycet-demo-ts)

Documento extraído del código fuente de:

- **lycet** (PHP/Symfony): `C:\laragon\www\lycet`
- **lycet-demo-ts** (TypeScript/Node): `C:\laragon\www\lycet-demo-ts`

> La "consulta de recepción" de la guía no existe con ese nombre en el código: se implementa como
> **consulta de estado del ticket** (`status` en la API de lycet, `consultarEnvio` en la librería
> Greenter, comando `ticket` en el CLI). La guía se envía por la **API GRE** de SUNAT/OSE (no por SOAP),
> por lo que la respuesta al envío es un `ticket` y el CDR se obtiene después consultando ese ticket.

---

## 1. Resumen del flujo

```
lycet-demo-ts                              lycet                              SUNAT / OSE (API GRE)
-------------                              -----                              ---------------------
examples/guia-remision.ts
  build() -> JSON Despatch
        |
        | POST /api/v1/despatch/send?token=...
        | { ...JSON... }
        +---------------------------------> DespatchController::send()
                                              |  JMS Serializer -> Despatch
                                              |  SeeApiFactory::build(ruc) -> Greenter\Api
                                              |  Api::send(): XML -> firma -> ZIP -> base64+hash
                                              +--------------------------------> POST {API_URL}
                                              |                                  /contribuyente/gem/
                                              |                                  comprobantes/{filename}
                                              | <------------- ticket ----------+
        | <--- { xml, sunatResponse{ticket} }
        |
        | GET /api/v1/despatch/status?ticket=...&ruc=...&token=...
        +---------------------------------> DespatchController::status()
                                              |  Api::getStatus(ticket)
                                              +--------------------------------> GET {API_URL}
                                              |                                  /contribuyente/gem/
                                              |                                  comprobantes/envios/{ticket}
                                              | <---- codRespuesta / CDR --------+
        | <--- { success, code, cdrZip(base64), cdrResponse, error }
  waitTicket(): reintenta si code = 98
  Output::cdr() -> R-{nombre}.zip
```

> En modo test, `{API_URL}` = `https://gre-test.nubefact.com/v1` (proveedor de prueba GRE; ver §2.7).
> `AUTH_URL` apunta a la misma base para obtener el token OAuth.

---

## 2. Lado lycet (servidor PHP/Symfony)

### 2.1. Rutas y autenticación

Definidas por anotaciones en `src/Controller/v1/DespatchController.php`:

| Método | Ruta | Acción |
|---|---|---|
| `POST` | `/api/v1/despatch/send` | `send(SeeApiFactory $factory)` |
| `POST` | `/api/v1/despatch/xml` | `xml()` → solo XML firmado |
| `POST` | `/api/v1/despatch/pdf` | `pdf()` → solo PDF |
| `GET`  | `/api/v1/despatch/status` | `status(Request $request, SeeApiFactory $factory)` |

Todas las rutas `/api/*` exigen `?token=<CLIENT_TOKEN>` (en beta:
`KhillayPeru_4B8543B7900C420086D5BB41D9326D9C`; ver §2.7) (`src/EventSubscriber/TokenSubscriber.php`,
líneas 28-45). El token se compara con el parámetro `token: '%env(CLIENT_TOKEN)%'` de
`config/services.yaml`.

### 2.2. Envío: `DespatchController::send()` (líneas 46-63)

```php
$document = $this->document->getDocument(Despatch::class);   // JSON -> objeto Greenter
$see      = $factory->build($document->getCompany()->getRuc()); // Api configurada por RUC
$result   = $see->send($document);                            // envía a la API GRE
$xml      = $see->getLastXml();                                // XML firmado

$data = ['xml' => $xml, 'sunatResponse' => $result];

return new JsonResponse($this->serializer->serialize($data, 'json'), 200, [], true);
```

Puntos clave:

1. **Deserialización**: `DocumentRequestInterface::getDocument()` → `DocumentRequestParser::getObject()`
   (`src/Service/DocumentRequestParser.php`, líneas 36-54). Lee el body crudo, acepta tanto el JSON plano
   como un envoltorio `{"document": {...}}`, y usa JMS Serializer con los mapas
   `config/serializer/Despatch.*.yml` (por ejemplo `Despatch.Despatch.yml` mapea `version`, `tipoDoc`,
   `serie`, `correlativo`, `fechaEmision`, `company`, `destinatario`, `envio`, `details`, `name`, ...).
   Los campos no mapeados se ignoran silenciosamente.
2. **El RUC se toma del documento** (`$document->getCompany()->getRuc()`), no de un parámetro de query.
3. **No se usa `DocumentRequest::send()`** (que es la vía SOAP para facturas): la guía usa
   `SeeApiFactory` + `Greenter\Api`, porque pertenece a la API GRE.
4. A diferencia de `DocumentRequest::send()`, esta respuesta **no incluye `hash`** y **no codifica el CDR**
   en base64 (en el envío GRE aún no hay CDR: solo hay ticket).

### 2.3. Construcción de la `Api` GRE: `SeeApiFactory` (`src/Service/SeeApiFactory.php`)

- `build(?string $ruc)`:
  - Si el RUC está en `data/empresas.json` → `buildForCompany($company)`: crea una instancia nueva de
    `Greenter\Api` porque los endpoints solo se aceptan en el constructor.
  - Si no → configura la instancia compartida inyectada con los valores globales de `.env`.
- `buildForCompany()` (líneas 54-71):
  - Endpoints: `auth = resolve(company, 'AUTH_URL')`, `cpe = resolve(company, 'API_URL')`.
  - Reutiliza el `SignedXml` inyectado (`FormattedSigner`, ver `config/services.yaml` líneas 95-105 y 142-150)
    para que el XML firmado conserve el formato del fork.
  - `setBuilderOptions(['cache' => $cacheDir])`.
  - Clave SOL: `SOL_USER` se divide en RUC (`substr(0,11)`) + usuario (`substr(11)`), con `SOL_PASS`.
  - Certificado: `resolveCertificate($company)`.
  - Credenciales OAuth: `CLIENT_ID` / `CLIENT_SECRET`.
- `configureSeeWithEnv()` (líneas 73-79): misma configuración pero leyendo `EnvConfigProvider` (.env)
  y el certificado global `data/cert.pem` vía `FileConfigProvider`.

**Cadena de resolución de configuración** (`src/Service/CompanyConfigResolver.php`, líneas 13-60 y 135-160):

```
entorno activo (environments[<name>][key])
  -> raíz de la empresa (company[key])
    -> preset SUNAT si el entorno es "beta" o "production"
       (GUIA_BETA / GUIA_PRODUCCION; GRE: solo producción -> AUTH_URL y API_URL oficiales)
         -> .env (solo ENV_KEYS = SOL_USER, SOL_PASS, FE_URL, RE_URL, GUIA_URL,
                  AUTH_URL, API_URL, CLIENT_ID, CLIENT_SECRET)
```

Endpoints GRE de producción por defecto (constantes del resolver):

```php
GRE_AUTH_PRODUCCION = 'https://api-seguridad.sunat.gob.pe/v1';
GRE_API_PRODUCCION  = 'https://api-cpe.sunat.gob.pe/v1';
```

> SUNAT no tiene beta oficial de la API GRE; el proyecto usa el proveedor de prueba de Nubefact
> (`https://gre-test.nubefact.com/v1`) configurado en `AUTH_URL` / `API_URL` del entorno `beta` y en `.env`.
> Por eso `beta` no tiene preset GRE y cae a `.env`. Detalle completo en §2.7.

### 2.4. Qué hace `Greenter\Api` por debajo

`vendor/greenter/lite/src/Greenter/Api.php`:

```php
public function send(DocumentInterface $document): ?BaseResult
{
    $builder = (new XmlBuilderResolver($this->options))->find(get_class($document));
    $xml = $builder->build($document);
    $this->lastXml = $this->signer->signXml($xml);     // firma con el certificado
    return $this->sendXml($document->getName(), $this->lastXml);
}

public function getStatus(?string $ticket): StatusResult
{
    return $this->createSender()->status($ticket);
}
```

`createSender()` obtiene un token OAuth (vía `ApiFactory::create()`) y devuelve `GreSender`.
`vendor/greenter/ws/src/Api/ApiFactory.php` (líneas 50-91):

- `getToken(grant_type='password', scope='https://api-cpe.sunat.gob.pe', client_id, client_secret,
  username=RUC+SOL_USER, password=SOL_PASS)` contra `{AUTH_URL}/clientessol/{client_id}/oauth2/token/`.
- El token se cachea en `InMemoryStore` mientras falten más de 600 s para expirar.
- Con el token se crea `CpeApi` apuntando a `{API_URL}`.

`vendor/greenter/ws/src/Api/GreSender.php`:

- **`send()`** (líneas 31-51): comprime el XML en un ZIP, construye `CpeDocument` con
  `nomArchivo = {filename}.zip`, `arcGreZip = base64(zip)` y `hashZip = sha256(zip)`;
  llama a `enviarCpe($filename, $document)` y guarda `$response->getNumTicket()` en `SummaryResult::ticket`.
- **`status()` / consulta de recepción** (líneas 53-106): llama a `consultarEnvio($ticket)` y procesa:
  - `codRespuesta = '98'` → `StatusResult` con `error = Error('98', 'En proceso')` (aún sin CDR).
  - `codRespuesta = '0'` o `'99'` → proceso terminado; si hay error SUNAT lo copia; si
    `indCdrGenerado === '1'`, decodifica `arcCdr` de base64 y llena `cdrZip` + `cdrResponse` (con
    `success = true`).
  - Excepciones API: 422 → primer error de validación; 500 → `CpeError`; resto → `Error('API', mensaje)`.

Rutas GRE generadas (`vendor/greenter/gre-api/src/Api/CpeApi.php`):

| Operación | Verbo y ruta relativa |
|---|---|
| `enviarCpe` | `POST {API_URL}/contribuyente/gem/comprobantes/{filename}` |
| `consultarEnvio` | `GET {API_URL}/contribuyente/gem/comprobantes/envios/{numTicket}` |

### 2.5. Consulta de recepción: `DespatchController::status()` (líneas 92-108)

```php
$ticket = $request->query->get('ticket');
if (empty($ticket)) {
    return new JsonResponse(['message' => 'Ticket Requerido'], 400);
}
$see    = $factory->build($request->query->get('ruc'));  // RUC => entorno/credenciales/endpoints
$result = $see->getStatus($ticket);                       // consulta de recepción

if ($result->isSuccess()) {
    $result->setCdrZip(base64_encode($result->getCdrZip())); // CDR zip -> base64 para JSON
}

return new JsonResponse($this->serializer->serialize($result, 'json'), 200, [], true);
```

- Parámetros obligatorios: `ticket`; opcional: `ruc` (si falta se usa la configuración global).
- **El ticket solo existe en el servicio (entorno) donde se envió el documento**: por eso el CLI envía
  el `ruc` y advierte que la empresa debe tener activo el mismo entorno.
- Forma de la respuesta (`StatusResult`, `vendor/greenter/core/src/Core/Model/Response/StatusResult.php`):
  `success`, `error{code,message}`, `ticket`, `code` (`0` / `98` / `99`), `cdrZip` (base64),
  `cdrResponse{id,code,description,notes,...}`.

### 2.6. Lo que NO es esta consulta

- `ConsultCdrServiceFactory` (`src/Service/ConsultCdrServiceFactory.php`) es para **facturas/notas**:
  usa SOAP `SunatEndpoints::FE_CONSULTA_CDR . '?wsdl'` y lo invoca
  `InvoiceController::status()` / `NoteController::status()` con `ruc`, `tipo`, `serie`, `numero`.
- `SummaryController`, `VoidedController` y `ReversionController` también consultan por ticket, pero con
  SOAP (`See::getStatusViaTicket` vía `SeeFactory`), no con la API GRE.

### 2.7. URLs de test para guías de remisión (API GRE)

**URLs locales de lycet (las que llama el CLI):**

| Propósito | Método y URL |
|---|---|
| Enviar guía | `POST http://lycet.pe:8000/api/v1/despatch/send?token=KhillayPeru_4B8543B7900C420086D5BB41D9326D9C` |
| Consultar recepción (ticket) | `GET http://lycet.pe:8000/api/v1/despatch/status?ticket=<ticket>&ruc=20454651015&token=KhillayPeru_4B8543B7900C420086D5BB41D9326D9C` |

**URLs del proveedor GRE en modo test** (configuración real del repositorio):

| Config key | Valor |
|---|---|
| `AUTH_URL` | `https://gre-test.nubefact.com/v1` |
| `API_URL` | `https://gre-test.nubefact.com/v1` |

Rutas finales que arma Greenter sobre esa base:

| Operación | Método y URL completa |
|---|---|
| Obtener token OAuth | `POST https://gre-test.nubefact.com/v1/clientessol/test-85e5b0ae-255c-4891-a595-0b98c65c9854/oauth2/token/` |
| Enviar guía | `POST https://gre-test.nubefact.com/v1/contribuyente/gem/comprobantes/{filename}` |
| Consultar recepción / estado del envío | `GET https://gre-test.nubefact.com/v1/contribuyente/gem/comprobantes/envios/{numTicket}` |

Ejemplo con los valores del flujo (credenciales beta reales del repositorio):

```text
POST https://gre-test.nubefact.com/v1/clientessol/test-85e5b0ae-255c-4891-a595-0b98c65c9854/oauth2/token/
POST https://gre-test.nubefact.com/v1/contribuyente/gem/comprobantes/20454651015-09-T001-121.zip
GET  https://gre-test.nubefact.com/v1/contribuyente/gem/comprobantes/envios/1794809798016
```

#### Credenciales y tokens de prueba (beta)

| Dato | Valor beta | Origen |
|---|---|---|
| Token de la API de lycet (`LYCET_TOKEN`, `CLIENT_TOKEN` efectivo) | `KhillayPeru_4B8543B7900C420086D5BB41D9326D9C` | `lycet/.env.local.php` línea 12 (el `CLIENT_TOKEN=123456` de `lycet/.env` línea 30 queda sobrescrito) y `lycet-demo-ts/.env` línea 5 |
| `AUTH_URL` / `API_URL` | `https://gre-test.nubefact.com/v1` | `lycet/.env` 37-38, `.env.local.php` 18-19, `.env.test` 15-16 y `data/empresas.json` → `environments.beta` |
| `CLIENT_ID` | `test-85e5b0ae-255c-4891-a595-0b98c65c9854` | `lycet/.env` 39, `.env.local.php` 20 y `data/empresas.json` → `environments.beta` |
| `CLIENT_SECRET` | `test-Hty/M6QshYvPgItX2P0+Kw==` | `lycet/.env` 40, `.env.local.php` 21 y `data/empresas.json` → `environments.beta` |
| `GRE_RUC` | vacío en `.env` → usa `EMISOR_RUC=20454651015` | `lycet-demo-ts/.env` líneas 9 y 14 |
| `SOL_USER` (RUC 20454651015, beta) | `20454651015MODDATOS` | `data/empresas.json` → `20454651015` → `environments.beta` |
| `SOL_PASS` (RUC 20454651015, beta) | `MODDATOS` | `data/empresas.json` → `20454651015` → `environments.beta` |
| Fallback global si el RUC no está en `empresas.json` | `SOL_USER=20161515648MODDATOS`, `SOL_PASS=MODDATOS` | `lycet/.env.local.php` líneas 13-14 |
| `LYCET_ENVIRONMENT` | `beta` | `lycet-demo-ts/.env` línea 19 |

El usuario OAuth que envía Greenter es el `SOL_USER` completo: `20454651015MODDATOS` (el factory
separa los 11 dígitos del RUC y el sufijo usuario, y `Api::setClaveSOL()` los vuelve a concatenar).
El `scope` sigue siendo `https://api-cpe.sunat.gob.pe` aunque el host sea de prueba.

> Estos valores son **solo de beta/homologación**. Las credenciales de `environments.production` de
> `data/empresas.json` se omiten deliberadamente de este documento.

**No confundir con:**

- `GUIA_URL` en beta: `https://e-beta.sunat.gob.pe/ol-ti-itemision-guia-gem-beta/billService` es SOAP
  (`SeeFactory` / `CompanyConfigResolver::urlKeyForClass()`). **`DespatchController` no la usa**: las
  guías de este flujo van por la API GRE (`AUTH_URL` / `API_URL`).
- Producción (SUNAT oficial): `AUTH_URL=https://api-seguridad.sunat.gob.pe/v1`,
  `API_URL=https://api-cpe.sunat.gob.pe/v1`.
- Los ejemplos `https://api-test-seguridad.sunat.gob.pe/v1` y `https://api-test.sunat.gob.pe/v1` que
  aparecen en el `README.md` de lycet son solo ilustrativos de un OSE; esos hosts no existen, por lo que
  **no se usan** para el modo test (ver `README.md` de lycet-demo-ts, resultados de prueba del 2026-11-06).

> Resultado registrado: 5/5 guías aceptadas en `https://gre-test.nubefact.com/v1` (2026-11-06).

---

## 3. Lado lycet-demo-ts (cliente CLI/TypeScript)

### 3.1. Tipo de documento y selección de endpoint

`src/example.ts` (líneas 36-79) define `KINDS`:

```ts
despatch: { path: 'despatch', ticket: true, nombre: saleName },
// saleName = `${company.ruc}-${tipoDoc}-${serie}-${correlativo}`  p. ej. 2045...-09-T001-121
```

`ticket: true` indica que la respuesta del envío traerá ticket y que el CDR se obtiene con `/status`.

`src/examples/guia-remision.ts` construye el documento (`kind: 'despatch'`):

```ts
{
  version: '2022', tipoDoc: '09', serie: 'T001',
  correlativo: correlativo.comprobante('121'),
  fechaEmision: fecha(),
  company: shared.getGRECompany(),       // GRE_RUC (no EMISOR_RUC)
  destinatario: {...},
  envio: {
    codTraslado: '01', modTraslado: '01',
    fecTraslado: fecha(), fecEntregaBienes: fecha(),  // exigido por SUNAT (error 3617)
    pesoTotal: 12.5, undPesoTotal: 'KGM',
    llegada: {...}, partida: {...}, transportista: {...},
  },
  details: [{ cantidad: 2, unidad: 'ZZ', descripcion: 'PROD 1', codigo: 'PROD1' }],
}
```

`SharedStore::getGRECompany()` (`src/shared.ts`, líneas 36-42) toma `GRE_RUC` / `GRE_RAZON_SOCIAL` y
reutiliza la dirección de `getCompany()` porque la plantilla PDF de guía la exige.

### 3.2. Cliente HTTP: `src/lycet.ts`

```ts
async send(path: string, document: unknown): Promise<SendResponse> {
  const response = await this.request('POST', `${path}/send`, { body: document });
  return (await response.json()) as SendResponse;
}

async status(path: string, query: Query): Promise<SunatResult> {
  const response = await this.request('GET', `${path}/status`, { query });
  return (await response.json()) as SunatResult;
}
```

`request()` (líneas 96-122):

- Construye `new URL(`${baseUrl}/api/v1/${path}`)`, siempre añade `?token=<LYCET_TOKEN>` y luego los
  parámetros de query (omitiendo `undefined`/`''`).
- `POST` lleva `Content-Type: application/json` y `JSON.stringify(body)`.
- Errores HTTP → `LycetError` con el mensaje del JSON (`error`/`message`) o del `<title>` HTML de Symfony.

`src/models.ts` tipa la respuesta:

```ts
interface SunatResult {
  success: boolean;
  error?: SunatError | null;          // { code, message }
  cdrZip?: string | null;             // ZIP en base64
  cdrResponse?: CdrResponse | null;   // { id, code, description, notes, reference }
  ticket?: string | null;             // envíos con ticket (resumen, baja, reversion, guía)
  code?: string | null;               // 0 = procesado, 98 = en proceso, 99 = con errores
}
interface SendResponse { xml: string; hash?: string; sunatResponse: SunatResult; }
```

### 3.3. Envío y consulta automática al ejecutar un ejemplo

`src/runner.ts`, `runExample()` (líneas 70-135):

1. `example.build(ctx)` → JSON; `documentName()` calcula el nombre; guarda `{nombre}.json`.
2. `client.send('despatch', document)` → `POST /api/v1/despatch/send`.
3. Guarda `response.xml` en `{nombre}.xml` y valida `sunatResponse.success`; si hay error imprime
   `ERROR <code>: <message>` y falla.
4. Como `KINDS.despatch.ticket === true`, toma `result.ticket`, lo imprime y llama:
   `waitTicket(client, 'despatch', ticket, document.company.ruc)`.
5. `waitTicket()` (líneas 58-68) hace polling:

```ts
const TICKET_ATTEMPTS = 5;
const TICKET_DELAY_MS = 3000;

for (let attempt = 1; ; attempt++) {
  const status = await client.status(path, { ticket, ruc });   // GET /despatch/status
  if (status.code !== '98' || attempt >= TICKET_ATTEMPTS) return status;
  console.log(`  Ticket en proceso (98), reintento ${attempt}/${TICKET_ATTEMPTS - 1}...`);
  await sleep(TICKET_DELAY_MS);
}
```

6. Si `status.success`, `output.cdr(name, status.cdrZip)` decodifica el base64 y escribe
   `R-{nombre}.zip`; luego `printCdr()` clasifica el **código del CDR**:

| Código CDR | Estado impreso | ¿OK? |
|---|---|---|
| `0` | ACEPTADO | sí |
| `2000`–`3999` | RECHAZADO | no |
| `>= 4000` | ACEPTADO CON OBSERVACIONES | sí |
| otro | EXCEPCIÓN | no |

### 3.4. Comando `ticket`: consultar la recepción sin volver a enviar

`src/cli.ts`, `consultarTicket()` (líneas 176-233):

```bash
npm run demo -- ticket --tipo guia <ticket...> [--ruc RUC]
npm run demo -- ticket --tipo despatch <ticket...> [--ruc RUC]
```

- `TIPOS_TICKET` mapea `guia` (y `despatch`) → `'despatch'`; de ahí sale `KINDS[kind].path`.
- RUC por defecto: `config.gre.ruc` para guías (`EMISOR_RUC` para los demás documentos).
- Muestra `client.getCompany(ruc)` → entorno activo en lycet (recordatorio de que el ticket depende del entorno).
- Para cada ticket llama a `waitTicket()` (mismo polling que en `ejecutar`) y `printCdr()`.
- El nombre del CDR se arma desde `cdrResponse.id` del CDR: para guía
  `${ruc}-09-${id}` (p. ej. `2045...-09-T001-121`), o `${ruc}-ticket-${ticket}` si no hay ID.
- No envía nada: solo consulta.

### 3.5. Configuración y guardas de entorno

- `src/config.ts`: `LYCET_URL` (default `http://lycet.pe:8000`), `LYCET_TOKEN`, `GRE_RUC`,
  `GRE_RAZON_SOCIAL`, `LYCET_ENVIRONMENT` (default `beta`), `LYCET_SET_ENVIRONMENT`,
  `LYCET_ALLOW_PRODUCTION`, `DEMO_CORRELATIVO`, `OUTPUT_DIR`.
- `src/cli.ts::ejecutar()` (líneas 83-100) añade `GRE_RUC` al conjunto de RUCs cuando hay ejemplos
  `kind === 'despatch'`, y llama a `prepareEnvironments()`; al terminar restaura el entorno
  (`finally` + `SIGINT`).
- `src/guard.ts`: hosts de producción incluyen `api-seguridad.sunat.gob.pe` y `api-cpe.sunat.gob.pe`
  (API GRE). Un `send` a producción exige `LYCET_ALLOW_PRODUCTION=true` **y**
  `--confirmar-produccion`; los modos `xml`/`pdf` nunca contactan a SUNAT.

---

## 4. Ejemplos de petición (con credenciales beta del repositorio)

### Enviar la guía

```http
POST /api/v1/despatch/send?token=KhillayPeru_4B8543B7900C420086D5BB41D9326D9C HTTP/1.1
Host: lycet.pe:8000
Content-Type: application/json

{
  "version": "2022",
  "tipoDoc": "09",
  "serie": "T001",
  "correlativo": "121",
  "fechaEmision": "2026-11-27T10:00:00-05:00",
  "company": { "ruc": "20454651015", "razonSocial": "GREENTER S.A.C." },
  "destinatario": { "tipoDoc": "6", "numDoc": "20000000002", "rznSocial": "EMPRESA DEST 1" },
  "envio": {
    "codTraslado": "01", "modTraslado": "01",
    "fecTraslado": "2026-11-27T10:00:00-05:00",
    "fecEntregaBienes": "2026-11-27T10:00:00-05:00",
    "pesoTotal": 12.5, "undPesoTotal": "KGM",
    "llegada": { "ubigueo": "150101", "direccion": "AV LIMA" },
    "partida": { "ubigueo": "150203", "direccion": "AV ITALIA" },
    "transportista": { "tipoDoc": "6", "numDoc": "20000000002", "rznSocial": "TRANSPORTES S.A.C", "nroMtc": "0001" }
  },
  "details": [{ "cantidad": 2, "unidad": "ZZ", "descripcion": "PROD 1", "codigo": "PROD1" }]
}
```

Respuesta (lycet serializa `['xml' => ..., 'sunatResponse' => $result]`):

```json
{
  "xml": "<?xml version=\"1.0\" ...>",
  "sunatResponse": {
    "success": true,
    "ticket": "1794809798016",
    "code": null,
    "cdrZip": null,
    "cdrResponse": null,
    "error": null
  }
}
```

Llamada interna de lycet al proveedor de test (§2.7):

```http
POST https://gre-test.nubefact.com/v1/contribuyente/gem/comprobantes/20454651015-09-T001-121.zip
```

### Consultar la recepción (estado del ticket)

```http
GET /api/v1/despatch/status?ticket=1794809798016&ruc=20454651015&token=KhillayPeru_4B8543B7900C420086D5BB41D9326D9C HTTP/1.1
Host: lycet.pe:8000
```

Llamada interna de lycet al proveedor de test (§2.7):

```http
GET https://gre-test.nubefact.com/v1/contribuyente/gem/comprobantes/envios/1794809798016
```

Mientras está en proceso:

```json
{ "success": false, "code": "98", "error": { "code": "98", "message": "En proceso" }, "cdrZip": null }
```

Cuando termina:

```json
{
  "success": true,
  "code": "0",
  "cdrZip": "UEsDBBQAAAA...",
  "cdrResponse": { "id": "T001-121", "code": "0", "description": "La Guia de Remision fue aceptada", "notes": [] }
}
```

Equivalente en el CLI:

```bash
npm run demo -- ejecutar guia-remision            # envía + consulta ticket automáticamente
npm run demo -- ticket --tipo guia 1794809798016  # solo consulta la recepción
```

---

## 5. Notas y precauciones

1. **El RUC manda**: en `/send` se toma del JSON (`company.ruc`); en `/status` se recibe como query
   `ruc`. Sin coincidencia en `data/empresas.json`, lycet usa la configuración global (.env + cert.pem).
2. **El ticket liga documento y entorno**: en test el envío se hace con `beta` activo y contra
   `https://gre-test.nubefact.com/v1`, usando `GRE_RUC=20454651015` (vacío en `.env`, cae a `EMISOR_RUC`).
   Consultar con otro entorno, otro OSE o sin ese RUC no encuentra el envío. El CLI lo advierte en
   `consultarTicket()`.
3. **El CDR no llega en `/send`**: para las guías solo llega el ticket; el ZIP se obtiene en `/status`
   y lycet lo devuelve en base64 (`setCdrZip(base64_encode(...))`).
4. **`code` del ticket ≠ `code` del CDR**: el ticket usa `0/98/99` (API GRE); el CDR usa `0`,
   `2000–3999` (rechazo) y `>= 4000` (observaciones). El CLI separa ambas clasificaciones.
5. **Reintentos acotados**: `waitTicket()` hace como máximo 5 consultas con 3 s de espera; si sigue en
   `98`, el comando `ticket` permite relanzar la consulta más tarde sin reenviar la guía.
6. **Firma**: la API GRE usa el mismo `FormattedSigner` del fork (inyectado en `SeeApiFactory`), incluso
   cuando se crea una `Api` nueva por empresa.
7. **Dependencia de versión**: `fecEntregaBienes` solo se escribe en XML desde greenter/xml 5.3.0;
   SUNAT lo exige para transporte público (error 3617).

---

## 6. Índice de archivos consultados

**lycet**

- `src/Controller/v1/DespatchController.php` — endpoints send/status/xml/pdf.
- `src/Service/DocumentRequestParser.php`, `src/Service/DocumentRequest.php` — JSON → modelo Greenter (vía SOAP para otros documentos).
- `src/Service/SeeApiFactory.php`, `src/Service/SeeFactory.php`, `src/Service/ConsultCdrServiceFactory.php`.
- `src/Service/CompanyConfigResolver.php` — herencia de configuración por empresa/entorno.
- `src/EventSubscriber/TokenSubscriber.php`, `config/services.yaml`, `config/serializer/Despatch.*.yml`.
- `vendor/greenter/lite/src/Greenter/Api.php`, `vendor/greenter/ws/src/Api/{ApiFactory,GreSender}.php`,
  `vendor/greenter/gre-api/src/Api/CpeApi.php`, `vendor/greenter/core/src/Core/Model/Response/StatusResult.php`.
- `tests/Controller/v1/DespatchControllerTest.php`, `tests/Service/SeeApiFactoryTest.php`.
- `.env` (líneas 30-40), `.env.local.php` (12-21), `.env.test` (15-16),
  `data/empresas.json` (bloques `environments.beta` / `environments.production`) y `README.md`
  (sección "Entornos por empresa") — URLs y credenciales de test; las credenciales de producción
  se omiten. `lycet-demo-ts/.env` (líneas 2-19) — token, RUC y entorno usados por el CLI.

**lycet-demo-ts**

- `src/examples/guia-remision.ts`, `src/shared.ts`, `src/example.ts`, `src/models.ts`.
- `src/lycet.ts` (cliente HTTP), `src/runner.ts` (envío + polling), `src/cli.ts` (comandos `ejecutar` y `ticket`),
  `src/output.ts` (escritura del CDR), `src/config.ts`, `src/guard.ts`.
- `README.md` (secciones "Ticket", "Producción") y `CLAUDE.md`.
