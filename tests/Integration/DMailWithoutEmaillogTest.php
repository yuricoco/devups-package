<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * DMail::sendMail() (INSTALL-NOTES.md #17) : appelait Emaillog::logSuccess()/
 * logFailure() sans verifier leur existence - une application qui garde sa
 * propre entite Emaillog (sans ces methodes) plantait a chaque envoi, en
 * production seulement (hors prod l'email part dans cache/ avant ce point,
 * voir DMail::sendMail() ligne ~109). Verifie dans un processus PHP separe
 * (tests/Support/scripts/trigger_dmail_without_emaillog.php) pour pouvoir y
 * declarer un Emaillog sans methodes, sans affecter le reste de la suite.
 */
#[\PHPUnit\Framework\Attributes\Group('proc-open-hang')]
final class DMailWithoutEmaillogTest extends DatabaseTestCase
{
    public function testSendMailDoesNotFatalWhenEmaillogHasNoLoggingMethods(): void
    {
        $env = getenv();
        $env['APP_PROD'] = '1';
        $env['MAIL_HOST'] = '127.0.0.1';
        $env['MAIL_PORT'] = '1'; // rien n'ecoute : connexion refusee immediatement -> branche catch()

        $script = realpath(__DIR__ . '/../Support/scripts/trigger_dmail_without_emaillog.php');
        $process = proc_open(
            [PHP_BINARY, $script],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            realpath(__DIR__ . '/../..'),
            $env
        );
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        $this->assertSame(0, $exitCode, "le script ne doit pas planter (fatal) - stderr:\n{$stderr}");
        $this->assertStringContainsString('DMAIL_RAN_WITHOUT_FATAL', $stdout);
        $this->assertStringContainsString('success=false', $stdout, "la connexion SMTP doit bien echouer (c'est la branche testee)");
    }
}
