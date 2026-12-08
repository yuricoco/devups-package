<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * ETAPE 8.5 (v8.1) : DBAL::queryCount() + Log::reportSuspiciousQueryCount()
 * - detecteur de N+1 (relations chargees en boucle sans _with()). Aucune
 * requete n'est jamais bloquee : seul un signal dvups_log apparait quand un
 * cycle depasse QUERY_COUNT_WARNING_THRESHOLD requetes SQL.
 */
final class QueryCountWarningTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \DBAL::resetQueryCount();
    }

    public function testStaysSilentUnderTheThreshold(): void
    {
        \Tree::create(['name' => 'etape85_query_count_under']);

        $this->assertLessThanOrEqual((int)QUERY_COUNT_WARNING_THRESHOLD, \DBAL::queryCount());

        \Log::reportSuspiciousQueryCount();

        $row = \Dvups_log::where('this.message', 'like', '%requetes SQL%')->firstOrNull();
        $this->assertNull($row, "sous le seuil, aucun avertissement ne doit etre journalise");
    }

    public function testWarnsOnceTheThresholdIsCrossed(): void
    {
        $treeId = \Tree::create(['name' => 'etape85_query_count_over']);

        // isole le comptage de la creation ci-dessus : seule la boucle
        // ci-dessous doit faire franchir le seuil, pour un test precis.
        \DBAL::resetQueryCount();

        // simule le N+1 : (seuil + 1) requetes individuelles plutot qu'un
        // seul chargement groupe (_with()/batching).
        $threshold = (int)QUERY_COUNT_WARNING_THRESHOLD;
        for ($i = 0; $i <= $threshold; $i++) {
            \Tree::find($treeId);
        }

        $this->assertGreaterThan($threshold, \DBAL::queryCount());

        \Log::reportSuspiciousQueryCount();

        $row = \Dvups_log::where('this.message', 'like', '%requetes SQL%')
            ->andwhere('this.message', 'like', '%N+1%')
            ->firstOrNull();
        $this->assertNotNull($row, "au-dela du seuil, un avertissement doit etre journalise");
        $this->assertSame('warning', $row->level);
    }
}
