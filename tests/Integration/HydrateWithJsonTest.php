<?php

namespace Devups\Tests\Integration;

use dclass\devups\Controller\FrontController;
use Devups\Tests\Support\DatabaseTestCase;
use Doctrine\ORM\Mapping as ORM;

/** Entite fictive : une relation facultative, une obligatoire, un setter qui lit la relation. */
#[ORM\Entity]
#[ORM\Table(name: 'hydrate_probe')]
class HydrateProbe extends \Model
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    protected $id;

    #[ORM\Column(name: 'code', type: 'string', length: 30)]
    protected $code;

    #[ORM\ManyToOne(targetEntity: '\Country')]
    public $country;

    #[ORM\ManyToOne(targetEntity: '\User')]
    #[ORM\JoinColumn(nullable: false)]
    public $user;

    public $countrySeenBySetter;

    public function __construct()
    {
        $this->country = new \Country();
        $this->user = new \User();
    }

    public function getId()
    {
        return $this->id;
    }

    public function setCode($code)
    {
        $this->countrySeenBySetter = $this->country->getId();
        if ($code === '')
            return 'code requis';
        $this->code = $code;
        return null;
    }
}

/** Contrat de Controller::hydrateWithJson() : relations, ordre des cles, erreurs. */
final class HydrateWithJsonTest extends DatabaseTestCase
{
    private function controller(): FrontController
    {
        return new class extends FrontController {
            public function errors(): array
            {
                return $this->error;
            }
        };
    }

    public static function emptyValues(): array
    {
        return ['null' => [null], 'chaine vide' => ['']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('emptyValues')]
    public function testEmptyValueDetachesAnOptionalRelation($empty): void
    {
        $country = (int)\Country::create(['name' => 'Testland', 'iso' => 'ZZ', 'iso3' => 'ZZZ', 'numcode' => '0', 'phonecode' => 0, 'status' => 1]);
        $id = (int)\User::create(['username' => 'phpunit-rel', 'firstname' => 'Rel', 'country_id' => $country]);
        $stored = fn() => \Model::pdo()->query("SELECT country_id FROM user WHERE id = $id")->fetchColumn();
        $this->assertSame($country, (int)$stored());

        $user = $this->controller()->hydrateWithJson(\User::find($id), ['country.id' => $empty]);
        $user->__update();

        $this->assertNull($stored());
        $this->assertNull($user->country->getId(), 'la relation reste un objet, vide');
    }

    public function testAbsentKeyLeavesTheRelationUnchanged(): void
    {
        $probe = new HydrateProbe();
        $probe->country->setId(7);

        $this->controller()->hydrateWithJson($probe, ['code' => 'A']);

        $this->assertSame(7, $probe->country->getId());
    }

    public function testRequiredRelationIsNotDetached(): void
    {
        $probe = new HydrateProbe();
        $probe->user->setId(7);

        $this->controller()->hydrateWithJson($probe, ['user.id' => null]);

        $this->assertSame(7, $probe->user->getId());
    }

    public function testRelationsAreSetBeforeFieldsWhateverTheKeyOrder(): void
    {
        $probe = $this->controller()->hydrateWithJson(new HydrateProbe(), ['code' => 'A', 'country.id' => 7]);

        $this->assertSame(7, $probe->countrySeenBySetter);
    }

    public function testErrorsOfAPreviousCallAreForgotten(): void
    {
        $controller = $this->controller();

        $controller->hydrateWithJson(new HydrateProbe(), ['code' => '']);
        $this->assertSame(['code' => 'code requis'], $controller->errors());

        $controller->hydrateWithJson(new HydrateProbe(), ['code' => 'OK']);
        $this->assertSame([], $controller->errors());
    }
}
