<?php

/**
 * Chantier v8.2, LOT 7 : generateur de charge minimal, sans dependance
 * externe (curl_multi) - pour que ce benchmark reste lancable avec
 * seulement PHP + l'extension curl, sans installer wrk/ab/k6.
 *
 * Usage : php bench.php <url> [requetes] [concurrence]
 * Exemple : php bench.php http://127.0.0.1:8899/bench-hello 2000 20
 */

if ($argc < 2) {
    fwrite(STDERR, "Usage: php bench.php <url> [requetes=2000] [concurrence=20]\n");
    exit(1);
}

$url = $argv[1];
$totalRequests = isset($argv[2]) ? (int)$argv[2] : 2000;
$concurrency = isset($argv[3]) ? (int)$argv[3] : 20;

// Echauffement (hors mesure) : charge les premieres compilations
// opcache/Blade/routes.json pour ne pas polluer la mesure avec le cout
// "premiere requete" d'un processus froid.
for ($i = 0; $i < 10; $i++) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_exec($ch);
    curl_close($ch);
}

$mh = curl_multi_init();
$latencies = [];
$errors = 0;
$inFlight = [];
$sent = 0;
$completed = 0;

$start = microtime(true);

$spawn = function () use ($mh, $url, &$inFlight, &$sent) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    curl_multi_add_handle($mh, $ch);
    // PHP 8 : curl_init() renvoie un objet CurlHandle, pas un identifiant
    // entier stable - spl_object_id() (jamais (int)$ch, qui retombe sur la
    // meme valeur pour tous les handles et fausserait silencieusement
    // toutes les latences individuelles).
    $inFlight[spl_object_id($ch)] = microtime(true);
    $sent++;
};

for ($i = 0; $i < $concurrency && $sent < $totalRequests; $i++) {
    $spawn();
}

$running = null;
do {
    curl_multi_exec($mh, $running);
    curl_multi_select($mh, 0.1);

    while ($info = curl_multi_info_read($mh)) {
        $ch = $info['handle'];
        $id = spl_object_id($ch);
        $t0 = $inFlight[$id] ?? microtime(true);
        $latencies[] = microtime(true) - $t0;
        $httpCode = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($httpCode < 200 || $httpCode >= 300)
            $errors++;
        unset($inFlight[$id]);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
        $completed++;

        if ($sent < $totalRequests)
            $spawn();
    }
} while ($running > 0 || count($inFlight) > 0);

$elapsed = microtime(true) - $start;
curl_multi_close($mh);

sort($latencies);
$n = count($latencies);
$p = fn(float $pct) => $n ? $latencies[min($n - 1, (int)floor($pct * $n))] * 1000 : 0.0;

printf(
    "%-40s requetes=%d concurrence=%d temps=%.2fs req/s=%.1f p50=%.1fms p95=%.1fms p99=%.1fms erreurs=%d\n",
    $url,
    $n,
    $concurrency,
    $elapsed,
    $elapsed > 0 ? $n / $elapsed : 0,
    $p(0.50),
    $p(0.95),
    $p(0.99),
    $errors
);
