<?php

namespace dclass\devups\Datatable;

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

use admin\generator\TableTemplateRender;
use dclass\devups\Datatable\TableRow;
use DClass\lib\Util;
use Request;

/**
 * Description of Datatable
 *
 * @author Aurelien Atemkeng
 */
class Datatable extends Lazyloading
{

    use TableTemplateRender;

    protected $actionDropdown = true;
    private $filterParam = [];
    protected $base_url = "";
    protected $isFrontEnd = false;

    protected $entity = null;
    protected $class;

    protected $html = "";
    protected $lazyloading = "";
    protected $noidentity = false;
    protected $tablefilter = "";
    public $entity_id;
    public $pagination = 0;
    public $paginationcustom = [];
    protected $editAction = null;
    protected $datatablemodel = []; // describe the model of the table (available column and metadata of row)
    protected $header = []; // describe the model of the table (available column and metadata of row)
    protected $tablebody = "";

    public $trattribut_callback = null;

    protected $topactions = [];
    protected $groupactions = [];
    protected $customactions = [];
    protected $rowaction = [];
    protected $mainrowaction = "edit";
    protected $mainrowactionbtn = "";

    protected $groupaction = true;
    protected $searchaction = true;
    protected $enablepagination = true;
    protected $enabletopaction = true;
    protected $enablecolumnaction = true;
    protected $per_pageEnabled = true;
    protected $defaulttopaction = true;

    protected $openform = "";
    protected $closeform = "";

    protected $qbcustom = null;

    protected $pagejump = 10;
    public $per_page = 10;
    protected $order_by = "";

    protected $additionnalrow = [];
    protected $isRadio = false;

    public function __construct($entity = null, $datatablemodel = [])
    {

        if ($entity) {
            $this->entity = $entity;
            $global_config = require ROOT.'config/dvups_configurations.php';
//            dv_dump(get_class($this->entity), $global_config);
            $dentity = $global_config["" . \Model::shortClassName($this->entity)];
            $this->class = strtolower($dentity['name']);
//            $this->class = strtolower(get_class($this->entity));

//            $dentity = \Dvups_entity::getbyattribut("this.name", $this->class);
            $this->base_url = '/admin/'.$dentity['path'].'';

            $this->renderDefaultGroupAction();

            $this->qbcustom = new \QueryBuilder($entity);
        }
        $this->id_lang = \Dvups_lang::defaultLang()->id;
        $this->createaction = [
            //'type' => 'btn',
            'content' => '<i class="fa fa-plus" ></i> ' . t('create'),
            'class' => 'btn btn-success',
            'action' => 'onclick="model._new(this, \'' . $this->class . '\')"',
            'habit' => 'stateless',
            'modal' => 'data-toggle="modal" ',
        ];
        // applique ici, pas comme defaut de
        // propriete dans TableTemplateRender.php (t() y est interdit,
        // "Constant expression contains invalid operations") - suit le
        // meme patron que createaction juste au-dessus. fa-close -> fa-times
        // : fa-close n'existe pas en FA5 (0 occurrence de .fa-close:before
        // dans main.css), fa-times existe (1 occurrence) - le bouton de
        // suppression de chaque ligne de chaque liste n'avait donc pas
        // d'icone.
        // 'class' porte desormais la vraie
        // classe Bootstrap (depuis $this->btnedit_class/btnview_class/
        // btndelete_class du trait TableTemplateRender), pas un mot-cle
        // semantique ("edit"/"show"/"delete") a retraduire ailleurs.
        // Mesure avant d'ecrire : ce mot-cle n'avait aucun autre usage
        // dans tout dclass/ (grep sur ["class"] des tableaux de rowaction)
        // ni comme selecteur CSS/JS (.edit/.show/.delete n'apparaissent
        // nulle part comme classe ciblee) - seul AdminTemplateGenerator
        // le relisait, via un tableau $actionclass en dur qui ecrasait
        // tout. Ce tableau en dur est retire de AdminTemplateGenerator.php
        // (voir ce fichier) ; la classe vient desormais d'une seule
        // source, ces proprietes du trait.
        $this->defaultaction = [
            "edit" => [
                'content' => '<i class="fa fa-edit" ></i> ' . t('edit'),
                'class' => $this->btnedit_class,
                'action' => '',
                'habit' => 'stateless',
                'modal' => 'data-toggle="modal" ',
            ],
            "show" => [
                'content' => '<i class="fa fa-eye" ></i> ' . t('show'),
                'class' => $this->btnview_class,
                'action' => '',
                'habit' => 'stateless',
                'modal' => 'data-toggle="modal" ',
            ],
            "delete" => [
                'content' => '<i class="fa fa-times" ></i> ' . t('delete'),
                'class' => $this->btndelete_class,
                'action' => '',
                'habit' => 'stateless',
                'modal' => 'data-toggle="modal" ',
            ],
        ];


    }

    public function Qb($callback) //\QueryBuilder $qb
    {
        if (is_callable($callback))
            $callback($this->qbcustom);

        return $this;
    }

    public function top_action()
    {

        $top_action = '';
        foreach ($this->topactions as $topaction) {

            if (method_exists($this->class, $topaction . "Action") && $result = call_user_func(array($this->class, $topaction . "Action"))) {
                if (is_array($result))
                    $top_action .= implode('', $result);
                else
                    $top_action .= $result;
            } else
                $top_action .= $topaction;

        }

        if (getadmin()->getId()) {
            if (!$this->defaulttopaction)
                return $top_action;

            $entityrigths = ['create'];
//            $entityrigths = \Dvups_entity::getRigthOf($this->class);

            if ($entityrigths) {
                // first we check if create action is available for the entity
                if (in_array('create', $entityrigths)) {

                    $top_action .= '<button type="button" class="btn-sm ' . $this->createaction["class"] . '" ' . $this->createaction["action"] . ' >' . $this->createaction["content"] . '</button>';

                }
            } elseif (isset($_SESSION[dv_role_permission])) {
                if (in_array('create', $_SESSION[dv_role_permission])) {
                    if (is_string($this->createaction))
                        $top_action .= $this->createaction;
                    else
                        $top_action .= '<button type="button" class="btn-sm ' . $this->createaction["class"] . '" ' . $this->createaction["action"] . ' >' . $this->createaction["content"] . '</button>';
                } else {
                    $top_action .= "<span class='alert alert-info' ></span>";
                }
            }
        }

//        $top_action .= ' <button type="button" onclick="ddatatable._reload()"  class="btn btn-primary" >
// <i class="fa fa-retweet"></i> Reload</button>
// ';
        /*
         *
         */
        if (getadmin()->getId()) {
            $top_action .= \AdminTemplateGenerator::optionImport($this->class);
            /*$top_action .= '<div class="btn-group" role="group">
    <button id="btnGroupDrop1" type="button" class="btn btn-secondary dropdown-toggle"  data-bs-toggle="dropdown" aria-expanded="false" >
      <i class="fa fa-angle-down"></i> options
    </button>
    <div class="dropdown-menu text-left" aria-labelledby="btnGroupDrop1">

        <button data-entity="' . $this->class . '" type="button" onclick="ddatatable._import(this, \'' . $this->class . '\')" class="  btn btn-default btn-block" >
            <i class="fa fa-arrow-up"></i> Import csv
        </button>
    </div>
  </div>';*/
        }

        return $top_action;

    }

    public function setDefaultAction($action, $callback)
    {
        if (!in_array($action, ["edit", "show", "delete"]))
            dv_dump("available action key are edit , show, delete");

        $this->defaultaction[$action] = $callback;
    }

    private function getaction($entity, $actionkey, $method, $entityrigths)
    {
        if (isset($this->defaultaction[$actionkey]) && in_array($method, $entityrigths)) {

//            dv_dump($this->defaultaction, $actionkey, $method, $entityrigths);
            if (in_array($method, ['update', 'delete'])) {

//            if (in_array($method, $_SESSION[dv_role_permission])) {
                $method = $actionkey . 'Action';
                if (method_exists($entity, $method)) {
                    $result = call_user_func(array($entity, $method), $this->defaultaction[$actionkey]);
                    if (!is_null($result))
                        $this->defaultaction[$actionkey] = $result;
                    else
                        $this->defaultaction[$actionkey]['action'] = 'onclick="model._' . $actionkey . '(\'' . $this->entity_id . '\', \'' . $this->class . '\', this)"';
                } else if (is_callable($this->defaultaction[$actionkey])) {
                    $this->defaultaction[$actionkey] = $this->defaultaction[$actionkey]($entity);
                } elseif ($actionkey == 'show')
                    return " ";
                else
                    $this->defaultaction[$actionkey]['action'] = 'onclick="model._' . $actionkey . '(\'' . $this->entity_id . '\', \'' . $this->class . '\', this)"';

                return $this->defaultaction[$actionkey];

            }
        }
    }

    public function actionListView($entity)
    {

        if ($this->isFrontEnd) {
            return 1;
        }

        // can('action', $this->class) : API unique d'autorisation
        // (dclass/dvups_functions.php), compilee par role depuis
        // dvups_privilege/dvups_action. Le role "admin" voit toujours tous
        // les boutons (bypass maitre, voir can()).
        $entityrigths = array_values(array_filter(
            ['read', 'update', 'delete'],
            fn($action) => can($action, $this->class)
        ));

        if ($entityrigths) {
            $this->rowaction[] = $this->getaction($entity, "edit", 'update', $entityrigths);

            $this->rowaction[] = $this->getaction($entity, "show", 'read', $entityrigths);
            $this->rowaction[] = $this->getaction($entity, "delete", 'delete', $entityrigths);


            if (isset($this->defaultaction[$this->mainrowaction]))
                $this->mainrowactionbtn = $this->defaultaction[$this->mainrowaction];
            else
                $this->mainrowactionbtn = $this->defaultaction["edit"];

            return true;

        } elseif (isset($_SESSION[dv_role_permission])) {
            $entityrigths = $_SESSION[dv_role_permission];

            $this->rowaction[] = $this->getaction($entity, "edit", 'update', $entityrigths);
            $this->rowaction[] = $this->getaction($entity, "show", 'read', $entityrigths);
            $this->rowaction[] = $this->getaction($entity, "delete", 'delete', $entityrigths);

            if (isset($this->defaultaction[$this->mainrowaction]))
                $this->mainrowactionbtn = $this->defaultaction[$this->mainrowaction];
            else
                $this->mainrowactionbtn = $this->defaultaction["edit"];

            return true;
            //}
        } else {
            return false;
        }

    }

    public function setpagination($enable = true)
    {
        $this->paginationenabled = $enable;
        return $this;
    }

    public function disableColumnAction()
    {
        $this->searchaction = false;
        $this->columnaction = false;
        $this->enablecolumnaction = false;
        return $this;
    }

    public function renderTopaction($baseurl = null)
    {
        $headaction = "";
        if ($this->enabletopaction)
            $headaction = $this->top_action();

        if ($baseurl)
            $this->base_url = $baseurl;
        return "<div class='dv-top-action' data-entity='" . $this->class . "' data-route='" . $this->base_url . "' >" . $headaction . "</div>";
    }

    public function renderOption()
    {

        $headaction = "";
        if ($this->enabletopaction)
            $headaction = $this->top_action();

        $groupaction = "";
        if ($this->groupaction) {
            $groupaction = $this->groupactionbuilder();
        }

        $html = $this->renderTopOptionAction($groupaction, $headaction);

        $html .= ' ';//.$this->openform;

        return $html;

    }

    /**
     * ETAPE 5.2 (v8.0) : eager-join implicite pour les colonnes datatable
     * sur une relation manyToOne (notation pointee 'relation.field'), pour
     * eviter que l'objet relation reste un "stub" (seul id hydrate) a
     * l'affichage. Aucune jointure SQL supplementaire : QueryBuilder joint
     * deja toutes les relations manyToOne par defaut (initdefaultjoin()),
     * with() ne fait qu'ajouter des colonnes au SELECT existant.
     *
     * Reprend la meme priorite et le meme parsing que l'affichage
     * (tablebodybuilder()/getTableEntityBody()) : get > value > cle directe,
     * en excluant les notations speciales (src:, Collection::entity.field)
     * qui ne correspondent pas a une simple relation manyToOne.
     */
    private function deriveImplicitRelationWith()
    {
        if (!$this->qbcustom)
            return;

        $groupedfields = [];

        foreach ($this->datatablemodel as $attrib => $valuetd) {

            if (!is_array($valuetd) || isset($valuetd['sql']) || isset($valuetd['get']))
                continue;

            if (isset($valuetd['value'])) {
                if (is_callable($valuetd['value']))
                    continue;
                $path = $valuetd['value'];
            } else {
                $path = $attrib;
            }

            $path = explode("|", $path)[0];
            $join = explode(".", $path);

            if (!isset($join[1]))
                continue;

            if (strpos($join[0], "::") !== false || strpos($join[0], ":") !== false)
                continue;

            // ETAPE 5.2 (v8.0) : un champ traduit (dvtranslate) n'est pas
            // une colonne SQL directe sur la table de la relation (il vit
            // dans <table>_lang, assemble par GROUP_CONCAT) - with() y
            // produirait "Unknown column". On ne derive que pour les
            // champs qui ne sont PAS dans dvtranslated_columns de la classe
            // relation (resolue via le meme nom que l'appel getX() existant,
            // insensible a la casse comme toute classe PHP).
            if ($this->isTranslatedRelationColumn($join[0], $join[1]))
                continue;

            // la jointure par defaut (initdefaultjoin()) utilise le nom de
            // table (classe en minuscule) comme alias - 'Tree_item.name'
            // (casse respectee pour l'appel getTree_item()) doit donc
            // devenir 'tree_item' pour matcher l'alias SQL reel, sinon
            // "Unknown column" (1054).
            $relation = strtolower($join[0]);
            $groupedfields[$relation][] = $join[1];
        }

        foreach ($groupedfields as $relation => $fields) {
            $existing = $this->qbcustom->_with[$relation] ?? [];
            if (!is_array($existing))
                continue;
            $this->qbcustom->with($relation, array_values(array_unique(array_merge($existing, $fields))));
        }
    }

    private function isTranslatedRelationColumn($relationclass, $field)
    {
        if (!class_exists($relationclass))
            return false;

        try {
            $instance = new $relationclass();
        } catch (\Throwable $e) {
            return false;
        }

        return isset($instance->dvtranslated_columns) && in_array($field, $instance->dvtranslated_columns, true);
    }

    public function render()
    {

        foreach ($this->datatablemodel as $key => $value) {
            if (isset($value['sql'])) {
                $this->qbcustom->addColumn("".$value['sql'] . "", $key);
            }
        }

        $this->deriveImplicitRelationWith();

        $this->lazyloading($this->entity, $this->qbcustom, $this->order_by, $this->id_lang);

        $this->rowaction = [];
        if ($this->searchaction) {
            $this->openform = '<form id="datatable-form" action="#" method="get" >';
            $this->closeform = '</form>';
        }

        $headaction = $this->renderOption();

        $html = <<<EOF

        $headaction
EOF;

        $html .= ' ';//.$this->openform;

        //$html .= $this->tableoption();

        $theader = $this->headerbuilder();

        if (!$this->listentity) {
            $tbody = $this->emptyStateRow();
        } else
            $tbody = $this->tablebodybuilder();

        $newrows = "";
        if (!empty($this->additionnalrow)) {
            $newrows = $this->rowbuilder();
        }

        $filterParam = "";
        if (!empty($this->filterParam)) {
            foreach ($this->filterParam as $key => $value)
                $filterParam .= "&$key=$value";
            //$filterParam = "&" . implode("&", $this->filterParam);
        }

        /*if (!$this->base_url) {
            $dentity = \Dvups_entity::select()->where("this.name", $this->class)->getInstance();
            $this->base_url = path('src/' . strtolower($dentity->dvups_module->project) . '/' . $dentity->dvups_module->name . '/');
        }*/
        if ($this->entity->dvtranslate)
            $lang = "data-lang='&lang=" . \Dvups_lang::getattribut("iso_code", $this->id_lang) . "'";
        else
            $lang = "";
        $html .= $this->templateTable($lang, $this->per_page, $filterParam, $this->base_url, $this->class, $theader, $tbody, $newrows)/* '<div class="  ' . $this->responsive . '">
        <table id="dv_table" ' . $lang . ' data-perpage="' . $this->per_page . '" data-filterparam="' . $filterParam . '" data-route="' . $this->base_url . '" data-entity="' . $this->class . '"  class="dv_datatable ' . $this->table_class . '" >'
            . '<thead>' . $theader['th'] . $theader['thf'] . '</thead>'
            . '<tbody>' . $tbody . '</tbody>'
            . '<tfoot>' . $newrows . '</tfoot>'
            . '</table></div>'*/;

        //$this->html .= self::renderListViewUI($this->lazyloading['listEntity'], $header, $action, $defaultaction, $searchaction);
        if ($this->enablepagination)
            $html .= '<div class="card-footer">' . $this->paginationbuilder() . '</div>';

        $html .= "";//</div> $this->closeform.

        return '<div id="dv_' . $this->class . '_table" class="dv_datatable_container dt-bootstrap4 card card-rounded" >' . $html . '</div>
' //. $this->dialogBox()
            ;

    }

    public function dialogBox()
    {
//        return \Genesis::getView("default.dialog", [
//            'title'=> ''
//        ]);
        return ' <div id="' . $this->class . 'box" class="swal2-container swal2-fade swal2-shown" style="display:none; overflow-y: auto;">
                    <div role="dialog" aria-labelledby="swal2-title" aria-describedby="swal2-content" class="swal2-modal swal2-show dv_modal" tabindex="1"
                         style="">
                        <div class="main-card mb-3 card  box-container">
                            <div class="card-header">.
            
                                <button onclick="model._dismissmodal()" type="button" class="swal2-close" aria-label="Close this dialog" style="display: block;">×</button>
                            </div>
                            <div class="card-body"></div>
                        </div>
            
                    </div>
                </div>';
    }

    /**
     * ETAPE 8.11 (v8.1) : limite connue, non corrigee - si $param est une
     * entite a cle composite (voir ModelTrait::entityIdentifier()),
     * $param->getId() renvoie un tableau colonne => valeur (cf.
     * Model::getId()) et non un scalaire : la cle de filtre construite ici
     * ("<class>.id:eq" => tableau) ne correspond a aucune colonne SQL
     * reelle et le filtre echoue silencieusement (aucune ligne filtree,
     * pas d'erreur). Filtrer un Datatable PAR une entite a cle composite
     * n'est donc pas supporte - aucun besoin concret aujourd'hui (zero
     * entite composite en production), documente pour que ca ne surprenne
     * pas un futur appelant plutot que corrige a l'aveugle.
     */
    public function addFilterParam($param, $value = null)
    {
        if (is_object($param))
            $this->filterParam[strtolower(\Model::shortClassName($param)) . ".id:eq"] = $param->getId();
        elseif (is_array($param)) {
            foreach ($param as $key => $value)
                $this->filterParam[$key] = $value;
        } else
            $this->filterParam[$param] = $value;

        return $this;
    }

    public function setModel($name)
    {
        $this->filterParam["tablemodel"] = $name;

        return $this;
    }

    private function tableoption()
    {

        $html = '<div class="col-lg-12 col-md-12">';

        $html .= $this->perpagebuilder();

        $html .= "</div>";

        return $html;
    }

    /**
     * @param bool $sure
     */
    public function addgroupaction($action)
    {
        $this->groupaction = true;
        $this->groupactions[] = $action;

        return $this;
    }

    public function enablegroupaction($enable = true)
    {
        $this->groupaction = $enable;
        return $this;
    }

    public function addrow(TableRow $row)
    {
        $this->additionnalrow[] = $row;
        return $this;
    }

    private function rowbuilder()
    {
        $tr = [];
        foreach ($this->additionnalrow as $row) {
            $tr[] = $row->getHtml($this->groupaction);
        }

        return implode("", $tr);
    }

    public function disabledefaultgroupaction()
    {
        $this->defaultgroupaction = "";
        return $this;
    }

    private function groupactionbuilder()
    {

        if ($this->isRadio)
            return "";

        $customaction = [];
        foreach ($this->groupactions as $action) {
            //$customaction[] = "<span id='".$action["id"]."' class=\"btn btn-info\" >".$action["label"]."</span>";
            if (is_callable($action))
                $customaction[] = $action(); //, $param)
            else if (is_string($action))
                $customaction[] = $action; //, $param)
            else
                $customaction[] = call_user_func(array($this->class, $action . "Groupaction")); //, $param)
        }

        return '

<div class="btn-group d-inline-block dropdown" role="group">
    <button type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="true" class="btn-shadow dropdown-toggle btn btn-light">
        Action group  
    </button>
    <div tabindex="-1" role="menu" aria-hidden="true" class="dropdown-menu dropdown-menu-right" x-placement="bottom-end" style="position: absolute; will-change: transform; top: 0px; left: 0px; transform: translate3d(-131px, 33px, 0px);">
      ' . implode("", $customaction) . '
      ' . $this->defaultgroupaction . '
    </div>
  </div>
           ';

    }

    public function setjumppage($jump = 10)
    {
        $this->pagejump = $jump;
        return $this;
    }


    public function setperpage($nbjump = 10)
    {
        $this->per_page = $nbjump;
        return $this;
    }

    public function disablepagination()
    {
        $this->enablepagination = false;
        //$this->per_page = "all";
        return $this;
    }

    public function enablefilter($val = true)
    {
        $this->searchaction = $val;
        return $this;
    }

    /*private function perpagebuilder()
    {

        if (!$this->per_pageEnabled)
            return "";

        $html = '
            <div data-notice="' . $this->pagination . '" class="col-lg-3 col-md-12 ">

        <label class=" " >' . t("Line to show") . '</label><br>';

        $html .= '<select id="dt_nbrow" class="form-control" style="width:100px; display: inline-block" onchange="ddatatable.setperpage(this.options[this.selectedIndex].value)" >';
        //$html .= '<option value="&next=' . $current_page . '&per_page=10" >10</option>';

        for ($i = 1; $i <= 10; $i++) {
            $html .= '<option value="' . $i * 10 . '" >' . $i * 10 . '</option>';
        }
        $html .= '<option selected value="' . $this->per_page . '" >' . $this->per_page . '</option>';
        $html .= '<option value="all" >All</option>';
        $html .= " </select>
    </div>";

        return $html;
    }*/

    public function paginationbuilder()
    {

        return \Genesis::getView("default.pagination",
            [
                "ll" => (object)$this->paginationData(),
                "entityname" => $this->class,
                "base_url" => $this->base_url,
                "perpage" => $this->perpagebuilder()
            ]);

    }

    public function getSingleRowRest($entity)
    {
        if ($entity->dvtranslated_columns)
            $entity->singlelang($this->id_lang);

        try{
            // ETAPE V : XTable::init() construit souvent le Datatable avec
            // l'entite potentiellement null recue en argument (au lieu
            // d'une instance fraiche) - qbcustom reste alors null (voir
            // Datatable::__construct()). "->where()" sur null leve un
            // \Error (pas une \Exception) en PHP8 : non rattrape par le
            // catch ci-dessous, il remontait en fatal 500 des qu'un
            // controleur appelait init() SANS argument avant
            // getSingleRowRest() (ex. Cmsresource apres upload d'image).
            // \Throwable couvre les deux, conformement a l'intention du
            // fallback deja ecrit juste en dessous.
            if (!$this->qbcustom)
                throw new \RuntimeException('qbcustom non initialise');
            // ETAPE 8.9 (v8.1) : entityIdentifier() (ModelTrait.php) plutot
            // que "this.id"/$entity->id en dur - couvre aussi une cle
            // composite (ex. Project_member), sans rien changer pour le cas
            // actuel (une seule colonne "id" sur toute entite existante,
            // where() avec une seule paire reste equivalent a l'ancien
            // appel).
            $identifier = $entity->entityIdentifier();
            $this->entity = count($identifier) === 1
                ? $this->qbcustom->where("this.id", $entity->id)->first()
                : $this->qbcustom->where($identifier)->first();
        }catch(\Throwable $e){
            $this->entity = $entity;
        }

        $this->class = \Model::shortClassName($entity);
        $this->listentity = [$this->entity];
        if ($this->template) {
            $this->classname = strtolower(\Model::shortClassName($entity));
            return $this->buildCustomView( $this->entity);
        }

        return [
            'row' => $this->tablebodybuilder(),
            'tablepagination' => $this->paginationbuilder()
        ];
        //return $this->tablebodybuilder();

    }

    public function exportCsv()
    {

        function filterData(&$str)
        {
            $str = preg_replace("/\t/", "\\t", $str);
            $str = preg_replace("/\r?\n/", "\\n", $str);
            if (strstr($str, '"')) $str = '"' . str_replace('"', '""', $str) . '"';
        }

        $keys = [];
        $entity = $this->entity;

        // if (Request::post("allcolumns")) {
        //     $keys = explode(',', $fields);
        //     //$columns = "$fields";
        // } else {
        //     $keys = Request::post("columns");
        // }
        $columns = [];// array_keys($this->datatablemodel);
        foreach ($this->datatablemodel as $key => $value) {
            $keys[] = $value['header'];
            if (isset($value['sql'])) {
                $this->qbcustom->addColumn("".$value['sql'] . "", $key);
            }else{
                $columns[] = $key;
            }
        }

        /*foreach ($this as $key => $val) {
            self::$dvkeys[] = 'id';
            if (in_array($key, self::$dvkeys) || is_array($val))
                continue;
            if (is_object($val)) {
                $keys[] = $key . '_id';
            } else
                $keys[] = $key;
        }*/

        $exportat = date("YmdHis");
        
        $_GET['per_page'] = 'all';
        Request::$uri_get_param['per_page'] = 'all';
        $dataexport = implode("\t", $keys) . "\n";
        (new \dclass\devups\Datatable\Lazyloading())->lazyloading($entity, $this->qbcustom, "", Request::post("idlang"), true)
            ->getRows(implode(",", $columns), function ($row, $classname) use (&$dataexport) {

                $dataexport .= implode("\t", array_values($row)) . "\n";

            });

        //$download = __env . "database/fixtures/" . $classname . "/" . $filename;
        //return compact('keys', "download");
        //$message = $classname . ": CSV generated with success";

        $fileName = $this->class . "_" . date('Y-m-d_H-i') . ".xls";
//        $excelData = file_get_contents(__DIR__ . "/../import/datalang.csv");

        header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
        header("Content-Disposition: attachment; filename=\"$fileName\"");

// Render excel data avec encodage UTF-16LE (BOM) pour une lecture parfaite des accents et tabulations sous MS Excel
        echo chr(255).chr(254).mb_convert_encoding($dataexport, 'UTF-16LE', 'UTF-8');

        exit;
    }

    public function getTableRest($datatablemodel = [])
    {

        if ($datatablemodel)
            $this->datatablemodel = $datatablemodel;

        foreach ($this->datatablemodel as $key => $value) {
            if (isset($value['sql'])) {
                $this->qbcustom->addColumn("".$value['sql'] . "", $key);
            }
        }

        $this->deriveImplicitRelationWith();

        $this->lazyloading($this->entity, $this->qbcustom, $this->order_by, $this->id_lang);

        // 'tablehead' ajoute ici, calcule par
        // le MEME headerbuilder() que render() (page complete) - une seule
        // source de verite pour la fleche de tri, qui lit deja
        // Request::get('order')/'orderjoin'. Seule la ligne d'en-tetes ($theader['th']) est
        // renvoyee, jamais $theader['thf'] (la ligne de filtre) : mesure
        // avant d'ecrire, comme demande - remplacer le thead ENTIER
        // detruirait les <input> de la ligne de filtre et leur valeur
        // tapee en cours (un champ non encore soumis, dans un autre champ
        // que celui qui a declenche la requete), puisque le nouveau HTML
        // serveur ne connait que ce qui a ete reellement soumis dans
        // l'URL de CETTE requete, pas la frappe en cours ailleurs dans le
        // formulaire.
        $theader = $this->headerbuilder();

        if (!$this->listentity) {

            return [
                'tablebody' => $this->emptyStateRow(),
                'tablehead' => $theader['th'],
                'tablepagination' => $this->paginationbuilder()
            ];

        }

        if(Request::get('dexport') == 1){
            $this->exportCsv();
        }

        if ($this->template) {
            $column = null;
            $view = "";
            $this->classname = strtolower(\Model::shortClassName($this->entity));
            foreach ($this->listentity as $i => $entity) {
                $view .= $this->buildCustomView($entity);
                if (!$column) {
                    continue;
                }
            }
            return [
                'tablebody' => $view,
                'tablepagination' => $this->paginationbuilder()
            ];
            //return $this->buildCustomView($entity);
        }

        return [
            'tablebody' => $this->tablebodybuilder(),
            'tablehead' => $theader['th'],
            'tablepagination' => $this->paginationbuilder()
        ];

    }

    /**
     * seul endroit qui construit l'etat vide - appele
     * par render() (page complete) et getTableRest() (reponse AJAX de
     * recherche/pagination/tri), qui en avaient chacun leur propre version
     * auparavant (render() ne mettait rien, getTableRest() appelait
     * une vue dont la condition etait inversee et dont la vraie table etait
     * commentee - au total, rien ne s'affichait jamais dans les deux cas).
     * Distingue liste reellement vide / recherche sans resultat via
     * Request::get('dfilters') - "on" seulement quand ddatatable.search()
     * a ete declenche (etabli en lisant ddatatable.js : le formulaire de
     * recherche inclut toujours un champ cache dfilters=on, soumis
     * uniquement par le bouton "search", jamais par une simple pagination).
     */
    private function emptyStateRow()
    {
        $colspan = count($this->datatablemodel);
        if ($this->groupaction)
            $colspan++;
        if ($this->enablecolumnaction)
            $colspan++;

        return \Genesis::getView('default.table', [
            'colspan' => $colspan,
            'searched' => Request::get('dfilters') == 'on',
        ]);
    }

    private function headerbuilder()
    {
        $thf = [];
        $th = [];
        $fields = [];
        if ($this->groupaction) {
            if (!$this->isRadio)
                $th[] = '<th><input onclick="ddatatable.checkall(this, \'' . $this->class . '\')" name="all" type="checkbox" class="checkall" ></th>';
            else
                $th[] = '<th></th>';

            $thf[] = '<th></th>';
        }

        foreach ($this->datatablemodel as $key => $valuetd) {
            $thforder = "";

            if (!isset($valuetd["value"]))
                $valuetd["value"] = $key;

            if (!isset($valuetd["directive"]))
                $valuetd["directive"] = "";

            $value = $valuetd["value"];
            if (is_callable($value)) {

                $thf[] = '<th '.$valuetd["directive"].' > </th>';

                $th[] = '<th '.$valuetd["directive"].'>' . $valuetd['header'] . $thforder . '</th>';
                continue;
            }
            if (!isset($valuetd["order"]))
                $valuetd["order"] = false;

            $thfvalue = '';
            $join = explode(".", $value);
            if (isset($join[1])) {
                //$thisfield = str_replace(".", "-", $value) . ":opt";
                $thisfield = $value . ":opt";
                if (!$this->searchaction) {
                } elseif (!isset($valuetd["search"])) {
                    $thfvalue = '<input name="' . $thisfield . '" value="" placeholder="' . $valuetd['header'] . '" class="form-control" >';
                } elseif (is_string($valuetd["search"])) {
                    $thfvalue = call_user_func(array($this->class, $valuetd["search"] . 'Search'), $thisfield);
                } elseif ($valuetd["search"]) {
                    $thfvalue = '<input name="' . $thisfield . '" value="" placeholder="' . $valuetd['header'] . '" class="form-control" >';
                }
//                else {
//                }

                if ($valuetd["order"]) {
                    $thforder = 'orderjoin=' . $value;
                }
                //$fields[] = str_replace(".", "-", $value) . ":join";
            } else {
                $thisfield = $value . ":opt";
                if (!$this->searchaction) {
                } elseif (!isset($valuetd["search"])) {
                    $thfvalue = '<input name="' . $thisfield . '" placeholder="' . $valuetd['header'] . '" value="" class="search-field form-control" >';

                } elseif (is_string($valuetd["search"])) {
                    $thfvalue = call_user_func(array($this->class, $valuetd["search"] . 'Search'), $thisfield);
                } else if ($valuetd["search"])
                    $thfvalue = '<input name="' . $thisfield . '" placeholder="' . $valuetd['header'] . '" value="" class="search-field form-control" >';

                if ($valuetd["order"])
                    $thforder = 'order=' . $value;

                //$fields[] = $value . ":attr";
            }
            $thf[] = '<th '.$valuetd["directive"].'>' . $thfvalue . '</th>';

            if ($valuetd["order"]) {
                // une seule fleche, qui reflete l'etat
                // REELLEMENT lisible au moment de ce rendu (pas devinee) :
                // ddatatable.js envoie "&order=value asc"/"&orderjoin=value
                // asc" en parametre GET brut (pas "dsort"/"dsortjoin", les
                // seuls noms que Lazyloading.php lit explicitement) - ce
                // sont les extract(Request::$uri_get_param) de
                // Lazyloading.php:300 qui recuperent "order"/"orderjoin"
                // sous forme de variable locale $order/$orderjoin. $order
                // (pas $orderjoin) est la seule des deux reinjectee dans la
                // requete SQL (orderby($order)) : le tri par colonne jointe
                // (orderjoin=) est donc deja silencieusement inoperant cote
                // SQL avant meme ce correctif - mesure, signale au rapport,
                // pas corrige (Lazyloading.php : lecture seule).
                //
                // Second etabli avant d'ecrire : ce theader n'est rendu
                // qu'une fois par page (render()) - toggleorder()/orderasc()/
                // orderdesc() (ddatatable.js, lecture seule) ne remplacent
                // jamais que le <tbody> de la reponse AJAX, et ne changent
                // jamais l'URL affichee - la fleche ci-dessous est donc
                // exacte pour CE rendu (reflete fidelement order/orderjoin
                // si deja present dans l'URL chargee), mais ne se mettra
                // JAMAIS a jour visuellement apres un clic tant que
                // ddatatable.js ne renvoie pas aussi un theader - a traiter
                // cote JavaScript. Pas une fausse indication :
                // une indication exacte mais qui restera presque toujours
                // neutre en pratique, et dite comme telle.
                $dv_sorticon = 'fa-sort';
                $dv_requestorder = isset($join[1]) ? \Request::get('orderjoin') : \Request::get('order');
                if ($dv_requestorder && stripos(trim($dv_requestorder), $value . ' ') === 0) {
                    $dv_sorticon = (stripos($dv_requestorder, 'desc') !== false) ? 'fa-sort-down' : 'fa-sort-up';
                }
                $th[] = '<th style="cursor: pointer;" '.$valuetd["directive"].' onclick="ddatatable.toggleorder(\'' . $this->class . '\', \'' . $thforder . '\')" ><div style="display: flex; align-items: center">' . $valuetd['header'] . ' <i class="fa ' . $dv_sorticon . '" ></i></div></th>';
            } else
                $th[] = '<th '.$valuetd["directive"].'>' . $valuetd['header'] . ' </th>';

        }

        if ($this->enablecolumnaction)
            $th[] = '<th>Action</th>';

        if ($this->searchaction) {
            if ($this->enablecolumnaction)
                $thf[] = '<th>'
                    . '<input name="dfilters" value="on" hidden >'
                    . '<button onclick="ddatatable.search(\'' . $this->class . '\', this)" class="' . $this->btnsearch_class . '" >' . t("search") . '</button> <button id="dcancel-search" onclick="ddatatable.cancelsearch()" type="reset" class="btn btn-light hidden" hidden >cancel</button>
                    <button onclick="ddatatable.exportData(\'' . $this->class . '\', this)" class="' . $this->btnsearch_class . '" >' . t("export") . '</button>
                    </th>';

            return ["th" => '<tr>' . implode(" ", $th) . '</tr>',
                "thf" => '<tr class="th-filter">' . implode(" ", $thf) . '</tr>'];
        } else {
            return ["th" => '<tr>' . implode(" ", $th) . '</tr>', "thf" => ''];
        }

    }

    public $template = "";
    public $viewdata = [];

    private function buildCustomView($entity)
    {

// todo: handle default action to send to the view
        $actionbutton = self::actionListView($entity);
        $customrowaction = $this->buildCustomAction($entity);

        return \Genesis::getView($this->template, [
                $this->classname => $entity,
                "defaultactions" => $this->defaultaction,
                "customactions" => $this->customactions,
            ] + $this->viewdata);
    }

    public function renderCustomBody($el = "", $directive = [], $column = null)
//    public function renderCustomBody($template = "", $column = null) 694610808
    {
        $collection = [];
//        if ($template)
//            $this->template = $template;

        if (!$this->template) {
            echo "you must specify a custom template!!";
            return;
        }

        $this->lazyloading($this->entity, $this->qbcustom, $this->order_by);

        $filterParam = "";
        if (!empty($this->filterParam)) {
            foreach ($this->filterParam as $key => $value)
                $filterParam .= "&$key=$value";
            //$filterParam = "&" . implode("&", $this->filterParam);
        }

//        $dentity = \Dvups_entity::select()->where("this.name", $this->class)->__getOne();
//        if ($this->base_url)
            $route = $this->base_url;
//        else
//            $route = $dentity->dvups_module->route();

        $directive = \Form::serialysedirective($directive);
        // data-perpage="' . $this->per_page . '" data-filterparam="' . $filterParam . '" data-route="' . $route . '" data-entity="' . $this->class . '"  class="dv_datatable ' . $this->table_class . '"
        echo '<div id="dv_' . $this->class . '_table" class="dv_datatable_container dataTables_wrapper dt-bootstrap4"  >';
        echo "<div id='dv_table' data-perpage=\"" . $this->per_page . "\" data-filterparam=\"" . $filterParam . "\" data-route=\"" . $route . "\" data-entity=\"" . $this->class . "\"  class=\"dv_datatable " . $this->table_class . "\" >";
        echo "<$el $directive >";
        $cvlot = [];
        foreach ($this->listentity as $i => $entity) {
            $view = $this->buildCustomView($entity);

            if (!$column) {
                echo $view;
                continue;
            }
            $cvlot[] = $view;
            if (count($cvlot) == $column) {
                //$collection[] = "<div class='row'>". $cvlot ."</div>";
                echo "<div class='row'>" . implode("", $cvlot) . "</div>";
                $cvlot = [];
            }

        }
        //return $cvlot;
        //if (!$column) {
        echo "</$el>";
        //return;
        //}

        if (count($cvlot) != 0 && count($cvlot) < $column) {
            //$collection[] = $cvlot;
            echo "<div class='row'>" . implode("", $cvlot) . "</div>";
        }
        echo "</div></div>";

    }

    public $group_field_name = "id";
    public function setGroupFieldName($name){
        $this->group_field_name = $name;
        $this->addFilterParam("group_field_name", $name);
        return $this;
    }


    public function renderentitydata($entity, $callback = null)//, $header
    {
//        $dt = new Datatable();
//        $dt->class = get_class($entity);

        if (!$this->datatablemodel) {
            $tb = [];
        } else
            $tb = self::getTableEntityBody($entity, $this->datatablemodel, $callback);

        if ($callback)
            return "";

        $newrows = "";
        if (!empty($this->additionnalrow)) {
            $newrows = $this->rowbuilder();
        }

        return '<table data-entity="' . $this->class . '"  class="table table-bordered table-hover table-striped" >'
            //. '<thead><tr>' . implode(" ", $theader['th']) . '</tr><tr>' . implode(" ", $theader['thf']) . '</tr></thead>'
            . '<tbody>' . implode(" ", $tb) . '</tbody>'
            . '<tfoot>' . $newrows . '</tfoot>'
            . '</table>';

    }

    private static function getTableEntityBody($entity, $header, $callback = null)
    {

        foreach ($header as $valuetd) {
            // will call the default get[Value] of the attribut
            $value = $valuetd["value"];
            // but if dev set get the will call custom get[Get]
            if (isset($valuetd["get"]))
                $value = $valuetd["get"];

            $join = explode(".", $value);
            if (isset($join[1])) {

                $collection = explode("::", $join[0]);
                $src = explode(":", $join[0]);

                if (isset($src[1]) and $src[0] = 'src') {

                    $entityjoin = call_user_func(array($entity, 'get' . ucfirst($src[1])));
                    $file = call_user_func(array($entityjoin, 'show' . ucfirst($join[1])));

                    $td = "" . $file . "";
                } elseif (isset($collection[1])) {
                    $td = [];
                    $entitycollection = call_user_func(array($entity, 'get' . ucfirst($collection[1])));
                    foreach ($entitycollection as $entity) {
                        $entityjoin = call_user_func(array($entity, 'get' . ucfirst($join[0])));
                        $td = '' . call_user_func(array($entityjoin, 'get' . ucfirst($join[1]))) . '';
                    }
                    $td = '' . call_user_func(array($entityjoin, 'get' . ucfirst($join[1]))) . '';
                } else {
                    $entityjoin = call_user_func(array($entity, 'get' . ucfirst($join[0])));
                    $td = '' . call_user_func(array($entityjoin, 'get' . ucfirst($join[1]))) . '';
                }
            } else {

                $src = explode(":", $join[0]);

                if (isset($src[1]) and $src[0] = 'src') {

                    $file = call_user_func(array($entity, 'show' . ucfirst($src[1])));
                    $td = "" . $file . "";
                } else {
                    $getter = 'get' . ucfirst($value);
                    // ETAPE E.2 (v7.1) - cle de colonne du datatablemodel
                    // sans getter correspondant sur l'entite (colonne
                    // renommee/supprimee cote entite, faute de frappe dans
                    // la config du Datatable) : call_user_func() levait une
                    // \TypeError fatale qui plantait tout l'ecran.
                    // Cellule vide + avertissement journalise a la place.
                    if (!method_exists($entity, $getter)) {
                        \Log::warning(
                            "Datatable: cle de colonne '$value' inconnue sur " . get_class($entity) . " (methode $getter() absente) - cellule vide rendue",
                            ['class' => get_class($entity)]
                        );
                        $td = '';
                    } elseif (is_object(call_user_func(array($entity, $getter))) && get_class(call_user_func(array($entity, $getter))) == "DateTime") {
                        $td = '' . call_user_func(array($entity, $getter))->format('d M Y') . '';
                    } else {
                        $td = '' . call_user_func(array($entity, $getter)) . '';
                    }
                }
            }

            if ($callback)
                $callback($valuetd["label"], $td);
            else
                $tr[] = self::templateTableRowDetail($valuetd["label"], $td);

        }

        if ($callback)
            return true;

        return $tr;
    }

    private function tablebodybuilder()
    {

        \DBAL::$id_lang_static = $this->id_lang;
        $iso_code = \Dvups_lang::getattribut("iso_code", $this->id_lang);
        //}

        foreach ($this->listentity as $entity) {
            $tr = [];
            $entityarray = (array)$entity;
            
            $this->entity_id = $entity->getId();
            if(is_array($this->entity_id)){
                $this->entity_id = implode(",", $this->entity_id);
            }

            if ($this->groupaction) {
                $checkmethod = 'isSelectable'; // must return a boolean
                if (method_exists($entity, $checkmethod)) {
                    if (call_user_func(array($entity, $checkmethod)))
                        $tr[] = '<td><input name="' . $this->group_field_name . '[]" value="' . $this->entity_id . '" type="checkbox" class="dcheckbox" ></td>';
                    else
                        $tr[] = '<td></td>';
                } elseif ($this->isRadio)
                    $tr[] = '<td><input name="' . $this->group_field_name . '" value="' . $this->entity_id . '" type="radio" class="dcheckbox" ></td>';
                else
                    $tr[] = '<td><input name="' . $this->group_field_name . '[]" value="' . $this->entity_id . '" type="checkbox" class="dcheckbox" ></td>';

            }

            foreach ($this->datatablemodel as $attrib => $valuetd) {

                /**
                 * it seems at each loop something happen and the \DBAL::$id_lang_static is reseted to null/false value
                 * therefore reset it with the instance of id_land
                 */
                \DBAL::$id_lang_static = $this->id_lang;
                $tdcontent = "";
                $param = [];
                // but if dev set get the will call custom get[Get]
                if (isset($valuetd["get"])) {
                    $value = $valuetd["get"];

                    if (isset($valuetd["param"]))
                        $param = $valuetd["param"];

                    if (is_callable($value)) {
                        if ($param)
                            $tdcontent = $value($entity, $param);
                        else
                            $tdcontent = $value($entity);

                        $tr[] = "<td>" . $tdcontent . "</td>";

                        continue;
                    }
                }
                if (!isset($valuetd["value"])) {
                    /**
                     * issue: here I tried to test a value set as null and the isset consider those king of $variable
                     * unset . the  goal is to find how to handle that constraint.
                     * 2 solutions are in mind:
                     * - set a default value directly in the select of the query
                     * - find a good way to bypass that isset constraint!
                     * Nb: at the moment I wrote the comment I defined a getter for the null attribute to avoid notice
                     * while datatable is rendering
                     */
                    $attrs = explode(".", $attrib);
                    if (count($attrs) > 1) {
                        $tr[] = "<td>" . $entity->{$attrs[0]}->{$attrs[1]} . "</td>"; // maybe we can activate debug mode so that when we are on this we show a notice!
                    } else { //if (($entity->{$attrib}))
                        $attribcontent = $entity->{$attrib};
                        // ETAPE V : une colonne sans "value" explicite qui pointe vers une
                        // colonne traduite (dvtranslated_columns) contient un tableau par
                        // langue - meme resolution que pour le chemin get<Value>() plus bas
                        // (sinon : "Array to string conversion" + cellule affichant "Array").
                        if (is_array($attribcontent) && $this->entity->dvtranslate) {
                            $attribcontent = $attribcontent[$iso_code] ?? '';
                        }
                        $tr[] = "<td>" . $attribcontent . "</td>";
                    }

                    continue;

                }

                if (is_callable($valuetd["value"])) {
                    $tdcontent = $valuetd["value"]($entity);
                    $tr[] = "<td>" . $tdcontent . "</td>";
                    continue;
                }

                /**
                 * we should also test this call maybe it can solve the issue explained early.
                 */
                if (isset($entity->{$valuetd["value"]})) {
                    $tr[] = "<td>" . $entity->{$valuetd["value"]} . "</td>";
                    continue;
                }

                // will call the default get[Value] of the attribut
                $value = $valuetd["value"];


                // detection of pipe
                $pipe = explode("|", $value);
                $format = null;
                if (count($pipe) > 1) {
                    $value = $pipe[0];
                    $format = $pipe[1];
                }

                $join = explode(".", $value);
                if (isset($join[1])) {

                    $collection = explode("::", $join[0]);
                    $src = explode(":", $join[0]);

                    if (isset($src[1]) and $src[0] = 'src') {

                        $entityjoin = call_user_func(array($entity, 'get' . ucfirst($src[1])), $param);
                        $tdcontent = call_user_func(array($entityjoin, 'show' . ucfirst($join[1])), $param);

                    } elseif (isset($collection[1])) {
                        $td = [];
                        $entitycollection = call_user_func(array($entity, 'get' . ucfirst($collection[1])), $param);
                        foreach ($entitycollection as $entity) {
                            $entityjoin = call_user_func(array($entity, 'get' . ucfirst($join[0])), $param);
                            $tdcontent = call_user_func(array($entityjoin, 'get' . ucfirst($join[1])), $param);
                        }
                        $tdcontent = call_user_func(array($entityjoin, 'get' . ucfirst($join[1])), $param);
                    } else {
                        //$entityjoin = call_user_func(array($entity, 'get' . ucfirst($join[0])), $param);
                        //dv_dump($join[0]);
                        $entityjoin = $entity->{strtolower($join[0])}->hydrate();
                        // todo: perform this option next time
//                        $dventity = \Dvups_entity::getbyattribut("this.name", ucfirst($join[0]));

                        $tdcontent = "<a class='" . $join[0] . "' href='" . $this->base_url . "' target='_blank'>" .
                            call_user_func(array($entityjoin, 'get' . ucfirst($join[1])), $param) . "</a>";

                    }

                } else {
                    $src = explode(":", $join[0]);

                    if (isset($src[1]) and $src[0] = 'src') {

                        $tdcontent = call_user_func(array($entity, 'show' . ucfirst($src[1])), $param);
                        //$td = "<td>" . $file . "</td>";
                    } elseif (isset($valuetd["param"])) {
                        $param = $valuetd["param"];
                        $tdcontent = call_user_func_array(array($entity, 'get' . ucfirst($value)), $param);
                        //dv_dump($param);
                    } else {
                        if (is_object(call_user_func(array($entity, 'get' . ucfirst($value)))) && get_class(call_user_func(array($entity, 'get' . ucfirst($value)))) == "DateTime") {
                            $tdcontent = call_user_func(array($entity, 'get' . ucfirst($value)), $param)->format('d M Y');
                        } else {
                            $tdcontent = call_user_func(array($entity, 'get' . ucfirst($value)), $param);
                        }
                    }

                }


                if ($format) {
                    switch ($format) {
                        case "money":
                            $tr[] = "<td class='text-right'>" . Util::money($tdcontent) . "</td>";
                            break;
//                        case "href":
//                            $dventity = \Dvups_entity::getbyattribut("this.name", $join[0]);
//                            $tr[] = "<td><a href='".$dventity->route()."'>" . $tdcontent . "</a></td>";
                            break;
                    }
                } else {
                    if (is_array($tdcontent) && $this->entity->dvtranslate) {
                        $tdcontent = $tdcontent[$iso_code];
                    }
                    $tr[] = "<td>" . $tdcontent . "</td>";
                }
            }

            $actionbutton = true;
            $act = "";

            $this->rowaction = [];
            $customrowaction = [];
            // the user may write the method in the entity for better code practice

            if ($this->enablecolumnaction) {

                $customrowaction = $this->buildCustomAction($entity);

                if ($this->defaultaction) {

                    $actionbutton = self::actionListView($entity);

                }

                if ($actionbutton) {

                    $actionbutton = \AdminTemplateGenerator::dt_btn_action($this->rowaction, $customrowaction, $this->actionDropdown, $this->mainrowactionbtn);

                } else {
                    $actionbutton = "<span class='alert alert-info' >not rigth</span>";
                }

                $tr[] = '<td style="padding: .3rem;" >' . $actionbutton . '</td>';

            }
            if (is_callable($this->trattribut_callback)) {
                $callable = $this->trattribut_callback;
                $trattr = $callable($entity);
            } else
                $trattr = "";

            // onclick="ddatatable.rowselect(this, ' . $entity->getId() . ')"
            if ($this->noidentity)
                $tb[] = '<tr  title="' . $this->classname.'#" ' . $trattr . ' >' . implode(" ", $tr) . '</tr>';
            else
                $tb[] = '<tr id="' . $this->entity_id . '" title="' . $this->classname.'#'.$this->entity_id . '" ' . $trattr . ' >' . implode(" ", $tr) . '</tr>';

        }

        return implode(" ", $tb);

    }

    public function buildCustomAction($entity)
    {

        if (!empty($this->customactions)) {
            foreach ($this->customactions as $customaction) {
                if (is_callable($customaction)) {
                    $resactions = $customaction($entity);
                } else
                    $resactions = call_user_func(array($entity, $customaction . 'Action'));

                if (is_array($resactions)) {
                    foreach ($resactions as $action) {
                        if (is_string($action)) {
                            $customrowaction[] = $action;
                        } else
                            $this->rowaction[] = $action;
                    }

                } elseif (is_string($resactions)) {

                    $customrowaction[] = $resactions;
                }

                if (is_string($this->mainrowaction) && $customaction == $this->mainrowaction)
                    $this->mainrowactionbtn = $resactions;

            }
            return $customrowaction;

        }
        return [];
    }

    public function crud_url($read = "", $update = "", $delete = "")
    {
        $this->defaultaction = "customcrud";
        //$this->url_create = $create;
        $this->url_read = $read;
        $this->url_update = $update;
        $this->url_delete = $delete;

        return $this;
    }

    public function disableDefaultaction()
    {
        $this->defaultaction = false;
        return $this;
    }

    public function actionDropdown($param = true)
    {
        $this->actionDropdown = $param;
        return $this;
    }

    public function addcustomaction($action)
    {
        /**
         * $customaction is an instance attribut. it's called while rendering the datatable via ajax
         *
         * but rowaction is a static attribut therefore it's built each time the datatable is rendering and data from
         * customaction are use at that moment.
         */

        if (is_string($action) || is_callable($action))
            $this->customactions[] = $action;

        return $this;
    }

    /**
     * @return false|mixed|Datatable
     */
    public function router()
    {
        $tablemodel = Request::get("tablemodel");
        if (method_exists($this, "build" . $tablemodel . "table") && $result = call_user_func(array($this, "build" . $tablemodel . "table"))) {
            return $result;
        } else
            switch ($tablemodel) {

                default:
                    return $this->buildindextable();
            }

    }

}
