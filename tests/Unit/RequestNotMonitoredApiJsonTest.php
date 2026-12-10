<?php

namespace Devups\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * ETAPE 7.x : Request::Controller() atteint le meme filet de securite
 * ("classe manquante" - controleur absent ou classe referencee par lui
 * absente, cf. EntityNamingTest/UPGRADE-8.0.md) que l'appel vienne d'une
 * navigation de page admin (Router::manage(), $api_route=false) ou d'un
 * appel AJAX/API (Router::manageServe(), $api_route=true). Avant ce
 * correctif, les deux cas recevaient le meme ecran HTML "contenu non
 * monitore" - incomprehensible pour un appel API cense retourner du JSON
 * (Genesis::json_encode() enveloppe la valeur de retour, jamais atteint
 * puisque l'ecran HTML etait deja echo). Voir TODO.md "Ecran degrade -
 * reponse JSON en contexte API".
 */
final class RequestNotMonitoredApiJsonTest extends TestCase
{
    protected function tearDown(): void
    {
        \Router::$api_route = false;

        // testMissingControllerDoesNotTakeTheApiJsonShortcutOutsideApiContext()
        // pointe $viewdir vers les vues admin pour forcer le rendu Blade
        // degrade - sans restauration ici, ce global fuit vers les tests
        // suivants du meme process (ex. PasswordResetTokenTest, qui a
        // besoin des vues web/), qui echouent alors avec une ViewException
        // "vue non trouvee" sans rapport avec ce qu'ils testent.
        global $viewdir;
        $viewdir = [web_dir . 'views'];

        parent::tearDown();
    }

    private function fakeRoute(): \Router
    {
        return (new \ReflectionClass(\Router::class))->newInstanceWithoutConstructor();
    }

    public function testMissingControllerReturnsJsonErrorInApiContext(): void
    {
        \Router::$api_route = true;

        $result = \Request::Controller($this->fakeRoute(), 'create', 'ThisControllerDoesNotExistXyz');

        $this->assertIsArray($result);
        $this->assertFalse($result['success']);
        $this->assertNotEmpty($result['detail']);
    }

    /**
     * Hors contexte API, le code doit toujours tenter de rendre l'ecran
     * degrade HTML (jamais le tableau JSON du nouveau chemin API) : on ne
     * reconstitue pas ici tout le chrome admin (assets/session/navigation),
     * seulement l'arborescence de vues - une ViewException plus profonde
     * dans le layout confirme que l'execution a bien atteint le rendu
     * Blade plutot que le court-circuit JSON ajoute pour $api_route=true.
     */
    public function testMissingControllerDoesNotTakeTheApiJsonShortcutOutsideApiContext(): void
    {
        \Router::$api_route = false;

        global $viewdir, $moduledata;
        $viewdir = [admin_dir . 'views'];
        $moduledata = ['name' => 'Test', 'label' => 'Test', 'entities' => []];

        ob_start();
        try {
            $result = \Request::Controller($this->fakeRoute(), 'create', 'ThisControllerDoesNotExistXyz');
            ob_end_clean();
            $this->assertSame(1, $result, 'hors API, le retour attendu est celui du rendu Blade (1), jamais un tableau JSON');
        } catch (\Throwable $e) {
            ob_end_clean();
            $this->assertInstanceOf(
                \Illuminate\View\ViewException::class,
                $e,
                'l\'erreur doit venir du moteur de vues (rendu de l\'ecran degrade), pas d\'ailleurs - confirme qu\'on a bien atteint cette branche et non le court-circuit JSON'
            );
        }
    }
}
