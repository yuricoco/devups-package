<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * ETAPE 8.10 (v8.1) : DBAL::preloadRelations() (point 4 audit hydratation) -
 * ->with('relation') sur une collection batch desormais la relation en UNE
 * requete whereIn() plutot qu'une requete par ligne (dbrow()). Couvre le cas
 * courant (colonnes par defaut, convention "<entity>_id"), pas les relations
 * avec callback (volontairement laissees par ligne, cf. DBAL.php).
 */
final class WithRelationBatchingTest extends DatabaseTestCase
{
    public function testWithOnACollectionIssuesOneBatchedQueryInsteadOfOnePerRow(): void
    {
        $roleId = \Dvups_role::create(['name' => 'etape810_batch_role_' . uniqid(), 'alias' => 'x']);

        $privilegeIds = [];
        for ($i = 0; $i < 4; $i++) {
            $actionId = \Dvups_action::create([
                'entity' => 'Configuration',
                'action' => "batch_$i",
                'label' => "Batch $i",
            ]);
            $privilegeIds[] = \Dvups_privilege::create([
                'dvups_role_id' => $roleId,
                'dvups_action_id' => $actionId,
            ]);
        }

        \DBAL::resetQueryCount();

        $rows = \Dvups_privilege::whereIn('this.id', $privilegeIds)
            ->with('dvups_role')
            ->get();

        // 1 requete pour la liste + 1 requete whereIn() batchee pour
        // dvups_role (partagee par les 4 lignes) = 2, jamais 1 + 4.
        $this->assertSame(2, \DBAL::queryCount());

        $this->assertCount(4, $rows);
        foreach ($rows as $row) {
            $this->assertSame($roleId, $row->dvups_role->getId());
        }
    }

    public function testEachRowGetsItsOwnClonedInstanceNotASharedReference(): void
    {
        $roleId = \Dvups_role::create(['name' => 'etape810_batch_clone_' . uniqid(), 'alias' => 'x']);
        $actionId1 = \Dvups_action::create(['entity' => 'Configuration', 'action' => 'clone_a', 'label' => 'A']);
        $actionId2 = \Dvups_action::create(['entity' => 'Configuration', 'action' => 'clone_b', 'label' => 'B']);

        $privilegeId1 = \Dvups_privilege::create(['dvups_role_id' => $roleId, 'dvups_action_id' => $actionId1]);
        $privilegeId2 = \Dvups_privilege::create(['dvups_role_id' => $roleId, 'dvups_action_id' => $actionId2]);

        $rows = \Dvups_privilege::whereIn('this.id', [$privilegeId1, $privilegeId2])
            ->with('dvups_role')
            ->get();

        $this->assertNotSame($rows[0]->dvups_role, $rows[1]->dvups_role);
    }
}
