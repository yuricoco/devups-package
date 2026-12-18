<?php

namespace Devups\Tests\Integration;

use dclass\devups\Controller\FrontController;
use Doctrine\ORM\Mapping as ORM;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Controle active ; setter metier sur une colonne deja controlee ; regle entre deux champs. */
#[ORM\Entity]
#[ORM\Table(name: 'validation_probe')]
class ValidationProbe extends \Model
{
    public $dvvalidate = true;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    protected $id;

    #[ORM\Column(name: 'code', type: 'string', length: 5)]
    protected $code;

    #[ORM\Column(name: 'remark', type: 'text', nullable: true)]
    protected $remark;

    #[ORM\Column(name: 'rank', type: 'integer', nullable: true)]
    protected $rank;

    #[ORM\Column(name: 'area', type: 'float', nullable: true)]
    protected $area;

    #[ORM\Column(name: 'depth', type: 'float', nullable: true)]
    protected $depth;

    #[ORM\Column(name: 'active', type: 'boolean')]
    protected $active = 0;

    #[ORM\Column(name: 'started', type: 'date', nullable: true)]
    protected $started;

    #[ORM\Column(name: 'seen', type: 'datetime', nullable: true)]
    protected $seen;

    #[ORM\ManyToOne(targetEntity: '\User')]
    #[ORM\JoinColumn(nullable: false)]
    public $user;

    public function __construct()
    {
        $this->user = new \User();
    }

    public function getId()
    {
        return $this->id;
    }

    public function setDepth($depth)
    {
        if ($depth < 0)
            return 'profondeur negative';
        $this->depth = $depth;
        return null;
    }

    public function validate(): array
    {
        $errors = [];
        if (!$this->code)
            $errors['code'] = 'code requis';
        if ($this->area !== null && $this->depth !== null && $this->depth > $this->area)
            $errors['depth'] = 'trop profond';
        return $errors;
    }
}

/** $dvvalidate (controle d'apres #[ORM\Column]) et validate() : JSON et formulaire. */
final class EntityValidationTest extends TestCase
{
    /** @return array{0: object, 1: array} entite remplie et erreurs */
    private function fill(string $by, object $entity, array $data): array
    {
        $controller = new class extends FrontController {
            public function fill(string $by, object $entity, array $data): array
            {
                return [$this->$by($entity, $data), $this->error];
            }
        };
        return $controller->fill($by, $entity, $data);
    }

    private static function both(array $cases): array
    {
        $out = [];
        foreach (['json' => 'hydrateWithJson', 'formulaire' => 'form_fillingentity'] as $label => $by)
            foreach ($cases as $name => $case)
                $out["$label, $name"] = [$by, ...$case];
        return $out;
    }

    public static function rejected(): array
    {
        return self::both([
            'texte trop long' => ['code', 'ABCDEF'],
            'texte obligatoire vide' => ['code', '   '],
            'tableau' => ['code', ['A']],
            'nombre invalide' => ['area', 'abc'],
            'nombre infini' => ['area', '1e999'],
            'entier a virgule' => ['rank', '3.5'],
            'entier hors limite' => ['rank', '3000000000'],
            'booleen invalide' => ['active', 'peut-etre'],
            'date impossible' => ['started', '2026-02-31'],
            'date illisible' => ['started', 'hier'],
            'heure impossible' => ['seen', '2026-02-03 25:00'],
        ]);
    }

    #[DataProvider('rejected')]
    public function testInvalidValueIsReportedAndNotAssigned(string $by, string $column, $value): void
    {
        $probe = new ValidationProbe();
        $before = $probe->$column;

        [$probe, $errors] = $this->fill($by, $probe, ['code' => 'A', $column => $value]);

        $this->assertSame([$column], array_keys($errors));
        $this->assertSame($column === 'code' ? null : $before, $probe->$column);
    }

    public static function accepted(): array
    {
        return self::both([
            'texte, espaces retires' => ['code', ' AB ', 'AB'],
            'longueur en caracteres' => ['code', 'éàùçê', 'éàùçê'],
            'nombre en texte' => ['area', '12.5', 12.5],
            'nombre vide' => ['area', '', null],
            'entier en texte' => ['rank', '7', 7],
            'zero' => ['rank', 0, 0],
            'booleen' => ['active', true, 1],
            'case cochee' => ['active', 'on', 1],
            'booleen vide' => ['active', '', 0],
            'date' => ['started', '2026-02-28', '2026-02-28'],
            'date avec heure' => ['started', '2026-02-28T10:30:00', '2026-02-28'],
            'date vide' => ['started', '', null],
            'date et heure' => ['seen', '2026-02-28T10:30', '2026-02-28 10:30:00'],
            'texte long libre' => ['remark', str_repeat('x', 300), str_repeat('x', 300)],
        ]);
    }

    #[DataProvider('accepted')]
    public function testValidValueIsNormalised(string $by, string $column, $value, $expected): void
    {
        [$probe, $errors] = $this->fill($by, new ValidationProbe(), ['code' => 'A', $column => $value]);

        $this->assertSame([], $errors);
        $this->assertSame($expected, $probe->$column);
    }

    public function testSetterRunsAfterTheColumnCheckWithTheNormalisedValue(): void
    {
        [$probe, $errors] = $this->fill('hydrateWithJson', new ValidationProbe(), ['code' => 'A', 'depth' => '10']);
        $this->assertSame([[], 10.0], [$errors, $probe->depth]);

        [, $errors] = $this->fill('hydrateWithJson', new ValidationProbe(), ['code' => 'A', 'depth' => -1]);
        $this->assertSame(['depth' => 'profondeur negative'], $errors);
    }

    public function testValidateSeesTheWholeEntity(): void
    {
        foreach (['hydrateWithJson', 'form_fillingentity'] as $by) {
            [, $errors] = $this->fill($by, new ValidationProbe(), ['depth' => 20, 'area' => 10]);
            $this->assertSame(['code' => 'code requis', 'depth' => 'trop profond'], $errors, $by);
        }
    }

    public function testColumnErrorIsNotReplacedByValidate(): void
    {
        [, $errors] = $this->fill('hydrateWithJson', new ValidationProbe(), ['code' => 'ABCDEF']);

        $this->assertNotSame('code requis', $errors['code']);
    }

    public function testRelationThatCannotBeUsedIsReported(): void
    {
        foreach ([null, 'abc'] as $value) {
            [, $errors] = $this->fill('hydrateWithJson', new ValidationProbe(), ['code' => 'A', 'user.id' => $value]);
            $this->assertSame(['user.id'], array_keys($errors));
        }
    }

    public function testNothingChangesForAnEntityThatDidNotAskForIt(): void
    {
        $this->assertFalse((new \User())->dvvalidate, 'desactive par defaut');
        $off = new ValidationProbe();
        $off->dvvalidate = false;

        [$probe, $errors] = $this->fill('hydrateWithJson', $off,
            ['code' => 'ABCDEFGH', 'area' => 'abc', 'started' => '2026-02-31', 'user.id' => 'abc']);

        $this->assertSame([], $errors);
        $this->assertSame(['ABCDEFGH', 'abc', '2026-02-31'], [$probe->code, $probe->area, $probe->started]);
    }

    public function testFlagIsNotSerialised(): void
    {
        $this->assertArrayNotHasKey('dvvalidate', (new ValidationProbe())->serialise());
    }
}
