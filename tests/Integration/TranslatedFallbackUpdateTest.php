<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * ETAPE 8.1 (v8.1) : le repli ETAPE F.2 (v7.1) - valeur fournie pour cette
 * langue, sinon celle de la langue par defaut, sinon une chaine vide - avait
 * ete applique au chemin INSERT (DBAL::createDbal()/_createDbal(), voir
 * TranslatedRowStrictSqlModeTest.php) mais jamais au chemin UPDATE
 * (DBAL::updateDbal(), QueryBuilder::set()) : ces deux-la faisaient un acces
 * de tableau "nu" ($objarray[$key][$iso]) qui ecrivait silencieusement NULL
 * pour une langue non fournie par l'appelant au lieu du repli attendu.
 * DBAL::resolveTranslatedValue() centralise desormais le calcul pour les
 * 4 sites - ces tests verifient que le chemin UPDATE beneficie enfin du
 * meme repli que le chemin INSERT.
 */
final class TranslatedFallbackUpdateTest extends DatabaseTestCase
{
    public function testQueryBuilderSetFillsAMissingLanguageWithTheDefaultLanguageValue(): void
    {
        $defaultIso = \Dvups_lang::defaultLang()->getIso_code();
        $otherIso = $defaultIso === 'fr' ? 'en' : 'fr';

        $id = \Tree::create(['name' => 'etape81_qb_set_fallback', 'label' => [$defaultIso => 'Avant FR', $otherIso => 'Avant EN']]);

        // mise a jour via QueryBuilder::set() (Model::__update($arrayvalues))
        // en ne fournissant QUE la langue par defaut. "description" (colonne
        // NON traduite) est ajoutee pour que $arrayset ne soit pas vide une
        // fois "label" retire par la branche traduction - un SET sans aucune
        // colonne non traduite est un defaut preexistant distinct, hors
        // perimetre de ce correctif.
        \Tree::find($id)->__update(['label' => [$defaultIso => 'Apres defaut'], 'description' => 'desc']);

        $defaultLangId = \Dvups_lang::where('this.iso_code', '=', $defaultIso)->first()->getId();
        $otherLangId = \Dvups_lang::where('this.iso_code', '=', $otherIso)->first()->getId();

        $pdo = \Model::pdo();
        $defaultLabel = $pdo->query("SELECT label FROM tree_lang WHERE tree_id = $id AND lang_id = $defaultLangId")->fetchColumn();
        $otherLabel = $pdo->query("SELECT label FROM tree_lang WHERE tree_id = $id AND lang_id = $otherLangId")->fetchColumn();

        $this->assertSame('Apres defaut', $defaultLabel);
        $this->assertSame('Apres defaut', $otherLabel, "une langue non fournie dans l'update doit reprendre celle de la langue par defaut, jamais NULL");
    }

    public function testQueryBuilderSetFallsBackToEmptyStringWhenNeitherTheLanguageNorTheDefaultLanguageIsProvided(): void
    {
        $defaultIso = \Dvups_lang::defaultLang()->getIso_code();
        $otherIso = $defaultIso === 'fr' ? 'en' : 'fr';

        $id = \Tree::create(['name' => 'etape81_qb_set_empty_fallback', 'label' => [$defaultIso => 'Avant FR', $otherIso => 'Avant EN']]);

        // seule la langue NON par defaut est fournie : la langue par defaut
        // n'a aucune valeur de repli disponible, elle doit devenir ''.
        \Tree::find($id)->__update(['label' => [$otherIso => 'Seulement autre'], 'description' => 'desc']);

        $defaultLangId = \Dvups_lang::where('this.iso_code', '=', $defaultIso)->first()->getId();
        $otherLangId = \Dvups_lang::where('this.iso_code', '=', $otherIso)->first()->getId();

        $pdo = \Model::pdo();
        $defaultLabel = $pdo->query("SELECT label FROM tree_lang WHERE tree_id = $id AND lang_id = $defaultLangId")->fetchColumn();
        $otherLabel = $pdo->query("SELECT label FROM tree_lang WHERE tree_id = $id AND lang_id = $otherLangId")->fetchColumn();

        $this->assertSame('', $defaultLabel, "sans valeur propre ni valeur de la langue par defaut, la colonne doit devenir une chaine vide - jamais NULL");
        $this->assertSame('Seulement autre', $otherLabel);
    }

    public function testDbalUpdateDbalNoArgPathFillsAMissingLanguageWithTheDefaultLanguageValue(): void
    {
        $defaultIso = \Dvups_lang::defaultLang()->getIso_code();
        $otherIso = $defaultIso === 'fr' ? 'en' : 'fr';

        $id = \Tree::create(['name' => 'etape81_updatedbal_fallback', 'label' => [$defaultIso => 'Avant FR', $otherIso => 'Avant EN']]);

        // chemin DBAL::updateDbal() sans argument (Model::__update() sans
        // $arrayvalues) : agit directement sur le tableau bilingue de
        // l'objet, mute ici pour ne plus fournir qu'une seule langue.
        $tree = \Tree::find($id);
        $tree->label = [$defaultIso => 'Apres defaut (objet)'];
        $tree->__update();

        $defaultLangId = \Dvups_lang::where('this.iso_code', '=', $defaultIso)->first()->getId();
        $otherLangId = \Dvups_lang::where('this.iso_code', '=', $otherIso)->first()->getId();

        $pdo = \Model::pdo();
        $defaultLabel = $pdo->query("SELECT label FROM tree_lang WHERE tree_id = $id AND lang_id = $defaultLangId")->fetchColumn();
        $otherLabel = $pdo->query("SELECT label FROM tree_lang WHERE tree_id = $id AND lang_id = $otherLangId")->fetchColumn();

        $this->assertSame('Apres defaut (objet)', $defaultLabel);
        $this->assertSame('Apres defaut (objet)', $otherLabel, "meme repli attendu sur le chemin updateDbal() sans argument");
    }
}
