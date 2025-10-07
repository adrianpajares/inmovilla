<?php
/**
 * Cliente genérico para la API de Inmovilla.
 *
 * Este archivo expone una serie de funciones auxiliares que permiten
 * construir peticiones compuestas a la API REST de Inmovilla. Se mantiene
 * compatibilidad con el comportamiento original, pero se añaden mejoras de
 * seguridad, saneado de datos y la posibilidad de añadir el usuario antes de
 * la contraseña cuando la API así lo requiera.
 */

if (!function_exists('inmovilla_reset_queue')) {
    /**
     * Reinicia el array de peticiones global utilizado por la API.
     */
    function inmovilla_reset_queue(): void
    {
        $GLOBALS['arrpeticiones'] = array();
    }
}

if (!function_exists('Procesos')) {
    /**
     * Encola una petición para la API de Inmovilla.
     */
    function Procesos($tipo, $posinicial, $numelementos, $where, $orden): void
    {
        if (!isset($GLOBALS['arrpeticiones']) || !is_array($GLOBALS['arrpeticiones'])) {
            $GLOBALS['arrpeticiones'] = array();
        }

        $queue = &$GLOBALS['arrpeticiones'];

        $queue[] = (string) $tipo;
        $queue[] = max(0, (int) $posinicial);
        $queue[] = max(0, (int) $numelementos);
        $queue[] = (string) $where;
        $queue[] = (string) $orden;
    }
}

if (!function_exists('PedirDatos')) {
    /**
     * Ejecuta las peticiones encoladas y recupera la respuesta de la API.
     *
     * Se soportan dos firmas de método para mantener compatibilidad hacia atrás:
     * - PedirDatos($numagencia, $password, $idioma, $json = 0)
     * - PedirDatos($numagencia, $usuario, $password, $idioma, $json = 0)
     */
    function PedirDatos($numagencia, $usuario, $password = null, $idioma = 1, $json = 0)
    {
        $argumentCount = func_num_args();

        // Compatibilidad con firma antigua: ($numagencia, $password, $idioma, $json)
        if (4 === $argumentCount && is_numeric($password) && (0 === $json || 1 === $json)) {
            $json = (int) $idioma;
            $idioma = (int) $password;
            $password = (string) $usuario;
            $usuario = '';
        } elseif (3 === $argumentCount) {
            $idioma = (int) $password;
            $password = (string) $usuario;
            $usuario = '';
        }

        $numagencia = trim((string) $numagencia);
        $usuario = trim((string) $usuario);
        $password = (string) $password;
        $idioma = (int) $idioma;
        $json = (int) (bool) $json;

        if ($numagencia === '' || $password === '') {
            return null;
        }

        $queue = $GLOBALS['arrpeticiones'] ?? array();
        $addnumagencia = $GLOBALS['addnumagencia'] ?? '';

        $credenciales = array($numagencia . $addnumagencia);
        if ($usuario !== '') {
            $credenciales[] = $usuario;
        }
        $credenciales[] = $password;
        $credenciales[] = $idioma;

        $texto = implode(';', $credenciales) . ';lostipos';

        foreach ($queue as $item) {
            $texto .= ';' . $item;
        }

        $texto = rawurlencode($texto);

        $parametros = 'param=' . $texto;
        $elDominio = $_SERVER['SERVER_NAME'] ?? '';
        if ($elDominio !== '') {
            $parametros .= '&elDominio=' . rawurlencode($elDominio);
        }

        $url = 'https://apiweb.inmovilla.com/apiweb/apiweb.php';

        $response = geturl($url, $json ? $parametros . '&json=1' : $parametros);

        inmovilla_reset_queue();

        if ($json) {
            return $response;
        }

        if (!empty($response)) {
            @eval($response);
        }

        return null;
    }
}

if (!function_exists('getClientIP')) {
    /**
     * Obtiene la IP real del cliente, incluso detrás de proxys conocidos.
     */
    function getClientIP(): string
    {
        $proxyHeaders = array(
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'HTTP_CF_CONNECTING_IP',
        );

        foreach ($proxyHeaders as $key) {
            if (!empty($_SERVER[$key])) {
                $ips = explode(',', (string) $_SERVER[$key]);
                $ip = trim($ips[0]);
                if ($ip !== '' && $ip !== ($_SERVER['REMOTE_ADDR'] ?? '')) {
                    return $ip;
                }
            }
        }

        return $_SERVER['REMOTE_ADDR'] ?? '';
    }
}

if (!function_exists('geturl')) {
    /**
     * Envía una petición POST mediante cURL.
     */
    function geturl($url, $campospost)
    {
        $headers = array(
            'Accept: text/xml,application/xml,application/xhtml+xml,text/html;q=0.9,text/plain;q=0.8,image/png,*/*;q=0.5',
            'Cache-Control: max-age=0',
            'Connection: keep-alive',
            'Keep-Alive: 300',
            'Accept-Charset: ISO-8859-1,utf-8;q=0.7,*;q=0.7',
            'Accept-Language: es-es,es;q=0.5,en-us;q=0.3,en;q=0.2',
            'Pragma:',
        );

        $ch = curl_init();
        $cookieFile = tempnam(sys_get_temp_dir(), 'inmovilla_cookie_');

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_HEADER, 0);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)');

        if ($campospost !== '') {
            $campospost .= '&ia=' . rawurlencode(getClientIP());
            curl_setopt($ch, CURLOPT_POSTFIELDS, $campospost);
        }

        $page = curl_exec($ch);
        $curlError = curl_error($ch);
        curl_close($ch);

        if (is_file($cookieFile)) {
            @unlink($cookieFile);
        }

        if (false === $page && defined('DEPURAR_API_INMOVILLA') && true === DEPURAR_API_INMOVILLA) {
            file_put_contents(
                __DIR__ . '/apiinmovilla.log',
                date('Y-m-d H:i:s') . ' - error_curl: ' . $curlError . PHP_EOL,
                FILE_APPEND
            );
        }

        if (defined('DEPURAR_API_INMOVILLA') && true === DEPURAR_API_INMOVILLA && false !== $page) {
            static $id_petition = null;

            if (empty($id_petition)) {
                $id_petition = rand(100000, 999999) . '_' . time();
            }

            file_put_contents(
                __DIR__ . '/apiinmovilla.log',
                date('Y-m-d H:i:s') . " - id_petition: {$id_petition} - parametros: {$campospost}" . PHP_EOL,
                FILE_APPEND
            );
            file_put_contents(
                __DIR__ . '/apiinmovilla.log',
                date('Y-m-d H:i:s') . " - id_petition: {$id_petition} - respuesta: {$page}" . PHP_EOL,
                FILE_APPEND
            );
        }

        return $page;
    }
}
