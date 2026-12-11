<?php

namespace Devups\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * ETAPE 5.2 (v8.0) - LOT 9 : quand le generateur recoit un $component/
 * $module (desormais fournis par __Generator::__entity() via
 * self::$projectcore->name / self::$modulecore->name), chaque classe
 * generee (Entity/Controller/Datatable/Form) porte sa propre declaration
 * "namespace" - voir TODO.md "LOT 9". Sans $component/$module (valeur
 * par defaut null, comme avant ce lot), le comportement doit rester
 * inchange : aucun namespace - voir
 * GeneratorRequiredRelationNullableFalseTest qui verifie deja ce chemin
 * pour entityGenerator().
 *
 * ETAPE 7.x : voir TODO.md "Generateur - FQCN directe pour les nouvelles
 * classes" - une generation FRAICHE n'emet plus class_alias() pour
 * elle-meme : class_alias() reste la bequille de compatibilite des
 * classes EXISTANTES migrees manuellement (LOT 5.2), pas quelque chose
 * qu'une generation neuve doit continuer a produire. A la place, chaque
 * satellite (Controller/Datatable/Form) reference directement la FQCN de
 * l'entite/des autres satellites du MEME lot (connue avec certitude via
 * $component/$module, voir BackendGenerator::selfFqcn()), et une relation
 * vers une AUTRE entite deja migree est resolue via
 * EntityNaming::namespaceNameFor()/relatedEntityFqcn() (repli bare si
 * cette entite n'est pas encore namespacee).
 */
#[\PHPUnit\Framework\Attributes\Group('proc-open-hang')]
final class GeneratorNamespaceEmissionTest extends TestCase
{
    private string $workdir;
    private string $cwdBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cwdBefore = getcwd();
        $this->workdir = sys_get_temp_dir() . '/lot9_namespace_' . uniqid();
        foreach (['Entity', 'Controller', 'Datatable', 'Form'] as $dir)
            mkdir($this->workdir . '/' . $dir, 0777, true);
        chdir($this->workdir);
    }

    protected function tearDown(): void
    {
        chdir($this->cwdBefore);
        foreach (['Entity', 'Controller', 'Datatable', 'Form'] as $dir)
            foreach (glob($this->workdir . '/' . $dir . '/*') ?: [] as $path)
                unlink($path);
        foreach (['Entity', 'Controller', 'Datatable', 'Form'] as $dir)
            rmdir($this->workdir . '/' . $dir);
        rmdir($this->workdir);
        parent::tearDown();
    }

    private function entity(): object
    {
        return (object)[
            'name' => 'Widget',
            'attribut' => [],
            'relation' => [],
        ];
    }

    public function testEntityGeneratorEmitsNamespaceWithoutAliasWhenComponentAndModuleGiven(): void
    {
        (new \BackendGenerator())->entityGenerator($this->entity(), 'devups', 'ModuleDemo');

        $contenu = file_get_contents($this->workdir . '/Entity/Widget.php');

        $this->assertStringContainsString("namespace devups\\ModuleDemo\\Entity;", $contenu);
        $this->assertStringNotContainsString('class_alias', $contenu);
    }

    public function testEntityGeneratorOmitsNamespaceAndAliasWithoutComponentAndModule(): void
    {
        (new \BackendGenerator())->entityGenerator($this->entity());

        $contenu = file_get_contents($this->workdir . '/Entity/Widget.php');

        $this->assertStringNotContainsString('namespace ', $contenu);
        $this->assertStringNotContainsString('class_alias', $contenu);
    }

    public function testControllerGeneratorEmitsNamespaceWithoutAliasAndReferencesEntityByFqcn(): void
    {
        (new \BackendGenerator())->controllerGenerator($this->entity(), false, 'devups', 'ModuleDemo');

        $contenu = file_get_contents($this->workdir . '/Controller/WidgetController.php');

        $this->assertStringContainsString("namespace devups\\ModuleDemo\\Controller;", $contenu);
        $this->assertStringNotContainsString('class_alias', $contenu);
        $this->assertStringContainsString('new \devups\ModuleDemo\Entity\Widget()', $contenu);
        $this->assertStringContainsString('\devups\ModuleDemo\Datatable\WidgetTable::init(', $contenu);
        $this->assertStringContainsString('\devups\ModuleDemo\Form\WidgetForm::init(', $contenu);
    }

    public function testFrontControllerGeneratorEmitsNamespaceWithoutAliasAndReferencesEntityByFqcn(): void
    {
        (new \BackendGenerator())->controllerGenerator($this->entity(), true, 'devups', 'ModuleDemo');

        $contenu = file_get_contents($this->workdir . '/Controller/WidgetFrontController.php');

        $this->assertStringContainsString("namespace devups\\ModuleDemo\\Controller;", $contenu);
        $this->assertStringNotContainsString('class_alias', $contenu);
        $this->assertStringContainsString('new \devups\ModuleDemo\Entity\Widget()', $contenu);
    }

    public function testTableGeneratorEmitsNamespaceWithoutAliasAndReferencesEntityByFqcn(): void
    {
        (new \BackendGenerator())->tableGenerator($this->entity(), [], 'devups', 'ModuleDemo');

        $contenu = file_get_contents($this->workdir . '/Datatable/WidgetTable.php');

        $this->assertStringContainsString("namespace devups\\ModuleDemo\\Datatable;", $contenu);
        $this->assertStringNotContainsString('class_alias', $contenu);
        $this->assertStringContainsString('\devups\ModuleDemo\Entity\Widget $widget = null', $contenu);
    }

    public function testFormGeneratorEmitsNamespaceWithoutAliasAndReferencesEntityByFqcn(): void
    {
        (new \BackendGenerator())->formGenerator($this->entity(), [], 'devups', 'ModuleDemo');

        $contenu = file_get_contents($this->workdir . '/Form/WidgetForm.php');

        $this->assertStringContainsString("namespace devups\\ModuleDemo\\Form;", $contenu);
        $this->assertStringNotContainsString('class_alias', $contenu);
        $this->assertStringContainsString('\devups\ModuleDemo\Entity\Widget $widget,', $contenu);
    }

    /**
     * ETAPE 7.x : une relation oneToOne vers une entite DEJA migree et
     * namespacee (contrairement a "Category" dans les autres tests, qui
     * n'existe dans aucune config - repli bare attendu) doit etre
     * referencee par sa FQCN reelle, pas par son nom court bare.
     * Dvups_lang est l'entite pilote du LOT 5.2, toujours namespacee et
     * presente dans config/dvups_configurations.php.
     */
    public function testControllerGeneratorReferencesAnAlreadyNamespacedRelationByFqcn(): void
    {
        $entity = (object)[
            'name' => 'Widget',
            'attribut' => [],
            'relation' => [(object)['entity' => 'Dvups_lang', 'cardinality' => 'oneToOne']],
        ];

        (new \BackendGenerator())->controllerGenerator($entity, false, 'devups', 'ModuleDemo');

        $contenu = file_get_contents($this->workdir . '/Controller/WidgetController.php');

        $this->assertStringContainsString('new \devups\ModuleLang\Entity\Dvups_lang()', $contenu);
    }

    /**
     * ETAPE 7.x : voir TODO.md "Response - API fluide terminale" - le
     * controleur CRUD genere doit construire ET emettre ses reponses via
     * la chaine fluide terminale \Response::success()/->fail()->...->response(),
     * au lieu de tableaux 'success'/'error' ecrits a la main, pour que tout
     * nouveau module beneficie directement de dform.handleResponse()
     * (message de succes pilote par le controleur, map d'erreurs par
     * champ correcte).
     */
    public function testControllerGeneratorUsesResponseInsteadOfHandBuiltArrays(): void
    {
        (new \BackendGenerator())->controllerGenerator($this->entity(), false, 'devups', 'ModuleDemo');

        $contenu = file_get_contents($this->workdir . '/Controller/WidgetController.php');

        $this->assertStringContainsString('$response->error($field, $message)', $contenu);
        $this->assertStringContainsString("->message(t('Widget created successfully'))\n            ->response();", $contenu);
        $this->assertStringContainsString("->message(t('Widget updated successfully'))\n            ->response();", $contenu);
        $this->assertStringContainsString("\\Response::success()->message(t('Item deleted successfully'))->response();", $contenu);
        $this->assertStringContainsString('\Response::success()->response();', $contenu);
        // createAction/updateAction/deleteAction/deletegroupAction ne
        // construisent plus leur echec a la main - datatable()/formView()
        // (hors scope de cette migration) gardent legitimement leur
        // propre 'success' => true, non touche ici.
        $this->assertStringNotContainsString("'success' => false", $contenu);
    }

    public function testFrontControllerGeneratorUsesResponseInsteadOfHandBuiltArrays(): void
    {
        (new \BackendGenerator())->controllerGenerator($this->entity(), true, 'devups', 'ModuleDemo');

        $contenu = file_get_contents($this->workdir . '/Controller/WidgetFrontController.php');

        $this->assertStringContainsString("\\Response::success()->message('widget deleted successfully')->response();", $contenu);
        $this->assertStringContainsString("\\Response::success()->set('widget', \$widget)->response();", $contenu);
        $this->assertStringNotContainsString("'success' => true", $contenu);
    }

    public function testControllerGeneratorRoutesOneToOneRelationErrorsThroughResponseToo(): void
    {
        $entity = (object)[
            'name' => 'Widget',
            'attribut' => [],
            'relation' => [(object)['entity' => 'Category', 'cardinality' => 'oneToOne']],
        ];

        (new \BackendGenerator())->controllerGenerator($entity, false, 'devups', 'ModuleDemo');

        $contenu = file_get_contents($this->workdir . '/Controller/WidgetController.php');

        $this->assertStringContainsString("\$response = \\Response::fail()->set('Category', \$Category);", $contenu);
        $this->assertStringContainsString('$response->response();', $contenu);
        $this->assertStringNotContainsString("'success' => false", $contenu);
    }

    public function testGeneratedControllerCompilesWithoutSyntaxErrors(): void
    {
        $entity = (object)[
            'name' => 'Widget',
            'attribut' => [
                (object)['name' => 'photo', 'formtype' => 'image', 'datatype' => 'string'],
                (object)['name' => 'createdat', 'formtype' => 'text', 'datatype' => 'datetime', 'defaultvalue' => true],
            ],
            'relation' => [(object)['entity' => 'Category', 'cardinality' => 'oneToOne']],
        ];

        (new \BackendGenerator())->controllerGenerator($entity, false, 'devups', 'ModuleDemo');
        (new \BackendGenerator())->controllerGenerator($entity, true, 'devups', 'ModuleDemo');

        foreach (['WidgetController.php', 'WidgetFrontController.php'] as $file) {
            $output = [];
            $status = null;
            exec('php -l ' . escapeshellarg($this->workdir . '/Controller/' . $file), $output, $status);
            $this->assertSame(0, $status, implode("\n", $output));
        }
    }
}
