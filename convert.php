<?php
/**
 * Convierte un certificado .p12/.pfx a .pem (certificado + clave privada sin cifrar).
 *
 * Uso:
 *   php convert.php <archivo.p12|pfx> [password] [salida.pem]
 *
 * - Si no se pasa el password, se pide por consola (evita dejarlo en el historial).
 * - Si no se pasa la salida, se genera junto al .p12 como <RUC>-cert.pem
 *   (RUC leído del certificado) o <nombre>.pem si no se encuentra el RUC.
 * - Los .p12 antiguos (RC2-40 / 3DES) fallan en OpenSSL 3 con
 *   "error:0308010C:digital envelope routines::unsupported". En ese caso el script
 *   se vuelve a ejecutar con el proveedor "legacy" de OpenSSL que trae PHP
 *   (extras/ssl/legacy.dll), sin tocar php.ini.
 */

const LEGACY_FLAG = 'CONVERT_P12_LEGACY';
const PASSWORD_ENV = 'CONVERT_P12_PASSWORD';

function fail(string $message): void
{
    fwrite(STDERR, "ERROR: $message" . PHP_EOL);
    exit(1);
}

function openssl_errors(): string
{
    $errors = [];
    while ($error = openssl_error_string()) {
        $errors[] = $error;
    }

    return implode(PHP_EOL, $errors);
}

function is_legacy_error(string $errors): bool
{
    return stripos($errors, 'unsupported') !== false || stripos($errors, '0308010C') !== false;
}

function find_ruc(array $x509): ?string
{
    $subject = $x509['subject'] ?? [];
    $candidates = [];
    foreach (['organizationIdentifier', 'OU', 'serialNumber', 'CN'] as $field) {
        foreach ((array)($subject[$field] ?? []) as $value) {
            $candidates[] = (string)$value;
        }
    }
    foreach ($candidates as $value) {
        if (preg_match('/(?<!\d)(10|15|17|20)\d{9}(?!\d)/', $value, $match)) {
            return $match[0];
        }
    }

    return null;
}

/**
 * Re-ejecuta este script con el proveedor legacy de OpenSSL activado.
 */
function run_with_legacy_provider(array $argv, string $password): int
{
    $modules = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl';
    if (!is_file($modules . DIRECTORY_SEPARATOR . 'legacy.dll') && !is_file($modules . DIRECTORY_SEPARATOR . 'legacy.so')) {
        fail("El .p12 usa cifrado antiguo y no se encontró el módulo legacy de OpenSSL en $modules." . PHP_EOL
            . 'Alternativa: openssl pkcs12 -legacy -in archivo.p12 -out salida.pem -nodes');
    }

    $cnf = tempnam(sys_get_temp_dir(), 'p12');
    file_put_contents($cnf, implode(PHP_EOL, [
        'openssl_conf = openssl_init',
        '[openssl_init]',
        'providers = provider_sect',
        '[provider_sect]',
        'default = default_sect',
        'legacy = legacy_sect',
        '[default_sect]',
        'activate = 1',
        '[legacy_sect]',
        'activate = 1',
        '',
    ]));

    $env = getenv();
    $env['OPENSSL_CONF'] = $cnf;
    $env['OPENSSL_MODULES'] = $modules;
    $env[LEGACY_FLAG] = '1';
    $env[PASSWORD_ENV] = $password;

    // El password viaja por variable de entorno, no por la línea de comandos.
    $args = [$argv[1]];
    if (isset($argv[3])) {
        $args[] = $argv[3];
    }

    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open(array_merge([PHP_BINARY, __FILE__], $args), $descriptors, $pipes, null, $env);
    if (!is_resource($process)) {
        @unlink($cnf);
        fail('No se pudo ejecutar PHP con el proveedor legacy.');
    }

    // Se reenvía la salida del proceso hijo para que no se pierda ni pise la del padre.
    fclose($pipes[0]);
    fwrite(STDOUT, stream_get_contents($pipes[1]));
    fwrite(STDERR, stream_get_contents($pipes[2]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    @unlink($cnf);

    return $code;
}

// ---------------------------------------------------------------------------

if (!extension_loaded('openssl')) {
    fail('La extensión openssl de PHP no está habilitada.');
}

$isChild = getenv(LEGACY_FLAG) === '1';

if ($isChild) {
    // Proceso hijo: argv = [script, p12, salida?]
    $input = $argv[1] ?? '';
    $output = $argv[2] ?? null;
    $password = (string)getenv(PASSWORD_ENV);
} else {
    if ($argc < 2) {
        fwrite(STDERR, 'Uso: php convert.php <archivo.p12|pfx> [password] [salida.pem]' . PHP_EOL);
        exit(1);
    }
    $input = $argv[1];
    $password = $argv[2] ?? null;
    $output = $argv[3] ?? null;

    if ($password === null) {
        fwrite(STDOUT, 'Password del certificado: ');
        $password = rtrim((string)fgets(STDIN), "\r\n");
    }
}

if (!is_file($input)) {
    fail("No existe el archivo: $input");
}

$pfx = file_get_contents($input);
$certs = [];

if (!openssl_pkcs12_read($pfx, $certs, $password)) {
    $errors = openssl_errors();

    if (!$isChild && is_legacy_error($errors)) {
        echo 'Cifrado antiguo detectado (RC2/3DES). Reintentando con el proveedor legacy de OpenSSL...' . PHP_EOL;
        exit(run_with_legacy_provider([$argv[0], $input, $password, $output], $password));
    }

    if (stripos($errors, 'mac verify failure') !== false) {
        fail('Password incorrecto.');
    }

    fail("No se pudo leer el certificado." . PHP_EOL . $errors);
}

if (empty($certs['cert']) || empty($certs['pkey'])) {
    fail('El archivo no contiene certificado y clave privada.');
}

if (!openssl_x509_check_private_key($certs['cert'], $certs['pkey'])) {
    fail('La clave privada no corresponde al certificado.');
}

$x509 = openssl_x509_parse($certs['cert']);
$ruc = find_ruc($x509 ?: []);

if ($output === null) {
    $name = $ruc ? "$ruc-cert" : pathinfo($input, PATHINFO_FILENAME);
    $output = dirname($input) . DIRECTORY_SEPARATOR . $name . '.pem';
}

$pem = rtrim($certs['cert']) . PHP_EOL . rtrim($certs['pkey']) . PHP_EOL;

if (file_put_contents($output, $pem) === false) {
    fail("No se pudo escribir: $output");
}

echo 'PEM generado: ' . $output . PHP_EOL;
echo 'Titular:      ' . ($x509['subject']['O'] ?? $x509['subject']['CN'] ?? '-') . PHP_EOL;
echo 'RUC:          ' . ($ruc ?? 'no encontrado') . PHP_EOL;
echo 'Vence:        ' . date('Y-m-d H:i:s', $x509['validTo_time_t']) . PHP_EOL;

if ($x509['validTo_time_t'] < time()) {
    echo 'AVISO: el certificado está vencido.' . PHP_EOL;
}
