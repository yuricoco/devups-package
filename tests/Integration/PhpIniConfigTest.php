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

    public function testDisplayErrorsStaysUnchangedOutsideProduction(): void
    {
        // ne compare pas a une valeur ambiante codee en dur (display_errors
        // par defaut differe entre environnements, ex. local Windows vs
        // runners CI Linux) : verifie seulement que php_ini.php ne l'a pas
        // touchee hors production.
        $stdout = $this->runTrigger(false);

        preg_match('/^display_errors=(.*)$/m', $stdout, $afterMatch);
        preg_match('/^ambient_display_errors=(.*)$/m', $stdout, $ambientMatch);

        $this->assertSame($ambientMatch[1] ?? null, $afterMatch[1] ?? null);
    }
}
