<?php

namespace Devups\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * ETAPE 7.x : couvre la nouvelle API de \Response (voir TODO.md
 * "Response - centralisation des reponses controleur") - le batisseur
 * central qui remplace la construction a la main des tableaux
 * 'success'/'error'/'detail' dans les actions de controleur CRUD.
 */
final class ResponseTest extends TestCase
{
    protected function tearDown(): void
    {
        \Response::reset();
        parent::tearDown();
    }

    public function testDefaultsToSuccessTrue(): void
    {
        $this->assertSame(['success' => true], \Response::$data);
    }

    public function testSetAddsAnArbitraryKey(): void
    {
        \Response::set('tablerow', ['id' => 1]);

        $this->assertSame(['id' => 1], \Response::$data['tablerow']);
        $this->assertTrue(\Response::$data['success']);
    }

    public function testMessageSetsAGenericDetailWithoutFailing(): void
    {
        \Response::message('Nouvelle ligne ajoutee avec succes!');

        $this->assertTrue(\Response::$data['success']);
        $this->assertSame('Nouvelle ligne ajoutee avec succes!', \Response::$data['detail']);
    }

    public function testErrorMarksFailureAndBuildsAFieldToMessageMap(): void
    {
        \Response::error('oldpwd', 'Mot de passe incorrect');
        \Response::error('newpwd', 'Trop court');

        $this->assertFalse(\Response::$data['success']);
        $this->assertSame(
            ['oldpwd' => 'Mot de passe incorrect', 'newpwd' => 'Trop court'],
            \Response::$data['error']
        );
    }

    public function testFailMarksFailureWithoutAFieldWhenNoDetailGiven(): void
    {
        \Response::fail();

        $this->assertFalse(\Response::$data['success']);
        $this->assertArrayNotHasKey('detail', \Response::$data);
        $this->assertArrayNotHasKey('error', \Response::$data);
    }

    public function testFailMarksFailureWithAGenericDetail(): void
    {
        \Response::fail('contenu non monitore, veuillez contacter le developpeur');

        $this->assertFalse(\Response::$data['success']);
        $this->assertSame(
            'contenu non monitore, veuillez contacter le developpeur',
            \Response::$data['detail']
        );
        $this->assertArrayNotHasKey('error', \Response::$data);
    }

    public function testRedirectSetsAUrl(): void
    {
        \Response::redirect('/admin/api/slide');

        $this->assertSame('/admin/api/slide', \Response::$data['redirect']);
        $this->assertTrue(\Response::$data['success']);
    }

    public function testReloadSetsAFlag(): void
    {
        \Response::reload();

        $this->assertTrue(\Response::$data['reload']);
        $this->assertTrue(\Response::$data['success']);
    }

    public function testResetClearsEverythingBackToSuccessTrue(): void
    {
        \Response::fail('boom');
        \Response::error('field', 'bad');
        \Response::redirect('/x');

        \Response::reset();

        $this->assertSame(['success' => true], \Response::$data);
    }
}
