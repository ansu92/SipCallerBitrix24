<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="x-ua-compatible" content="IE=edge">
    <meta http-equiv="refresh" content="1; url={{ $dashboardUrl }}">
    <meta name="robots" content="noindex,nofollow">
    <title>SipCaller Bitrix - Redirigiendo...</title>
    <style>
        html,body{margin:0;padding:0;height:100%;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;background:#0b1220;color:#e6edf3;}
        .wrap{min-height:100%;display:flex;align-items:center;justify-content:center;text-align:center;padding:2rem;}
        .card{max-width:720px;width:100%;background:#10192c;border:1px solid #1f2a44;border-radius:14px;padding:2.25rem 2rem;box-shadow:0 20px 60px rgba(0,0,0,.35);}
        .logo{font-weight:800;font-size:1.6rem;letter-spacing:.02em;color:#9cc5ff;margin-bottom:.25rem;}
        .sub{color:#8aa4c7;margin-bottom:1.6rem;font-size:.95rem;}
        .spinner{display:inline-block;width:34px;height:34px;border:3px solid rgba(156,197,255,.35);border-top-color:#60a5fa;border-radius:50%;animation:spin .8s linear infinite;margin-bottom:1.1rem;}
        @keyframes spin{to{transform:rotate(360deg);}}
        .portal{color:#b8c8e0;margin-bottom:1.4rem;font-size:.9rem;}
        .portal b{color:#dbe7fb;}
        .btn{display:inline-block;background:#2563eb;color:#fff;text-decoration:none;padding:.8rem 1.1rem;border-radius:10px;font-weight:600;border:1px solid #1d4ed8;transition:all .15s ease-in-out;margin:.35rem;}
        .btn:hover{background:#1d4ed8;}
        .btn-green{background:#059669;border-color:#047857;}
        .btn-green:hover{background:#047857;}
        .btn-warn{background:#b45309;border-color:#92400e;}
        .btn-warn:hover{background:#92400e;}
        .url{display:block;margin-top:1.1rem;color:#7b8eae;font-size:.78rem;word-break:break-all;line-height:1.4;}
        .warn{margin-top:1.4rem;padding:1rem 1.1rem;background:#1a1405;border:1px solid #3a2a08;color:#fde68a;border-radius:10px;text-align:left;font-size:.9rem;line-height:1.55;}
        .warn b{color:#fbbf24;}
        .warn ol{margin:.45rem 0 0 1rem;padding:0;}
        .warn li{margin:.25rem 0;}
        .status-line{margin-top:1rem;color:#93c5fd;font-size:.82rem;}
    </style>
</head>
<body>
    <div class="wrap">
        <div class="card">
            <div class="logo">SipCaller Bitrix</div>
            <div class="sub">Aplicación instalada correctamente. Abriendo panel de control...</div>
            <div class="spinner" aria-hidden="true"></div>
            <div class="portal">Portal Bitrix24: <b>{{ e($portal->portal_domain) }}</b></div>
            <div>
                <a class="btn" href="{{ $dashboardUrl }}" target="_self">▶ Abrir SipCaller (mismo iframe)</a>
                <a class="btn btn-green" href="{{ $dashboardUrl }}" target="_blank">🌐 Abrir en nueva pestaña</a>
                <a class="btn btn-warn" href="https://preshow-ergonomic-coroner.ngrok-free.dev/?ngrok-skip-browser-warning=69420&DOMAIN={{ urlencode((string) $portal->portal_domain) }}&member_id={{ urlencode((string) $portal->member_id) }}&LANG=la&PLACEMENT=DEFAULT" target="_blank">⚠️ Saltar aviso ngrok</a>
            </div>
            <span class="url">{{ e($dashboardUrl) }}</span>
            <div class="warn">
                <b>⚠️ Si NO cargan los menús en 10 segundos (pantalla en blanco o ruedita cargando):</b>
                <ol>
                    <li>Pulsa el botón verde <b>"🌐 Abrir en nueva pestaña"</b> o el botón naranja <b>"Saltar aviso ngrok"</b>.</li>
                    <li>En la pestaña nueva, si te sale una pantalla de ngrok con un botón azul <b>"Visit Site"</b>, pulsalo <b>1 sola vez</b> (después no volverá a salir).</li>
                    <li>Cuando aparezca el menú <b>SipCaller Bitrix / Inicio / Conexión SipCaller</b> en la pestaña nueva, vuelve al iframe de Bitrix y haz <b>F5 (refresco)</b>. Ahora el iframe cargará sin bloqueos.</li>
                </ol>
                <div style="margin-top:.6rem;color:#fca5a5;">El cuelgue lo causa el warning gratuito de ngrok, que no se muestra dentro del iframe de Bitrix y se queda esperando. Se soluciona pasando 1 vez por el sitio en una pestaña nueva.</div>
            </div>
            <div class="status-line" id="status-line">Redirigiendo en 1s...</div>
        </div>
    </div>
    <script>
        (function () {
            var url = @json($dashboardUrl);
            var statusEl = document.getElementById('status-line');
            var countdown = 1;
            var id = setInterval(function () {
                countdown -= 1;
                if (statusEl) statusEl.textContent = 'Redirigiendo en ' + (countdown > 0 ? countdown : 0) + 's...';
                if (countdown <= 0) clearInterval(id);
            }, 1000);
            setTimeout(function () {
                try { window.location.replace(url); }
                catch (e) { window.location.href = url; }
            }, 1000);
        })();
    </script>
</body>
</html>
