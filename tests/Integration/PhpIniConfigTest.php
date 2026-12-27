<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * config/php_ini.php (INSTALL-NOTES.md #2) : display_errors restait a 1
 * quelle que soit APP_PROD - les chemins du serveur et les avertissements
 * partaient au client en production. Verifie dans un processus PHP separe
 * (tests/Support/scripts/trigger_handler.php, mode "ini") pour observer le
 * ini_set() reellement applique au demarrage, sans affecter le processus
 * PHPUnit lui-meme.
 */
#[\PHPUnit\Framework\Attributes\Group('proc-open-hang')]
final class PhpIniConfigTest extends DatabaseTestCase
{
    private function runTrigger(bool $prod): string
    {
        $env = getenv();
        $env['APP_PROD'] = $prod ? '1' : '0';

        $script = realpath(__DIR__ . '/../Support/scripts/trigger_handler.php');
        $process = proc_open(
            [PHP_BINARY, $script, 'ini'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            realpath(__DIR__ . '/../..'),
            $env
        );
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return $stdout;
    }

    public function testDisplayErrorsIsOffInProduction(): void
    {
        $stdout = $this->runTrigger(true);

        $this->assertStringContainsString('display_errors=0', $stdout);
        $this->assertStringContainsString('log_errors=1', $stdout);
    }

    public function testDisplayErrorsStaysOnOutsideProduction(): void
    {
        $stdout = $this->runTrigger(false);

        $this->assertStringContainsString('display_errors=1', $stdout);
    }
}
