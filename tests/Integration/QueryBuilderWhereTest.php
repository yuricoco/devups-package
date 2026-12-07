<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * where('col', <valeur fausse>) : la forme a deux arguments doit comparer a
 * la valeur, y compris 0, '' ou NULL (regression : `if ($operator)` faisait
 * sauter le predicat et inversait le filtre).
 */
final class QueryBuilderWhereTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([['PHPUnit Zero', 'zz', 0], ['PHPUnit One', 'zo', 1]] as [$name, $iso, $active]) {
            \Dvups_lang::create([
                'name' => $name, 'iso_code' => $iso, 'active' => $active, 'main' => 0,
                'language_code' => $iso, 'locale' => $iso,
                'date_format_lite' => 'd/m/Y', 'date_format_full' => 'd/m/Y H:i:s',
            ]);
        }
    }

    public function testTwoArgumentFormWithZero(): void
    {
        $rows = \Dvups_lang::where('this.active', 0)->where('this.name', 'like', 'PHPUnit%')->get();
        $this->assertCount(1, $rows);
        $this->assertSame('zz', $rows[0]->iso_code);
    }

    public function testThreeArgumentFormWithZero(): void
    {
        $rows = \Dvups_lang::where('this.active', '=', 0)->where('this.name', 'like', 'PHPUnit%')->get();
        $this->assertCount(1, $rows);
        $this->assertSame('zz', $rows[0]->iso_code);
    }

    public function testArrayForm(): void
    {
        $rows = \Dvups_lang::where(['this.iso_code' => 'zo'])->get();
        $this->assertCount(1, $rows);
        $this->assertSame('PHPUnit One', $rows[0]->name);
    }

    public function testWhereIn(): void
    {
        $this->assertSame(2, (int)\Dvups_lang::select()->whereIn('this.iso_code', ['zz', 'zo'])->count());
    }

    public function testValuesAreBoundNotInterpolated(): void
    {
        // une valeur contenant une apostrophe ne doit ni casser ni injecter la requete
        $this->assertSame(0, (int)\Dvups_lang::where('this.name', "x' OR '1'='1")->count());
    }

    /**
     * ETAPE B.1 (v7.1) : whereIn() liait deja ses valeurs via
     * qb_sanitize() (guillemets simples, SANS echappement) - une valeur
     * avec une apostrophe cassait la requete ou pouvait injecter.
     * Desormais liee en parametre.
     */
    public function testWhereInWithAnApostropheDoesNotErrorOrOvermatch(): void
    {
        $this->assertSame(1, (int)\Dvups_lang::select()->whereIn('this.name', ["x' OR '1'='1", 'PHPUnit Zero'])->count());
    }

    /**
     * ETAPE B.1 (v7.1) : la forme chaine brute de whereIn() est
     * depreciee - elle n'accepte plus qu'une liste d'entiers.
     */
    public function testWhereInRawStringFormOnlyAcceptsIntegers(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        \Dvups_lang::select()->whereIn('this.id', "1,2' OR '1'='1")->count();
    }

    public function testWhereInRawStringFormWithIntegersStillWorks(): void
    {
        $ids = \Dvups_lang::select()->whereIn('this.name', ['PHPUnit Zero', 'PHPUnit One'])->get();
        $csv = implode(',', array_map(fn($r) => $r->getId(), $ids));

        $this->assertSame(2, (int)\Dvups_lang::select()->whereIn('this.id', $csv)->count());
    }

    /**
     * ETAPE B.2 (v7.1) : whereBetween()/between() interpolaient leurs
     * bornes entre guillemets simples sans echappement.
     */
    public function testWhereBetweenWithAnApostropheInTheBoundsDoesNotError(): void
    {
        $this->assertSame(0, (int)\Dvups_lang::select()->whereBetween('this.name', ["x'", "y'"])->count());
    }

    /**
     * ETAPE 8.1 : whereDay()/whereMonth()/whereYear()/whereDate()/whereHour()
     * interpolaient $value directement dans le SQL (sans guillemets pour les
     * trois premieres, entre guillemets simples SANS echappement pour les
     * deux dernieres) - oubliees lors de la campagne de durcissement ETAPE
     * B/C (v7.1) qui avait repris where()/whereIn()/whereLike()/between().
     * Desormais liees en parametre comme le reste du fichier. "this.name"
     * n'est pas une colonne date : DATE_FORMAT() y retourne NULL (aucune
     * ligne ne correspond, jamais d'erreur SQL) - suffisant pour verifier
     * qu'une valeur contenant une apostrophe/tentative d'injection ne casse
     * ni ne contourne la requete.
     */
    public function testWhereDayWithAnInjectionAttemptDoesNotErrorOrOvermatch(): void
    {
        $this->assertSame(0, (int)\Dvups_lang::select()->whereDay('this.name', "1' OR '1'='1")->count());
    }

    public function testWhereMonthWithAnInjectionAttemptDoesNotErrorOrOvermatch(): void
    {
        $this->assertSame(0, (int)\Dvups_lang::select()->whereMonth('this.name', "1' OR '1'='1")->count());
    }

    public function testWhereYearWithAnInjectionAttemptDoesNotErrorOrOvermatch(): void
    {
        $this->assertSame(0, (int)\Dvups_lang::select()->whereYear('this.name', "1' OR '1'='1")->count());
    }

    public function testWhereDateWithAnInjectionAttemptDoesNotErrorOrOvermatch(): void
    {
        $this->assertSame(0, (int)\Dvups_lang::select()->whereDate('this.name', "2026-01-01' OR '1'='1")->count());
    }

    public function testWhereHourWithAnInjectionAttemptDoesNotErrorOrOvermatch(): void
    {
        $this->assertSame(0, (int)\Dvups_lang::select()->whereHour('this.name', "1' OR '1'='1")->count());
    }

    /**
     * ETAPE 8.1 : branche "like" bypass de where() interpolait $value entre
     * guillemets simples sans echappement : `LIKE '%" . $value . "%'`.
     * Cette branche n'est atteinte QUE par un operateur en MAJUSCULE/casse
     * mixte ("LIKE", pas "like") - "like" en minuscule est deja present
     * dans $this->operators et passe par la branche parametree normale
     * (testWhereOperatorLikeStillMatchesANormalSubstring ci-dessous).
     * Desormais liee en parametre comme whereLike().
     */
    public function testWhereOperatorUppercaseLikeWithAnInjectionAttemptDoesNotErrorOrOvermatch(): void
    {
        $this->assertSame(0, (int)\Dvups_lang::where('this.name', 'LIKE', "x' OR '1'='1")->count());
    }

    public function testWhereOperatorUppercaseLikeStillMatchesANormalSubstring(): void
    {
        $this->assertSame(1, (int)\Dvups_lang::where('this.name', 'LIKE', 'Zero')->count());
    }

    /**
     * "like" en minuscule (branche in_array($this->operators), deja
     * parametree avant ce correctif) ne rajoute PAS les "%" lui-meme,
     * contrairement a la branche bypass "LIKE" ci-dessus et a
     * whereLike() - au contraire de son nom, c'est une comparaison exacte
     * sauf si l'appelant fournit lui-meme les jokers dans $value.
     */
    public function testWhereOperatorLowercaseLikeStillMatchesWithExplicitWildcards(): void
    {
        $this->assertSame(1, (int)\Dvups_lang::where('this.name', 'like', '%Zero%')->count());
    }
}
