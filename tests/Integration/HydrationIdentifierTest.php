<?php

namespace Devups\Tests\Integration;

use dclass\devups\Controller\FrontController;
use Devups\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * L'identifiant d'une entite vient de l'URL, jamais du corps de la requete : sinon
 * l'ecriture vise une autre ligne que celle dont la propriete vient d'etre controlee.
 */
final class HydrationIdentifierTest extends DatabaseTestCase
{
    private array $owners;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owners = FrontController::getOwnerColumns();
    }

    protected function tearDown(): void
    {
        FrontController::setOwnerColumns($this->owners, false);
        \Auth::$user_id = null;
        $_FILES = [];
        parent::tearDown();
    }

    private static function user(string $name): int
    {
        return (int)\User::create(['username' => $name, 'firstname' => $name, 'email' => "$name@example.test"]);
    }

    private static function firstname(int $id): string
    {
        return (string)\Model::pdo()->query("SELECT firstname FROM user WHERE id = $id")->fetchColumn();
    }

    /** "ID" et "x:id" menent au meme setId() : les methodes PHP ignorent la casse. */
    public static function keys(): array
    {
        return [['id'], ['ID'], ['x:id'], ['x:ID']];
    }

    #[DataProvider('keys')]
    public function testJsonBodyCannotRedirectAnUpdate(string $key): void
    {
        [$mine, $other] = [self::user('phpunit-a'), self::user('phpunit-b')];

        (new FrontController())->hydrateWithJson(\User::find($mine), [$key => $other, 'firstname' => 'modifie'])->__update();

        $this->assertSame('modifie', self::firstname($mine));
        $this->assertSame('phpunit-b', self::firstname($other));
    }

    #[DataProvider('keys')]
    public function testFormCannotRedirectAnUpdate(string $key): void
    {
        [$mine, $other] = [self::user('phpunit-a'), self::user('phpunit-b')];

        (new FrontController())->form_fillingentity(new \User($mine), [$key => $other, 'firstname' => 'modifie'])->__update();

        $this->assertSame('modifie', self::firstname($mine));
        $this->assertSame('phpunit-b', self::firstname($other));
    }

    #[DataProvider('keys')]
    public function testNewEntityDoesNotTakeItsIdFromTheBody(string $key): void
    {
        $user = (new FrontController())->hydrateWithJson(new \User(), [$key => 777, 'firstname' => 'nouveau']);

        $this->assertNull($user->getId());
        $this->assertSame('nouveau', $user->firstname);
    }

    public function testOwnershipCanBeDeclaredOnTheKeyItself(): void
    {
        [$mine, $other] = [self::user('phpunit-a'), self::user('phpunit-b')];
        FrontController::setOwnerColumns(['user' => 'id']);
        (new \ReflectionProperty(FrontController::class, 'classMagic'))->setValue(null, '\User');
        \Auth::$user_id = $mine;
        $check = new \ReflectionMethod(FrontController::class, 'assertOwnership');

        $check->invoke(new FrontController(), $mine, 'user');

        $this->expectException(\Exception::class);
        $check->invoke(new FrontController(), $other, 'user');
    }
}
