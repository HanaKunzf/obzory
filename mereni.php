<?php
/* Vlastní počítadlo návštěv bez cookies. Stejný soubor je v Obzorech i Dostizích, měň ho v obou.
   Neukládá IP adresu ani prohlížeč. Z nich a z denní náhodné soli vznikne otisk, který platí jeden den.
   Po skončení dne se otisky i sůl smažou a zůstanou jen součty. Přehled ukazuje prehled.php. */
declare(strict_types=1);
ini_set('display_errors', '0');
date_default_timezone_set('Europe/Prague');

const MERENI_AKCE = [
    'obzory' => ['tyden', 'vylet', 'radar', 'kamery', 'meteodata', 'nej', 'vyska', 'puda', 'houby'],
    'dostihy' => ['vstup', 'zavod-sim', 'zavod-live', 'dojezd', 'mapa'],
];
const MERENI_ZAMEK = "<?php http_response_code(404); exit; ?>\n";

function mereni_app(): string {
    $a = getenv('MERENI_APP') ?: explode('.', strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')))[0];
    return $a === 'dostihy' ? 'dostihy' : 'obzory';
}
/* Data leží o složku výš než web, takže je Deploy nesmaže. Soubory jsou .php se zámkem, z webu se nepřečtou. */
function mereni_koren(): string { return getenv('MERENI_DATA') ?: dirname(__DIR__) . '/mereni-data'; }
function mereni_slozka(string $app): ?string {
    $k = mereni_koren(); $d = "$k/$app";
    if (!is_dir($d) && !@mkdir($d, 0700, true) && !is_dir($d)) return null;
    if (!is_file("$k/.htaccess")) @file_put_contents("$k/.htaccess", "Require all denied\n");
    return is_writable($d) ? $d : null;
}
function mereni_cti(string $f): ?array {
    $t = is_file($f) ? @file_get_contents($f) : false;
    if (!is_string($t) || !str_starts_with($t, MERENI_ZAMEK)) return null;
    $j = json_decode(substr($t, strlen(MERENI_ZAMEK)), true);
    return is_array($j) ? $j : null;
}
function mereni_pis(string $f, array $j): bool {
    $n = "$f.nove";
    return @file_put_contents($n, MERENI_ZAMEK . json_encode($j, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) !== false && @rename($n, $f);
}
/* Den s otisky → součty, které už k nikomu nevedou. */
function mereni_soucet(array $d): array {
    $s = ['lide' => 0, 'navstevy' => 0, 'otevreni' => 0, 'vratili' => 0, 'zdroj' => [], 'zarizeni' => [], 'akce' => [], 'hodiny' => []];
    foreach ($d['lide'] ?? [] as $c) {
        $s['lide']++; $s['navstevy'] += $c['n']; $s['otevreni'] += $c['o']; $s['vratili'] += $c['n'] > 1 ? 1 : 0;
        foreach (['zdroj' => $c['z'], 'zarizeni' => $c['d'], 'hodiny' => 'h' . $c['h']] as $k => $v) $s[$k][$v] = ($s[$k][$v] ?? 0) + 1;
        foreach (array_keys($c['a']) as $v) $s['akce'][$v] = ($s['akce'][$v] ?? 0) + 1;
    }
    return $s;
}
/* Volat jen se zámkem. Uzavře všechny dny před dneškem. */
function mereni_uzavri(string $d, string $dnes): void {
    foreach (glob("$d/den-*.php") ?: [] as $f) {
        $den = substr(basename($f, '.php'), 4);
        if ($den >= $dnes) continue;
        $j = mereni_cti($f);
        if ($j === null || mereni_pis("$d/soucet-$den.php", mereni_soucet($j))) @unlink($f);
    }
}
function mereni_zamek(string $d) { $z = @fopen("$d/zamek", 'c'); return $z && flock($z, LOCK_EX) ? $z : null; }

function mereni_sit(): string {
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    /* za vnitřní proxy hostingu vezmi první veřejnou adresu */
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        $x = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
        if (filter_var($x, FILTER_VALIDATE_IP)) $ip = $x;
    }
    $b = @inet_pton($ip);
    return $b === false ? '' : (strlen($b) === 16 ? substr($b, 0, 8) : $b);
}
function mereni_konec(int $kod): never { http_response_code($kod); header('Cache-Control: no-store'); exit; }

function mereni_prijmi(): never {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') mereni_konec(405);
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? null;
    $origin = parse_url((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    $host = $origin['host'] ?? ''; if (isset($origin['port'])) $host .= ':' . $origin['port'];
    if ($site !== null ? $site !== 'same-origin' : $host !== ($_SERVER['HTTP_HOST'] ?? '-')) mereni_konec(403);
    if (isset($_COOKIE['mereni_ne'])) mereni_konec(204); /* vlastní zařízení, zapíná se v prehled.php */
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (strlen($ua) < 30 || preg_match('~bot|crawl|spider|headless|lighthouse|externalhit|read-aloud|claude|chatgpt|gptbot|curl|python|axios|preview|monitor|checker~i', $ua)) mereni_konec(204);
    $j = json_decode((string) file_get_contents('php://input', false, null, 0, 600), true);
    $app = mereni_app();
    $a = is_array($j) ? ($j['a'] ?? '') : '';
    if ($a !== 'start' && !in_array($a, MERENI_AKCE[$app], true)) mereni_konec(400);
    $z = is_string($j['z'] ?? null) ? strtolower($j['z']) : '';
    if (!preg_match('~^[a-z0-9][a-z0-9.:_-]{0,39}$~D', $z)) $z = 'primo';
    $sit = mereni_sit(); $d = mereni_slozka($app);
    if ($sit === '' || $d === null) mereni_konec(503);
    $zamek = mereni_zamek($d); if (!$zamek) mereni_konec(503);
    $ted = time(); $dnes = date('Y-m-d', $ted); $f = "$d/den-$dnes.php";
    $den = mereni_cti($f);
    if ($den === null) { mereni_uzavri($d, $dnes); $den = ['sul' => bin2hex(random_bytes(32)), 'lide' => []]; }
    $id = substr(hash_hmac('sha256', $sit . "\0" . $ua, $den['sul']), 0, 20);
    $c = $den['lide'][$id] ?? null;
    if ($c === null) {
        if (count($den['lide']) >= 20000) mereni_konec(204);
        $c = ['t' => $ted, 'n' => 1, 'o' => 0, 'z' => $z, 'd' => preg_match('~iPhone|iPod|Android.*Mobile|Mobile.*Firefox~', $ua) ? 'mobil' : (preg_match('~iPad|Android|Tablet~', $ua) ? 'tablet' : 'pocitac'), 'h' => date('H', $ted), 'a' => []];
    } elseif ($ted - $c['t'] > 1800) $c['n']++;
    $c['t'] = $ted;
    if ($a === 'start') $c['o'] = min(200, $c['o'] + 1); else $c['a'][$a] = 1;
    $den['lide'][$id] = $c;
    mereni_pis($f, $den);
    mereni_konec(204);
}
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) mereni_prijmi();
