<?php
declare(strict_types=1);
session_start();

/* ================= CONFIGURACIÓN ================= */
$dest      = 'miguelafernandez2004@gmail.com';        // Correo que recibirá el fichero
$from      = 'web@tudominio.com';          // Remitente (conviene que sea de tu propio dominio)
$asunto    = 'Nuevo fichero subido';       // Asunto del email
$maxBytes  = 25 * 1024 * 1024;             // Tamaño máximo: 10 MB
$permitidas = [];                          // Vacío = cualquier tipo. Ej.: ['pdf','png','jpg','zip','olf']
/* ================================================= */

function errorSubida(int $c): string {
    return match ($c) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El fichero supera el tamaño máximo permitido por el servidor.',
        UPLOAD_ERR_PARTIAL   => 'El fichero se subió solo parcialmente. Inténtalo de nuevo.',
        UPLOAD_ERR_NO_FILE   => 'No has seleccionado ningún fichero.',
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'Error interno del servidor al guardar el fichero.',
        default              => 'Error desconocido al subir el fichero.',
    };
}

// Codifica texto UTF-8 para cabeceras de email (RFC 2047)
function cab(string $s): string {
    return '=?UTF-8?B?' . base64_encode($s) . '?=';
}

function enviar(string $dest, string $from, string $asunto, string $nombre, string $ruta, string $mime): bool {
    $b    = 'bnd_' . bin2hex(random_bytes(12));
    $size = filesize($ruta);

    $texto = "Se ha recibido un fichero desde el formulario web.\r\n\r\n"
           . "Nombre:  $nombre\r\n"
           . 'Tamaño:  ' . number_format($size / 1024, 1, ',', '.') . " KB\r\n"
           . 'Fecha:   ' . date('d/m/Y H:i:s') . "\r\n"
           . 'IP:      ' . ($_SERVER['REMOTE_ADDR'] ?? 'desconocida') . "\r\n";

    $nombreCab = cab($nombre);
    $nombreUrl = rawurlencode($nombre);

    $cabeceras = "From: $from\r\n"
               . "Reply-To: $from\r\n"
               . "MIME-Version: 1.0\r\n"
               . "Content-Type: multipart/mixed; boundary=\"$b\"\r\n";

    $cuerpo  = "--$b\r\n"
             . "Content-Type: text/plain; charset=UTF-8\r\n"
             . "Content-Transfer-Encoding: base64\r\n\r\n"
             . chunk_split(base64_encode($texto)) . "\r\n"
             . "--$b\r\n"
             . "Content-Type: $mime; name=\"$nombreCab\"\r\n"
             . "Content-Transfer-Encoding: base64\r\n"
             . "Content-Disposition: attachment; filename=\"$nombreCab\"; filename*=UTF-8''$nombreUrl\r\n\r\n"
             . chunk_split(base64_encode((string)file_get_contents($ruta))) . "\r\n"
             . "--$b--";

    return mail($dest, cab($asunto), $cuerpo, $cabeceras);
}

$mensaje = '';
$ok = false;

if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(16));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['token'], (string)($_POST['token'] ?? ''))) {
            throw new RuntimeException('Sesión no válida. Recarga la página e inténtalo de nuevo.');
        }
        if (!filter_var($dest, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Configuración incorrecta: revisa las variables $dest y $from.');
        }
        if (!isset($_FILES['fichero']) || !is_array($_FILES['fichero'])) {
            throw new RuntimeException('No se recibió ningún fichero (puede superar post_max_size).');
        }

        $f = $_FILES['fichero'];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException(errorSubida((int)$f['error']));
        }
        if (!is_uploaded_file($f['tmp_name'])) {
            throw new RuntimeException('Subida no válida.');
        }
        if ($f['size'] > $maxBytes) {
            throw new RuntimeException('El fichero supera el máximo de ' . round($maxBytes / 1048576) . ' MB.');
        }

        // Nombre limpio (sin rutas, comillas ni caracteres de control)
        $nombre = basename(str_replace('\\', '/', (string)$f['name']));
        $nombre = trim(preg_replace('/[\x00-\x1F\x7F"]/', '', $nombre) ?? '');
        if ($nombre === '') {
            $nombre = 'fichero';
        }

        if ($permitidas) {
            $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
            if (!in_array($ext, $permitidas, true)) {
                throw new RuntimeException('Tipo de fichero no permitido. Se admiten: ' . implode(', ', $permitidas) . '.');
            }
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: 'application/octet-stream';

        if (!enviar($dest, $from, $asunto, $nombre, $f['tmp_name'], $mime)) {
            throw new RuntimeException('El servidor no pudo enviar el correo. Revisa la configuración de mail().');
        }

        $ok = true;
        $mensaje = 'Fichero enviado correctamente.';
        $_SESSION['token'] = bin2hex(random_bytes(16));
    } catch (Throwable $e) {
        $mensaje = $e->getMessage();
    }
}
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Enviar fichero por email</title>
<style>
    body{font-family:system-ui,sans-serif;max-width:480px;margin:10vh auto;padding:0 16px;color:#1f2937}
    form{border:1px solid #d1d5db;border-radius:10px;padding:20px}
    input[type=file]{display:block;margin:12px 0 18px;width:100%}
    button{background:#2563eb;color:#fff;border:0;border-radius:6px;padding:10px 18px;font-size:15px;cursor:pointer}
    .msg{padding:10px 14px;border-radius:6px;margin-bottom:16px}
    .ok{background:#dcfce7;color:#166534}.err{background:#fee2e2;color:#991b1b}
    small{color:#6b7280}
</style>
</head>
<body>
<h1>Enviar fichero</h1>
<?php if ($mensaje !== ''): ?>
    <div class="msg <?= $ok ? 'ok' : 'err' ?>"><?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data">
    <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
    <label for="fichero">Selecciona el fichero a enviar:</label>
    <input type="file" id="fichero" name="fichero" required>
    <button type="submit">Subir y enviar</button>
    <p><small>Tamaño máximo: <?= round($maxBytes / 1048576) ?> MB</small></p>
</form>
</body>
</html>
