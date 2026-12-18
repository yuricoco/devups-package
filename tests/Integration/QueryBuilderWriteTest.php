<?php

namespace Devups\Tests\Integration;

use dclass\devups\Controller\FrontController;
use dclass\devups\Tchutte\DBALException;
use Devups\Tests\Support\DatabaseTestCase;
use Devups\Tests\Support\UsesOwnedEntities;

/** Ecritures et filtres du QueryBuilder, et ce que le client ne peut pas ecrire. */
final class QueryBuilderWriteTest extends DatabaseTestCase
{
    use UsesOwnedEntities;

    private string $sqlMode;
    private array $owners;
    private $session;
    private int $testproject;
    private int $id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sqlMode = \Model::pdo()->query('SELECT @@sql_mode')->fetchColumn();
        \Model::pdo()->exec("SET SESSION sql_mode = ''");
        $this->owners = FrontController::getOwnerColumns();
        $this->session = \Auth::$user_id;
        \Auth::$user_id = (int)\User::create(['username' => 'essai-ecriture', 'firstname' => 'E']);
        $this->testproject = (int)\Testproject::create(['user_id' => \Auth::$user_id, 'field' => 'C']);
        $this->id = $this->testasset("L'Eau ABC");
    }

    protected function tearDown(): void
    {
        FrontController::setOwnerColumns($this->owners, false);
        \Auth::$user_id = $this->session;
        \Model::pdo()->exec('SET SESSION sql_mode = ' . \Model::pdo()->quote($this->sqlMode));
        parent::tearDown();
    }

    private function testasset(string $name): int
    {
        return (int)\Testasset::create(['name' => $name, 'testproject_id' => $this->testproject, 'capex' => 5,
            'created_at' => '2020-01-01 00:00:00']);
    }

    private function row(int $id): array
    {
        return \Model::pdo()->query("SELECT * FROM testasset WHERE id = $id")->fetch(\PDO::FETCH_ASSOC);
    }

    public function testUnknownOperatorIsAnError(): void
    {
        $this->assertSame(1, \Testasset::where('this.name', 'LIKE', 'eau')->count());
        $this->assertSame(0, \Testasset::where('this.name', 'NOT LIKE', "L'Eau ABC")->count());
        foreach (['in', 'is not', 'drop'] as $operator)
            try {
                \Testasset::where('this.id', $operator, 0);
                $this->fail($operator);
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString($operator, $e->getMessage());
            }
    }

    public function testFindReadsAgainAfterAWriteOnSeveralRows(): void
    {
        \Testasset::find($this->id);
        \Testasset::where('this.testproject_id', '=', $this->testproject)->update(['this.name' => 'N']);
        $this->assertSame('N', \Testasset::find($this->id)->getName());
        \Testasset::where('this.testproject_id', '=', $this->testproject)->delete(true);
        $this->assertNull(\Testasset::find($this->id)?->getId());
    }

    public function testColumnsOfABulkUpdateBelongToTheEntity(): void
    {
        \Testproject::where('this.id', '=', $this->testproject)->update(['status' => 'valid']);
        $this->assertSame(1, $this->countRows('testproject', "id = ? AND status = 'valid'", [$this->testproject]));
    }

    public function testZeroEmptyAndNullAreValues(): void
    {
        foreach ([0 => '0', '' => null] as $value => $stored) {
            \Testasset::find($this->id)->__update('capex', $value === '' ? null : $value);
            $this->assertSame($stored, $this->row($this->id)['capex'] === null ? null : (string)(int)$this->row($this->id)['capex']);
        }
        \Testasset::find($this->id)->__update('code', '');
        $this->assertSame('', $this->row($this->id)['code']);
        \Testasset::where('this.id', '=', $this->id)->update('capex', 7);
        $this->assertEquals(7, $this->row($this->id)['capex']);
    }

    public function testPartialUpdateKeepsUpdatedAtCurrent(): void
    {
        \Testasset::find($this->id)->__update(['capex' => 6]);
        $this->assertStringStartsWith(date('Y-m-d'), (string)$this->row($this->id)['updated_at']);
    }

    public function testEmptyListMatchesNothing(): void
    {
        $base = fn() => \Testasset::where('this.testproject_id', '=', $this->testproject);
        $this->assertSame(0, $base()->whereIn('this.id', [])->count());
        $this->assertSame(1, $base()->whereIn('this.id', [], 'NOT')->count());
    }

    public function testColumnsAskedWhenReadingReplaceTheDefaultOnes(): void
    {
        $this->assertSame(['name'], array_keys(\Testasset::where('this.id', '=', $this->id)->getRows('this.name')[0]));
    }

    public function testCloneCopiesTheRowExceptItsIdAndDates(): void
    {
        $source = \Testasset::find($this->id);
        $copy = (int)$source->__dclone(['code' => "N'1"]);
        $this->assertSame($this->id, (int)$source->getId());
        $this->assertNotSame($this->id, $copy);
        $row = $this->row($copy);
        $this->assertEquals(["L'Eau ABC", "N'1", 5, $this->testproject, null], [$row['name'], $row['code'], $row['capex'], $row['testproject_id'], $row['testplace_id']]);
        $this->assertStringStartsWith(date('Y-m-d'), $row['created_at']);

        $this->testasset('Autre');
        \Testasset::dclone(null, ['name' => 'Copie'])->where('this.testproject_id', '=', $this->testproject)->exec(\DBAL::$INSERT);
        $this->assertSame(3, \Testasset::where('this.name', '=', 'Copie')->count());
    }

    public function testTrashedRowsCanBeRead(): void
    {
        $id = (int)\Dvups_admin::create(['name' => 'Corbeille', 'login' => 'corbeille', 'deleted_at' => '2026-01-01 00:00:00']);
        $this->assertSame([$id], array_map(fn($a) => (int)$a->getId(), \Dvups_admin::where('this.login', '=', 'corbeille')->trashed()));
        $this->assertContains($id, array_map(fn($a) => (int)$a->getId(), \Dvups_admin::trashed()));
        $this->assertSame(0, \Dvups_admin::where('this.login', '=', 'corbeille')->count());
    }

    public function testClientCannotWriteSystemDatesNorGuardedAttributes(): void
    {
        $front = new FrontController();
        $testproject = $front->hydrateWithJson(\Testproject::find($this->testproject), [
            'created_at' => '2000-01-01', 'deleted_at' => '2000-01-01', 'status' => 'x', 'x:status' => 'y', 'STATUS' => 'z',
            'user.id' => 999, 'region' => 'Nord',
        ]);
        $this->assertSame([], $front->error ?? []);
        $this->assertSame(['Nord', (int)\Auth::$user_id], [$testproject->getRegion(), (int)$testproject->user->getId()]);
        $this->assertNotContains($testproject->status, ['x', 'y', 'z']);
        $this->assertNotSame('2000-01-01', substr((string)$testproject->deleted_at, 0, 10));

        $well = $front->hydrateWithJson(new \Testtask(), ['testproject.id' => $this->testproject, 'category' => 'r', 'name' => 'P']);
        $this->assertNotSame('r', $well->getCategory());

        $user = $front->hydrateWithJson(\User::find(\Auth::$user_id), ['is_activated' => 1, 'api_key' => 'k', 'password' => 'p', 'x:resetpassword' => 'p', 'firstname' => 'F']);
        $this->assertSame(['F', null, null, null], [$user->firstname, $user->is_activated, $user->api_key, $user->password]);
    }

    public function testARowCannotBeGivenToAnotherAccount(): void
    {
        FrontController::setOwnerColumns(['testasset' => 'testproject.user_id'], false);
        $bob = (int)\Testproject::create(['user_id' => (int)\User::create(['username' => 'bob', 'firstname' => 'B']), 'field' => 'B']);
        $front = new FrontController();
        (new \ReflectionProperty(\dclass\devups\Controller\Controller::class, 'entityname'))->setValue(null, 'testasset');
        (new \ReflectionProperty(\dclass\devups\Controller\Controller::class, 'classMagic'))->setValue(null, '\Testasset');
        $write = new \ReflectionMethod(FrontController::class, 'persistOwned');

        $this->assertSame($this->id, $write->invoke($front, fn() => \Testasset::find($this->id)->__update(['capex' => 8]) ? $this->id : 0, 'testasset'));
        foreach ([[fn() => \Testasset::find($this->id)->__update(['testproject_id' => $bob]) ? $this->id : 0, false], [function () use ($bob) {
            return (int)\Testasset::create(['name' => 'Donnee', 'testproject_id' => $bob, 'ctms_meter' => 0]);
        }, true]] as [$change, $create])
            try {
                $write->invoke($front, $change, 'testasset', $create);
                $this->fail('refus attendu');
            } catch (\PHPUnit\Framework\AssertionFailedError $e) {
                throw $e;
            } catch (\Exception) {
                $this->assertSame(0, $this->countRows('testasset', 'testproject_id = ?', [$bob]));
            }
        http_response_code(200);
        $this->assertTrue(FrontController::servesGenericPath('testasset'));
        $this->assertFalse(FrontController::servesGenericPath('country'));
    }

    public function testSqlErrorsAreNeutralInProduction(): void
    {
        $this->assertStringNotContainsString('secret', DBALException::describe('secret', 'SELECT secret', ['secret'], true));
        $this->assertStringContainsString('SELECT 1', DBALException::describe('m', 'SELECT 1', [], false));
    }
}
