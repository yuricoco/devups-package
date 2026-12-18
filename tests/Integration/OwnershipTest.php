<?php

namespace Devups\Tests\Integration;

use dclass\devups\Controller\Controller;
use dclass\devups\Controller\FrontController;
use Devups\Tests\Support\DatabaseTestCase;
use Devups\Tests\Support\UsesOwnedEntities;
use PHPUnit\Framework\Attributes\DataProvider;

/** Un compte ne lit, ne modifie et ne supprime que ses lignes, quoi que demande le client. */
final class OwnershipTest extends DatabaseTestCase
{
    use UsesOwnedEntities;

    private array $owners;
    private array $params;
    private array $columns;
    private $session;
    private int $alice;
    private int $bob;
    /** @var array<string,int> */
    private array $testproject;
    private array $well;
    private string $sqlMode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owners = FrontController::getOwnerColumns();
        $this->params = \Request::$uri_get_param;
        $this->columns = \Request::$uri_header_param['dcolumns'];
        $this->session = \Auth::$user_id;

        // la base de test est stricte : les colonnes hors sujet ne sont pas remplies
        $this->sqlMode = \Model::pdo()->query('SELECT @@sql_mode')->fetchColumn();
        \Model::pdo()->exec("SET SESSION sql_mode = ''");

        foreach (['alice', 'bob'] as $name) {
            $this->$name = (int)\User::create(['username' => "essai-$name", 'firstname' => $name]);
            $this->testproject[$name] = (int)\Testproject::create(['user_id' => $this->$name, 'field' => "C-$name"]);
            $this->well[$name] = (int)\Testtask::create(['testproject_id' => $this->testproject[$name], 'name' => "W-$name"]);
        }
        \Auth::$user_id = $this->alice;
        FrontController::setOwnerColumns(['testproject' => 'user_id', 'testtask' => 'testproject.user_id'], false);
        \Request::$uri_get_param = [];
    }

    protected function tearDown(): void
    {
        FrontController::setOwnerColumns($this->owners, false);
        \Request::$uri_get_param = $this->params;
        \Request::$uri_header_param['dcolumns'] = $this->columns;
        \Auth::$user_id = $this->session;
        http_response_code(200);
        \Model::pdo()->exec('SET SESSION sql_mode = ' . \Model::pdo()->quote($this->sqlMode));
        parent::tearDown();
    }

    private function front(string $class): FrontController
    {
        $controller = new FrontController();
        (new \ReflectionProperty(Controller::class, 'entityname'))->setValue(null, strtolower($class));
        (new \ReflectionProperty(Controller::class, 'classMagic'))->setValue(null, '\\' . $class);
        return $controller;
    }

    private function names($list, string $column): array
    {
        $names = array_map(fn($e) => $e->$column, $list->jsonSerialize()['listEntity']);
        sort($names);
        return $names;
    }

    private function wells(array $params = []): array
    {
        \Request::$uri_get_param = $params;
        return $this->names(FrontController::ownedQuery(\Testtask::class)->lazyloading(), 'name');
    }

    public function testOwnerCanBeReachedThroughARelation(): void
    {
        $this->assertTrue($this->front('Testtask')->deleteCore($this->well['alice'])['success']);
        $this->assertFalse($this->front('Testtask')->deleteCore($this->well['bob'])['success']);
        $this->assertSame(1, \Testtask::where('this.id', '=', $this->well['bob'])->count());
    }

    public function testDetailIsRefusedForAnotherAccount(): void
    {
        foreach (['Testproject' => $this->testproject, 'Testtask' => $this->well] as $class => $ids) {
            $this->assertTrue($this->front($class)->detailCore($ids['alice'])['success']);
            $refused = $this->front($class)->detailCore($ids['bob']);
            $this->assertFalse($refused['success']);
            $this->assertArrayNotHasKey(strtolower($class), $refused);
        }
    }

    public function testListOnlyHoldsTheRowsOfTheAccount(): void
    {
        $this->assertSame(['W-alice'], $this->wells());
        $this->assertSame(['C-alice'], $this->names(FrontController::ownedQuery(\Testproject::class)->lazyloading(), 'field'));
    }

    public function testNoSessionOwnsNothing(): void
    {
        \Auth::$user_id = null;
        $this->assertSame([], $this->wells());
    }

    public function testOwnedQueryNeedsADeclaredOwner(): void
    {
        $this->expectException(\LogicException::class);
        FrontController::ownedQuery(\Country::class);
    }

    public static function attacks(): array
    {
        return [
            'proprietaire remplace' => ['testproject.user_id:eq', 'bob'],
            'proprietaire en OU' => ['testproject.user_id:oreq', 'bob'],
            'autre colonne en OU' => ['name:oreq', 'W-bob'],
            'colonne jointe en OU' => ['testproject.field:oreq', 'C-bob'],
            'nom de colonne fabrique' => ['1=1) or (this.id:get', '1'],
            'nom de jointure fabrique' => ['x` on 1=1) -- <y.id:get', '1'],
            'parenthese refermee' => ['this.id) or (1:get', '1'],
        ];
    }

    #[DataProvider('attacks')]
    public function testClientFilterCannotReachOtherRows(string $key, string $value): void
    {
        $names = $this->wells(['dfilters' => 'on', $key => $value === 'bob' ? $this->bob : $value]);
        $this->assertSame([], array_values(array_diff($names, ['W-alice'])));
    }

    public function testClientOrStillWorksAmongItsOwnRows(): void
    {
        foreach (['X', 'Y', 'Z'] as $name)
            \Testtask::create(['testproject_id' => $this->testproject['alice'], 'name' => $name]);
        $this->assertSame(['X', 'Y'], $this->wells(['dfilters' => 'on', 'name:eq' => 'X', 'this.name:oreq' => 'Y']));
        $this->assertSame(['W-alice', 'X', 'Y', 'Z'], $this->wells(['dfilters' => 'on', 'testproject.field:eq' => 'C-alice']));
    }

    public static function sorts(): array
    {
        return [
            'colonne' => ['name asc', ['A', 'W-alice']],
            'colonne qualifiee' => ['this.name DESC', ['W-alice', 'A']],
            'plusieurs' => ['this.testproject_id asc, name desc', ['W-alice', 'A']],
            'sous-requete ignoree' => ['(select 1 from user)', ['W-alice', 'A']],
            'fonction ignoree' => ['sleep(0)', ['W-alice', 'A']],
        ];
    }

    #[DataProvider('sorts')]
    public function testOnlyColumnsCanBeUsedToSort(string $sort, array $expected): void
    {
        \Testtask::create(['testproject_id' => $this->testproject['alice'], 'name' => 'A']);
        foreach (['dsort', 'order'] as $param) {
            \Request::$uri_get_param = [$param => $sort];
            $list = FrontController::ownedQuery(\Testtask::class)->orderBy('this.id')->lazyloading();
            $sql = (new \ReflectionProperty(\QueryBuilder::class, '_order_by'))->getValue($list->qb);
            $this->assertStringNotContainsString('(', $sql);
            if (!str_contains($sort, '('))
                $this->assertStringContainsStringIgnoringCase($sort, $sql);
        }
    }

    public function testPagingAndSumParametersAreNotPutInTheQuery(): void
    {
        \Request::$uri_get_param = ['next' => '1', 'per_page' => '5 procedure analyse()', 'dsum' => 'id) , (select 1'];
        $list = FrontController::ownedQuery(\Testtask::class)->lazyloading();
        $this->assertSame(['W-alice'], $this->names($list, 'name'));
    }

    public function testColumnsHeaderOnlyAcceptsColumnNames(): void
    {
        \Request::$uri_header_param['dcolumns'] = ['testproject' => ['field', '(select group_concat(username) from user)'], 'x y' => ['z']];
        \Request::$uri_get_param = ['dfilters' => 'on'];
        $list = FrontController::ownedQuery(\Testtask::class)->lazyloading();
        $this->assertSame(['testproject' => ['field']], $list->qb->_with);
    }

    public function testTwoConditionsOnTheSameColumnAreBothApplied(): void
    {
        $ids = [$this->well['alice'], $this->well['bob']];
        $this->assertSame(1, \Testtask::where('this.id', '>=', $ids[0])->where('this.id', '<', $ids[1])->count());
        $this->assertSame(0, \Testtask::where('this.id', $ids[0])->where('this.id', $ids[1])->count());
    }

    public function testUpdatingTheFilteredColumnKeepsTheFilter(): void
    {
        \Testtask::where('this.name', '=', 'W-alice')->update(['this.name' => 'N']);
        $this->assertSame(1, \Testtask::where('this.name', '=', 'N')->count());
        $this->assertSame(1, \Testtask::where('this.name', '=', 'W-bob')->count());
    }

    public function testNotificationsAndUsersAreLimitedToTheAccount(): void
    {
        FrontController::setOwnerColumns(['user' => 'id']);
        $ids = [];
        foreach (['alice', 'bob'] as $name)
            $ids[$name] = (int)\Notification::create(['user_id' => $this->$name, 'content' => "N-$name", 'status' => 0]);

        $this->assertSame(['N-alice'], $this->names((new \NotificationFrontController())->index(), 'content'));
        $this->assertSame(['alice'], $this->names((new \UserFrontController())->index(), 'firstname'));
        $this->assertFalse((new \NotificationFrontController())->update($ids['bob'])['success']);
    }
}
