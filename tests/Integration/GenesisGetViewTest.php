<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * Genesis::getView() (INSTALL-NOTES.md #18) : une vue manquante faisait
 * dv_dump($e), ecrivant la trace directement dans la reponse - cassant du
 * JSON (API/backoffice). Doit journaliser (Log::error()) et rendre
 * silencieusement une chaine vide, sans rien ecrire sur la sortie.
 */
final class GenesisGetViewTest extends DatabaseTestCase
{
    public function testAMissingViewIsLoggedInsteadOfDumpedToOutput(): void
    {
        global $viewdir;

        ob_start();
        $result = \Genesis::getView('this-view-does-not-exist-' . uniqid());
        $output = ob_get_clean();

        $this->assertSame('', $result);
        $this->assertSame('', $output, 'rien ne doit etre ecrit sur la sortie (pas de dv_dump)');

        $row = \Dvups_log::where('this.level', 'error')
            ->andwhere('this.entity_class', 'like', '%Exception%')
            ->orderBy('this.id', 'desc')
            ->firstOrNull();
        $this->assertNotNull($row, 'la vue manquante doit etre journalisee');
    }

    public function testOutputBufferingIsNotLeftOpenAfterAFailure(): void
    {
        $levelBefore = ob_get_level();

        \Genesis::getView('this-view-does-not-exist-' . uniqid());

        $this->assertSame($levelBefore, ob_get_level(), 'ob_start() ouvert avant l\'exception ne doit pas rester empile');
    }
}
