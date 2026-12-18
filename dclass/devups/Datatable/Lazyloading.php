<?php

/**
 * Created by PhpStorm.
 * User: ATEMKENG AZANKANG
 * Date: 13/08/2019
 * Time: 14:14
 */

namespace dclass\devups\Datatable;

use Dvups_lang;
use phpDocumentor\Reflection\Types\Self_;
use QueryBuilder;
use Request;

class Lazyloading implements \JsonSerializable
{
    public $success = true;
    public $classname = "";
    public $listentities = [];
    public $listentity = [];
    public $append_values = [];
    public $nb_element = 0;
    public $per_page = 30;
    public $pagination = 1;
    protected $dynamicpagination = true;
    public $paginationcustom = [];
    public $aggregations = [];
    public $current_page = 1;
    public $next = 1;
    public $previous = 0;
    public $remain = 0;
    public $query = null;
    public $detail = 0;

    public function setPerPage($page = 10)
    {
        $this->per_page = $page;
        return $this;
    }
    public function setNext($next = 1)
    {
        $this->next = $next;
        return $this;
    }

    public function append($key, $value)
    {
        $this->append_values[$key] = $value;
    }

    public function lazyloading2($listEntity, $classname = "")
    {

        return array(
            'success' => true, // pour le restservice
            'classname' => strtolower($classname),
            'listEntity' => $listEntity,
            'nb_element' => count($listEntity),
            'per_page' => 100,
            'pagination' => 1,
            'current_page' => 1,
            'next' => 1,
            'previous' => 0,
            'remain' => 1,
            'detail' => ''
        );
    }

    /**
     * @var \QueryBuilder $currentqb
     */
    private $currentqb;

    private function filterswicher($opt, $attr, $value)
    {
        switch ($opt) {
            case "eq":
                $this->currentqb->andwhere($attr, "=", $value);
                break;
            case "neq":
                $this->currentqb->andwhere($attr, "!=", $value);
                break;
            case "oreq":
                $this->currentqb->orwhere($attr, "=", $value);
                break;
            case "gt":
                $this->currentqb->andwhere($attr, ">", $value);
                break;
            case "lt":
                $this->currentqb->andwhere($attr, "<", $value);
                break;
            case "get":
                $this->currentqb->andwhere($attr, ">=", $value);
                break;
            case "let":
                $this->currentqb->andwhere($attr, "<=", $value);
                break;
            case "lk":
                $this->currentqb->andwhere($attr)->like($value);
                break;
            case "lkr":
                $this->currentqb->andwhere($attr)->like_($value);
                break;
            case "lkl":
                $this->currentqb->andwhere($attr)->_like($value);
                break;
            case "in":
                $this->currentqb->andwhere($attr)->in(explode(',', $value));
                break;
            case "rein":
                // ETAPE B.3 (v7.1) : where_str(" $value IN ( $attr )")
                // interpolait $value (donnee utilisateur) directement dans
                // le SQL - injection SQL immediate (ex. valeur contenant
                // une apostrophe ou une tentative d'injection). whereInReverse()
                // lie desormais $value en parametre ; $attr reste un nom de
                // colonne (identifiant, pas une valeur).
                $this->currentqb->whereInReverse($value, $attr);
                break;
            case "notin":
                // ETAPE B.3 (v7.1) : $value n'etait jamais eclate par
                // virgule ici (contrairement a "in" juste au-dessus) - la
                // liste entiere passait donc comme une seule chaine brute
                // a notIn(), interpolee sans echappement. Desormais
                // eclatee et liee en parametres (voir notIn()).
                $this->currentqb->andwhere($attr)->notIn(explode(',', $value));
                break;
            case "empty":
                if ($value == 1)
                    $this->currentqb->where($attr, "=", '');
                else
                    $this->currentqb->where($attr, "!=", '');
                break;
            case "isNull":
                if ($value == 1)
                    $this->currentqb->whereNull($attr);
                else
                    $this->currentqb->whereNotNull($attr);
                break;
            case "notNull":
                if ($value == 1)
                    $this->currentqb->whereNotNull($attr);
                else
                    $this->currentqb->whereNotNull($attr);
                break;
            case "btw":
                // todo : add constraint of integrity
                $btw = explode('_', $value);
                $this->currentqb->where($attr)->between($btw[0], $btw[1]);
                break;
            default:
                $this->currentqb->andwhere($attr)->like($value);
                break;
        }
    }

    public function extractXJoin($join, $attr)
    {
        //$value = '[This] is a [test] string, [eat] my [shorts].';
        //        preg_match_all("/\<([^\>]*)\>/", $value, $matches);
        //        $join = $matches[1][0];
        //        $this->currentqb->leftjoin($join);
        //        return str_replace($matches[0][0], "", $value);
        //$pos = strpos($value, "<");
        if (strpos($join, "<") !== false) {
            $lj = explode("<", $join);
            $this->currentqb->leftjoin($lj[0], $lj[1]);
            return str_replace("<" . $lj[1], "", $attr);
        }
        return $attr;
    }

    /** @var array<string, array<string,true>> classe => noms de propriete autorises, voir allowedColumns() */
    private static $allowedColumnsCache = [];

    /**
     * ETAPE 8.1 : liste blanche des noms de colonne qu'un filtre de
     * datatable (cle GET "colonne:operateur", ex. "label:in=...") peut
     * cibler sur l'ENTITE DE BASE - avant ce correctif, le nom de colonne
     * (jamais la valeur) partait tel quel comme IDENTIFIANT SQL (entre
     * backticks, voir QueryBuilder::where()) sans aucune verification
     * contre les colonnes reelles de l'entite ; contrairement a une
     * valeur, un identifiant ne peut pas etre lie en parametre PDO, donc
     * seule une liste blanche ferme ce trou. Construite par reflexion sur
     * les proprietes PHP de l'entite plutot que via les metadonnees
     * Doctrine (DBAL::$em n'est en pratique jamais initialise a
     * l'execution - Tchutte reste le seul ORM d'execution, Doctrine ne
     * sert qu'a schema:update/migrate - getDoctrineMetadata() y
     * echouerait sur un appel a une methode d'un objet null).
     *
     * Ne couvre PAS la notation jointe ("join.colonne", extractXJoin()) :
     * perimetre volontairement limite au cas le plus frequent et le plus
     * expose (filtre direct sur l'entite de base).
     *
     * @return array<string,true>
     */
    private function allowedColumns(\stdClass $entity): array
    {
        $class = get_class($entity);
        if (!isset(self::$allowedColumnsCache[$class])) {
            $names = [];
            foreach ((new \ReflectionClass($entity))->getProperties() as $property)
                $names[$property->getName()] = true;
            self::$allowedColumnsCache[$class] = $names;
        }

        return self::$allowedColumnsCache[$class];
    }

    private function filter(\stdClass $entity, QueryBuilder $qb)
    {
        $this->currentqb = $qb;
        $getparam = Request::$uri_get_param;
        $allowedColumns = $this->allowedColumns($entity);

        $this->currentqb->handlesoftdelete();

        // Les filtres du client forment un seul groupe entre parentheses : un "OU"
        // (oreq) choisit parmi les lignes deja autorisees, il n'en ajoute pas.
        $this->currentqb->whereGroup(function () use ($getparam, $allowedColumns) {
            $this->applyFilters($getparam, $allowedColumns);
        });

        foreach (self::headerColumns() as $key => $value)
            $this->currentqb->with($key, $value);

        return $this->currentqb;
    }

    /**
     * Un nom de colonne ne peut pas etre lie en parametre : seuls des identifiants
     * simples venus du client (filtre, tri, somme, en-tete Columns) entrent dans le SQL.
     */
    private static function isColumnName($name): bool
    {
        return is_string($name) && preg_match('/^[a-z_]\w*(\.[a-z_]\w*)?$/iD', $name) === 1;
    }

    /** Tri demande par le client : "colonne [asc|desc]", plusieurs separes par des virgules ; null s'il est refuse. */
    private static function clientOrder($order): ?string
    {
        if (!is_string($order))
            return null;
        foreach (explode(',', $order) as $part)
            if (!preg_match('/^(\S+)(?:\s+(?:asc|desc))?$/iD', trim($part), $m) || !self::isColumnName($m[1])) {
                \Log::warning("Lazyloading : tri ignore, colonne invalide");
                return null;
            }
        return $order;
    }

    /** En-tete Columns ({"relation": ["colonne", ...]}) reduit aux noms de colonnes. */
    private static function headerColumns(): array
    {
        $columns = [];
        $header = Request::$uri_header_param['dcolumns'];
        foreach (is_array($header) ? $header : [] as $relation => $names) {
            if (!self::isColumnName($relation))
                continue;
            $names = array_values(array_filter((array)$names, fn($n) => $n === '*' || self::isColumnName($n)));
            if ($names)
                $columns[$relation] = $names;
        }
        return $columns;
    }

    private function applyFilters(array $getparam, array $allowedColumns): void
    {
        foreach ($getparam as $key => $value) {

            if (!$value)
                continue;

            $attr = explode(":", $key);
            $join = explode(".", $attr[0]);

            if (isset($join[1])) {
                if (!isset($attr[1]) || !preg_match('/^[a-z_]\w*(<[a-z_]\w*)?\.[a-z_]\w*$/iD', $attr[0])) {
                    \Log::warning("Lazyloading::filter() : colonne de filtre invalide ignoree");
                    continue;
                }

                $attr[0] = $this->extractXJoin($join[0], $attr[0]);
                $this->filterswicher($attr[1], $attr[0], $value);
            } else if ($this->currentqb->hasrelation && isset($attr[1])) {
                if (!isset($allowedColumns[$join[0]])) {
                    \Log::warning("Lazyloading::filter() : colonne de filtre inconnue ignoree : " . $join[0]);
                    continue;
                }
                $this->filterswicher($attr[1], "this." . $join[0], $value);
            //                $this->filterswicher($attr[1], strtolower(get_class($entity)) . "." . $join[0], $value);
            } elseif (isset($attr[1])) {
                if (!isset($allowedColumns[$join[0]])) {
                    \Log::warning("Lazyloading::filter() : colonne de filtre inconnue ignoree : " . $join[0]);
                    continue;
                }
                $this->filterswicher($attr[1], $join[0], $value);
            }
            //            else
            //                $this->filterswicher("", $join[0], $value);

        }
    }

    public static function initlazyloading(\stdClass $entity, \QueryBuilder $qbcustom = null, $order = "")
    {
        // return (new Controller())->lazyloading($entity, $this->next, $this->per_page, $qbcustom, $order);
    }

    public $qb;
    const maxpagination = 12;
    protected $render_query = false;
    public  $debug = false;
    public  $id_lang = null;

    // for retro compatibility
    public function renderQuery()
    {
        $this->render_query = true;
        $this->debug = true;
        return $this;
    }
    private $entity;
    private $entityname;
    public function __construct($entity = null, $qbcustom = null)
    {
        global $global_config;
        if ($entity) {
            $this->entity = $entity;
            $classname = \Model::shortClassName($entity);
            $this->classname = strtolower($classname);
            $this->entityname = $global_config[$classname]['name'];
            //            $this->class = $classname;
        }

        //$this->id_lang = Dvups_lang::defaultLang()->getId();
    }

    public function sortBy($attr, $sort = "ASC") {}
    private $qbcustom;
    private $dfilters;
    public function start(\QueryBuilder $qbcustom = null)
    {
        $this->dfilters = Request::get("dfilters", false);
        if ($this->dfilters == "on")
            $this->dfilters = true;

        if ($qbcustom != null) {

            if ($this->dfilters)
                $qbcustom = $this->filter($this->entity, $qbcustom);

            //$this->nb_element = $qbcustom->count(); //false
        } else {
            $qb = new QueryBuilder($this->entity);
            $qb->select();
            if ($this->dfilters) {
                $qbcustom = $this->filter($this->entity, $qb);
                //$this->nb_element = $qbcustom->count();
            } else {
                $qbcustom = $qb;
                ///$this->nb_element = $qb->select()->handlesoftdelete()->count();
            }
        }
        $qbcount = clone $qbcustom;
        $this->nb_element = $qbcount->count();
        $this->qbcustom = $qbcustom;
        return $this;
    }

    public static $colunms = "*";

    /***
     * @param \stdClass $entity the instance of the entity
     * @param int $this ->next the page to print within the datatable by default it's 0
     * @param int $this ->per_page the number of element per page
     * @param \QueryBuilder|null $qbcustom if the developer want to customise the request
     * @param string $order
     * @return int | $this
     */
    public function lazyloading(\stdClass $entity = null, \QueryBuilder $qbcustom = null, $order = "", $id_lang = null, $qbinstance = false)
    { //
        if ($entity) {
            $this->entity = $entity;
            $classname = strtolower(\Model::shortClassName($entity));
            $this->classname = $classname;
            //            $this->class = $classname;
            // $this->id_lang = $id_lang;
            $this->start($qbcustom);
        }

        //        if ($this->entity->dvtranslate) {
        if ($id_lang)
            $this->id_lang = $id_lang;
        //        }

        if ($qbcustom)
            $this->qbcustom = $qbcustom;

        $qbcustom = $this->qbcustom;

        if (Request::get("next") && Request::get('per_page')) {
            $next = Request::get('next');
            $per_page = Request::get('per_page');
            $this->next = $next === 'last_page' ? $next : (int)$next;
            $this->per_page = $per_page === 'all' ? $per_page : max(1, (int)$per_page);
        }

        if (Request::get('dcount'))
            return $this;
        /*if ($dsum = Request::get('dsum')) {
            if ($qbcustom != null)
                $this->nb_element = $qbcustom->sum($dsum);
            else{
                $qb = new QueryBuilder($this->entity);
                $this->nb_element = $qb->sum($dsum);
            }
            return $this;
        }*/

        // Tri : dsort/dsortjoin (API, liens du back-office) sont prioritaires ;
        // order/orderjoin (tri cliquable de ddatatable.js) servent de repli.
        // order=<champ> trie sur une colonne de l'entite, orderjoin=<rel.champ>
        // sur une colonne jointe (ex. orderjoin=category.name).
        if (Request::get('dsort')) {
            $order = self::clientOrder(Request::get('dsort')) ?? $order;
            //            if ($this->entity->inrelation())
            //                $order = $this->classname . "." . $order;//$_GET['order'];
        } elseif (Request::get('dsortjoin')) {
            $order = self::clientOrder(strtolower((string)Request::get('dsortjoin'))) ?? $order;
        } elseif (Request::get('order')) {
            $order = self::clientOrder(Request::get('order')) ?? $order;
        } elseif (Request::get('orderjoin')) {
            $order = self::clientOrder(strtolower((string)Request::get('orderjoin'))) ?? $order;
        }

        $remain = true;
        $nb_element = $this->nb_element;
        $remain = 0;
        if ($this->nb_element === 0) {
            $remain = 0;
            $pagination = 1;
            $page = 1;
        } else if ($this->per_page != "all") {
            if (!($nb_element % $this->per_page)) {
                $pagination = $nb_element / $this->per_page;
            } else {
                $pagination = intval($nb_element / $this->per_page) + 1;
            }

            if ($this->next == "last_page") {
                $this->next = $pagination;
            }

            if ($this->next > 0) {
                $page = $this->next;
                $this->next = (intval($this->next) - 1) * $this->per_page;
            } else {
                $page = 1;
            }

            if ($qbcustom != null) {
                if ($this->id_lang)
                    $qbcustom->setLang($this->id_lang);
                if (Request::get("drand") == 1) {
                    $qbcustom->select()->handlesoftdelete()->rand()->limit($this->next, $this->per_page);
                } elseif ($order) {
                    $qbcustom->orderby($order)->limit($this->next, $this->per_page);
                } else
                    $qbcustom->limit($this->next, $this->per_page);

                if (!$id_lang) {
                    $qbcustom->setLang(Dvups_lang::getByIsoCode(Request::get('dlang'))->id);
                }
            } else {
                $qb = new QueryBuilder($this->entity);
                if ($this->id_lang)
                    $qb->setLang($this->id_lang);
                if (Request::get("drand") == 1) {
                    $qb->select()->handlesoftdelete()->rand()->limit($this->next, $this->per_page);
                } elseif ($order)
                    $qb->select()->handlesoftdelete()->orderby($order)->limit($this->next, $this->per_page);
                else
                    $qb->select()->handlesoftdelete()->limit($this->next, $this->per_page);

                if (!$id_lang) {
                    $qb->setLang(Dvups_lang::getByIsoCode(Request::get('dlang'))->id);
                }
            }

            if ($page == $pagination) {
                $this->next = $page - 1;
                $remain = false;
            } else {
                $this->next = $page;
            }
        } else {
            $pagination = 0;
            $page = 1;
            $remain = 0;
            if ($qbcustom != null) {
                if (Request::get("drand") == 1) {
                    $qbcustom->select()->handlesoftdelete()->rand();
                } elseif ($order) {
                    $qbcustom->orderby($order);
                }
                /*else {
                    $qbcustom;
                }*/
            } else {
                $qb = new QueryBuilder($this->entity);
                //$qb->handlesoftdelete();
                if (Request::get("drand") == 1) {
                    $qb->select()->handlesoftdelete()->rand();
                } elseif ($order) {
                    $qb->select()->handlesoftdelete()->orderby($order);
                } else {
                    $qb->select()->handlesoftdelete();
                }
            }
            $this->per_page = $nb_element;
        }

        $finalqb = $qbcustom ?? $qb;
        $this->qb = clone $finalqb;
        if ($this->debug == 2) {
            $data = $finalqb->getSqlQuery();
            dv_dump($data);
        }

        if ($this->debug)
            return $finalqb->getSqlQuery();

        if ($qbinstance) {
            return $finalqb;
        }
        $aggregations = [];
        if ($columns = Request::get("dsum")) {
            $columns = explode(',', $columns);
            foreach ($columns as $column) {
                if (!self::isColumnName($column) || str_contains($column, '.'))
                    continue;
                $agg = clone $finalqb;
                $aggregations[$column] = $agg->sum("this.$column");
            }
        }

        if (!__prod) {
            $qbdev = clone $finalqb;
            $this->query = $qbdev->getSqlQuery();
        }
        $listEntity = $finalqb->get(self::$colunms);

        $paginationcustom = [];
        if ($pagination >= self::maxpagination) {

            if ($page <= 8 / 2) {
                for ($i = 1; $i <= 8; $i++) {
                    $paginationcustom['left'][] = $i;
                }
                $paginationcustom['middle'] = [];
                $paginationcustom['right'] = ["...", $pagination];
            } elseif ($pagination - $page <= 8 / 2) {
                $paginationcustom['left'] = [1, "..."];
                $paginationcustom['middle'] = [];
                for ($i = $pagination - 8; $i <= $pagination; $i++) {
                    $paginationcustom['right'][] = $i;
                }
            } else {
                $paginationcustom['left'] = [1, "..."];
                for ($i = $page - 2; $i <= $page + 3; $i++) {
                    $paginationcustom['middle'][] = $i;
                }
                $paginationcustom['right'] = ["...", $pagination];
            }
        }

        $this->listentity = $listEntity;
        $this->nb_element = $nb_element;
        $this->pagination = $pagination;
        $this->paginationcustom = $paginationcustom;
        $this->current_page = $page;
        $this->previous = (int)$page - 1;
        $this->next += 1;
        $this->remain = (int)$remain;
        $this->aggregations = $aggregations;

        return $this;
    }

    public function paginationData()
    {

        return array(
            'success' => true, // pour le restservice
            'classname' => $this->classname,
            'dynamicpagination' => $this->dynamicpagination,
            'paginationcustom' => $this->paginationcustom,
            'aggregations' => $this->aggregations,
            'nb_element' => (int)$this->nb_element,
            'per_page' => (int)$this->per_page,
            'pagination' => (int)$this->pagination,
            'current_page' => (int)$this->current_page,
            'next' => (int)$this->next,
            'previous' => (int)$this->previous,
            'remain' => (int)$this->remain,
            'detail' => $this->detail
        );
    }

    /**
     * Specify data which should be serialized to JSON
     * @link https://php.net/manual/en/jsonserializable.jsonserialize.php
     * @return mixed data which can be serialized by <b>json_encode</b>,
     * which is a value of any type other than a resource.
     * @since 5.4.0
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return array(
            'success' => true, // pour le restservice
            'classname' => $this->classname,
            'paginationcustom' => $this->paginationcustom,
            'listEntity' => $this->listentity,
            'aggregations' => $this->aggregations,
            'query' => $this->query,
            'nb_element' => (int)$this->nb_element,
            'per_page' => (int)$this->per_page,
            'pagination' => (int)$this->pagination,
            'current_page' => (int)$this->current_page,
            'next' => (int)$this->next,
            'previous' => (int)$this->previous,
            'remain' => (int)$this->remain,
            'detail' => $this->detail
        )
            + $this->append_values;
    }
}
