<?php


namespace dclass\devups\Controller;


use Auth;

//use Dvups_entity;
use Dvups_lang;
use Exception;
use ReflectionAnnotatedClass;
use Request;
use Router;
use setasign\Fpdi\functional\LinkHandling\FpdiTest;

class FrontController extends Controller
{

    protected $layout;
    protected $meta = [];
    protected $breakconf;

    public static $pagetitle = "";

    public function __construct()
    {

        if (isset(Request::$uri_get_param["dclass"]))
            self::$entityname = Request::$uri_get_param["dclass"];
    }

    public function listView($next = 1, $per_page = 10)
    {
        // TODO: Implement listView() method.
    }

    public $jwt;

    /**
     * @throws Exception
     */
    public function createCore($persist = true, $itemQb = false)
    {
        $classname = self::$entityname;
        // $newclass = ucfirst($classname);
        $newclass = self::$classMagic;

        $entity = new $newclass;
        $entities = [];
        $rawdata = \Request::raw();
        if (is_null($rawdata)) {
            if (!isset($_POST[$classname . "_form"]))
                return array('success' => false,
                    $classname => $entity,
                    'detail' => $classname . "_form is missing in your form_data. ex: entity_form[attribute] ");
            $entity = $this->form_fillingentity($entity, $_POST[$classname . "_form"]);
        } else {
            if (isset($rawdata[$classname . "_bulk"])) {
                $datacollection = [];
                foreach ($rawdata[$classname . "_bulk"] as $rawentity) {
                    $this->error = [];
                    $entity_item = $this->hydrateWithJson($entity, $rawentity);
                    $entity_item->id = null;
                    if ($this->error) {
                        $datacollection[] = array('success' => false,
                            $classname => $entity_item,
                            'error' => $this->error);
                        continue;
                    }

                    try {
                        $id = $this->persistOwned(fn() => $entity_item->__insert(), $classname, true);
                    } catch (Exception $e) {
                        return [
                            'success' => false,
                            'detail' => $e->getMessage(),
                        ];
                    }

                    $datacollection[] = array('success' => true,
                        $classname => $entity_item,
                        'detail' => '');
                }
                return compact("datacollection");
            } else if (isset($rawdata[$classname]))
                $entity = $this->hydrateWithJson($entity, $rawdata[$classname]);
            else
                throw new Exception("Undefined array key '$classname' verify your submited data");
        }
        if (!$persist)
            return $entity;

        if (isset($_FILES[$classname . "_form"])) {
            foreach ($_FILES[$classname . "_form"]['name'] as $key_form => $value_form) {
                self::addEventListenerAfterCreate(\Model::shortClassName($this->entity), 'upload' . ucfirst($key_form));
            }
        }

        if ($this->error) {
            return array('success' => false,
                $classname => $entity,
                'error' => $this->error);
        }

        try {
            $id = $this->persistOwned(fn() => $entity->__insert(), $classname, true);
        } catch (Exception $e) {
            return [
                'success' => false,
                'detail' => $e->getMessage(),
            ];
        }

        if (Request::get("tablemodel")) {
            // ETAPE 5.2 (v8.0) - LOT 9 : resolution namespace-aware, voir TODO.md.
            $table = \EntityNaming::tableFor($classname);
            return [
                'success' => true,
                $classname => $entity,
                'tablerow' => $table::init()->router()->getSingleRowRest($entity),
                'detail' => ''
            ];
        } elseif (Request::get("dview")) {

            $dalias = Request::get("dalias");
            if (!$dalias)
                $dalias = $classname;
            return [
                'success' => true,
                $classname => $entity,
                'view' => \Genesis::getView(Request::get("dview"), [$dalias => $entity]),
                'detail' => ''
            ];
        }

        if ($itemQb)
            return array('success' => true,
            $classname => $newclass::initQb(false)->whereId($id),
            'detail' => "");

        return array('success' => true,
            $classname => $newclass::initQb(false)->whereId($id)->getInstance(),
            'detail' => "");

    }

    /**
     * Colonne de propriete par entite : detailCore(), updateCore(), deleteCore() et
     * uploadCore() refusent la ligne d'un autre compte que Auth::$user_id, et la
     * liste generique ne renvoie que les siennes. Un controleur dedie part de
     * ownedQuery() pour la meme regle.
     *
     * Vide par defaut : le framework ne connait aucune entite applicative.
     * Chaque projet declare les siennes, typiquement dans route/WebService.php :
     *
     *     FrontController::setOwnerColumns([
     *         'post' => 'user_id',
     *         'follow' => 'follower_id',
     *         'user' => 'id', // la ligne est le compte lui-meme
     *         'comment' => 'post.user_id', // relation directe : le proprietaire du post
     *     ]);
     *
     * Une entite absente de cette table n'est pas servie par le chemin generique
     * (/api/{lazyloading|detail|create|update|delete|upload}/<entite>), cf.
     * servesGenericPath(). `false` declare une entite volontairement commune a tous :
     *         'country' => false,
     */
    private static $ownerColumn = [];

    /**
     * Declare (ou remplace) les colonnes de propriete des entites.
     * @param array $map ['entite' => 'colonne']
     * @param bool $merge fusionner avec la table existante plutot que la remplacer
     */
    public static function setOwnerColumns(array $map, bool $merge = true): void
    {
        self::$ownerColumn = $merge ? array_merge(self::$ownerColumn, $map) : $map;
    }

    /** @return array la table entite => colonne de propriete active */
    public static function getOwnerColumns(): array
    {
        return self::$ownerColumn;
    }

    /** Colonne du proprietaire, null si l'entite n'en a pas. */
    private static function ownerColumn(string $classname): ?string
    {
        return self::$ownerColumn[$classname] ?? null ?: null;
    }

    /** Le chemin generique ne sert que les entites declarees dans setOwnerColumns(), `false` compris. */
    public static function servesGenericPath(string $classname): bool
    {
        return array_key_exists($classname, self::$ownerColumn);
    }

    /**
     * Requete limitee aux lignes du compte connecte ; sans session, aucune ligne.
     * Se complete comme toute requete : ->with(...), ->where(...), ->lazyloading().
     *
     * @param string $class ex. \Drilling::class
     * @throws \LogicException si l'entite n'a pas de proprietaire declare
     */
    public static function ownedQuery(string $class): \QueryBuilder
    {
        $column = self::ownerColumn(strtolower(\Model::shortClassName($class)))
            ?? throw new \LogicException("setOwnerColumns() : proprietaire de $class non declare");

        return $class::initQb()->where(
            str_contains($column, '.') ? $column : 'this.' . $column, '=', Auth::$user_id ?: 0);
    }

    /**
     * Verifie que l'utilisateur authentifie est bien le proprietaire de la
     * ligne $id, pour les entites declarees dans self::$ownerColumn. Ne fait
     * rien pour une entite non declaree.
     *
     * La colonne est lue par une requete dediee (where()->count()) plutot que
     * sur l'entite hydratee : toutes les entites n'exposent pas leur cle
     * etrangere comme propriete PHP (seulement la relation).
     *
     * Les routes d'administration (Router::$admin_route) ne sont pas
     * concernees : le back-office n'est pas restreint a "ses propres" lignes,
     * et Auth::$user_id (identite JWT du front) y est toujours vide.
     *
     * @throws Exception si l'entite est declaree et que $id n'appartient pas
     *         a Auth::$user_id.
     */
    private function assertOwnership($id, $classname)
    {
        if (Router::$admin_route || !self::ownerColumn($classname) || !$id) {
            return;
        }

        if (!self::ownedQuery(self::$classMagic)->where('this.id', '=', $id)->count()) {
            http_response_code(403);
            throw new Exception("Vous n'etes pas autorise a acceder a cette ressource");
        }
    }

    /**
     * Ecrit puis verifie de nouveau le proprietaire : le corps peut contenir `user_id` ou
     * `contract.id`. Une ligne qui n'appartient pas au compte est annulee. Pour ceder une
     * ligne, ecrire un controleur dedie. Un compte ('user' => 'id') peut se creer sans session.
     *
     * @param callable $write renvoie l'id de la ligne ecrite
     */
    private function persistOwned(callable $write, string $classname, bool $create = false)
    {
        return \Model::transaction(function () use ($write, $classname, $create) {
            $id = $write();
            if (!$create || self::ownerColumn($classname) !== 'id')
                $this->assertOwnership($id, $classname);
            return $id;
        });
    }

    /**
     * @throws Exception
     */
    public function uploadCore($id)
    {

        $classname = self::$entityname;
        // $newclass = ucfirst($classname);
        $newclass = self::$classMagic;

        try {
            $this->assertOwnership($id, $classname);
        } catch (Exception $e) {
            return ['success' => false, 'detail' => $e->getMessage()];
        }

        $entity = $newclass::find($id, false);

        if (isset($_FILES[$classname . "_form"])) {
            foreach ($_FILES[$classname . "_form"]['name'] as $key_form => $value_form) {
                $method = 'upload' . ucfirst($key_form);
                $entity->{$method}();
            }
            if ($id)
                $entity->__update();
            return array('success' => true,
                $classname => $entity->__show(true),
                'detail' => 'file uploaded with success');
        }

        return array('success' => false,
            'detail' => 'no file founded');

    }

    /**
     * @throws Exception
     */
    public function authorization($classname, $method)
    {

        $Auth = new Auth();

        if (isset(Auth::$restrictions[$classname]) && !in_array($method, Auth::$restrictions[$classname])) {
            $result = $Auth->authorize($this);
            if (is_array($result) && $result['success'] == false) {
                throw new Exception($result['detail']);
            }

            Request::$uri_get_param['user_id'] = $this->jwt->userId;

        } else {
            $result = $Auth->execute($this);
            if (is_array($result) && $result['success'] == true)
                Request::$uri_get_param['user_id'] = $this->jwt->userId;

        }
    }

    /**
     * @throws Exception
     */
    public function updateCore($id)
    {

        $classname = self::$entityname;
        // $newclass = ucfirst($classname);
        $newclass = self::$classMagic;

        try {
            $this->assertOwnership($id, $classname);
        } catch (Exception $e) {
            return ['success' => false, 'detail' => $e->getMessage()];
        }

        $entity = $newclass::find($id);

        $rawdata = \Request::raw();
        if (is_null($rawdata)) {
            if (!isset($_POST[$classname . "_form"]))
                return array('success' => false,
                    $classname => $entity,
                    'detail' => $classname . "_form is missing in your form_data. ex: entity_form[attribute] ");
            $entity = $this->form_fillingentity($entity, $_POST[$classname . "_form"]);
        } else
            $entity = $this->hydrateWithJson($entity, $rawdata[$classname]);

//        dv_dump($entity);
        if ($this->error) {
            return array('success' => false,
                $classname => $entity,
                'error' => $this->error);
        }

        try {
            $this->persistOwned(function () use ($entity, $id) {
                $entity->__update();
                return $id;
            }, $classname);
        } catch (Exception $e) {
            return [
                'success' => false,
                'detail' => $e->getMessage(),
            ];
        }

        if (Request::get("tablemodel")) {
            // ETAPE 5.2 (v8.0) - LOT 9 : resolution namespace-aware, voir TODO.md.
            $table = \EntityNaming::tableFor($classname);
            return [
                'success' => true,
                $classname => $entity,
                'tablerow' => $table::init()->router()->getSingleRowRest($entity),
                'detail' => ''
            ];
        } elseif (Request::get("dview")) {

            $dalias = Request::get("dalias");
            if (!$dalias)
                $dalias = $classname;
            return [
                'success' => true,
                $classname => $entity,
                'view' => \Genesis::getView(Request::get("dview"), [$dalias => $entity]),
                'detail' => ''
            ];
        }

        return array('success' => true,
//            $classname => $entity,
            $classname => $newclass::initQb(false)->whereId($id)->getInstance(),
            'detail' => '');

    }

    public function deleteCore($id)
    {

        $classname = self::$entityname;

        $newclass = self::$classMagic;
        //$newclass = ucfirst($classname);

        try {
            $this->assertOwnership($id, $classname);
        } catch (Exception $e) {
            return [
                'success' => false,
                'detail' => $e->getMessage(),
            ];
        }

        try {
            $newclass::find($id, false)->__delete();
        } catch (Exception $e) {
            return [
                'success' => false,
                'detail' => $e->getMessage(),
            ];
        }

        return array('success' => true,
            'detail' => '');

    }

    public function detailCore($id)
    {

        $classname = self::$entityname;
        $newclass = ucfirst($classname);

        try {
            // profil public : restrictForRequester() decide deja de ce qu'un autre compte voit
            if (!method_exists($newclass, 'restrictToPublicProfile'))
                $this->assertOwnership($id, $classname);
        } catch (Exception $e) {
            return ['success' => false, 'detail' => $e->getMessage()];
        }

        if ($iso = Request::get('dlang'))
            return array('success' => true,
                $classname => $newclass::find($id, Dvups_lang::getByIsoCode($iso)->id),
                'detail' => '');

        return array('success' => true,
            $classname => self::restrictForRequester($newclass::find($id, false), $id),
            'detail' => '');

    }

    /**
     * Une entite qui expose restrictToPublicProfile() (ex. User) n'est
     * renvoyee en entier qu'a son titulaire (Auth::$user_id == $id) et au
     * back-office ; tout autre demandeur recoit la vue publique.
     */
    public static function restrictForRequester($entity, $id = null)
    {
        if (!is_object($entity) || !method_exists($entity, 'restrictToPublicProfile') || Router::$admin_route)
            return $entity;
        $id = $id ?? (method_exists($entity, 'getId') ? $entity->getId() : null);
        if (!Auth::$user_id || (string)Auth::$user_id !== (string)$id)
            $entity->restrictToPublicProfile();
        return $entity;
    }

    public function dcollection()
    {
        $rawdata = Request::raw();
        $result = [];
        foreach ($rawdata as $entityaction => $filter) {
            $option = explode(".", $entityaction);
            if (!isset($option[1])) {
                $result[$entityaction] = [
                    "success" => false,
                    "detail" => t("action " . $entityaction . " not supported. available option are: lazyloadin or detail"),
                ];
                continue;
            }
            $entity = $option[1];
            if ($option[0] == "lazyloading") {
                Request::$uri_get_param['dclass'] = $entity;
                Request::collectUrlParam($filter);
                $result[$entity . "_ll"] = $this->ll();
            } elseif ($option[0] == "detail") {
                Request::$uri_get_param['dclass'] = $entity;
                $result[$entity] = $this->detailCore($filter);
            } else {
                $result[$entityaction] = [
                    "success" => false,
                    "detail" => t("action " . $entityaction . " not supported. available option are: lazyloadin or detail"),
                ];
            }
            // we reset static variable with the one in the url  so that next time
            // default filter set in the url can be apply to other lazyloadin.
            Request::$uri_get_param = [];
            (new Request("hello"));
        }
        $result["success"] = true;
        return $result;
    }

    /**
     * @throws Exception
     */
    public function ll()
    {

        //$classname = str_replace('-', '_', Request::get('dclass'));

        // this has already been done in Controller@getclassname
        /*$dventity = \Dvups_entity::getbyattribut("this.name", $classname);
        if (!$dventity->getId())
            return [
                "success" => false,
                "message" => "entity " . $classname . " not found",
                "available" => \Dvups_entity::all(),
            ];*/

        try {
            $this->authorization(self::$classname, 'lazyloading');
        } catch (Exception $e) {
            throw $e;
        }

        // $newclass = ucfirst($classname);
        $newclass = self::$classMagic;

        // new paradigm to override the default method. usefull while doing lazylaoding api call's
        $result = !Router::$admin_route && self::ownerColumn(self::$entityname)
            && !method_exists($newclass, 'restrictToPublicProfile')
            ? self::ownedQuery($newclass)->handlesoftdelete()->lazyloading()
            : $newclass::lazyloading();
        if (is_array($result) && isset($result['listEntity']) && is_iterable($result['listEntity'])) {
            foreach ($result['listEntity'] as $entity)
                self::restrictForRequester($entity);
        }
        return $result;

    }

    /**
     * this method is used by devups from the admin/services.php file to manage router as we use to do at the front App.php
     * @return false|int|mixed
     */
    public static function frontServe($classname, Router $route)
    {

        try {
            self::getclassname($route->public_access);
        } catch (Exception $e) {
            throw $e;
        }

        /*$entity = Dvups_entity::where("this.url", $classname)
            ->orwhere("this.name", $classname)->firstOrNull();

        $ctrl = ucfirst($entity->name) . "FrontController";*/
        // ETAPE 5.2 (v8.0) - LOT 9 : resolution namespace-aware, voir TODO.md.
        $ctrl = \EntityNaming::controllerFor($classname, true);

        if (!class_exists($ctrl))
            return ['success' => false, 'detail' => "the class $ctrl doesn't exist "];

        try {
            Request::$dv_entity = $classname;
            return Request::FrontController($route, Request::get('path'), $ctrl);
        } catch (Exception $e) {
            return ['success' => false, 'detail' => $e->getMessage()];
        }

    }

}