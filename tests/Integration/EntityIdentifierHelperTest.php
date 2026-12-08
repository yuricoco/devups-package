<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * ETAPE 8.6 (v8.1) : ModelTrait::getIdentifyKey()/entityIdentifier() - le
 * helper partage qui remplace le ".id" code en dur par une lecture directe
 * de $metadata->identifier (Doctrine). Couvre ici le cas cle simple (seul
 * cas existant dans le projet actuellement, voir aussi
 * FindByIdDbalRelationLookupTest pour l'absence de relation imbriquee dans
 * la cle) - le cas composite viendra avec une fixture dediee au chantier
 * qui l'introduit.
 */
final class EntityIdentifierHelperTest extends DatabaseTestCase
{
    public function testGetIdentifyKeyReturnsIdForASimplePrimaryKey(): void
    {
        $this->assertSame(['id' => 'id'], \Tree::getIdentifyKey());
    }

    public function testEntityIdentifierReturnsTheCurrentIdValue(): void
    {
        $treeId = \Tree::create(['name' => 'etape86_entity_identifier']);
        $tree = \Tree::find($treeId);

        $this->assertSame(['id' => $treeId], $tree->entityIdentifier());
    }

    public function testEntityIdentifierIgnoresARelationThatIsNotPartOfThePrimaryKey(): void
    {
        $treeId = \Tree::create(['name' => 'etape86_entity_identifier_rel']);
        $itemId = \Tree_item::create(['tree_id' => $treeId, 'slug' => 'etape86-item']);
        $item = \Tree_item::find($itemId);

        // Tree_item a une relation ManyToOne vers Tree, qui ne fait pas
        // partie de sa cle primaire - seul "id" doit apparaitre.
        $this->assertSame(['id' => $itemId], $item->entityIdentifier());
    }
}
