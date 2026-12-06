<?php

namespace Devups\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * ETAPE 7.x : couvre la nouvelle API fluide/terminale de \Response (voir
 * TODO.md "Response - API fluide terminale") - le batisseur chainable qui
 * remplace la construction a la main des tableaux 'success'/'error'/'detail'
 * dans les actions de controleur CRUD.
 *
 * Les methodes de construction (set/append/error/message/redirect/reload)
 * sont testees via toArray(), qui n'emet aucune sortie. response()/render()
 * appellent die() en interne - leur comportement de terminaison est verifie
 * via un vrai sous-processus PHP (meme convention que
 * GeneratorNamespaceEmissionTest::testGeneratedControllerCompilesWithoutSyntaxErrors()
 * et CliMigrateFlagTest).
 */
final class ResponseTest extends TestCase
{
    public function testSuccessDefaultsToSuccessTrue(): void
    {
        $this->assertSame(['success' => true], \Response::success()->toArray());
    }

    public function testSetAddsAnArbitraryKey(): void
    {
        $data = \Response::success()->set('tablerow', ['id' => 1])->toArray();

        $this->assertSame(['id' => 1], $data['tablerow']);
        $this->assertTrue($data['success']);
    }

    public function testAppendMergesAnArrayWithoutOverridingExistingKeys(): void
    {
        $data = \Response::success()
            ->set('success', false)
            ->append(['success' => true, 'extra' => 'value'])
            ->toArray();

        $this->assertFalse($data['success']);
        $this->assertSame('value', $data['extra']);
    }

    public function testMessageSetsAGenericDetailWithoutFailing(): void
    {
        $data = \Response::success()->message('Nouvelle ligne ajoutee avec succes!')->toArray();

        $this->assertTrue($data['success']);
        $this->assertSame('Nouvelle ligne ajoutee avec succes!', $data['detail']);
    }

    public function testErrorMarksFailureAndBuildsAFieldToMessageMap(): void
    {
        $data = \Response::success()
            ->error('oldpwd', 'Mot de passe incorrect')
            ->error('newpwd', 'Trop court')
            ->toArray();

        $this->assertFalse($data['success']);
        $this->assertSame(
            ['oldpwd' => 'Mot de passe incorrect', 'newpwd' => 'Trop court'],
            $data['error']
        );
    }

    public function testFailMarksFailureWithoutADetailWhenNoneGiven(): void
    {
        $data = \Response::fail()->toArray();

        $this->assertFalse($data['success']);
        $this->assertArrayNotHasKey('detail', $data);
        $this->assertArrayNotHasKey('error', $data);
    }

    public function testFailMarksFailureWithAGenericDetail(): void
    {
        $data = \Response::fail('contenu non monitore, veuillez contacter le developpeur')->toArray();

        $this->assertFalse($data['success']);
        $this->assertSame(
            'contenu non monitore, veuillez contacter le developpeur',
            $data['detail']
        );
        $this->assertArrayNotHasKey('error', $data);
    }

    public function testRedirectSetsAUrl(): void
    {
        $data = \Response::success()->redirect('/admin/api/slide')->toArray();

        $this->assertSame('/admin/api/slide', $data['redirect']);
        $this->assertTrue($data['success']);
    }

    public function testReloadSetsAFlag(): void
    {
        $data = \Response::success()->reload()->toArray();

        $this->assertTrue($data['reload']);
        $this->assertTrue($data['success']);
    }

    public function testChainingReturnsTheSameBuilderThroughout(): void
    {
        $data = \Response::fail()
            ->error('field', 'bad')
            ->redirect('/x')
            ->message('detail')
            ->reload()
            ->toArray();

        $this->assertFalse($data['success']);
        $this->assertSame('bad', $data['error']['field']);
        $this->assertSame('/x', $data['redirect']);
        $this->assertSame('detail', $data['detail']);
        $this->assertTrue($data['reload']);
    }

    public function testResponseEmitsJsonBodyAndExitsCleanly(): void
    {
        [$output, $status] = $this->runPhpScript(
            "\\Response::success()->set('slide', ['id' => 1])->message('ok')->response();"
        );

        $this->assertSame(0, $status, $output);
        $this->assertSame(
            ['success' => true, 'slide' => ['id' => 1], 'detail' => 'ok'],
            json_decode($output, true)
        );
    }

    public function testResponseAcceptsAnOverriddenHttpCodeWithoutError(): void
    {
        [$output, $status] = $this->runPhpScript(
            "\\Response::fail('introuvable')->response(404);"
        );

        $this->assertSame(0, $status, $output);
        $this->assertSame(['success' => false, 'detail' => 'introuvable'], json_decode($output, true));
    }

    /**
     * Lance $phpCode apres avoir charge Response, dans un vrai sous-processus
     * PHP (response()/render() appellent die(), ce que PHPUnit ne peut pas
     * observer dans le meme processus qui l'execute) - meme convention que
     * GeneratorNamespaceEmissionTest::testGeneratedControllerCompilesWithoutSyntaxErrors()
     * (exec('php ...')). Retourne [stdout, code_de_sortie].
     */
    private function runPhpScript(string $phpCode): array
    {
        $responsePath = __DIR__ . '/../../dclass/devups/Http/Response.php';
        $scriptPath = tempnam(sys_get_temp_dir(), 'response_test_') . '.php';
        file_put_contents($scriptPath, "<?php\nrequire " . var_export($responsePath, true) . ";\n" . $phpCode . "\n");

        $output = [];
        $status = null;
        exec('php ' . escapeshellarg($scriptPath) . ' 2>&1', $output, $status);

        @unlink($scriptPath);

        return [implode("\n", $output), $status];
    }
}
