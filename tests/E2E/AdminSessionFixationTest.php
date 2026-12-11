<?php

namespace Devups\Tests\E2E;

use Devups\Tests\Support\HttpServer;
use Devups\Tests\Support\HttpTestCase;

/**
 * Chantier v8.2, LOT 6 (audit securite HTTP/Auth) : une connexion admin
 * reussie doit changer l'identifiant de session (`session_regenerate_id()`),
 * sinon un attaquant qui a fixe a l'avance l'identifiant de session de sa
 * victime (fixation de session - cookie pose avant la connexion, via un
 * sous-domaine complice ou une reponse HTTP qu'il controle) herite d'une
 * session authentifiee sans jamais connaitre le mot de passe.
 *
 * Gere son propre cookie PHPSESSID a la main (jamais le jar partage par
 * HttpTestCase) pour pouvoir comparer sa valeur avant/apres la connexion.
 */
final class AdminSessionFixationTest extends HttpTestCase
{
    public function testLoginRegeneratesTheSessionId(): void
    {
        // admin/login.php est volontairement statique (sans header.php ni
        // session_start(), voir son commentaire de tete) : une route qui
        // passe par le routeur demarre reellement la session.
        [$before, $cookie] = $this->requestWithCookie('GET', 'admin/devups/ModuleAdmin/dvups-admin/list', null);
        $this->assertNotNull($before, "PHPSESSID absent apres la premiere requete : la session n'a pas demarre.");

        [$after,] = $this->requestWithCookie('POST', 'admin/devups/ModuleAdmin/dvups-admin/connexion-action', [
            'login' => 'dv_admin',
            'password' => 'admin',
        ], $cookie);

        $this->assertNotNull($after, 'PHPSESSID absent apres la connexion.');
        $this->assertNotSame(
            $before,
            $after,
            'session_regenerate_id() manquant au login : le PHPSESSID pre-authentification reste valide apres connexion (fixation de session).'
        );
    }

    /**
     * Envoie une requete en portant explicitement le cookie PHPSESSID donne
     * (simule l'attaquant qui a fixe ce cookie chez la victime avant la
     * connexion) et renvoie [nouvelle valeur de PHPSESSID ou null, cookie a
     * reutiliser pour la requete suivante].
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function requestWithCookie(string $method, string $path, ?array $data, ?string $cookie = null): array
    {
        $headers = $cookie !== null ? ['Cookie: PHPSESSID=' . $cookie] : [];

        $ch = curl_init(HttpServer::baseUrl() . '/' . ltrim($path, '/'));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
        ]);
        if ($data !== null)
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        $raw = curl_exec($ch);
        curl_close($ch);

        if ($raw !== false && preg_match('/^Set-Cookie:\s*PHPSESSID=([^;]+)/mi', $raw, $m))
            return [$m[1], $m[1]];

        // Pas de nouveau Set-Cookie : la session en cours (celle envoyee) reste active.
        return [$cookie, $cookie];
    }
}
