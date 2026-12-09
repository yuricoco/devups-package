<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * ETAPE 8.12 (v8.1) : QueryBuilder::withBatched() - API opt-in pour batcher
 * une relation dont le chargement necessite un callback (cas que
 * DBAL::preloadRelations()/with() skip volontairement, cf. TODO.md
 * "Point ouvert - batching des relations with() a callback", option 3).
 * $resolver recoit en un seul appel tous les ids distincts de la collection
 * et renvoie une map id => valeur ; aucune rupture pour with() existant.
 */
final class WithBatchedRelationTest extends DatabaseTestCase
{
    public function testWithBatchedIssuesOneResolverCallInsteadOfOnePerRow(): void
    {
        $roleId = \Dvups_role::create(['name' => 'etape812_batch_role_' . uniqid(), 'alias' => 'x']);

        $privilegeIds = [];
        for ($i = 0; $i < 4; $i++) {
            $actionId = \Dvups_action::create([
                'entity' => 'Configuration',
                'action' => "withbatched_$i",
                'label' => "WithBatched $i",
            ]);
            $privilegeIds[] = \Dvups_privilege::create([
                'dvups_role_id' => $roleId,
                'dvups_action_id' => $actionId,
            ]);
        }

        $resolverCalls = 0;
        $resolver = function (array $ids) use (&$resolverCalls) {
            $resolverCalls++;
            $byId = [];
            foreach (\Dvups_role::whereIn('this.id', $ids)->get() as $role)
                $byId[$role->getId()] = $role->name;
            return $byId;
        };

        $rows = \Dvups_privilege::whereIn('this.id', $privilegeIds)
            ->withBatched('dvups_role', $resolver)
            ->get();

        $this->assertSame(1, $resolverCalls, "le resolver doit etre appele une seule fois pour toute la collection");
        $this->assertCount(4, $rows);

        $expectedName = \Dvups_role::find($roleId)->name;
        foreach ($rows as $row) {
            $this->assertSame($expectedName, $row->dvups_role);
        }
    }

    public function testWithBatchedStillWorksOnASingleRowFallback(): void
    {
        $roleId = \Dvups_role::create(['name' => 'etape812_batch_single_' . uniqid(), 'alias' => 'x']);
        $actionId = \Dvups_action::create(['entity' => 'Configuration', 'action' => 'withbatched_single', 'label' => 'X']);
        $privilegeId = \Dvups_privilege::create(['dvups_role_id' => $roleId, 'dvups_action_id' => $actionId]);

        $resolver = fn(array $ids) => array_combine($ids, array_map(
            fn($id) => \Dvups_role::find($id)->name,
            $ids
        ));

        $row = \Dvups_privilege::whereId($privilegeId)
            ->withBatched('dvups_role', $resolver)
            ->first();

        $this->assertSame(\Dvups_role::find($roleId)->name, $row->dvups_role);
    }

    public function testWithBatchedDoesNotAffectPlainWith(): void
    {
        $roleId = \Dvups_role::create(['name' => 'etape812_no_regression_' . uniqid(), 'alias' => 'x']);
        $actionId = \Dvups_action::create(['entity' => 'Configuration', 'action' => 'no_regression', 'label' => 'X']);
        $privilegeId = \Dvups_privilege::create(['dvups_role_id' => $roleId, 'dvups_action_id' => $actionId]);

        $row = \Dvups_privilege::whereId($privilegeId)->with('dvups_role')->first();

        $this->assertSame($roleId, $row->dvups_role->getId());
    }
}
