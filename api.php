<?php
declare(strict_types=1);
ini_set('display_errors', '0');
require __DIR__ . '/config.php';

const UBICACIONES = ['Sanitarios edificio A', 'Sanitarios edificio B', 'Bebederos', 'Jardín', 'Cisterna', 'Otra'];
const PRIORIDADES = ['Alta', 'Media', 'Baja'];
const ESTADOS = ['Pendiente', 'En atención', 'Resuelta'];
const TEMAS = ['auto', 'light', 'dark'];
const MAX_FOTO = 4 * 1024 * 1024;
const SESION_SEG = 12 * 3600;

class ApiError extends Exception {
    public int $code2;
    public function __construct(int $code, string $msg) { parent::__construct($msg); $this->code2 = $code; }
}

function salida(int $code, array $data) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function ahora(): string { return gmdate('Y-m-d\TH:i:s\Z'); }
function folio(int $n): string { return sprintf('FUG-%04d', $n); }

function entero($v, string $nombre, int $min, int $max): int {
    $t = trim((string)$v);
    if (!preg_match('/^-?\d{1,12}$/', $t)) throw new ApiError(400, "$nombre no es válido.");
    $n = (int)$t;
    if ($n < $min || $n > $max) throw new ApiError(400, "$nombre debe estar entre $min y $max.");
    return $n;
}

function foto_decodificar(string $txt): array {
    if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=\s]+)$#', $txt, $m))
        throw new ApiError(400, 'La foto debe ser una imagen JPG, PNG o WEBP.');
    $datos = base64_decode(preg_replace('/\s+/', '', $m[2]), true);
    if ($datos === false) throw new ApiError(400, 'La foto está dañada.');
    if (strlen($datos) > MAX_FOTO) throw new ApiError(413, 'La foto es demasiado grande (máximo 4 MB).');
    $ok = match ($m[1]) {
        'jpeg' => str_starts_with($datos, "\xFF\xD8\xFF"),
        'png'  => str_starts_with($datos, "\x89PNG\r\n\x1a\n"),
        'webp' => substr($datos, 0, 4) === 'RIFF' && substr($datos, 8, 4) === 'WEBP',
    };
    if (!$ok) throw new ApiError(400, 'La foto no es una imagen válida.');
    return [$m[1] === 'jpeg' ? 'jpg' : $m[1], $datos];
}

function estado(PDO $db, int $uid): array {
    $meta = (int)$db->query("SELECT valor FROM config WHERE clave='meta'")->fetchColumn();
    $st = $db->prepare('SELECT tema FROM usuarios WHERE id=?'); $st->execute([$uid]);
    $tema = (string)$st->fetchColumn();
    $cis = [];
    foreach ($db->query('SELECT * FROM cisternas ORDER BY id') as $r)
        $cis[] = ['id' => (int)$r['id'], 'nombre' => $r['nombre'], 'cap' => (int)$r['capacidad'], 'nivel' => (int)$r['nivel']];
    $cons = [];
    foreach ($db->query("SELECT k.*, u.nombre AS usr FROM consumos k LEFT JOIN usuarios u ON u.id=k.usuario_id
                         WHERE k.fecha >= DATE_SUB(CURDATE(), INTERVAL 120 DAY) ORDER BY k.fecha, k.id") as $r)
        $cons[] = ['fecha' => $r['fecha'], 'cis' => (int)$r['cisterna_id'], 'ini' => (int)$r['lectura_ini'],
                   'fin' => (int)$r['lectura_fin'], 'l' => (int)$r['litros'], 'obs' => $r['observaciones'],
                   'usr' => $r['usr'] ?? 'Registro de ejemplo'];
    $fugas = [];
    foreach ($db->query("SELECT f.*, COALESCE(u.nombre,'Alumno') AS usr,
        (SELECT uh.nombre FROM fugas_historial h LEFT JOIN usuarios uh ON uh.id=h.usuario_id
          WHERE h.fuga_id=f.id AND h.estado_anterior IS NOT NULL ORDER BY h.id DESC LIMIT 1) AS ult,
        (SELECT h.fecha FROM fugas_historial h
          WHERE h.fuga_id=f.id AND h.estado_anterior IS NOT NULL ORDER BY h.id DESC LIMIT 1) AS ultf
        FROM fugas f LEFT JOIN usuarios u ON u.id=f.usuario_id ORDER BY f.id") as $r)
        $fugas[] = ['num' => (int)$r['id'], 'id' => folio((int)$r['id']), 'ubi' => $r['ubicacion'], 'tipo' => $r['tipo'],
                    'desc' => $r['descripcion'], 'pri' => $r['prioridad'], 'est' => $r['estado'],
                    'fecha' => $r['fecha_reporte'], 'fechaAt' => $r['fecha_atencion'], 'usr' => $r['usr'],
                    'foto' => !empty($r['foto']), 'ult' => $r['ult'], 'ultf' => $r['ultf']];
    return ['meta' => $meta, 'tema' => $tema, 'cis' => $cis, 'cons' => $cons, 'fugas' => $fugas];
}
function payload(PDO $db, array $u): array {
    return ['user' => ['nom' => $u['nombre'], 'usuario' => $u['usuario'], 'rol' => $u['rol']], 'estado' => estado($db, (int)$u['id'])];
}

// ───────── sesión y cabeceras ─────────
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
ini_set('session.gc_maxlifetime', (string)SESION_SEG);
session_name('simcra');
session_set_cookie_params(['lifetime' => SESION_SEG, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
session_start();

try {
    try {
        $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (PDOException $e) {
        throw new ApiError(500, 'No se pudo conectar a MySQL. Revisa que MySQL esté encendido en XAMPP y que exista la base "simcra".');
    }

    $ruta = $_GET['r'] ?? '';
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    $d = [];
    if ($post) {
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) throw new ApiError(415, 'Tipo de contenido no válido.');
        $raw = file_get_contents('php://input');
        if (strlen($raw) > 6 * 1024 * 1024) throw new ApiError(413, 'El envío es demasiado grande.');
        $d = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($d)) throw new ApiError(400, 'JSON no válido.');
    }

    if ($post && $ruta === 'login') {
        $ip = substr($_SERVER['REMOTE_ADDR'] ?? '0', 0, 45);
        $st = $db->prepare('SELECT intentos, bloqueado_hasta FROM intentos_login WHERE ip=?'); $st->execute([$ip]);
        $f = $st->fetch();
        if ($f && (int)$f['bloqueado_hasta'] > time()) throw new ApiError(429, 'Demasiados intentos fallidos. Espera un minuto.');
        $usuario = substr(trim((string)($d['usuario'] ?? '')), 0, 60);
        $clave = substr((string)($d['password'] ?? ''), 0, 200);
        $st = $db->prepare('SELECT * FROM usuarios WHERE usuario=?'); $st->execute([$usuario]);
        $u = $st->fetch();
        $ok = password_verify($clave, $u['clave_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012346');
        if (!$u || !$ok) {
            $n = ($f ? (int)$f['intentos'] : 0) + 1;
            $db->prepare('INSERT INTO intentos_login (ip, intentos, bloqueado_hasta) VALUES (?,?,?)
                          ON DUPLICATE KEY UPDATE intentos=VALUES(intentos), bloqueado_hasta=VALUES(bloqueado_hasta)')
               ->execute([$ip, $n >= 5 ? 0 : $n, $n >= 5 ? time() + 60 : 0]);
            throw new ApiError(401, 'Usuario o contraseña incorrectos.');
        }
        $db->prepare('DELETE FROM intentos_login WHERE ip=?')->execute([$ip]);
        if (password_needs_rehash($u['clave_hash'], PASSWORD_DEFAULT)) {
            $db->prepare('UPDATE usuarios SET clave_hash=? WHERE id=?')->execute([password_hash($clave, PASSWORD_DEFAULT), $u['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        salida(200, payload($db, $u));
    }
    if ($post && $ruta === 'logout') {
        $_SESSION = [];
        session_destroy();
        salida(200, ['ok' => true]);
    }

    $uid = (int)($_SESSION['uid'] ?? 0);
    $st = $db->prepare('SELECT * FROM usuarios WHERE id=?'); $st->execute([$uid]);
    $u = $uid ? $st->fetch() : false;
    if (!$u) throw new ApiError(401, 'Necesitas iniciar sesión.');

    if (!$post && $ruta === 'estado') salida(200, payload($db, $u));

    if (!$post && $ruta === 'foto') {
        $st = $db->prepare('SELECT foto FROM fugas WHERE id=?'); $st->execute([(int)($_GET['id'] ?? 0)]);
        $foto = $st->fetchColumn();
        if (!$foto || !preg_match('/^fuga_\d+\.(jpg|png|webp)$/', $foto) || !is_file(__DIR__ . '/uploads/' . $foto))
            throw new ApiError(404, 'Sin foto.');
        $tipos = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        header('Content-Type: ' . $tipos[pathinfo($foto, PATHINFO_EXTENSION)]);
        header('Cache-Control: private, max-age=3600');
        readfile(__DIR__ . '/uploads/' . $foto);
        exit;
    }

    if ($post && $ruta === 'consumo') {
        $fecha = (string)($d['fecha'] ?? '');
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]))
            throw new ApiError(400, 'La fecha no es válida.');
        $cis = entero($d['cis'] ?? null, 'La cisterna', 1, 1000000000);
        $ini = entero($d['ini'] ?? null, 'La lectura inicial', 0, 1000000000);
        $fin = entero($d['fin'] ?? null, 'La lectura final', 0, 1000000000);
        if ($fin < $ini) throw new ApiError(400, 'La lectura final no puede ser menor que la inicial.');
        $niv = $d['niv'] ?? null;
        $niv = ($niv === null || $niv === '') ? null : entero($niv, 'El nivel', 0, 100);
        $obs = mb_substr(trim((string)($d['obs'] ?? '')), 0, 200);
        $st = $db->prepare('SELECT 1 FROM cisternas WHERE id=?'); $st->execute([$cis]);
        if (!$st->fetchColumn()) throw new ApiError(400, 'La cisterna no existe.');
        $db->beginTransaction();
        $db->prepare('INSERT INTO consumos (fecha,cisterna_id,lectura_ini,lectura_fin,litros,observaciones,usuario_id) VALUES (?,?,?,?,?,?,?)')
           ->execute([$fecha, $cis, $ini, $fin, $fin - $ini, $obs, $u['id']]);
        if ($niv !== null) $db->prepare('UPDATE cisternas SET nivel=? WHERE id=?')->execute([$niv, $cis]);
        $db->commit();
        salida(200, ['estado' => estado($db, $uid)]);
    }

    if ($post && $ruta === 'fuga') {
        $tipo = trim((string)($d['nom'] ?? ''));
        if ($tipo === '' || mb_strlen($tipo) > 80) throw new ApiError(400, 'Escribe el nombre de la falla (máximo 80 caracteres).');
        $ubi = $d['ubi'] ?? null; $pri = $d['pri'] ?? null;
        if (!in_array($ubi, UBICACIONES, true)) throw new ApiError(400, 'La ubicación no es válida.');
        if (!in_array($pri, PRIORIDADES, true)) throw new ApiError(400, 'La prioridad no es válida.');
        $desc = trim((string)($d['desc'] ?? ''));
        if (mb_strlen($desc) > 300) throw new ApiError(400, 'La descripción es demasiado larga (máximo 300 caracteres).');
        $foto = !empty($d['foto']) ? foto_decodificar((string)$d['foto']) : null;
        $t = ahora();
        $db->beginTransaction();
        $db->prepare("INSERT INTO fugas (ubicacion,tipo,descripcion,prioridad,estado,usuario_id,fecha_reporte) VALUES (?,?,?,?,'Pendiente',?,?)")
           ->execute([$ubi, $tipo, $desc, $pri, $u['id'], $t]);
        $fid = (int)$db->lastInsertId();
        $db->prepare("INSERT INTO fugas_historial (fuga_id,estado_anterior,estado_nuevo,usuario_id,fecha) VALUES (?,NULL,'Pendiente',?,?)")
           ->execute([$fid, $u['id'], $t]);
        if ($foto) {
            $nombre = sprintf('fuga_%04d.%s', $fid, $foto[0]);
            if (!is_dir(__DIR__ . '/uploads')) mkdir(__DIR__ . '/uploads', 0755, true);
            file_put_contents(__DIR__ . '/uploads/' . $nombre, $foto[1]);
            $db->prepare('UPDATE fugas SET foto=? WHERE id=?')->execute([$nombre, $fid]);
        }
        $db->commit();
        salida(200, ['estado' => estado($db, $uid), 'id' => folio($fid)]);
    }

    if ($post && $ruta === 'fuga_estado') {
        $nuevo = $d['est'] ?? null;
        if (!preg_match('/^FUG-(\d+)$/', (string)($d['id'] ?? ''), $m) || !in_array($nuevo, ESTADOS, true))
            throw new ApiError(400, 'Solicitud no válida.');
        $fid = (int)$m[1];
        $st = $db->prepare('SELECT estado FROM fugas WHERE id=?'); $st->execute([$fid]);
        $actual = $st->fetchColumn();
        if ($actual === false) throw new ApiError(404, 'La fuga no existe.');
        if ($actual !== $nuevo) {
            $t = ahora();
            $db->beginTransaction();
            $db->prepare('UPDATE fugas SET estado=?, fecha_atencion=? WHERE id=?')->execute([$nuevo, $nuevo === 'Resuelta' ? $t : null, $fid]);
            $db->prepare('INSERT INTO fugas_historial (fuga_id,estado_anterior,estado_nuevo,usuario_id,fecha) VALUES (?,?,?,?,?)')
               ->execute([$fid, $actual, $nuevo, $u['id'], $t]);
            $db->commit();
        }
        salida(200, ['estado' => estado($db, $uid)]);
    }

    if ($post && $ruta === 'ajustes') {
        $tema = $d['tema'] ?? null; $meta = $d['meta'] ?? null;
        if ($tema !== null && !in_array($tema, TEMAS, true)) throw new ApiError(400, 'El tema no es válido.');
        if ($meta !== null) $meta = entero($meta, 'La meta', 0, 90);
        if ($tema !== null) $db->prepare('UPDATE usuarios SET tema=? WHERE id=?')->execute([$tema, $uid]);
        if ($meta !== null) $db->prepare("UPDATE config SET valor=? WHERE clave='meta'")->execute([(string)$meta]);
        salida(200, ['estado' => estado($db, $uid)]);
    }

    throw new ApiError(404, 'No encontrado.');
} catch (ApiError $e) {
    salida($e->code2, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('SIMCRA: ' . $e->getMessage());
    salida(500, ['error' => 'Error interno del servidor.']);
}
