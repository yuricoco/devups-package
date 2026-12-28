<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * ModuleOAuth, etape 3/5 : avec OAUTH_ENABLED=0, src/requires.php ne charge
 * plus ModuleOAuth (ni, indirectement, aucune dependance a google/apiclient).
 * Verifie dans un serveur PHP integre separe (meme patron que HttpServer,
 * mais sur son propre port et avec son propre environnement, pour ne pas
 * perturber le serveur e2e partage par le reste de la suite) que l'appli
 * demarre sans erreur fatale et que /api/user/googleAuth et
 * /api/user/appleAuth repondent un 503 propre plutot que de fataler sur
 * \Google\Client manquant.
 */
#[\PHPUnit\Framework\Attributes\Group('proc-open-hang')]
final class OAuthDisabledBootTest extends DatabaseTestCase
{
    private $process;
    private string $log = '';
    private string $baseUrl = '';
    private int $logOffset = 0;

    protected function tearDown(): void
    {
        parent::tearDown();
        if ($this->process) {
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
        }
    }

    private function startServerWithOauthDisabled(): void
    {
        $port = (int)ltrim(__env_port, ':') + 1;
        $this->baseUrl = 'http://127.0.0.1:' . $port;
        $this->log = sys_get_temp_dir() . '/devups-oauth-disabled-' . getmypid() . '.log';
        @unlink($this->log);

        $env = getenv();
        $env['OAUTH_ENABLED'] = '0';

        $cmd = [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-S', '127.0.0.1:' . $port, '-t', realpath(__DIR__ . '/../..')];
        $this->process = proc_open($cmd, [
            0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
            1 => ['file', $this->log, 'a'],
            2 => ['file', $this->log, 'a'],
        ], $pipes, realpath(__DIR__ . '/../..'), $env);

        for ($i = 0; $i < 50; $i++) {
            $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
            if ($fp) {
                fclose($fp);
                // Ignore le bruit de demarrage de l'interpreteur (ex. "JIT
                // is incompatible with third party extensions..." sur
                // certains runners CI) - meme principe que
                // HttpServer::newErrors() pour le serveur e2e partage.
                clearstatcache(true, $this->log);
                $this->logOffset = (int)@filesize($this->log);
                return;
            }
            usleep(100000);
        }
        $this->fail("le serveur OAUTH_ENABLED=0 ne repond pas :\n" . @file_get_contents($this->log));
    }

    /** @return array{status:int, body:string} */
    private function post(string $path, array $data): array
    {
        $ch = curl_init($this->baseUrl . '/' . ltrim($path, '/'));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_TIMEOUT => 30,
        ]);
        $body = curl_exec($ch);
        if ($body === false)
            $this->fail('requete HTTP impossible : ' . curl_error($ch));
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return ['status' => $status, 'body' => $body];
    }

    private function serverErrors(): array
    {
        clearstatcache(true, $this->log);
        $content = (string)@file_get_contents($this->log, false, null, $this->logOffset);
        preg_match_all('/PHP (?:Fatal error|Warning|Notice|Parse error|Uncaught)[^\n]*/', $content, $m);

        return array_values(array_unique($m[0]));
    }

    public function testGoogleAuthRespondsWithACleanServiceUnavailable(): void
    {
        $this->startServerWithOauthDisabled();

        $res = $this->post('api/user/googleAuth', ['idToken' => 'whatever']);

        $this->assertSame(503, $res['status']);
        $body = json_decode($res['body'], true);
        $this->assertFalse($body['success']);
        $this->assertStringContainsString('Google Sign-In non active', $body['detail']);
        $this->assertSame([], $this->serverErrors());
    }

    public function testAppleAuthRespondsWithACleanServiceUnavailable(): void
    {
        $this->startServerWithOauthDisabled();

        $res = $this->post('api/user/appleAuth', ['identityToken' => 'a.b.c']);

        $this->assertSame(503, $res['status']);
        $body = json_decode($res['body'], true);
        $this->assertFalse($body['success']);
        $this->assertStringContainsString('Apple Sign-In non active', $body['detail']);
        $this->assertSame([], $this->serverErrors());
    }

    public function testAppStillBootsAndServesOrdinaryRoutes(): void
    {
        $this->startServerWithOauthDisabled();

        $ch = curl_init($this->baseUrl . '/api/hello');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $this->assertSame(200, $status);
        $this->assertTrue(json_decode($body, true)['success']);
        $this->assertSame([], $this->serverErrors());
    }
}
