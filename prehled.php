<?php
/* Přehled návštěvnosti jen pro Hanu. Heslo je v souboru mereni-heslo.php o složku výš než web, nikdy ne na GitHubu. */
declare(strict_types=1);
require __DIR__ . '/mereni.php';
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'");

const NAZVY = [
    'obzory' => 'Obzory', 'dostihy' => 'Tramvajové dostihy',
    'primo' => 'Přímo nebo neznámý', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'google' => 'Google', 'seznam' => 'Seznam', 'widget' => 'Widget v iPhonu', 'plocha' => 'Ikona na ploše',
    'mobil' => 'Mobil', 'pocitac' => 'Počítač', 'tablet' => 'Tablet',
    'tyden' => '7 dní', 'vylet' => 'Na výlet', 'radar' => 'Radar', 'kamery' => 'Kamery', 'meteodata' => 'Meteodata', 'nej' => 'Nej v Česku', 'vyska' => 'Ve výšce', 'puda' => 'Půda a sucho', 'houby' => 'Houby',
    'vstup' => 'Vstup z úvodní obrazovky', 'zavod-sim' => 'Spustili simulovaný závod', 'zavod-live' => 'Spustili živý závod', 'dojezd' => 'Dokoukali závod do cíle', 'mapa' => 'Živá mapa MHD',
];
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function nazev(string $k): string { return str_starts_with($k, 'utm:') ? 'Kampaň ' . substr($k, 4) : (NAZVY[$k] ?? $k); }
function cislo(int|float $n, int $d = 0): string { return number_format($n, $d, ',', "\u{00a0}"); }

$secure = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$hf = getenv('MERENI_HESLO') ?: dirname(__DIR__) . '/mereni-heslo.php';
$heslo = is_file($hf) ? include $hf : '';
$heslo = is_string($heslo) ? trim($heslo) : '';
$nastaveno = strlen($heslo) >= 12 && $heslo !== 'SEM_NAPIS_HESLO';
$podpis = static fn(string $e): string => hash_hmac('sha256', "prehled|$e", $heslo);
$susenka = static function (string $n, string $v, int $do, string $cesta) use ($secure): void {
    setcookie($n, $v, ['expires' => $do, 'path' => $cesta, 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict']);
};
$uvnitr = false; $hlaska = '';
if ($nastaveno) {
    [$e, $p] = explode('.', (string) ($_COOKIE['prehled'] ?? '')) + ['', ''];
    $uvnitr = ctype_digit($e) && (int) $e > time() && hash_equals($podpis($e), $p);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $co = $_POST['co'] ?? '';
        if ($co === 'vstup' && !$uvnitr) {
            if (is_string($_POST['heslo'] ?? null) && hash_equals($heslo, trim($_POST['heslo']))) {
                $e = (string) (time() + 30 * 86400);
                $susenka('prehled', "$e." . $podpis($e), (int) $e, '/prehled.php');
                $susenka('mereni_ne', '1', time() + 390 * 86400, '/');
                header('Location: prehled.php', true, 303); exit;
            }
            sleep(1); http_response_code(403); $hlaska = 'Heslo nesedí.';
        } elseif ($uvnitr && in_array($co, ['ven', 'pocitat', 'nepocitat'], true)) {
            if ($co === 'ven') $susenka('prehled', '', 1, '/prehled.php');
            if ($co === 'pocitat') $susenka('mereni_ne', '', 1, '/');
            if ($co === 'nepocitat') $susenka('mereni_ne', '1', time() + 390 * 86400, '/');
            header('Location: prehled.php', true, 303); exit;
        }
    }
}
$dni = (int) ($_GET['dni'] ?? 7); if (!in_array($dni, [1, 7, 30, 90], true)) $dni = 7;

function nacti(string $app, int $dni): array {
    $d = mereni_slozka($app); if ($d === null) return [];
    $dnes = date('Y-m-d'); $z = mereni_zamek($d); if ($z) mereni_uzavri($d, $dnes);
    $o = [];
    for ($i = $dni - 1; $i >= 0; $i--) {
        $den = date('Y-m-d', strtotime("-$i day 12:00"));
        $j = $den === $dnes ? mereni_cti("$d/den-$den.php") : null;
        $o[$den] = $j !== null ? mereni_soucet($j) : (mereni_cti("$d/soucet-$den.php") ?? mereni_soucet([]));
    }
    return $o;
}
function secti(array $dny, string $k): array {
    $o = []; foreach ($dny as $d) foreach ($d[$k] as $n => $v) $o[$n] = ($o[$n] ?? 0) + $v;
    arsort($o); return $o;
}
function tabulka(string $nadpis, array $r, int $lide): string {
    $t = '<section><h3>' . h($nadpis) . '</h3>';
    if (!$r) return $t . '<p class="m">Zatím nic.</p></section>';
    $t .= '<table>';
    foreach (array_slice($r, 0, 12, true) as $n => $v) {
        $p = $lide ? $v / $lide * 100 : 0;
        $t .= '<tr><th scope="row">' . h(nazev((string) $n)) . '</th><td class="c">' . cislo($v) . '</td><td class="c m">' . cislo($p) . "\u{00a0}%</td><td class=\"b\"><i style=\"width:" . round(min(100, $p), 1) . '%"></i></td></tr>';
    }
    return $t . '</table></section>';
}
?><!doctype html>
<html lang="cs"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Přehled návštěvnosti</title>
<style>
:root{color-scheme:light dark;--bg:light-dark(#f5f7f9,#12181e);--k:light-dark(#fff,#1b232b);--t:light-dark(#17222c,#e9eff4);--m:light-dark(#5a6874,#a2b0bc);--l:light-dark(#d9e0e6,#33404c);--a:light-dark(#1f6f9f,#6bb8e4)}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--t);font:16px/1.5 system-ui,sans-serif}main{max-width:920px;margin:auto;padding:20px 16px 48px}
h1{font-size:24px;margin:0 0 12px}h2{font-size:21px;margin:32px 0 10px}h3{font-size:16px;margin:0 0 8px}p{margin:.4em 0}.m{color:var(--m)}
nav,.r{display:flex;flex-wrap:wrap;gap:8px;align-items:center}nav a,button{font:inherit;min-height:44px;padding:8px 14px;border:1px solid var(--l);border-radius:8px;background:var(--k);color:var(--t);text-decoration:none;cursor:pointer}nav a[aria-current]{background:var(--a);border-color:var(--a);color:light-dark(#fff,#0c1319)}
a:focus-visible,button:focus-visible,input:focus-visible{outline:3px solid var(--a);outline-offset:2px}
.s{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px}.s div,section{background:var(--k);border:1px solid var(--l);border-radius:10px;padding:12px 14px}.s b{display:block;font-size:28px;line-height:1.2}
.g{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:10px;margin-top:10px}
table{width:100%;border-collapse:collapse}th,td{padding:5px 0;text-align:left;font-weight:400;vertical-align:middle}.c{text-align:right;padding-left:10px;white-space:nowrap;font-variant-numeric:tabular-nums}.b{width:26%;padding-left:12px}.b i{display:block;height:10px;border-radius:0 4px 4px 0;background:var(--a);min-width:2px}
input{font:inherit;min-height:44px;padding:8px 12px;border:1px solid var(--l);border-radius:8px;background:var(--k);color:var(--t);width:min(100%,320px)}label{display:block;margin-bottom:4px}
.r{margin-top:28px;border-top:1px solid var(--l);padding-top:16px}form{margin:0}
</style></head><body><main>
<h1>Přehled návštěvnosti</h1>
<?php if (!$nastaveno): ?>
<p>Přehled ještě nemá heslo. Ve Webkitty otevři File Manager a o složku výš, než je tenhle web, založ soubor <b>mereni-heslo.php</b> s tímto obsahem:</p>
<p><code>&lt;?php return 'SEM_NAPIS_HESLO';</code></p>
<p>Heslo musí mít aspoň 12 znaků a nesmí v něm být apostrof ani zpětné lomítko. Návštěvy se počítají i bez něj.</p>
<?php elseif (!$uvnitr): ?>
<form method="post"><input type="hidden" name="co" value="vstup"><label for="h">Heslo</label><div class="r" style="margin:0;border:0;padding:0"><input id="h" name="heslo" type="password" autocomplete="current-password" required autofocus><button>Přihlásit</button></div></form>
<?php if ($hlaska): ?><p role="alert"><b><?= h($hlaska) ?></b></p><?php endif ?>
<?php else: ?>
<nav aria-label="Období"><?php foreach ([1 => 'Dnes', 7 => '7 dní', 30 => '30 dní', 90 => '90 dní'] as $n => $t): ?><a href="?dni=<?= $n ?>"<?= $n === $dni ? ' aria-current="page"' : '' ?>><?= $t ?></a><?php endforeach ?></nav>
<?php
$prvni = mereni_app(); $apps = [$prvni];
foreach (array_keys(MERENI_AKCE) as $a) if ($a !== $prvni && is_dir(mereni_koren() . "/$a")) $apps[] = $a;
foreach ($apps as $a):
    $dny = nacti($a, $dni);
    if (!$dny) { echo '<h2>' . h(nazev($a)) . '</h2><p role="alert"><b>Počítadlo nemá kam zapisovat.</b> Složka o úroveň výš než web není zapisovatelná.</p>'; continue; }
    $lide = array_sum(array_column($dny, 'lide')); $nav = array_sum(array_column($dny, 'navstevy')); $vr = array_sum(array_column($dny, 'vratili'));
?>
<h2><?= h(nazev($a)) ?></h2>
<div class="s"><div><b><?= cislo($lide) ?></b><?= $dni === 1 ? 'návštěvníků dnes' : 'návštěvníků, součet dní' ?></div><div><b><?= cislo($nav) ?></b>návštěv</div><div><b><?= $lide ? cislo($vr / $lide * 100) . "\u{00a0}%" : '–' ?></b>přišlo týž den znovu</div></div>
<div class="g">
<?= tabulka('Odkud přišli', secti($dny, 'zdroj'), $lide) ?>
<?= tabulka('Co otevřeli', secti($dny, 'akce'), $lide) ?>
<?= tabulka('Zařízení', secti($dny, 'zarizeni'), $lide) ?>
<?php if ($dni === 1): $hod = secti($dny, 'hodiny'); ksort($hod); $max = $hod ? max($hod) : 1; ?>
<section><h3>První příchod podle hodin</h3><?php if (!$hod): ?><p class="m">Zatím nic.</p><?php else: ?><table><?php foreach ($hod as $n => $v): ?><tr><th scope="row"><?= (int) substr((string) $n, 1) ?>.00</th><td class="c"><?= cislo($v) ?></td><td class="b" style="width:60%"><i style="width:<?= round($v / $max * 100) ?>%"></i></td></tr><?php endforeach ?></table><?php endif ?></section>
<?php else: $max = max(1, ...array_column($dny, 'lide')); ?>
<section><h3>Návštěvníci po dnech</h3><table><?php foreach (array_reverse($dny, true) as $n => $v): ?><tr><th scope="row"><?= date('j. n.', strtotime((string) $n)) ?></th><td class="c"><?= cislo($v['lide']) ?></td><td class="b" style="width:60%"><?php if ($v['lide']): ?><i style="width:<?= round($v['lide'] / $max * 100) ?>%"></i><?php endif ?></td></tr><?php endforeach ?></table></section>
<?php endif ?>
</div>
<?php endforeach ?>
<p class="m">Návštěvník je síť a prohlížeč v jednom dni. Kdo přijde ve dvou dnech, počítá se dvakrát, protože ho mezi dny schválně nepoznáme. Roboti se vynechávají.</p>
<?php $ne = isset($_COOKIE['mereni_ne']); ?>
<div class="r"><span><?= $ne ? 'Tohle zařízení se nepočítá.' : 'Tohle zařízení se počítá.' ?></span><form method="post"><button name="co" value="<?= $ne ? 'pocitat' : 'nepocitat' ?>"><?= $ne ? 'Počítat ho' : 'Nepočítat ho' ?></button></form><form method="post"><button name="co" value="ven">Odhlásit</button></form></div>
<?php endif ?>
</main></body></html>
