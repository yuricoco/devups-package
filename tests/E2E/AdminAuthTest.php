<?php

namespace Devups\Tests\E2E;

use Devups\Tests\Support\HttpTestCase;

final class AdminAuthTest extends HttpTestCase
{
    public function testLoginPageRenders(): void
    {
        $res = $this->get('admin/login.php');
        $this->assertSame(200, $res['status']);
        $this->assertStringContainsString('name="password"', $res['body']);
        $this->assertNoServerError('GET admin/login.php');
    }

    public function testWrongPasswordIsRejected(): void
    {
        $res = $this->loginAdmin('dv_admin', 'mauvais');
        $this->assertSame(302, $res['status']);
        $this->assertStringContainsString('admin/login.php', (string)$res['location']);
        $this->assertNoServerError('connexion refusee');
    }

    public function testValidLoginOpensTheBackOffice(): void
    {
        $res = $this->loginAdmin();
        $this->assertSame(302, $res['status']);
        $this->assertStringNotContainsString('login.php', (string)$res['location']);

        $dashboard = $this->get('admin/dashboard');
        $this->assertSame(200, $dashboard['status']);
        $this->assertStringContainsString('</html>', $dashboard['body']);
        $this->assertNoServerError('GET admin/dashboard');
    }

    /**
     * ETAPE 7.x : Router::manage() faisait un header("location: ...") SANS
     * die/exit sur une session expiree - l'execution continuait jusqu'a
     * produire un corps de reponse (souvent un 403 "forbidden" du garde
     * can()), dont le code HTTP final n'etait plus 3xx : le navigateur
     * ignorait alors silencieusement ce Location devenu perime et affichait
     * le JSON brut au lieu de rediriger vers la page de connexion.
     */
    public function testExpiredSessionRedirectsToLoginInsteadOfLeakingAJsonBody(): void
    {
        $res = $this->getAnonymous('admin/devups/ModuleAdmin/dvups-admin/list');

        $this->assertSame(302, $res['status']);
        $this->assertStringContainsString('admin/login.php', (string)$res['location']);
        $this->assertNoServerError('GET admin/devups/ModuleAdmin/dvups-admin/list sans session');
    }

    /**
     * ETAPE 7.x : l'URL visee au moment de la redirection vers le login
     * (?redirect=...) doit etre transmise au formulaire puis a
     * connexionAction(), pour ramener l'utilisateur a la page qu'il voulait
     * voir plutot qu'au tableau de bord fixe - voir dv_valid_local_redirect().
     */
    public function testLoginRemembersAndReturnsToTheOriginallyRequestedPage(): void
    {
        $intended = '/admin/devups/ModuleAdmin/dvups-admin/list';

        $guard = $this->getAnonymous($intended);
        $this->assertStringContainsString('redirect=' . urlencode($intended), (string)$guard['location']);

        $loginPage = $this->getAnonymous('admin/login.php?redirect=' . urlencode($intended));
        $this->assertStringContainsString('redirect=' . urlencode($intended), $loginPage['body']);

        // dv_admin (utilise par loginAdmin()) a firstconnexion=1 dans la
        // fixture partagee - connexionAction() priorise alors a raison la
        // redirection forcee vers complete-registration (regle metier
        // preexistante, hors perimetre ici). Un compte dedie avec
        // firstconnexion=0 isole la verification du retour vers $intended.
        $roleId = \Dvups_role::create(['name' => 'e2e-redirect' . uniqid(), 'alias' => 'redirect']);
        $login = 'e2e' . uniqid();
        \Dvups_admin::create([
            'name' => 'e2e', 'login' => $login, 'password' => sha1('secret'),
            'firstconnexion' => 0, 'dvups_role_id' => $roleId,
        ]);

        $res = $this->requestAnonymous('POST', 'admin/devups/ModuleAdmin/dvups-admin/connexion-action?redirect=' . urlencode($intended), [
            'login' => $login,
            'password' => 'secret',
        ]);

        $this->assertSame(302, $res['status']);
        $this->assertStringContainsString($intended, (string)$res['location']);
        $this->assertStringNotContainsString('login.php', (string)$res['location']);
        $this->assertNoServerError('connexion avec redirect');
    }
}
