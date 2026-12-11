<?php

use DClass\lib\Util;

class BackendGenerator
{

    /**
     * ETAPE 7.x : FQCN d'un satellite (Entity/Controller/Datatable/Form)
     * de L'ENTITE EN COURS DE GENERATION - $component/$module sont deja
     * connus avec certitude (parametres de l'appelant), pas besoin de
     * passer par EntityNaming/la config ici. Permet au generateur
     * d'ecrire directement la FQCN dans le code genere au lieu d'une
     * reference bare dependant de class_alias() - voir TODO.md
     * "Generateur - FQCN directe pour les nouvelles classes" : l'alias
     * reste la bequille des classes EXISTANTES avant namespacage (LOT
     * 5.2), pas quelque chose qu'une generation neuve doit continuer a
     * produire pour elle-meme.
     */
    /**
     * @param string|null $component
     * @param string|null $module
     */
    private function selfFqcn(string $shortName, string $kind, $component, $module): string
    {
        if ($component && $module)
            return $component . "\\" . ucfirst($module) . "\\" . $kind . "\\" . ucfirst($shortName);
        return ucfirst($shortName);
    }

    /**
     * FQCN d'une entite relationnee (DIFFERENTE de celle en cours de
     * generation) : on ne connait ni son $component ni son $module ici,
     * seule la config generee (meme source qu'EntityNaming::controllerFor())
     * sait si cette entite a deja ete namespacee. Retombe sur le nom
     * court bare si inconnue (entite pas encore migree, ou generee dans
     * le meme lot avant que la config n'ait ete reconstruite) - jamais
     * d'erreur, meme philosophie de coexistence indefinie que
     * class_alias()/EntityNaming.
     */
    private function relatedEntityFqcn(string $shortName): string
    {
        return \EntityNaming::namespaceNameFor(ucfirst($shortName)) ?? ucfirst($shortName);
    }

    public function entityGenerator($entity, $component = null, $module = null)
    {
        $attrib = "";

        $name = strtolower($entity->name);

        $antislash = str_replace(" ", "", " \ ");

        unset($entity->attribut[0]);

        // Aligne le nom de classe et de fichier des entites
        // sur la convention utilisee PARTOUT ailleurs dans le generateur
        // (Form, Datatable, Controller, moduledependencies, relations) ainsi que par
        // les composants existants (Interval_group, Status_lang, Dvups_role).
        // Util::convertCase(..., 'pascal') produisait IntervalGroup alors que le reste
        // du generateur referencait Interval_group : tout composant dont une entite
        // contient un underscore etait ingenerable (require et targetEntity casses).
        $entityfile = ucfirst($name);
        // accumule en memoire, ecrit via la garde
        // par renommage a la fin (fclose plus bas) - le contenu est construit
        // par plusieurs fputs() successifs dans cette fonction, inchanges.
        $__guardedPath = 'Entity/' . $entityfile . '.php';
        $fichier = fopen('php://memory', 'w+');

        // ETAPE 5.2 (v8.0) - LOT 9 : namespace declaration - $component/
        // $module optionnels pour ne rien changer au comportement d'un
        // appelant existant qui ne les fournit pas (voir
        // GeneratorRequiredRelationNullableFalseTest).
        // ETAPE 7.x : plus de class_alias() de compatibilite ici pour une
        // generation neuve - voir TODO.md "Generateur - FQCN directe pour
        // les nouvelles classes" : les satellites generes dans le meme
        // lot (Controller/Datatable/Form) referencent desormais cette
        // entite par sa FQCN directement (selfFqcn()), plus par son nom
        // court bare, donc plus besoin du pont d'alias pour une entite
        // fraichement generee. class_alias() reste la strategie pour les
        // entites EXISTANTES migrees manuellement (LOT 5.2) - non touchees.
        $namespaceDecl = "";
        $aliasDecl = "";
        if ($component && $module) {
            $namespaceDecl = "\nnamespace " . $component . "\\" . ucfirst($module) . "\\Entity;\n";
        }

        fputs($fichier, "<?php
        $namespaceDecl
        // user \dclass\devups\model\Model;
use Doctrine\ORM\Mapping as ORM;

    #[ORM\Entity]
    #[ORM\Table(name: \"" . $name . "\")]
    class " . $entityfile . " extends \Model implements \JsonSerializable{\n");
        $method = "";

        $construt = "
        /**
         * @var int
         * */
        #[ORM\Id]
        #[ORM\GeneratedValue]
        #[ORM\Column(type: \"integer\")]
        protected $" . "id;";
        $otherattrib = false;

//        if(isset($entity->attribut[1])){
//        var_dump($entity->attribut);
//        die;

        $attributlang = [];
        foreach ($entity->attribut as $attribut) {

            if ($attribut->name == "id")
                continue;

            if (isset($attribut->lang) && $attribut->lang) {
                $attributlang[] = $attribut->name;
                $construt .= "
                // $" . $attribut->name . " available in {$name}_lang class \n";
                continue;
            }

            $length = "";
            $nullable = "";

            if (in_array($attribut->formtype, ["radio", "checkbox", "select"])) {
                $staticenum = [];
                if (isset($attribut->enum)) {
                    foreach ($attribut->enum as $key => $enum) {
                        if (is_string($enum))
                            $staticenum[] = "'$enum'";
                        else
                            $staticenum[] = $enum;
                        //$staticenum[] = " '$key' => '$enum'";
                    }
                }

                $construt .= "
        /* enum */
        public static $" . $attribut->name . "s = [" . implode(",", $staticenum) . "];";

            }

            if ($attribut->datatype == "string") {
                $length = ', length=' . $attribut->size . '';
            }

            if ($attribut->nullable == 'default') {
                $nullable = ", nullable=true";
            }
            $defaultvalue = "";
            if (isset($attribut->defaultvalue) && !in_array($attribut->datatype, ['date', 'datetime', 'time'])) {
                $defaultvalue = " = " . $attribut->defaultvalue . ' ';
            }
            $construt .= "
        /**
         * @var " . $attribut->datatype . "
         **/
        #[ORM\Column(name: \"" . $attribut->name . "\", type: \"" . $attribut->datatype . "\" " . str_replace(['length=', 'nullable='], ['length: ', 'nullable: '], "$length $nullable") . ")]
        protected $" . $attribut->name . "$defaultvalue;";
        }
        $otherattrib = true;
        $langconfig = "";
//        }
        if ($attributlang) {
            $langconfig = "\$this->dvtranslate = true;
            \$this->dvtranslated_columns = [\"" . implode(',', $attributlang) . "\"];";
        }
        $construteur = "
        public function __construct($" . "id = null){
            $langconfig
            if( $" . "id ) { $" . "this->id = $" . "id; }   
            ";

        $methodcollection = "";
        $jsonserializeRelation = "";
        if (!empty($entity->relation)) {
            $construteur .= "";
            foreach ($entity->relation as $relation) {
                $original = $relation->entity;
                $values = explode("\\", $relation->entity);
                $entitytype = ucfirst($values[0]);
                if (isset($values[1]))
//                    $entitytype = ucfirst($relation->entitytype);
                    $relation->entity = strtolower($values[1]);
                else
                    $relation->entity = strtolower($values[0]);

                // ETAPE 7.x : FQCN si cette entite relationnee a deja ete
                // migree/namespacee (config connue), sinon repli bare -
                // voir TODO.md "Generateur - FQCN directe pour les
                // nouvelles classes" et relatedEntityFqcn().
                $entitytypeFqcn = $this->relatedEntityFqcn($entitytype);
                $relationEntityFqcn = $this->relatedEntityFqcn(ucfirst($relation->entity));

                $relation->ondelete = $relation->ondelete ?? 'cascade';
                if ($relation->cardinality == 'manyToMany') {

                    $manytomany = [
                        "name" => $name . "_" . $relation->entity,
                        "ref" => null,
                        "attribut" => [],
                        "relation" => [
                            [
                                "entity" => $relation->entity,
                                "cardinality" => "manyToOne",
                                "nullable" => "not",
                                "ondelete" => "cascade",
                                "onupdate" => "cascade"
                            ],
                            [
                                "entity" => $name,
                                "cardinality" => "manyToOne",
                                "nullable" => "not",
                                "ondelete" => "cascade",
                                "onupdate" => "cascade"
                            ],
                        ]
                    ];

                    $construteur .= "\n\t\t\t$" . "this->" . $relation->entity . " = [];";

                    $attrib .= "
        /**
         * " . $relation->cardinality . "
         * @var \\" . $relationEntityFqcn . "
         */
        public $" . $relation->entity . ";\n";

                    $methodcollection .= "
        /**
         *  " . $relation->cardinality . "
         *	@return \\" . $relationEntityFqcn . "
         */
        function get" . ucfirst($relation->entity) . "() {
            return $" . "this->" . $relation->entity . ";
        }";
                    $methodcollection .= "
        function set" . ucfirst($relation->entity) . "($" . $relation->entity . "){
            $" . "this->" . $relation->entity . " = $" . $relation->entity . ";
        }

        function add" . ucfirst($relation->entity) . "(\\" . $relationEntityFqcn . " $" . $relation->entity . "){
            $" . "this->" . $relation->entity . "[] = $" . $relation->entity . ";
        }
        
        function collect" . ucfirst($relation->entity) . "(){
            $" . "this->" . $relation->entity . " = $" . "this->__hasmany('" . $relation->entity . "');
            return $" . "this->" . $relation->entity . ";
        }
        
                        ";
                }
                elseif ($relation->cardinality == 'oneToOne') { // or $relation->nullable == 'DEFAULT'

                    $construteur .= "\n\t$" . "this->" . $relation->entity . " = new \\" . $entitytypeFqcn . "();";

                    // ETAPE D.6 (v7.1) - D6 : une relation declaree "not"
                    // nullable dans le datacore ne se repercutait jamais
                    // dans l'annotation Doctrine generee - @JoinColumn ne
                    // portait que onDelete, jamais nullable=false, et le
                    // schema genere (Setup::createAnnotationMetadataConfiguration)
                    // acceptait donc NULL sur une relation censee etre
                    // obligatoire.
                    $relationNullable = (($relation->nullable ?? 'default') === 'not') ? ", nullable=false" : "";

                    $attrib .= "
        /**
         * " . ucfirst($relation->cardinality) . "
         * @var \\" . $entitytypeFqcn . "
         */
        #[ORM\ManyToOne(targetEntity: \"\\" . $entitytypeFqcn . "\")]
        #[ORM\JoinColumn(onDelete: \"" . ($relation->ondelete ) . "\"" . str_replace('nullable=false', 'nullable: false', $relationNullable) . ")]
        public $" . $relation->entity . ";\n";

                    $method .= "
        /**
         *  " . $relation->cardinality . "
         *	@return \\" . $entitytypeFqcn . "
         */
        function get" . ucfirst($relation->entity) . "() {
            return $" . "this->" . $relation->entity . ";
        }";
                    $method .= "
        function set" . ucfirst($relation->entity) . "(\\" . $entitytypeFqcn . " $" . $relation->entity . " = null) {
            $" . "this->" . $relation->entity . " = $" . $relation->entity . ";
        }
                        ";
                } else {

                    $construteur .= "\n\t$" . "this->" . $relation->entity . " = new \\" . $entitytypeFqcn . "();";

                    // ETAPE D.6 (v7.1) - D6 : voir le commentaire equivalent
                    // dans la branche oneToOne ci-dessus.
                    $relationNullable = (($relation->nullable ?? 'default') === 'not') ? ", nullable=false" : "";

                    $attrib .= "
        /**
         * @var \\" . $entitytypeFqcn . "
         */
        #[ORM\\" . ucfirst($relation->cardinality) . "(targetEntity: \"\\" . $entitytypeFqcn . "\")]
        #[ORM\JoinColumn(onDelete: \"" . $relation->ondelete . "\"" . str_replace('nullable=false', 'nullable: false', $relationNullable) . ")]
        public $" . $relation->entity . ";\n";

                    $method .= "
        /**
         *  " . $relation->cardinality . "
         *	@return \\" . $entitytypeFqcn . "
         */
        function get" . ucfirst($relation->entity) . "() {
            return $" . "this->" . $relation->entity . ";
        }";
                    $method .= "
        function set" . ucfirst($relation->entity) . "(\\" . $entitytypeFqcn . " $" . $relation->entity . ") {
            $" . "this->" . $relation->entity . " = $" . $relation->entity . ";
        }
                        ";
                }

                $jsonserializeRelation .= "
                    '" . $relation->entity . "' => $" . "this->" . $relation->entity . ",";
                $relation->entity =  $original;
            }

        }

        $construteur .= "\n}\n";

        $construt .= " 
        " . $attrib . "

        " . $construteur . "
        public function getId() {
            return $" . "this->id;
        }";
        if ($otherattrib) {
            foreach ($entity->attribut as $attribut) {

                if ($attribut->name == "id")
                    continue;

                if (in_array($attribut->formtype, ['document', 'image', 'music', 'video'])) {
                    $construt .= "
                        
        public function upload" . ucfirst($attribut->name) . "($" . "file = '" . $attribut->name . "') {
            $" . "dfile = self::Dfile($" . "file);
            if(!$" . "dfile->errornofile){
            
                $" . "filedir = '" . $name . "/';
                $" . "url = $" . "dfile
                    ->sanitize()
                    ->moveto($" . "filedir);
    
                if (!$" . "url['success']) {
                    return 	array(	'success' => false,
                        'error' => $" . "url);
                }
    
                $" . "this->" . $attribut->name . " = $" . "url['file']['hashname'];            
            }
        }     
             
        public function src" . ucfirst($attribut->name) . "() {
            return \Dfile::show($" . "this->" . $attribut->name . ", '" . $name . "');
        }
        public function show" . ucfirst($attribut->name) . "() {
            $" . "url = \Dfile::show($" . "this->" . $attribut->name . ", '" . $name . "');
            return \Dfile::fileadapter($" . "url, $" . "this->" . $attribut->name . ");
        }
        ";
                    /*
        public function get" . ucfirst($attribut->name) . "() {
            return $" . "this->" . $attribut->name . ";
        }

        public function set" . ucfirst($attribut->name) . "($" . $attribut->name . ") {
            $" . "this->" . $attribut->name . " = $" . $attribut->name . ";
        }*/
                } elseif ($attribut->formtype == 'liste') {
                    $construt .= "
        public function get" . ucfirst($attribut->name) . "List() {
            return $" . "this->" . $attribut->name . ";
        }
		
        public function get" . ucfirst($attribut->name) . "() {
            return $" . "this->" . $attribut->name . ";
        }

        public function set" . ucfirst($attribut->name) . "($" . $attribut->name . ") {
            $" . "this->" . $attribut->name . " = $" . $attribut->name . ";
        }
        ";
                } else {
                    /* $construt .= "
         public function get" . ucfirst($attribut->name) . "() {
             return $" . "this->" . $attribut->name . ";
         }

         public function set" . ucfirst($attribut->name) . "($" . $attribut->name . ") {
             $" . "this->" . $attribut->name . " = $" . $attribut->name . ";
         }
         ";*/
                }
            }
        }
        $construt .= /*$method .*/ "
        
        // getter and setter
        $methodcollection
        #[\ReturnTypeWillChange]
        public function jsonSerialize() {
                return [
                    ... \$this->dvserialised,";
        //'id' => $" . "this->id,
        /*foreach ($entity->attribut as $attribut) {
            $construt .= "
                    '" . $attribut->name . "' => $" . "this->" . $attribut->name . ",";
        }
        if (!empty($entity->relation)) {
            $construt .= $jsonserializeRelation;
            foreach ($entity->relation as $relation) {
                $construt .= "
                    '" . $relation->entity . "' => $" . "this->" . $relation->entity . ",";
            }
        }*/
        $construt .= "
                ];
        }
        ";

        fputs($fichier, $construt);
        fputs($fichier, "\n}\n");
        fputs($fichier, $aliasDecl);

        rewind($fichier);
        GeneratorFileGuard::write($__guardedPath, stream_get_contents($fichier));
        fclose($fichier);


        if (isset($manytomany)) {
            $entitycollection = (object)$manytomany;
            $entitycollection->relation[0] = (object)$entitycollection->relation[0];
            $entitycollection->relation[1] = (object)$entitycollection->relation[1];

            $this->entityGenerator($entitycollection, $component, $module);
        }

    }

    public function entityLangGenerator($entity, $component = null, $module = null)
    {

        if (!isset($entity->lang) || !$entity->lang)
            return 0;

        $name = strtolower($entity->name);
        $langfile = ucfirst($name) . '_lang';

        unset($entity->attribut[0]);

        $__guardedPath = 'Entity/' . $langfile . '.php';
        $fichier = fopen('php://memory', 'w+');

        // ETAPE 5.2 (v8.0) - LOT 9 : namespace declaration, meme repli
        // si $component/$module non fournis (voir TODO.md "LOT 9").
        // ETAPE 7.x : plus de class_alias() pour une generation neuve -
        // voir le commentaire equivalent dans entityGenerator().
        $namespaceDecl = "";
        $aliasDecl = "";
        if ($component && $module) {
            $namespaceDecl = "\nnamespace " . $component . "\\" . ucfirst($module) . "\\Entity;\n";
        }
        $entityFqcn = $this->selfFqcn($name, 'Entity', $component, $module);

        fputs($fichier, "<?php
        $namespaceDecl
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: \"" . $name . "_lang\")]
class " . $langfile . " extends \Dv_langCore {\n");
        $method = "";
        $construteur = " ";
        $attrib = "";

        $construt = "";
        $attributs = [];
        foreach ($entity->attribut as $attribut) {
            if (!isset($attribut->lang) || !$attribut->lang) {
                continue;
            }
            $length = "";
            $nullable = "";

            if ($attribut->datatype == "string") {
                $length = ', length=' . $attribut->size . '';
            }

            if ($attribut->nullable == 'default') {
                $nullable = ", nullable=true";
            }
            $defaultvalue = "";
            $attributs[]=$attribut->name;
            $construt .= "
    /**
     * @var " . $attribut->datatype . "
     **/
    #[ORM\Column(name: \"" . $attribut->name . "\", type: \"" . $attribut->datatype . "\" " . str_replace(['length=', 'nullable='], ['length: ', 'nullable: '], "$length $nullable") . ")]
    protected $" . $attribut->name . "$defaultvalue;";

        }

        $construt .= "

    /**
     * @var \\" . $entityFqcn . "
     */
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: \"\\" . $entityFqcn . "\")]
    #[ORM\JoinColumn(onDelete: \"cascade\")]
    public \$$name;
    ";

//        }

        $construt .= " 
        " . $attrib . "

        " . $construteur . "
        ";
        $attributs = implode(',', $attributs);
        $construt .= $method . " 
         
    /**
     * ==== HOW TO MIGRATE DATA FROM A PREVIOUS TABLE TO A MULTILANG TABLE ===
     *
     * INSERT INTO $name\\_lang (lang_id, $name\\_id, ".$attributs.")
     * SELECT 1 as lang_id, id, $attributs FROM `$name` WHERE 1
     *
     * INSERT INTO $name\\_lang (lang_id, $name\\_id, ".$attributs.")
     * SELECT 2 as lang_id, id, $attributs FROM `$name` WHERE 1
     */
     ";

        fputs($fichier, $construt);
        fputs($fichier, "\n}\n");
        fputs($fichier, $aliasDecl);

        rewind($fichier);
        GeneratorFileGuard::write($__guardedPath, stream_get_contents($fichier));
        fclose($fichier);

    }

    /**
     * @param string|null $component
     * @param string|null $module
     */
    /* 	CREATION DU CONTROLLER 	 */
    private function defaultCtrlContent($name, $entity, $component = null, $module = null)
    {

        $contentono = "";
        $contentform = "";
        $mtm = [];
        $onoinsert = [];
        $iter = 0;

        $entityFqcn = $this->selfFqcn($name, 'Entity', $component, $module);
        $tableFqcn = $this->selfFqcn($name . 'Table', 'Datatable', $component, $module);
        $formFqcn = $this->selfFqcn($name . 'Form', 'Form', $component, $module);

        if (!empty($entity->relation)) {
            //relation sera l'entité
            foreach ($entity->relation as $relation) {

                if ($relation->cardinality == "oneToOne") {
                    $relationEntityFqcn = $this->relatedEntityFqcn($relation->entity);
                    $contentform .= ", $" . $relation->entity . "_form = null";
                    $contentono .= "

        $" . $relation->entity . " = $" . "this->form_fillingentity(new \\" . $relationEntityFqcn . "(), $" . $relation->entity . "_form);
        if ( $" . "this->error ) {
            \$response = \\Response::fail()->set('" . $relation->entity . "', $" . $relation->entity . ");
            foreach ($" . "this->error as \$field => \$message) {
                \$response->error(\$field, \$message);
            }
            \$response->response();
        }";
                    $onoinsert[] = "
        $" . $relation->entity . "->__insert();
        $" . $name . "->" . ($relation->entity) . " = $" . $relation->entity . ";";
                }
            }
        }

        $onoinsert = "\n" . implode("", $onoinsert);
        $otherattrib = false;

        $contenu = "public function listView(){

        \$this->datatable = \\" . $tableFqcn . "::init(new \\" . $entityFqcn . "())->buildindextable();

        self::$" . "jsfiles[] = \\" . $entityFqcn . "::classpath('Resource/js/" . $name . "Ctrl.js');

        $" . "this->entitytarget = '" . ucfirst($name) . "';
        $" . "this->title = \"Manage " . ucfirst($name) . "\";

        $" . "this->renderListView();

    }

    public function datatable() {

        return ['success' => true,
            'datatable' => \\" . $tableFqcn . "::init(new \\" . $entityFqcn . "())->router()->getTableRest(),
        ];

    }

    public function formView(\$id = null)
    {
        \$" . ($name) . " = new \\" . $entityFqcn . "();
        \$action = __env.(\"admin/api/" . ($name) . "/create\");
        if (\$id) {
            \$action = __env.(\"admin/api/" . ($name) . "/update?id=\" . \$id);
            \$" . ($name) . " = \\" . $entityFqcn . "::find(\$id);
        }

        return ['success' => true,
            'form' => \\" . $formFqcn . "::init(\$" . ($name) . ", \$action)
                ->buildForm()
                ->addDformjs()
                ->renderForm(),
        ];
    }

    public function createAction($" . $name . "_form = null $contentform){
        extract($" . "_POST);

        $" . $name . " = $" . "this->form_fillingentity(new \\" . $entityFqcn . "(), $" . $name . "_form);
        if ( $" . "this->error ) {
            \$response = \\Response::fail()->set('" . $name . "', $" . $name . ");
            foreach ($" . "this->error as \$field => \$message) {
                \$response->error(\$field, \$message);
            }
            \$response->response();
        } ";

        $contenu .= $contentono;
        $contenu .= "
        $onoinsert
        $" . "id = $" . $name . "->__insert();
        \\Response::success()
            ->set('" . $name . "', $" . $name . ")
            ->set('tablerow', \\" . $tableFqcn . "::init()->router()->getSingleRowRest($" . $name . "))
            ->message(t('" . ucfirst($name) . " created successfully'))
            ->response();

    }

    public function updateAction($" . "id, $" . $name . "_form = null){
        extract($" . "_POST);

        $" . $name . " = $" . "this->form_fillingentity(new \\" . $entityFqcn . "($" . "id), $" . $name . "_form);

        if ( $" . "this->error ) {
            \$response = \\Response::fail()->set('" . $name . "', $" . $name . ");
            foreach ($" . "this->error as \$field => \$message) {
                \$response->error(\$field, \$message);
            }
            \$response->response();
        }

        $" . $name . "->__update();
        \\Response::success()
            ->set('" . $name . "', $" . $name . ")
            ->set('tablerow', \\" . $tableFqcn . "::init()->router()->getSingleRowRest($" . $name . "))
            ->message(t('" . ucfirst($name) . " updated successfully'))
            ->response();

    }


    public function detailView($" . "id)
    {

        $" . "this->entitytarget = '" . ucfirst($name) . "';
        $" . "this->title = \"Detail " . ucfirst($name) . "\";

        $" . $name . " = \\" . $entityFqcn . "::find($" . "id);

        $" . "this->renderDetailView(
            \\" . $tableFqcn . "::init()
                ->builddetailtable()
                ->renderentitydata($" . $name . ")
        );

    }

    public function deleteAction($" . "id){

        $" . $name . " = \\" . $entityFqcn . "::find($" . "id);
        $" . $name . "->__delete();

        \\Response::success()->message(t('Item deleted successfully'))->response();

    }


    public function deletegroupAction($" . "ids)
    {

        \\" . $entityFqcn . "::where(\"this.id\")->in($" . "ids)->delete();

        \\Response::success()->response();

    }";

        return $contenu;

    }

    /**
     * @param string|null $component
     * @param string|null $module
     */
    private function frontCtrlContent($name, $entity, $component = null, $module = null)
    {

        $contentform = "";
        $entityFqcn = $this->selfFqcn($name, 'Entity', $component, $module);

        $contenu = "
    /**
     * @return Lazyloading|QueryBuilder
     * @throws ReflectionException
     */
    #[\GET]
     public function index(){

            \$qb = \\" . $entityFqcn . "::initQb();

            return \$qb->lazyloading();

    }

    #[\POST]
    public function create(){

        $" . "rawdata = \Request::raw();
        $" . $name . " = $" . "this->hydrateWithJson(new \\" . $entityFqcn . "(), $" . "rawdata[\"$name\"]);\n ";
        // gestion des relations many to many dans le controller
        $mtm = [];

        if (!empty($entity->relation)) {
            //relation sera l'entité
            foreach ($entity->relation as $relation) {

                if ($relation->cardinality == "oneToOne") {
                    $relationEntityFqcn = $this->relatedEntityFqcn($relation->entity);
                    $contenu .= "

        $" . $relation->entity . " = $" . "this->hydrateWithJson(new \\" . $relationEntityFqcn . "(), $" . "rawdata[\"" . $relation->entity . "\"]);
        $" . $relation->entity . "->__insert();
        $" . $name . "->set" . ucfirst($relation->entity) . "($" . $relation->entity . "); ";
                }
            }
        }
        $contenu .= "\n" . implode("\n", $mtm);
        $otherattrib = false;
//        if (isset($entity->attribut[1])) {
//            $otherattrib = true;
        foreach ($entity->attribut as $attribut) {
//			for($i = 1; $i < count($entity->attribut); $i++){
            if (in_array($attribut->formtype, ['document', 'music', 'video', 'image'])) {
                $otherattrib = true;
                $contenu .= "
        $" . $name . "->upload" . ucfirst($attribut->name) . "();\n";
            }

            if (in_array($attribut->datatype, ['date', 'datetime', 'time']) && isset($attribut->defaultvalue)) {
                $contenu .= "
        $" . $name . "->set" . ucfirst($attribut->name) . "(new \DateTime());\n";
            }

        }
//        }

        $contenu .= "
        
        $" . "id = $" . $name . "->__insert();
        \\Response::success()->set('" . $name . "', $" . $name . ")->response();

    }

    #[\GET(path: '/:id')]
    public function detail(\$id){

        $" . $name . " = \\" . $entityFqcn . "::find($" . "id);

        \\Response::success()->set('" . $name . "', $" . $name . ")->response();

    }

    #[\PUT(path: '/:id')]
    public function update($" . "id){

        $" . "rawdata = \Request::raw();

        $" . $name . " = $" . "this->hydrateWithJson(new \\" . $entityFqcn . "($" . "id), $" . "rawdata[\"$name\"]);

            "; //.implode($mtmedit, "\n")
        if ($otherattrib):
            foreach ($entity->attribut as $attribut) {
//                            for($i = 1; $i < count($entity->attribut); $i++){
                if (in_array($attribut->formtype, ['document', 'music', 'video', 'image']))
                    $contenu .= "
                        $" . $name . "->upload" . ucfirst($attribut->name) . "();\n";
            }
        endif;
        $contenu .= "      
        
        $" . $name . "->__update();
        \\Response::success()->set('" . $name . "', $" . $name . ")->response();

    }


    #[\DELETE(path: '/:id')]
    public function delete(\$id){

        $" . $name . " = \\" . $entityFqcn . "::find($" . "id);
        $" . $name . "->__delete();

        \\Response::success()->message('$name deleted successfully')->response();

    }
     
";

        return $contenu;

    }

    public function controllerGenerator($entity, $front = false, $component = null, $module = null)
    {
        //$datatablemodel = DvAdmin::buildindexdatatable($listmodule, $entity);
        $name = strtolower($entity->name);

        // ETAPE 5.2 (v8.0) - LOT 9 : namespace declaration (TODO.md "LOT 9").
        // ETAPE 7.x : plus de class_alias() pour une generation neuve -
        // voir le commentaire equivalent dans entityGenerator() : les
        // appelants dynamiques (EntityNaming::controllerFor() + Request::
        // Controller()) resolvent deja la FQCN reelle sans alias.
        $namespaceDecl = "";
        if ($component && $module)
            $namespaceDecl = "\nnamespace " . $component . "\\" . ucfirst($module) . "\\Controller;\n";

        //if(__Generator::$ctrltype == 'front' || __Generator::$ctrltype == 'both'){
        if ($front) {

            $ctrlname = '' . ucfirst($name) . 'FrontController';
            $extend = '\dclass\devups\Controller\FrontController';

            $content = $this->frontCtrlContent($name, $entity, $component, $module);

            $contenu = "<?php \n
        $namespaceDecl

#[\Api(name: '/$name')]
class " . $ctrlname . " extends $extend{

    $content

}
";
            GeneratorFileGuard::write('Controller/' . $ctrlname . '.php', $contenu);

            return 0;
        }
        //}

        //if(__Generator::$ctrltype == 'both'){
        $ctrlname = '' . ucfirst($name) . 'Controller';
        $extend = 'Controller';
        $content = $this->defaultCtrlContent($name, $entity, $component, $module);

        $contenu = "<?php \n
        $namespaceDecl

use dclass\devups\Controller\Controller;

class " . $ctrlname . " extends $extend{

    $content

}
";
        GeneratorFileGuard::write('Controller/' . $ctrlname . '.php', $contenu);

        // }

    }

    /* 	CREATION DU CONTROLLER 	 */

    public function tableGenerator($entity, $listmodule, $component = null, $module = null)
    {
        $datatablemodel = DvAdmin::buildindexdatatable($listmodule, $entity);
        $detailview = DvAdmin::builddetaildatatable($entity, $listmodule);

        $name = strtolower($entity->name);

        // ETAPE 5.2 (v8.0) - LOT 9 : namespace declaration (TODO.md "LOT 9").
        // ETAPE 7.x : plus de class_alias() pour une generation neuve -
        // voir le commentaire equivalent dans entityGenerator().
        $namespaceDecl = "";
        if ($component && $module) {
            $namespaceDecl = "\nnamespace " . $component . "\\" . ucfirst($module) . "\\Datatable;\n";
        }
        $entityFqcn = $this->selfFqcn($name, 'Entity', $component, $module);

        $contenu = "<?php \n
        $namespaceDecl

use dclass\devups\Datatable\Datatable as Datatable;

class " . ucfirst($name) . "Table extends Datatable{


    public function __construct(\$$name = null, $" . "datatablemodel = [])
    {
        parent::__construct(\$$name, $" . "datatablemodel);
    }

    public static function init(\\" . $entityFqcn . " \$$name = null){
    
        $" . "dt = new " . ucfirst($name) . "Table(\$$name);
        \$dt->entity = \$$name;
        
        return $" . "dt;
    }

    public function buildindextable(){

        \$this->base_url = __env.\"admin/\";
        $" . "this->datatablemodel = $datatablemodel;

        return $" . "this;
    }
    
    public function builddetailtable()
    {
        $" . "this->datatablemodel = $detailview;
        // TODO: overwrite datatable attribute for this view
        return $" . "this;
    }

    public function router()
    {
        \$tablemodel = \Request::get(\"tablemodel\", null);
        if (\$tablemodel && method_exists(\$this, \"build\" . \$tablemodel . \"table\") && \$result = call_user_func(array(\$this, \"build\" . \$tablemodel . \"table\"))) {
            return \$result;
        } else
            switch (\$tablemodel) {
                // case \"\": return this->
                default:
                    return \$this->buildindextable();
            }

    }

}
";
        GeneratorFileGuard::write('Datatable/' . ucfirst($name) . 'Table.php', $contenu);

    }


    /* CREATION OF CORE */

    public function coreGenerator($entitywithnamespace, $sync = false)
    {
        global $em;

        $ns = explode("\\", $entitywithnamespace);
        $classname = ($ns[count($ns)-1]);
        $name = strtolower($classname);
        /*echo "this command has to be rework";
        die;
        //before, verify if it has a record with it nameMagic (with namespace)
        if (!Dvups_entity::where("this.name", $name)->count())
            return false;
        $de = Dvups_entity::where("this.name", $name)->first();*/
        try {
            $classmetadata = (array) $em->getClassMetadata($entitywithnamespace);
        }catch (Exception $e){
            try {
                $classmetadata = (array) $em->getClassMetadata("\\$classname");
            }catch (Exception $exception){
                echo $e->getMessage()." AND ".$exception->getMessage();
                die();
            }
        }

        $classdevupsmetadata = [];

        $classdevupsmetadata["name"] = $name;
        foreach ($classmetadata["fieldMappings"] as $field) {
            if (in_array($field["fieldName"], ["created_at", "updated_at", "deleted_at",]))
                continue;

            $length = "";
            if ($field["length"])
                $length = $field["length"];

            $nullable = "not";
            if ($field["nullable"])
                $nullable = "default";

            $dvfield = [
                "name" => $field["fieldName"],
                "visibility" => $field["fieldName"],
                "datatype" => $field["type"],
                "size" => $length,
                "nullable" => $nullable,
                "formtype" => $field["fieldName"],
            ];
            $classdevupsmetadata["attribut"][] = $dvfield;
        }

        foreach ($classmetadata["associationMappings"] as $field) {
            $dvfield = [
                "entity" => $field["fieldName"],
                "cardinality" => "manyToOne",
                "nullable" => "not",
                "ondelete" => "cascade",
                "onupdate" => "cascade"
            ];
            $classdevupsmetadata["relation"][] = $dvfield;
        }

        $contenu = json_encode($classdevupsmetadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!$sync) {
            if (!file_exists('Core')) {
                mkdir('Core', 0777);
            }

            GeneratorFileGuard::writeEntityCoreJson('Core/' . $name . 'Core.json', $contenu);
        }
        if ($sync && false) {
            $curl = curl_init();

            $data = array(
                CURLOPT_URL => __toolrad_server . "entity.sync?project=" . __project_id . "&entity=$name&api_key=" . __toolrad_api_key,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => '',
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => 0,
                CURLOPT_FOLLOWLOCATION => true,
                //CURLOPT_FAILONERROR => true,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => 'POST'
            );

            $data[CURLOPT_POSTFIELDS] = json_encode(["entity" => [
                "name" => $name,
                "jsondata" => $contenu,
            ]]);

            curl_setopt_array($curl, $data);
            //$response = curl_exec($curl);
            curl_close($curl);

            echo " $name > entity well synchronized\n ";
            //if($this->_log)
            //\DClass\lib\Util::log(date("Y-m-d H:i:s") . __LINE__ . $response, "log_sync_toolrad");

        }

    }


    /* CREATION OF POSTMANDOC */

    public function postmandocGenerator($entityname)
    {
        require ROOT . 'src/requires.php';
        global $em;

        $classmetadata = (array)$em->getClassMetadata("\\" . $entityname);

        $name = strtolower($entityname);

        $postmandoc = [
            "url" => "{{base_url}}create.$name",
            "lazyloading" => "{{base_url}}lazyloading.$name?dfilters=on&per_page=10&next=1",
            "raw" => [$name => []],
            "formdata" => [],
        ];
        $classdevupsmetadata["name"] = $name;

        foreach ($classmetadata["fieldMappings"] as $field) {
            if (in_array($field["fieldName"], ["created_at", "updated_at", "deleted_at",]))
                continue;

            $postmandoc["raw"][$name][$field["fieldName"]] = "";
            $postmandoc["formdata"][$name . "_form[{$field["fieldName"]}]"] = "";
        }

        foreach ($classmetadata["associationMappings"] as $field) {

            $postmandoc["raw"][$name][$field["fieldName"] . ".id"] = 1;
            $postmandoc["formdata"][$name . "_form[{$field["fieldName"]}.id]"] = 1;

        }
        if (!file_exists('PostmanDoc')) {
            mkdir('PostmanDoc', 0777);
        }

        $contenu = json_encode($postmandoc);
        GeneratorFileGuard::write('PostmanDoc/' . $name . '_pmd.json', $contenu);
    }

    /* CREATION DU FORM */

    public function formGenerator($entity, $listmodule, $component = null, $module = null)
    {

        $name = strtolower($entity->name);
        $traitement = new Traitement();

        /* if($name == 'utilisateur')
          return 0; */
        $field = '';
        unset($entity->attribut[0]);

        foreach ($entity->attribut as $attribut) {

            if ($attribut->formtype == "none")
                continue;

            $field .= "
            \$this->fields['" . $attribut->name . "'] = [
                \"label\" => t('" . $entity->name . "." . $attribut->name . "'), \n";

            if ($attribut->nullable == 'default') {
                $field .= "\t\t\tFH_REQUIRE => false,\n ";
            }

            if ($attribut->formtype == 'text' or $attribut->formtype == 'float') {
                $field .= "\t\t\t\"type\" => FORMTYPE_TEXT, 
                \"value\" => \$this->" . $name . "->" . $attribut->name . ", ";
            } elseif ($attribut->formtype == 'integer' or $attribut->formtype == 'number') {
                $field .= "\t\t\t\"type\" => FORMTYPE_NUMBER, 
                \"value\" => \$this->" . $name . "->" . $attribut->name . ",  ";
            } elseif ($attribut->formtype == 'textarea') {
                $field .= "\t\t\t\"type\" => FORMTYPE_" . strtoupper($attribut->formtype) . ", 
                \"value\" => \$this->" . $name . "->" . $attribut->name . ", ";
            } elseif ($attribut->formtype == 'date') {
                $field .= "\t\t\t\"type\" => FORMTYPE_" . strtoupper($attribut->formtype) . ", 
                \"value\" => \$this->" . $name . "->" . $attribut->name . ", ";
            } elseif ($attribut->formtype == 'time') {
                $field .= "\t\t\t\"type\" => FORMTYPE_" . strtoupper($attribut->formtype) . ", 
                \"value\" => \$this->" . $name . "->" . $attribut->name . ", ";
            } elseif ($attribut->formtype == 'datetime') {
                $field .= "\t\t\t\"type\" => FORMTYPE_" . strtoupper($attribut->formtype) . ", 
                \"value\" => \$this->" . $name . "->" . $attribut->name . ", ";
            } elseif ($attribut->formtype == 'datepicker') {
                $field .= "\t\t\t\"type\" => FORMTYPE_" . strtoupper($attribut->formtype) . ", 
                \"value\" => \$this->" . $name . "->" . $attribut->name . ", ";
            } elseif ($attribut->formtype == 'radio') {
                $field .= "\t\t\t\"type\" => FORMTYPE_" . strtoupper($attribut->formtype) . ",
                \"value\" => \$this->" . $name . "->" . $attribut->name . ",
                \"options\" => \\" . ucfirst($name) . "::$" . $attribut->name . "s,
                ";
            } elseif ($attribut->formtype == 'select') {
                $field .= "\t\t\t\"type\" => FORMTYPE_" . strtoupper($attribut->formtype) . ",
                \"value\" => \$this->" . $name . "->" . $attribut->name . ",
                \"options\" => \\" . ucfirst($name) . "::$" . $attribut->name . "s,
                ";
            } elseif ($attribut->formtype == 'email') {
                $field .= "\t\t\t\"type\" => FORMTYPE_" . strtoupper($attribut->formtype) . ", 
                \"value\" => \$this->" . $name . "->" . $attribut->name . ", ";
            } elseif ($attribut->formtype == 'document') {
                $field .= "\t\t\t\"type\" => FORMTYPE_FILE,
                FH_FILETYPE => FILETYPE_" . strtoupper($attribut->formtype) . ",  
                \"value\" => \$this->" . $name . "->" . $attribut->name . ",
                \"src\" => \$this->" . $name . "->show" . ucfirst($attribut->name) . "(), ";
            } elseif ($attribut->formtype == 'video') {
                $field .= "\t\t\t\"type\" => FORMTYPE_FILE,
                \"filetype\" => FILETYPE_" . strtoupper($attribut->formtype) . ", 
                \"value\" => \$this->" . $name . "->" . $attribut->name . ",
                \"src\" => \$this->" . $name . "->show" . ucfirst($attribut->name) . "(), ";
            } elseif ($attribut->formtype == 'music') {
                $field .= "\"type\" => FORMTYPE_FILE,
                \"filetype\" => FILETYPE_" . strtoupper($attribut->formtype) . ", 
                \"value\" => \$this->" . $name . "->" . $attribut->name . ",
                \"src\" => \$this->" . $name . "->show" . ucfirst($attribut->name) . "(), ";
            } elseif ($attribut->formtype == 'image') {
                $field .= "\t\t\"type\" => FORMTYPE_FILE,
            \"filetype\" => FILETYPE_" . strtoupper($attribut->formtype) . ", 
            \"value\" => \$this->" . $name . "->" . $attribut->name . ",
            \"src\" => \$this->" . $name . "->show" . ucfirst($attribut->name) . "(), ";
            } else {
                $field .= "\"type\" => FORMTYPE_TEXT,
            \"value\" => \$this->" . $name . "->" . $attribut->name . ", ";
            }

            if (isset($attribut->lang) && $attribut->lang) {
                $field .= "\n\"lang\" => true,\n";
            }

            $field .= "
        ];\n";
        }

        if (!empty($entity->relation)) {
            foreach ($entity->relation as $relation) {

                $entitylink = $traitement->relation($listmodule, $relation->entity);
                if (is_null($entitylink))
                    continue;

                $entrel = ucfirst(strtolower($relation->entity));
                $key = 0;
                $enititylinkattrname = "id";
                $entitylink->attribut = (array)$entitylink->attribut;

                if (isset($entitylink->attribut[1])) {
                    $key = 1;
                    $enititylinkattrname = $entitylink->attribut[$key]->name;
                }

                // ETAPE 7.x : FQCN de l'entite relationnee si elle est deja
                // namespacee (meme logique que entityGenerator()/
                // relatedEntityFqcn()) - sinon repli bare. Le Form
                // satellite reutilise directement le resolveur centralise
                // EntityNaming::formFor() (meme recette que Controller::serve()).
                $relationEntityFqcn = $this->relatedEntityFqcn($relation->entity);
                $relationFormFqcn = \EntityNaming::formFor($relation->entity);

                if ($relation->cardinality == 'manyToOne') {
                    $field .= "
        \$this->fields['" . $relation->entity . ".id'] = [
            \"type\" => FORMTYPE_SELECT,
            \"value\" => \$this->" . $name . "->" . ($relation->entity) . "->id,
            \"label\" => t('" . $relation->entity . "'),
            \"options\" => \FormManager::Options_Helper('" . $enititylinkattrname . "', \\" . $relationEntityFqcn . "::allrows()),
        ];\n";
                } elseif ($relation->cardinality == 'oneToOne') {
                    $field .= "
        \$this->fields['" . $relation->entity . ".id'] = [
            \"type\" => FORMTYPE_INJECTION,
            FH_REQUIRE => true,
            \"label\" => t('entity." . $relation->entity . "'),
            \"imbricate\" => \\" . $relationFormFqcn . "::init(\$this->$name->" . ($relation->entity) . ")->buildForm()->renderForm(),
        ];\n";
                } elseif ($relation->cardinality == 'manyToMany') {
                    $field .= "
        \$this->fields['" . $relation->entity . "::values'] = [
            \"type\" => FORMTYPE_CHECKBOX,
            \"values\" => \$this->" . $name . "->inCollectionOf('" . ucfirst($relation->entity) . "'),
            \"label\" => t('" . $relation->entity . "'),
            \"options\" => \FormManager::Options_Helper('" . $enititylinkattrname . "', \\" . $relationEntityFqcn . "::allrows()),
        ];\n";
                }
            }
        }
        $ucfirstname = ucfirst($name);

        // ETAPE 5.2 (v8.0) - LOT 9 : namespace declaration (TODO.md "LOT 9").
        // ETAPE 7.x : plus de class_alias() pour une generation neuve -
        // voir le commentaire equivalent dans entityGenerator().
        $namespaceDecl = "";
        if ($component && $module) {
            $namespaceDecl = "\nnamespace " . $component . "\\" . ucfirst($module) . "\\Form;\n";
        }
        $entityFqcn = $this->selfFqcn($name, 'Entity', $component, $module);

        $contenu = "<?php \n
        $namespaceDecl

use Genesis as g;

class " . ucfirst($name) . "Form extends \FormManager{

    public \$$name;

    public static function init(\\" . $entityFqcn . " \$$name, \$action = \"\"){
        \$fb = new " . $ucfirstname . "Form(\$$name, \$action);
        \$fb->$name = \$$name;
        return \$fb;
    }

    public function buildForm()
    {
    
        " . $field . "
           
        return  \$this;
    
    }

    public static function renderWidget($" . "id = null, $" . "action = \"create\")
    {
        \Genesis::renderView(\"" . $name . ".formWidget\", self::getFormData($" . "id, $" . "action));
    }

}
    ";
        GeneratorFileGuard::write('Form/' . ucfirst($name) . 'Form.php', $contenu);
    }

    /* CREATION DU FORM FIELD */

    private function formwidget($entity, $listmodule, $onetoone = true)
    {
        $field = '';
        $traitement = new Traitement();
        $name = strtolower($entity->name);

        foreach ($entity->attribut as $attribut) {

            if ($attribut->formtype == "none")
                continue;

            $field .= "<div class='form-group'>
                <label for='" . $attribut->name . "'>{{t('" . $entity->name . "." . $attribut->name . "')}}</label>
            ";

//            if ($attribut->nullable == 'default') {
//                $field .= "\tFH_REQUIRE => false,\n ";
//            }

            if ($attribut->formtype == 'text' or $attribut->formtype == 'float') {
                $field .= "\t<?= Form::input('" . $attribut->name . "', $" . $name . "->" . $attribut->name . ", ['class' => 'form-control']); ?>\n";
            } elseif ($attribut->formtype == 'input' or $attribut->formtype == 'number') {
                $field .= "\t<?= Form::integer('" . $attribut->name . "', $" . $name . "->" . $attribut->name . ", ['class' => 'form-control']); ?>\n";
            } elseif ($attribut->formtype == 'textarea') {
                $field .= "\t<?= Form::textarea('" . $attribut->name . "', $" . $name . "->" . $attribut->name . ", ['class' => 'form-control']); ?>\n";
            } elseif ($attribut->formtype == 'date') {
                $field .= "\t<?= Form::input('" . $attribut->name . "', $" . $name . "->" . $attribut->name . ", ['class' => 'form-control']); ?>\n";
            } elseif ($attribut->formtype == 'time') {
                $field .= "\t<?= Form::input('" . $attribut->name . "', $" . $name . "->" . $attribut->name . ", ['class' => 'form-control']); ?>\n";
            } elseif ($attribut->formtype == 'datetime') {
                $field .= "\t<?= Form::input('" . $attribut->name . "', $" . $name . "->" . $attribut->name . ", ['class' => 'form-control']); ?>\n";
            } elseif ($attribut->formtype == 'datepicker') {
                $field .= "\t<?= Form::input('" . $attribut->name . "', $" . $name . "->" . $attribut->name . ", ['class' => 'form-control']); ?>\n";
            } elseif ($attribut->formtype == 'radio') {
                $field .= "\t<?= Form::radio('" . $attribut->name . "', " . ucfirst($name) . "::$" . $attribut->name . "s, $" . $name . "->" . $attribut->name . ", ['class' => 'form-control']); ?>\n";
            } elseif ($attribut->formtype == 'select') {
                $field .= "\t<?= Form::select('" . $attribut->name . "', " . ucfirst($name) . "::$" . $attribut->name . "s, $" . $name . "->" . $attribut->name . ", ['class' => 'form-control']); ?>\n";
            } elseif ($attribut->formtype == 'email') {
                $field .= "\t<?= Form::email('" . $attribut->name . "', $" . $name . "->" . $attribut->name . ", ['class' => 'form-control']) ?>\n";
            } elseif (in_array($attribut->formtype, ['document', 'image', 'musique', 'video'])) {

                $field .= "\t<?= Form::filepreview($" . $name . "->" . $attribut->name . ",
                $" . $name . "->show" . ucfirst($attribut->name) . "(),
                 ['class' => 'form-control'], 'image') ?>\n";

                if ($attribut->formtype == 'document') {
                    $field .= "\t<?= Form::file('" . $attribut->name . "', 
                $" . $name . "->" . $attribut->name . ",
                 ['class' => 'form-control'], 'document') ?>\n";
                } elseif ($attribut->formtype == 'video') {
                    $field .= "\t<?= Form::file('" . $attribut->name . "', 
                $" . $name . "->" . $attribut->name . ",
                 ['class' => 'form-control'], 'video') ?>\n";
                } elseif ($attribut->formtype == 'music') {
                    $field .= "\t<?= Form::file('" . $attribut->name . "', 
                $" . $name . "->" . $attribut->name . ",
                 ['class' => 'form-control'], 'audio') ?>\n";
                } elseif ($attribut->formtype == 'image') {
                    $field .= "\t<?= Form::file('" . $attribut->name . "', 
                $" . $name . "->" . $attribut->name . ",
                '',
                 ['class' => 'form-control'], 'image') ?>\n";

                }
            } else {
                $field .= "\t<?= Form::input('" . $attribut->name . "', $" . $name . "->" . $attribut->name . ", ['class' => 'form-control']) ?>\n";

            }

            $field .= " </div>\n";
        }

        if (!empty($entity->relation)) {
            foreach ($entity->relation as $relation) {

                $entitylink = $traitement->relation($listmodule, $relation->entity);

                $enititylinkattrname = "id";
                $entitylink->attribut = (array)$entitylink->attribut;

                if (isset($entitylink->attribut[1])) {
                    $key = 1;
                    $enititylinkattrname = $entitylink->attribut[$key]->name;
                }

                $field .= "<div class='form-group'><label for='" . $relation->entity . "'>" . ucfirst($relation->entity) . "</label>";

                if ($relation->cardinality == 'manyToOne') {
                    $field .= "
                    <?= Form::select('" . $relation->entity . "', 
                    FormManager::Options_Helper('" . $enititylinkattrname . "', " . ucfirst($relation->entity) . "::allrows()),
                    $" . $name . "->get" . ucfirst($relation->entity) . "()->getId(),
                    ['class' => 'form-control']); ?>\n";

                } elseif ($relation->cardinality == 'oneToOne' && $onetoone) {
                    $field .= "<?php $" . $relation->entity . " = $" . $name . "->get" . ucfirst($relation->entity) . "(); ?>";
                    $field .= "
                    <?= Form::imbricate($" . $relation->entity . ") ?>";
                    $field .= $this->formwidget($entitylink, $listmodule, false);
                    $field .= "<?= Form::closeimbricate() ?>\n";
                } elseif ($relation->cardinality == 'manyToMany') {
                    //FormManager::Options_ToCollect_Helper('name', new Dvups_right(), $dvups_role->getDvups_right()
                    $field .= "
                    <?= Form::checkbox('" . $relation->entity . "', 
                    FormManager::Options_Helper('" . $enititylinkattrname . "', " . ucfirst($relation->entity) . "::allrows()),
                    $" . $name . "->inCollectionOf('" . ucfirst($relation->entity) . "'),
                    ['class' => 'form-control']); ?>\n";
                }

                $field .= " </div>
            ";
            }
        }

        return $field;

    }


    /* CREATION DU FORM FIELD */

    private function detailwidget($entity, $listmodule, $onetoone = true, $mother = false)
    {

        $name = strtolower($entity->name);
        //$detailview = DvAdmin::builddetaildatatable($entity, $listmodule, $onetoone, $mother);
        //return $field;
        return "
        <div class=\"col-lg-12 col-md-12\">
                <?= " . ucfirst($name) . "Table::init()
                ->builddetailtable()
                ->renderentitydata($" . $name . "); ?>
        </div>
			";

    }

    public function detailWidgetGenerator($entity, $listmodule)
    {

        $name = strtolower($entity->name);

        /* if($name == 'utilisateur')
          return 0; */
        unset($entity->attribut[0]);
        $contenu = $this->detailwidget($entity, $listmodule);

        GeneratorFileGuard::write('Resource/views/' . $name . '/detail.blade.php', $contenu);
    }

    public function formWidgetGenerator($entity, $listmodule)
    {

        $name = strtolower($entity->name);

        /* if($name == 'utilisateur')
          return 0; */
        unset($entity->attribut[0]);
        $field = $this->formwidget($entity, $listmodule);

        $contenu = "
    <?php //use dclass\devups\Form\Form; ?>
    <?php //Form::addcss(" . ucfirst($name) . " ::classpath('Resource/js/" . $name . "')) ?>
    
    <?= Form::open($" . $name . ", [\"action\"=> \"$" . "action\", \"method\"=> \"post\"]) ?>

     " . $field . "
       
    <?= Form::submitbtn(\"save\", ['class' => 'btn btn-success btn-block']) ?>
    
    <?= Form::close() ?>
    
    <?= Form::addDformjs() ?>    
    <?= Form::addjs(" . ucfirst($name) . "::classpath('Resource/js/" . $name . "Form')) ?>
    ";

        if (!file_exists('Resource/views/admin/' . $name . ''))
            mkdir('Resource/views/admin/' . $name . '', 777, true);

        GeneratorFileGuard::write('Resource/views/admin/' . $name . '/formWidget.blade.php', $contenu);
    }

    /* CREATION DU DAO */

}
