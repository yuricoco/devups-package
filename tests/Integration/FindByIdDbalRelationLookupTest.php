<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * ETAPE 8.2 (v8.1) : DBAL::findByIdDbal() construisait son WHERE a partir de
 * objectVar[0] en supposant que c'etait toujours la colonne "id" - faux pour
 * toute entite avec >= 1 relation ManyToOne/OneToOne, puisque
 * ModelTrait::entityKey() liste les associations ("<relation>_id") AVANT les
 * colonnes simples. findByIdDbal() filtrait donc sur la mauvaise colonne et
 * ne trouvait jamais la ligne demandee (Model::__show($recursif=true) sur un
 * objet pas encore charge retournait un objet quasi vide, silencieusement).
 * Corrige pour filtrer sur `id` explicitement.
 *
 * Ce test couvre aussi, par construction, l'absence de recursion : orm() ne
 * refait plus un second findByIdDbal() sur la relation trouvee (ancien
 * chantier 3, retire car aucun point d'entree prod n'atteignait jamais ce
 * second niveau) - il se contente de positionner l'id de la relation.
 */
final class FindByIdDbalRelationLookupTest extends DatabaseTestCase
{
    public function testShowRecursifFindsTheRequestedRowOnAnEntityWithAManyToOneRelation(): void
    {
        // arbres de remplissage : garantit treeId != itemId ci-dessous, pour
        // que le test detecte vraiment un WHERE filtrant sur la mauvaise
        // colonne (tree_id au lieu de id) plutot que de passer par coincidence
        // si les deux tables demarraient toutes les deux a l'auto-increment 1.
        \Tree::create(['name' => 'etape82_findbyid_pad1']);
        \Tree::create(['name' => 'etape82_findbyid_pad2']);
        $treeId = \Tree::create(['name' => 'etape82_findbyid_tree']);
        $itemId = \Tree_item::create(['tree_id' => $treeId, 'slug' => 'etape82-findbyid-item']);

        $this->assertNotSame($treeId, $itemId, "pre-condition du test : treeId et itemId doivent differer");

        // deuxieme item non lie, pour s'assurer qu'on ne retrouve pas juste
        // "un" tree_item par hasard mais bien CELUI demande par id.
        \Tree_item::create(['tree_id' => $treeId, 'slug' => 'etape82-findbyid-other']);

        $item = new \Tree_item($itemId);
        $fresh = $item->__show(true);

        $this->assertSame($itemId, $fresh->getId(), "findByIdDbal() doit retrouver la ligne demandee par id, pas une autre");
        $this->assertSame('etape82-findbyid-item', $fresh->slug);
        $this->assertNotNull($fresh->tree, "la relation ManyToOne doit rester accessible (id positionne, hydratation a la demande)");
        $this->assertSame($treeId, $fresh->tree->getId());
    }
}
