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
        $threshold = (int)QUERY_COUNT_WARNING_THRESHOLD;

        // simule le N+1 : (seuil + 1) lignes DISTINCTES chargees une a une
        // (ex. relations differentes par ligne) plutot qu'un seul
        // chargement groupe (_with()/batching). Des ids distincts, pas le
        // meme id repete : depuis ETAPE 8.7 (v8.1), find() sur le MEME id
        // est servi par le cache d'identite (DBAL::identityCacheGet()) et
        // ne requete plus a chaque appel - ce test doit rester un vrai N+1,
        // pas un cas que le cache resout deja.
        $treeIds = [];
        for ($i = 0; $i <= $threshold; $i++) {
            $treeIds[] = \Tree::create(['name' => "etape85_query_count_over_$i"]);
        }

        \DBAL::resetQueryCount();

        foreach ($treeIds as $treeId) {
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
