<?php

header('Content-Type: text/html; charset=UTF-8');
echo "<!DOCTYPE html><html><head><title>DEBUG Bitrix24 Install Payload</title></head>";
echo "<body style='font-family:monospace;font-size:14px;background:#fff;padding:20px;'>";
echo "<h1>DEBUG: Bitrix Install Payload (PHP ".phpversion().")</h1>";
echo str_repeat("-",70)."<br>";

echo "<h2>📌 REQUEST_METHOD: </h2><pre>".htmlspecialchars($_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN')."</pre>";

echo "<h2>📌 CONTENT_TYPE: </h2><pre>".htmlspecialchars($_SERVER['CONTENT_TYPE'] ?? '')."</pre>";

echo "<h2>📌 HTTP_USER_AGENT: </h2><pre>".htmlspecialchars($_SERVER['HTTP_USER_AGENT'] ?? '')."</pre>";

echo "<h2>📌 HTTP_ACCEPT: </h2><pre>".htmlspecialchars($_SERVER['HTTP_ACCEPT'] ?? '')."</pre>";

echo "<h2>📌 \$_GET (query params): </h2><pre>".htmlspecialchars(print_r($_GET,true))."</pre>";

echo "<h2>📌 \$_POST (form url-encoded params): </h2><pre>".htmlspecialchars(print_r($_POST,true))."</pre>";

echo "<h2>📌 \$_REQUEST (merged): </h2><pre>".htmlspecialchars(print_r($_REQUEST,true))."</pre>";

$raw = file_get_contents('php://input');
echo "<h2>📌 RAW php://input (".strlen($raw)." bytes): </h2>";
if ($raw === '' || $raw === false) {
    echo "<pre>(empty)</pre>";
} else {
    echo "<pre style='max-height:300px;overflow:auto'>".htmlspecialchars(substr($raw,0,10000))."</pre>";
}

$json = json_decode($raw, true);
if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
    echo "<h2>📌 JSON decode RAW body OK: </h2><pre>".htmlspecialchars(print_r($json,true))."</pre>";
}

echo "<h2>🔎 ¿auth.access_token o AUTH_ID encontrados?</h2><pre>";
$needles = ['access_token','AUTH_ID','auth.access_token','auth.AUTH_ID'];
$haystacks = [
    'GET' => $_GET,
    'POST' => $_POST,
    'REQUEST' => $_REQUEST,
];
foreach ($haystacks as $srcName => $arr) {
    foreach ($needles as $needle) {
        $val = yolo_dot($arr, $needle);
        if ($val !== null && $val !== '') {
            echo "  ✅ $srcName [$needle] = ".substr((string)$val,0,30)."… (len=".strlen((string)$val).")\n";
        }
    }
}
if (is_array($json)) {
    foreach ($needles as $needle) {
        $val = yolo_dot($json, $needle);
        if ($val !== null && $val !== '') {
            echo "  ✅ JSON_RAW [$needle] = ".substr((string)$val,0,30)."… (len=".strlen((string)$val).")\n";
        }
    }
}
echo "</pre>";

echo "<h2>🔎 ¿domain / DOMAIN encontrados?</h2><pre>";
foreach (['domain','DOMAIN','auth.domain','auth.DOMAIN','portal_domain'] as $needle) {
    foreach ($haystacks as $srcName => $arr) {
        $val = yolo_dot($arr, $needle);
        if ($val !== null && $val !== '') {
            echo "  ✅ $srcName [$needle] = $val\n";
        }
    }
}
if (is_array($json)) {
    foreach (['domain','DOMAIN','auth.domain','auth.DOMAIN'] as $needle) {
        $val = yolo_dot($json, $needle);
        if ($val !== null && $val !== '') {
            echo "  ✅ JSON_RAW [$needle] = $val\n";
        }
    }
}
echo "</pre>";

function yolo_dot(array $array, string $key, $default = null) {
    if (array_key_exists($key, $array)) {
        return $array[$key];
    }
    if (!str_contains($key, '.')) {
        return $array[$key] ?? $default;
    }
    foreach (explode('.', $key) as $segment) {
        if (is_array($array) && array_key_exists($segment, $array)) {
            $array = $array[$segment];
        } else {
            return $default;
        }
    }
    return $array;
}

echo str_repeat("-",70)."<br>";
echo "<p><b>⚠️ Uso:</b> Cambia en Bitrix DevOps la ruta de instalación inicial por <code>https://sipcaller.net2one.app/_debug-install.php</code> y pulsa REINSTALAR. Verás qué está enviando Bitrix. <b>Cuando termines, elimina este archivo y vuelve a la ruta /api/bitrix24/install original.</b></p>";
echo "</body></html>";
