<?php

namespace Devups\Tests\Integration\ResponseMapper;

use dclass\devups\Controller\FrontController;
use Devups\Tests\Support\DatabaseTestCase;
use Devups\Tests\Support\UsesOwnedEntities;
use Doctrine\ORM\Mapping as ORM;

/** Entite d'essai posee sur la table `testasset` : jsonSerialize() de devups, sans surcharge. */
#[ORM\Entity]
#[ORM\Table(name: 'testasset')]
class Testasset extends \Model implements \JsonSerializable
{
    public static $responseMapper = [];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    protected $id;

    #[ORM\Column(name: 'name', type: 'string', length: 150)]
    protected $name;

    #[ORM\Column(name: 'code', type: 'string', length: 30, nullable: true)]
    protected $code;

    #[ORM\Column(name: 'oil_capacity', type: 'float', nullable: true)]
    protected $oil_capacity;

    #[ORM\Column(name: 'ctms_meter', type: 'boolean')]
    protected $ctms_meter = 0;

    #[ORM\ManyToOne(targetEntity: '\Testproject')]
    #[ORM\JoinColumn(nullable: false)]
    public $testproject;

    #[ORM\ManyToOne(targetEntity: '\Testplace')]
    public $testplace;

    public function __construct()
    {
        $this->testproject = new \Testproject();
        $this->testplace = new \Testplace();
    }

    public function getId()
    {
        return $this->id;
    }

    public function valOil_capacity()
    {
        return $this->oil_capacity === null ? null : $this->oil_capacity * 2;
    }

    public function valSiblings()
    {
        return [$this, $this];
    }
}

/** La reponse garde les elements propres a l'entite, a cote du mapping. */
class TestassetWithOwnJson extends Testasset
{
    public static $responseMapper = ['name'];

    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return ['kind' => 'testasset', ...$this->dvserialised];
    }
}

/** $responseMapper : la reponse decrite, construite dans dvserialised. */
final class ResponseMapperTest extends DatabaseTestCase
{
    use UsesOwnedEntities;

    private int $testproject;
    private int $field;
    private string $sqlMode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sqlMode = \Model::pdo()->query('SELECT @@sql_mode')->fetchColumn();
        \Model::pdo()->exec("SET SESSION sql_mode = ''");
        $user = (int)\User::create(['username' => 'essai-json', 'firstname' => 'E']);
        $this->testproject = (int)\Testproject::create(['user_id' => $user, 'field' => 'Contrat']);
        $this->field = (int)\Testplace::create(['name' => 'Champ']);
        Testasset::$responseMapper = [];
    }

    protected function tearDown(): void
    {
        Testasset::$responseMapper = [];
        \Model::pdo()->exec('SET SESSION sql_mode = ' . \Model::pdo()->quote($this->sqlMode));
        parent::tearDown();
    }

    private function testasset(array $data = []): int
    {
        return (int)\Testasset::create($data + ['name' => 'F', 'testproject_id' => $this->testproject, 'ctms_meter' => 0]);
    }

    private function json($value): array
    {
        return json_decode(json_encode($value), true);
    }

    private function read(int $id, ?callable $with = null): array
    {
        $qb = (new \QueryBuilder(new Testasset()))->where('this.id', '=', $id);
        if ($with)
            $with($qb);
        return $this->json($qb->get()[0]);
    }

    public function testWithoutMapperNothingChanges(): void
    {
        $json = $this->read($this->testasset(['oil_capacity' => 5]));

        $this->assertSame('F', $json['name']);
        $this->assertEquals(5, $json['oil_capacity'], 'val<Attribut>() ne sert que le mapping');
        $this->assertArrayNotHasKey('code', $json);
    }

    public function testOnlyTheMappedKeysInTheirOrderEvenWhenNull(): void
    {
        Testasset::$responseMapper = ['code', 'id', 'ctms_meter', 'unknown'];
        $id = $this->testasset();

        $json = $this->read($id);
        $this->assertSame(['code', 'id', 'ctms_meter', 'unknown'], array_keys($json));
        $this->assertNull($json['code']);
        $this->assertEquals([$id, 0], [$json['id'], $json['ctms_meter']], 'zero reste zero');
    }

    public function testValMethodGivesTheCustomValue(): void
    {
        Testasset::$responseMapper = ['oil_capacity'];
        $this->assertEquals(['oil_capacity' => 10], $this->read($this->testasset(['oil_capacity' => 5])));
        $this->assertSame(['oil_capacity' => null], $this->read($this->testasset()));
    }

    public function testRelations(): void
    {
        Testasset::$responseMapper = ['testproject_id', 'testproject' => ['id', 'field'], 'testplace_id', 'testplace' => ['name']];
        $with = fn($qb) => $qb->with('testproject', ['field'])->with('testplace', ['name']);

        $this->assertEquals([
            'testproject_id' => $this->testproject, 'testproject' => ['id' => $this->testproject, 'field' => 'Contrat'],
            'testplace_id' => $this->field, 'testplace' => ['name' => 'Champ'],
        ], $this->read($this->testasset(['testplace_id' => $this->field]), $with));

        $empty = $this->read($this->testasset(), $with);
        $this->assertSame([null, null], [$empty['testplace_id'], $empty['testplace']]);
    }

    public function testRelationForgottenInTheQueryKeepsItsIdAndIsReported(): void
    {
        Testasset::$responseMapper = ['testproject' => ['id', 'field']];
        (new \ReflectionProperty(\DBAL::class, 'unloadedRelations'))->setValue(null, []);

        $this->assertEquals(['testproject' => ['id' => $this->testproject, 'field' => null]], $this->read($this->testasset()));
        $this->assertArrayHasKey(Testasset::class . '.testproject',
            (new \ReflectionProperty(\DBAL::class, 'unloadedRelations'))->getValue());
    }

    public function testWholeRelationLoadedByWith(): void
    {
        Testasset::$responseMapper = ['testplace' => ['id', 'name']];
        $json = $this->read($this->testasset(['testplace_id' => $this->field]), fn($qb) => $qb->with('testplace'));
        $this->assertEquals(['testplace' => ['id' => $this->field, 'name' => 'Champ']], $json);
    }

    public function testSqlColumnAndListOfEntities(): void
    {
        Testasset::$responseMapper = ['nb', 'siblings' => ['name']];
        $json = $this->read($this->testasset(), fn($qb) => $qb->addColumn('SELECT 7', 'nb'));
        $this->assertEquals(['nb' => 7, 'siblings' => [['name' => 'F'], ['name' => 'F']]], $json);
    }

    public function testOneRowAndListGiveTheSameShape(): void
    {
        Testasset::$responseMapper = ['id', 'code'];
        $id = $this->testasset();
        $one = $this->json((new \QueryBuilder(new Testasset()))->where('this.id', '=', $id)->first());
        $this->assertSame($this->read($id), $one);
    }

    public function testListDoesNotCostOneQueryPerRow(): void
    {
        Testasset::$responseMapper = ['id', 'testproject' => ['id', 'field'], 'testplace' => ['name']];
        $count = function () {
            \DBAL::resetIdentityCache();
            \DBAL::resetQueryCount();
            $this->json((new \QueryBuilder(new Testasset()))->with('testproject', ['field'])->with('testplace', ['name'])->get());
            return \DBAL::queryCount();
        };
        $this->testasset(['testplace_id' => $this->field]);
        $few = $count();
        for ($i = 0; $i < 10; $i++)
            $this->testasset(['testplace_id' => $this->field]);
        $this->assertSame($few, $count());
    }

    public function testMapperFollowsReceivedValues(): void
    {
        Testasset::$responseMapper = ['name', 'code', 'testplace_id'];
        $testasset = (new \QueryBuilder(new Testasset()))->where('this.id', '=', $this->testasset(['testplace_id' => $this->field]))->first();
        $testasset = (new FrontController())->hydrateWithJson($testasset, ['code' => 'X1', 'oil_capacity' => 3, 'testplace.id' => null]);

        $this->assertSame(['name' => 'F', 'code' => 'X1', 'testplace_id' => null], $this->json($testasset));
    }

    public function testEntityCanAddItsOwnElements(): void
    {
        $entity = new TestassetWithOwnJson();
        $entity->name = 'G';
        $entity->applyResponseMapper();
        $this->assertSame(['kind' => 'testasset', 'name' => 'G'], $this->json($entity));
    }

    public function testMapperBelongsToOneEntity(): void
    {
        $this->assertFalse(property_exists(\Model::class, 'responseMapper'),
            'declare dans Model, il serait partage par toutes les entites');
    }
}
