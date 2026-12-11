<?php

namespace dclass\devups\Bench;

/**
 * ETAPE 8.x : mesure le temps de reponse HTTP d'un ensemble de routes sur un
 * serveur DEJA EN MARCHE (php devups serve, ou n'importe quelle instance
 * reelle) et depose un instantane date/versionne sous benchmarks/<version>.json
 * - pour comparer plus tard deux versions (`bench:compare`) sans avoir a
 * rejouer manuellement les memes mesures a chaque fois. Ne demarre aucun
 * serveur lui-meme (contrairement a tests/Support/HttpServer, qui boote un
 * `php -S` dedie a la base de test) : un comparatif avant/apres n'a de sens
 * que mesure sur l'environnement que le developpeur utilise reellement.
 */
final class BenchRunner
{
    public const DEFAULT_ROUTES = [
        'admin/login.php',
    ];

    /**
     * @param array{base_url?:string, routes?:array<int,string>, n?:int, version?:string} $options
     */
    public static function run(array $options): array
    {
        $baseUrl = rtrim($options['base_url'] ?? rtrim(__env, '/'), '/');
        $routes = $options['routes'] ?? self::DEFAULT_ROUTES;
        $n = max(1, (int)($options['n'] ?? 20));

        self::assertServerReachable($baseUrl);

        $measured = [];
        foreach ($routes as $route)
            $measured[$route] = self::benchRoute($baseUrl, $route, $n);

        return [
            'version' => $options['version'] ?? self::currentVersion(),
            'commit' => self::currentCommit(),
            'date' => date(DATE_ATOM),
            'php' => PHP_VERSION,
            'base_url' => $baseUrl,
            'n' => $n,
            'routes' => $measured,
        ];
    }

    public static function writeResult(array $result, ?string $dir = null): string
    {
        $dir = self::normalizeDir($dir);
        if (!is_dir($dir))
            mkdir($dir, 0777, true);

        $file = $dir . self::slug($result['version']) . '.json';
        file_put_contents($file, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

        return $file;
    }

    /**
     * Compare deux instantanes (nom de version deja ecrite via `bench`, ou
     * chemin direct vers un fichier .json) route par route, sur la mediane
     * (moins sensible qu'une moyenne a une requete isolee anormalement lente
     * - premiere requete froide, GC, etc.).
     */
    public static function compare(string $before, string $after, ?string $dir = null): array
    {
        $dataA = self::readResult($before, $dir);
        $dataB = self::readResult($after, $dir);

        $routes = array_values(array_unique(array_merge(
            array_keys($dataA['routes'] ?? []),
            array_keys($dataB['routes'] ?? [])
        )));
        sort($routes);

        $rows = [];
        foreach ($routes as $route) {
            $ra = $dataA['routes'][$route] ?? null;
            $rb = $dataB['routes'][$route] ?? null;

            $deltaMs = null;
            $deltaPct = null;
            if ($ra && $rb) {
                $deltaMs = round($rb['median_ms'] - $ra['median_ms'], 2);
                $deltaPct = $ra['median_ms'] > 0
                    ? round(($deltaMs / $ra['median_ms']) * 100, 1)
                    : null;
            }

            $rows[$route] = [
                'before_median_ms' => $ra['median_ms'] ?? null,
                'after_median_ms' => $rb['median_ms'] ?? null,
                'delta_ms' => $deltaMs,
                'delta_pct' => $deltaPct,
            ];
        }

        return [
            'before' => ['version' => $dataA['version'] ?? null, 'date' => $dataA['date'] ?? null, 'commit' => $dataA['commit'] ?? null],
            'after' => ['version' => $dataB['version'] ?? null, 'date' => $dataB['date'] ?? null, 'commit' => $dataB['commit'] ?? null],
            'routes' => $rows,
        ];
    }

    private static function benchRoute(string $baseUrl, string $route, int $n): array
    {
        $url = $baseUrl . '/' . ltrim($route, '/');

        self::timedGet($url); // requete de chauffe, ecartee de la mesure (opcache/autoload a froid)

        $durations = [];
        for ($i = 0; $i < $n; $i++)
            $durations[] = self::timedGet($url);

        sort($durations);

        return [
            'n' => $n,
            'min_ms' => round($durations[0], 2),
            'median_ms' => round(self::percentile($durations, 50), 2),
            'p95_ms' => round(self::percentile($durations, 95), 2),
            'mean_ms' => round(array_sum($durations) / count($durations), 2),
        ];
    }

    private static function timedGet(string $url): float
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $start = microtime(true);
        $ok = curl_exec($ch);
        $elapsedMs = (microtime(true) - $start) * 1000;
        $error = curl_error($ch);
        curl_close($ch);

        if ($ok === false)
            throw new \RuntimeException("bench : requete echouee sur $url - $error");

        return $elapsedMs;
    }

    private static function percentile(array $sorted, float $p): float
    {
        $count = count($sorted);
        if ($count === 1)
            return $sorted[0];

        $index = ($p / 100) * ($count - 1);
        $lower = (int)floor($index);
        $upper = (int)ceil($index);
        if ($lower === $upper)
            return $sorted[$lower];

        $fraction = $index - $lower;
        return $sorted[$lower] + ($sorted[$upper] - $sorted[$lower]) * $fraction;
    }

    private static function assertServerReachable(string $baseUrl): void
    {
        $ch = curl_init($baseUrl);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3, CURLOPT_NOBODY => true]);
        $ok = curl_exec($ch);
        curl_close($ch);

        if ($ok === false)
            throw new \RuntimeException("aucun serveur ne repond sur $baseUrl - lancer 'php devups serve' d'abord, ou passer --base-url=http://...");
    }

    private static function currentVersion(): string
    {
        $out = [];
        exec('git describe --tags --abbrev=0 2>&1', $out, $code);
        $tag = trim($out[0] ?? '');
        return ($code === 0 && $tag !== '') ? $tag : 'dev-' . date('Y_m_d_His');
    }

    private static function currentCommit(): ?string
    {
        $out = [];
        exec('git rev-parse --short HEAD 2>&1', $out, $code);
        return $code === 0 ? trim($out[0] ?? '') : null;
    }

    private static function readResult(string $nameOrPath, ?string $dir): array
    {
        $file = is_file($nameOrPath) ? $nameOrPath : self::normalizeDir($dir) . self::slug($nameOrPath) . '.json';
        if (!is_file($file))
            throw new \RuntimeException("benchmark introuvable : $file");

        $data = json_decode((string)file_get_contents($file), true);
        if (!is_array($data))
            throw new \RuntimeException("benchmark illisible (JSON invalide) : $file");

        return $data;
    }

    private static function normalizeDir(?string $dir): string
    {
        return rtrim($dir ?? (rtrim(ROOT, '/\\') . '/benchmarks'), '/\\') . '/';
    }

    /** Un nom de version peut contenir des caracteres invalides pour un nom de fichier (ex. "release/v8.0"). */
    private static function slug(string $version): string
    {
        return preg_replace('/[^A-Za-z0-9._-]+/', '_', $version);
    }
}
