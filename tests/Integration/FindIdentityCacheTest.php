<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * ETAPE 8.7 (v8.1) : DBAL::identityCacheGet()/Put()/invalidateIdentityCache(),
 * branche sur ModelTrait::find() - cache d'identite par cycle (requete HTTP/
 * script), pas une solution au N+1 "ids tous distincts" (point 1 de l'audit
 * hydratation, voir QueryCountWarningTest) mais au cas frequent ou
 * plusieurs lignes referencent le MEME id (ex. 50 commandes, 10 clients
 * distincts) et que le code applicatif les recharge une a une via find()
 * au lieu d'un _with() groupe.
 *
 * belongto() et l'astuce __get() "$this->_relation" (ModelTrait.php) ont
 * ete ecartes comme cible : les deux sont sans appelant/abandonnes
 * aujourd'hui (confirme par grep sur tout le depot) - find()/getInstance()
 * est le seul chemin "une ligne par id" reellement exerce.
 */
final class FindIdentityCacheTest extends DatabaseTestCase
{
    public function testASecondFindOnTheSameIdDoesNotQueryAgain(): void
    {
        $treeId = \Tree::create(['name' => 'etape87_identity_cache_find']);

        \DBAL::resetQueryCount();

        \Tree::find($treeId);
        $countAfterFirst = \DBAL::queryCount();
        $this->assertGreaterThan(0, $countAfterFirst, "le premier find() doit requeter");

        \Tree::find($treeId);
        $this->assertSame($countAfterFirst, \DBAL::queryCount(), "le second find() sur le MEME id ne doit pas requeter a nouveau");
    }

    public function testEachFindReturnsAnIndependentInstanceNeverASharedReference(): void
    {
        $treeId = \Tree::create(['name' => 'etape87_identity_cache_clone']);

        $tree1 = \Tree::find($treeId);
        $tree2 = \Tree::find($treeId);

        $this->assertNotSame($tree1, $tree2, "chaque find() doit renvoyer sa propre instance, jamais la meme reference partagee");

        $tree1->name = 'mutated locally';
        $this->assertNotSame($tree1->name, $tree2->name);
    }

    public function testUpdatingTheRowInvalidatesTheCacheForLaterFinds(): void
    {
        $treeId = \Tree::create(['name' => 'etape87_identity_cache_stale']);

        \Tree::find($treeId); // mise en cache

        \Tree::find($treeId)->__update(['name' => 'etape87_identity_cache_updated']);

        $fresh = \Tree::find($treeId); // doit relire la base, pas le cache perime
        $this->assertSame('etape87_identity_cache_updated', $fresh->name);
    }

    public function testACustomQueryBuilderBypassesTheCache(): void
    {
        $treeId = \Tree::create(['name' => 'etape87_identity_cache_custom_qb']);

        \Tree::find($treeId); // mise en cache via le chemin simple

        \DBAL::resetQueryCount();
        $qb = new \QueryBuilder(new \Tree());
        \Tree::find($treeId, null, $qb);

        $this->assertGreaterThan(0, \DBAL::queryCount(), "un \$qb fourni par l'appelant doit toujours requeter, jamais passer par le cache");
    }
}
