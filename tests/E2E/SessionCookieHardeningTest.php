<?php

namespace Devups\Tests\E2E;

use Devups\Tests\Support\HttpTestCase;

/**
 * Chantier v8.2, LOT 6 (audit securite HTTP/Auth) : header.php appelait
 * session_start() sans aucun parametre - le cookie PHPSESSID (celui qui
 * porte l'authentification admin) dependait alors entierement des valeurs
 * par defaut de php.ini de l'hebergeur pour HttpOnly/SameSite, alors que
 * TOUS les autres cookies applicatifs (ADMIN, "remember me"...) passent
 * deja par Util::setcookie() qui les force (voir dclass/lib/Util.php).
 * Beaucoup de configurations par defaut (ex. php.ini-production) laissent
 * ces attributs vides : HttpOnly absent expose le cookie de session a un
 * vol par script (XSS), SameSite absent l'expose a certains scenarios CSRF
 * que SameSite=Lax neutralise.
 */
final class SessionCookieHardeningTest extends HttpTestCase
{
    public function testSessionCookieIsHttpOnlyAndSameSiteLax(): void
    {
        $res = $this->getAnonymous('admin/devups/ModuleAdmin/dvups-admin/list');

        $setCookie = null;
        foreach ($res['headers'] as $line) {
            if (stripos($line, 'Set-Cookie: PHPSESSID=') === 0) {
                $setCookie = $line;
                break;
            }
        }

        $this->assertNotNull($setCookie, 'Aucun Set-Cookie: PHPSESSID dans la reponse.');
        $this->assertStringContainsStringIgnoringCase('HttpOnly', $setCookie, 'PHPSESSID doit etre HttpOnly.');
        $this->assertStringContainsStringIgnoringCase('SameSite=Lax', $setCookie, 'PHPSESSID doit etre SameSite=Lax.');
    }
}
