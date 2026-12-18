<?php

namespace dclass\devups\Controller;

use Auth;
use dclass\devups\Datatable\Lazyloading;
use Dvups_lang;
use Exception;
use Genesis as g;
use phpDocumentor\Reflection\Types\Self_;
use QueryBuilder;
use ReflectionAnnotatedClass;
use ReflectionClass;
use Request;

use function PHPUnit\Framework\isEmpty;

/**
 * class Controller 1.0
 *
 * @OA\Info(title="DEVUPS API", version="1.0")
 * @author yuri coco
 */
class Controller
{

    public static $sidebar = true;
    public static $tablename = "";
    public static $formname = "";
    public static $ctrlname = "";
    public static $entityname = "";
    public static $classMagic = "";

    protected $error = [];
    protected $nopersist = [];
    protected $error_exist = false;
    protected $entity = null;
    public $indexView = "default.index";

    public function setEntity($entity)
    {
        $this->entity = $entity;
    }

    /**
     * Garde can('action', $entity) pour un controleur qui n'utilise pas
     * CrudTrait (CrudTrait::forbidIfCannot fait la meme chose pour les
     * controleurs qui l'utilisent). A appeler en debut de methode pour
     * toute action qui ne passe pas par Request::Controller() - c'est le
     * cas des routes dispatchees a la main depuis services.php (switch
     * sur path, appel direct de la methode du controleur).
     */
    protected function forbidIfCannotFor(string $action, string $entity): bool
    {
        if (can($action, $entity))
            return false;
        http_response_code(403);
        return true;
    }

    /**
     * Vrai si l'administrateur actuellement connecte porte le role maitre
     * "admin" (meme convention que can(), Dvups_role::is('admin')). Sert a
     * reserver certaines actions sensibles (modifier les privileges d'un
     * role, changer le role d'un admin) au-dela d'un simple can('update', ..)
     * qui pourrait avoir ete accorde a un role non maitre.
     */
    protected function isMasterAdmin(): bool
    {
        if (empty($_SESSION[ADMIN]))
            return false;
        $admin = getadmin();
        if (!$admin || !$admin->getId())
            return false;
        $role = $admin->dvups_role;
        if (!$role || !$role->getId())
            return false;
        return $role->hydrate()->is('admin');
    }

    /**
     * this method is used by devups from the admin/services.php file to manage router as we use to do at the front App.php
     * @return false|int|mixed
     */
    public static function serve($route, $entity)
    {

        global $viewdir;

        $viewdir[] = ROOT . 'src/' . $entity['path'] . 'Resource/views';
        ///$viewdir[] = $entity->dvups_module->hydrate()->moduleRoot() . 'Resource/views';

        //dv_dump($viewdir);
        // ETAPE 5.2 (v8.0) - LOT 9 : resolution namespace-aware, voir TODO.md.
        $ctrl = \EntityNaming::controllerFor($entity['namespace_name'] ?? $entity['name']);
        return Request::Controller($route, Request::get('path'), $ctrl);
    }

    /**
     * this method is used by devups from the admin/services.php file to manage router as we use to do at the front App.php
     * @return false|int|mixed
     */
    public static function views($route, $entity)
    {

        global $viewdir, $moduledata;

        $viewdir[] = ROOT . 'src/' . $entity['path'] . 'Resource/views';
        //$moduledata = $entity->dvups_module;
        $ms = require ROOT . 'config/module_configurations.php';
        $moduledata = $ms[$entity['module']];

        //        $admin = getadmin();
        //        $moduledata->dvups_entity = $admin->dvups_role->collectDvups_entityOfModule($moduledata);

        //dv_dump($viewdir);
        // ETAPE 5.2 (v8.0) - LOT 9 : resolution namespace-aware, voir TODO.md.
        $ctrl = \EntityNaming::controllerFor($entity['namespace_name'] ?? $entity['name']);
        return Request::Controller($route, Request::get('path'), $ctrl);
    }
    /**
     * this method is used by devups from the admin/services.php file to manage router as we use to do at the front App.php
     * @return false|int|mixed
     */
    public static function viewsModule($route, $module)
    {

        global $viewdir, $moduledata;

        $viewdir[] = ROOT . 'src/' . $module['path'] . 'Resource/views';
        $moduledata = $module;

        $ctrl = ucfirst($module['name']) . "";
        return Request::Module($route, Request::get('path'), $ctrl);
    }

    public function __construct()
    {

        self::$classname = ucfirst(self::$entityname);
        // ETAPE 5.2 (v8.0) - LOT 9 : resolution namespace-aware, voir TODO.md.
        // $ctrlname (suffixe "Ctrl") designe un fichier JS, pas une classe
        // PHP (voir Resource/js/<entite>Ctrl.js) - laisse inchange.
        self::$tablename = \EntityNaming::tableFor(self::$classname);
        self::$formname = \EntityNaming::formFor(self::$classname);
        self::$ctrlname = self::$classname . "Ctrl";
    }

    /**
     * @return $this
     * @throws \ReflectionException
     */
    public static function i()
    {
        $reflection = new \ReflectionClass(get_called_class());
        return $reflection->newInstance();
    }

    public static $eventListners = [
        "after" => [
            "create" => []
        ]
    ];

    public static function addEventListener($position, $action, $classname)
    {
        if (isset(self::$eventListners[$position][$action][$classname]))
            self::$eventListners[$position][$action][$classname][] = $classname;
        else
            self::$eventListners[$position][$action][] = $classname;
    }

    public static function addEventListenerAfterCreate($classname, $method)
    {
        $classname = strtolower($classname);
        $eventcollector = self::$eventListners["after"]["create"];
        if (isset($eventcollector[$classname]))
            $eventcollector[$classname][] = $method;
        else
            $eventcollector[$classname] = [$method];

        self::$eventListners["after"]["create"] = $eventcollector;
    }

    public static function getclassname($public_access = [])
    {

        $classname = str_replace('-', '_', Request::get('dclass'));

        // we first check if the entity is in the public access list then try to shown all the available entity
        // this is the first level security for webservice. the secon one will be the auth with annotation.
        if (!isset($public_access[$classname])) {
            /*echo json_encode([
                "success" => false,
                "message" => "entity " . $classname . " not found",
                "available" => \Dvups_entity::whereIn("this.name", $public_access)->get(),
            ]);
            die;*/
            throw new Exception("entity " . $classname . " has no public access or has not been found", 22);
        }
        // if the entity is available for webservice we check if it is stored in the database
        //        $exist = \Dvups_entity::where("this.name", $classname)->count();

        $global_config = require ROOT . 'config/dvups_configurations.php';
        if (!isset($global_config["" . ucfirst($classname)])) {
            /*echo json_encode([
                "success" => false,
                "message" => "entity " . $classname . " not found",
                "available" => $public_access ?
                    \Dvups_entity::whereIn("this.name", $public_access)->get()
                    : \Dvups_entity::all(),
            ]);
            die;*/
            header('HTTP/1.0 500 Server error');
            throw new Exception("entity " . $classname . " not found in \$global_config", 22);
        }

        // if everything is OK we set the classname and start the next process.
        self::$entityname = $classname;
        self::$classMagic = $public_access[$classname];
        return $classname;
    }


    /**
     *
     * @param type $resultCtrl controller method
     */
    public static function renderTemplate($view, $data)
    {
        g::render($view, $data);
    }

    /**
     * 11/11/2017
     *
     * @param \stdClass $Dao
     * @param int $par_page
     * @param type $next
     * @return type
     */
    public static function lastpersistance($entity)
    {
        $classname = strtolower(\Model::shortClassName($entity));

        return array(
            'success' => true, // pour le restservice
            'classname' => $classname,
            'listEntity' => [$entity],
            'detail' => ''
        );
    }

    /**
     * Hydrate l'entité passé en parametre sur la base de la variable post ou dans le cas des requete
     * asynchrone, d'une chaine formater en json ou alors les arrays.
     *
     * @example $jsondata as \Array dans le cas de la persistance d'une
     * entité imbriqué dans celle courante
     *
     * @param object $object l'instance de l'entité à hydrater
     * @param Mixed ( String or Array ) $jsondata optionnel
     * @return type
     * @throws \InvalidArgumentException
     */
    public function form_generat($object, $data = null, $deeper = false)
    {
        return $this->form_fillingentity($object, $data, $deeper);
    }

    /**
     * @param $object
     * @param mixed $data
     * @param null $entityform
     * @param bool $deeper
     * @return mixed
     */
    public function form_fillingentity($object, $data = null)
    {
        $this->error = [];
        if (!is_object($object))
            throw new \InvalidArgumentException('$object must be an object.');

        $classname = self::$entityname;
        if (isset($_FILES[$classname . '_form'])) {

            if ($object->getId()) {
                $object = $object->hydrate();
            }
            foreach ($_FILES[$classname . "_form"]['name'] as $key_form => $value_form) {
                if (!method_exists($object, 'upload' . ucfirst($key_form))) {
                    $this->error[$key_form] = " You may create method " . 'upload' . ucfirst($key_form) . " in entity. ";
                    continue;
                }
                $object->{'upload' . ucfirst($key_form)}();
                //self::addEventListenerBeforeCreate(get_class($this->entity), 'upload' . ucfirst($key_form));
            }

            if (!$data) {
                return $object;
            }
        } elseif ($object->getId()) {
            // ETAPE F.2 (v7.1) : reactive - sans hydratation, $object (new
            // Entite($id), le chemin utilise par CrudTrait::updateAction(),
            // Dvups_adminController::updateAction()...) ne porte que l'id et
            // les proprietes que le formulaire soumis renseignera ;
            // entityKeyUpdate() (ModelTrait) traitait alors CHAQUE propriete
            // actuellement non null comme "modifiee" - ecrasant en base
            // toute colonne NOT NULL absente du formulaire (ex. `login` sur
            // une mise a jour partielle de Dvups_admin ne touchant que
            // `name`) : invisible sous sql_mode tolerant (UPDATE NULL ->
            // defaut implicite + warning), erreur 1048 sous sql_mode strict
            // (MySQL 8, celui de la CI). hydrate() charge l'etat reellement
            // persiste AVANT que formWithPost() applique le formulaire
            // par-dessus (set*() cible par cle, jamais une remise a zero de
            // $object) : entityKeyUpdate() ne voit plus alors comme
            // "modifies" que les champs reellement soumis par le formulaire.
            $object = $object->hydrate();
        }
        if (!$data) {
            return $object; //->hydrate();
        }

        global $_ENTITY_FORM;
        $_ENTITY_FORM = $data;

        if ($object->getId()) {
            //$object = $object->__show($deeper);
            $object->setUpdatedAt(date(\DClass\lib\Util::dateformat));
        } else
            $object->setCreatedAt(date(\DClass\lib\Util::dateformat));


        //            if($jsondata){
        //                $object_array = Controller::formWithJson ($object, $jsondata, $change_collection_adresse);
        //            }else{
        $this->entity = $object;

        return $this->formWithPost($object);
        //            }

    }

    /**
     * @param $object
     * @param $entityform
     * @return mixed
     * @throws \ReflectionException
     */
    private function formWithPost(\stdClass $object)
    {
        global $_ENTITY_FORM;
        global $_ENTITY_COLLECTION;
        global $__controller_traitment;

        $__controller_traitment = true;
        $_ENTITY_COLLECTION = [];
        /**
         * dans le cas où la variable $_POST serait vide on met un element pour pouvoir traiter
         * les collections d'objet. ceci n'influence en rien l'hydratation des autres proprietés
         */
        //$_ENTITY_FORM["devups_entitycollection"] = "empty";

        //$entitycore = new \stdClass();
        //$entitycore->field = json_decode($_POST["dvups_form"][strtolower(get_class($object))], true);
        //$entitycore->field = $object->entityKeyForm();

        global $em, $global_config;
        $classlang = get_class($object);
        $metadata = $em->getClassMetadata("\\" . $classlang);
        $fieldNames = array_keys($metadata->fieldNames);
        $fieldNames = array_merge($fieldNames, $object->dvtranslated_columns);
        $associationMappings = $metadata->associationMappings;
        $classname = strtolower(\Model::shortClassName($object));
        if (isset($_FILES[$classname . '_form'])) {

            foreach ($_FILES[$classname . "_form"]['name'] as $key_form => $value_form) {
                if (!method_exists($object, 'upload' . ucfirst($key_form))) {
                    $this->error[$key_form] = " You may create method " . 'upload' . ucfirst($key_form) . " in entity. ";
                    continue;
                }
                $object->{'upload' . ucfirst($key_form)}();
                //self::addEventListenerBeforeCreate(get_class($this->entity), 'upload' . ucfirst($key_form));
            }
        }
        foreach ($associationMappings as $key => $association) {
            $key_form = $key . '.id';
            $ent = $global_config[$association['targetEntity']];
            if (ucfirst($association['fieldName']) != $ent['name']) {
                $key_form = strtolower($ent['name'] . '\\' . $key . '.id');
            }

            if (!array_key_exists($key_form, $_ENTITY_FORM))
                continue;

            if (!class_exists($association['targetEntity']))
                continue;

            $value_form = $_ENTITY_FORM[$key_form];
            $currentfieldsetter = 'set' . ucfirst($association['fieldName']);

            $value2 = new $association['targetEntity'];

            if (!is_numeric($value_form)) {
                $object->{$key} = $value2;
                unset($_ENTITY_FORM[$key_form]);
                continue;
            }

            $value2->setId($value_form);

            if (!method_exists($object, $currentfieldsetter)) {
                $object->{$key} = $value2;
            } elseif ($error = call_user_func(array($object, $currentfieldsetter), $value2)) //$value2->__show(false)
                $this->error[$key] = $error;

            unset($_ENTITY_FORM[$key_form]);
        }

        foreach ($_ENTITY_FORM as $key_form => $value_form) {
            $result = explode(":", $key_form);
            $attrib = $result[0];
            $key = $result[0];
            if (isset($result[1])) {
                if ($result[1] == "upload") {
                    self::addEventListenerAfterCreate(\Model::shortClassName($this->entity), 'upload' . ucfirst($result[1]));
                    //self::$eventListners['after']['create'] = 'upload'.ucfirst($meta[1]);
                    continue;
                }
                $setter = 'set' . ucfirst($result[1]);
            } else
                $setter = 'set' . ucfirst($result[0]);

            //if ($key_form == $key) {

            if ($setter == 'setNull' || in_array($attrib, $this->nopersist)
                || self::targetsIdentifier($setter, $metadata, $object)) {
                continue;
            }

            $currentfieldsetter = $setter;
            //var_dump($key_form, strpos($key_form, "::"));
            if (strpos($key_form, "::")) {

                $entitname = str_replace("::values", "", $key);

                if (strpos($entitname, "\\")) {
                    $classtyperst = explode("\\", $entitname);
                    $classtype = $classtyperst[0];
                    $entitname = $classtyperst[1];
                } else
                    $classtype = $entitname;

                $currentfieldsetter = 'set' . ucfirst($entitname);

                if (!class_exists($classtype)) {

                    if (!method_exists($object, $currentfieldsetter)) {
                        $this->error[$key] = " You may create method " . $currentfieldsetter . " in entity. ";
                    } elseif ($error = call_user_func(array($object, $currentfieldsetter), implode(",", $value_form)))
                        $this->error[$key] = $error;

                    continue;
                }

                if ($object->getId()) {
                    $values = $object->inCollectionOf($classtype);

                    $toadd = array_diff($value_form, $values);
                    $todrop = array_diff($values, $value_form);
                } else {
                    $toadd = $value_form;
                    $todrop = [];
                }

                $_ENTITY_COLLECTION[] = [
                    'owner' => $object->getId()
                ];

                $collection = [];
                $oldselection = [];

                // if ($_ENTITY_FORM[$key]) {
                if ($toadd) {
                    // foreach ($_ENTITY_FORM[$key] as $val) {
                    foreach ($toadd as $val) {

                        $reflect = new \ReflectionClass($classtype);
                        $value2 = $reflect->newInstance();
                        $value2->setId($val);
                        $collection[] = $value2;
                    }
                    $_ENTITY_COLLECTION[]["selection"] = true;
                } else {
                    $_ENTITY_COLLECTION[]["selection"] = false;
                }

                if ($todrop) {

                    foreach ($todrop as $val) {

                        $reflect = new \ReflectionClass($classtype);
                        $value2 = $reflect->newInstance();
                        $value2->setId($val);
                        $oldselection[] = $value2;
                    }
                }

                if ($collection)
                    $_ENTITY_COLLECTION[]["toadd"] = true;

                if ($todrop) {
                    $_ENTITY_COLLECTION[]["todrop"] = $oldselection; //array_values($todrop);
                }

                if (!method_exists($object, $currentfieldsetter)) {
                    $this->error[$key] = " You may create method " . $currentfieldsetter . " in entity. ";
                } elseif ($error = call_user_func(array($object, $currentfieldsetter), $collection))
                    $this->error[$key] = $error;
            } else {

                /*if (strpos($key_form, ".id")) {
                    // && is_object ($value['options'][0])

                    $entitname = str_replace(".id", "", $key_form);
                    if (strpos($entitname, "\\")) {
                        $classtyperst = explode("\\", $entitname);
                        $classtype = $classtyperst[0];
                        $entitname = $classtyperst[1];
                    } else
                        $classtype = $entitname;


                } else { */
                if ($error = self::checkColumn($object, $metadata, $setter, $_ENTITY_FORM[$key_form])) {
                    $this->error[$key] = $error;
                    continue;
                }
                if (!method_exists($object, $currentfieldsetter)) {
                    if (in_array($key, $fieldNames))
                        $object->{$key} = $_ENTITY_FORM[$key];
                    else
                        $this->error[$key] = " You may create method " . $currentfieldsetter . " in entity. ";
                } elseif ($error = call_user_func(array($object, $currentfieldsetter), $_ENTITY_FORM[$key]))
                    $this->error[$key] = $error;
                //}

                //                }
            }
        }

        $this->validateEntity($object);
        return $object;
    }

    /** Regles propres a l'entite : validate() renvoie [champ => message], vide si tout va bien. */
    private function validateEntity($object): void
    {
        if (method_exists($object, 'validate'))
            $this->error += $object->validate() ?: [];
    }

    /**
     * Controle une valeur recue d'apres l'attribut #[ORM\Column] vise par $setter, et la
     * met au format de stockage. Actif seulement si l'entite declare $dvvalidate = true.
     * Les regles metier restent dans le setter, appele ensuite avec la valeur normalisee.
     *
     * Vide ('' ou espaces) = null si la colonne l'accepte, sinon erreur. Colonnes
     * traduites et types non listes : non controles.
     *
     * @param mixed $value modifiee sur place
     * @return string|null message d'erreur
     */
    private static function checkColumn($object, $metadata, string $setter, &$value): ?string
    {
        if (!$object->dvvalidate)
            return null;
        $mapping = null;
        foreach ($metadata->fieldMappings as $name => $candidate)
            if (strcasecmp($setter, 'set' . $name) === 0)
                $mapping = $candidate;
        if (!$mapping || !in_array($mapping->type, ['string', 'text', 'integer', 'smallint', 'bigint', 'float', 'decimal', 'boolean', 'date', 'datetime'], true))
            return null;

        $about = fn() => ' : ' . t($mapping->fieldName);
        if ($value !== null && !is_scalar($value))
            return t('invalid value') . $about();
        if (is_string($value))
            $value = trim($value);
        if ($value === null || $value === '') {
            if ($mapping->type === 'boolean' && !$mapping->nullable) {
                $value = 0; // case non cochee
                return null;
            }
            $value = null;
            return $mapping->nullable ? null : t('required value') . $about();
        }

        switch ($mapping->type) {
            case 'string':
            case 'text':
                $value = (string)$value;
                $length = $mapping->length ?? ($mapping->type === 'string' ? 255 : null);
                return $length && mb_strlen($value) > $length ? t('value too long', ['max' => $length]) . $about() : null;
            case 'boolean':
                $value = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $valid = $value !== null;
                $value = (int)$value;
                break;
            case 'integer':
            case 'smallint':
            case 'bigint':
                $limit = ['integer' => 2147483647, 'smallint' => 32767, 'bigint' => PHP_INT_MAX][$mapping->type];
                $value = is_bool($value) ? false : filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => -$limit, 'max_range' => $limit]]);
                $valid = $value !== false;
                break;
            case 'float':
            case 'decimal':
                $valid = is_numeric($value) && is_finite((float)$value);
                if ($valid && $mapping->type === 'float')
                    $value = (float)$value;
                break;
            default:
                $date = self::parseDate((string)$value);
                $valid = $date !== null;
                $value = $date?->format($mapping->type === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s');
        }
        return $valid ? null : t('invalid value') . $about();
    }

    /** Date ISO, heure facultative ; null si elle n'existe pas (2026-02-31). Le decalage horaire eventuel est refuse. */
    private static function parseDate(string $value): ?\DateTimeImmutable
    {
        $value = str_replace('T', ' ', $value);
        foreach (['!Y-m-d', '!Y-m-d H:i', '!Y-m-d H:i:s'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            if ($date && $date->format(substr($format, 1)) === $value)
                return $date;
        }
        return null;
    }


    /**
     * Vrai si $setter viserait l'identifiant de l'entite. L'id vient de l'URL,
     * jamais du corps de la requete : sinon __update() ecrit une autre ligne que
     * celle dont la propriete vient d'etre controlee. Seule exception : creer une
     * entite dont la cle n'est pas generee par la base. Casse ignoree, comme pour
     * un appel de methode PHP ("ID" et "x:id" menent aussi a setId()).
     */
    private static function targetsIdentifier($setter, $metadata, $object): bool
    {
        if (!$object->getId() && !$metadata->usesIdGenerator())
            return false;
        foreach ($metadata->identifier as $identifier)
            if (strcasecmp($setter, 'set' . $identifier) === 0)
                return true;
        return false;
    }

    /**
     * Attribut que le client n'ecrit jamais : dates gerees par devups et $dvguarded de
     * l'entite. Le code PHP garde la main (setter, propriete, __update([...])).
     */
    private static function isGuarded($object, string $attribute): bool
    {
        $attribute = strtolower(trim($attribute));
        return in_array($attribute, ['created_at', 'updated_at', 'deleted_at'], true)
            || in_array($attribute, array_map('strtolower', $object->dvguarded), true);
    }

    /** Relation portee par l'entite, hors identifiant, dont la colonne accepte NULL. */
    private static function isOptionalRelation($association, $metadata): bool
    {
        return !empty($association['joinColumns'])
            && !in_array($association['fieldName'], $metadata->identifier, true)
            && ($association['joinColumns'][0]->nullable ?? true);
    }

    /**
     * Remplit $object depuis un corps JSON decode. Les relations ("project.id")
     * sont posees avant les champs, quel que soit l'ordre des cles : un setter peut
     * donc s'appuyer dessus. Une relation facultative recue a null ou '' est videe ;
     * une cle absente ne change rien. Les dates systeme et les attributs de $dvguarded
     * sont ignores.
     *
     * @param $object
     * @param $jsonform
     * @param bool $deeper
     * @return object
     * @throws Exception
     */
    public function hydrateWithJson($object, $jsonform, $deeper = false)
    {

        $this->error = [];
        $this->entity = $object;
        global $em;
        $classlang = get_class($object);
        $metadata = $em->getClassMetadata($classlang);

        if (count($metadata->identifier) > 1) {
            foreach ($metadata->identifier as $identifier) {
                if (!isset($jsonform[$identifier . '.id']) && !$object->{$identifier}->id) {
                    throw new Exception("Undefined identifier key '$identifier' verify your submited data");
                }
            }
            //            $object->hydrate();
        } else if ($object->getId()) {
            $object = $object->hydrate();
        }

        $associationMappings = ($metadata->associationMappings);
        $fieldNames = array_keys($metadata->fieldNames);
        $fieldNames = array_merge($fieldNames, $object->dvtranslated_columns);

        $relations = array_filter((array)$jsonform, fn($key) => str_contains(explode(':', $key)[0], '.'), ARRAY_FILTER_USE_KEY);

        foreach ($relations + (array)$jsonform as $field => $value) {

            $meta = explode(":", $field);

            $imbricate = explode(".", $meta[0]);

            if (isset($meta[1])) {
                $setter = "set" . ucfirst($meta[1]);
            } else
                $setter = "set" . ucfirst($meta[0]);

            if (self::targetsIdentifier($setter, $metadata, $object))
                continue;
            $path = explode('\\', $imbricate[0]);
            if (self::isGuarded($object, isset($imbricate[1]) ? end($path) : ($meta[1] ?? $meta[0])))
                continue;

            if (isset($imbricate[1])) {

                $entitname = str_replace(".id", "", $meta[0]);
                if (strpos($entitname, "\\")) {
                    $classtyperst = explode("\\", $entitname);
                    $classtype = $classtyperst[0];
                    $entitname = $classtyperst[1];
                    if (!isset($associationMappings[$entitname]))
                        continue;
                    $classtype = $associationMappings[$entitname]["targetEntity"];
                } else {
                    $classtype = $entitname;

                    if (!isset($associationMappings[$entitname]))
                        continue;
                    $classtype = $associationMappings[$classtype]["targetEntity"];
                }
                $currentfieldsetter = 'set' . ucfirst($entitname);
                if (!class_exists(ucfirst($classtype)))
                    continue;

                if (($value === null || $value === '') && self::isOptionalRelation($associationMappings[$entitname], $metadata)) {
                    // relation vide, comme formWithPost() : __update() ecrit NULL
                    $object->{$entitname} = new $classtype();
                    $this->entity->dvserialised[$entitname . '_id'] = null;
                    continue;
                }

                if (!is_numeric($value)) {
                    if ($object->dvvalidate)
                        $this->error[$field] = t($value === null || $value === '' ? 'required value' : 'invalid value') . ' : ' . t($entitname);
                    continue;
                }
                $reflect = new \ReflectionClass($classtype);
                $value2 = $reflect->newInstance();

                $value2->setId($value);

                if (!method_exists($this->entity, $currentfieldsetter)) {
                    $object->{$entitname} = $value2;
                    $this->entity->dvserialised[$entitname.'_id'] = $value;
                    // $this->entity->dvserialised[$entitname] = $value2;
                    //                    $this->entity->dvpersistence['this.'.$entitname.'_id'] = $value;
                    //$this->error[$field] = " You may create method " . $setter . " in entity ";
                } elseif ($error = call_user_func(array($this->entity, $currentfieldsetter), $value2->hydrate(false)))
                    $this->error[$field] = $error;
            } else {
                if ($error = self::checkColumn($object, $metadata, $setter, $value)) {
                    $this->error[$field] = $error;
                    continue;
                }
                if (!method_exists($this->entity, $setter)) {
                    if (in_array($field, $fieldNames)) {
                        $this->entity->{$field} = $value;
                        //                        if (in_array($field, $this->entity->dvtranslated_columns))
                        //                            $this->entity->dvpersistence['this.'.$field] = $value;
                        $this->entity->dvserialised[$field] = $value;
                    }
                    continue;
                    //                    else
                    //                        $this->error[$field] = " You may create method " . $setter . " in entity. ";
                } elseif ($error = call_user_func(array($this->entity, $setter), $value)) {
                    $this->error[$field] = $error;
                    continue;
                }
                //                $this->entity->dvpersistence['this.'.$field] = $this->entity->{$field};
            }
        }

        $this->validateEntity($this->entity);
        if ($this->entity instanceof \Model)
            $this->entity->applyResponseMapper(); // la reponse suit les valeurs recues
        return $this->entity;
    }

    private function hydrateEntity($field, $value, $meta, $imbricate) {}

    public static function renderController($view, $resultCtrl)
    {

        extract($resultCtrl);
        include __DIR__ . "/../../" . $view;
    }

    public $entitytarget = "";
    public $datatablemodel = [];
    public $title = "View Title";
    public static $cssfiles = [];
    public static $jsscript = "";
    public static $jsfiles = [];

    // public abstract function listView($next = 1, $per_page = 10);

    public function renderListView($data = [])
    {

        $response = \Response::success();
        if (!$data) {
            foreach ($this as $key => $value) {
                $response->set($key, $value);
            }
        }

        $response->append($data)->render($this->indexView);
    }

    public function renderDetailView($datatablehtml, $return = false, $datatablemodel = "")
    {

        if ($return)
            return array(
                'success' => true, // pour le restservice
                'title' => $this->title, // pour le web service
                'entity' => $this->entitytarget, // pour le web service
                'datatabledetailhtml' => $datatablehtml, // pour le web service
                'datatablemodel' => $datatablemodel, // pour le web service
                'detail' => ''
            );

        \Genesis::renderView(
            'default.detail',
            array(
                'success' => true, // pour le restservice
                'title' => $this->title, // pour le web service
                'entity' => $this->entitytarget, // pour le web service
                'datatabledetailhtml' => $datatablehtml,
                'detail' => ''
            )
        );
    }

    public static function render($view, $data = [])
    {

        $compilate = [];
        if ($data) {
            if (key_exists(0, $data)) {
                foreach ($data as $el) {
                    foreach ($el as $key => $value) {
                        $compilate[$key] = $value;
                    }
                }
            } else {
                $compilate = $data;
            }
        }

        // ETAPE F.3 (v7.1) : BladeD (pas Blade directement) - seul son
        // constructeur cree cache/views s'il manque (voir Genesis.php).
        $blade = new \BladeD([web_dir . "views", admin_dir . 'views'], ROOT . "cache/views");
        echo $blade->view()->make($view, $compilate)->render();
        //die;
    }

    public static function renderView($view, $data = [], $redirect = false)
    {

        global $viewdir, $moduledata;

        if ($redirect && isset($data['redirect'])) {
            header('location: ' . $data['redirect']);
        }

        $data["moduledata"] = $moduledata; //Genesis::top_action($action, $classroot);

        $blade = new \BladeD($viewdir, ROOT . "cache/views");
        echo $blade->view()->make($view, $data)->render();
    }

    public function cloneAction($id)
    {

        $classname = self::getclassname();
        $newclass = ucfirst($classname);
        $newclasstable = $newclass . 'Table';
        $entity = $newclass::find($id);
        $entity->setId(null);
        $entity->__insert();
        return array(
            'success' => true,
            $classname => $entity,
            'tablerow' => $newclasstable::init()->buildindextable()->getSingleRowRest($entity),
            'detail' => ''
        );
    }

    public function lazyloading($entity, $qb = null, $sort = '')
    {
        // Compatibilite : d'anciens controleurs appellent encore
        // lazyloading($entity, $next, $per_page) ; la pagination est lue dans
        // la requete par Lazyloading, seul un QueryBuilder est transmis.
        if (!$qb instanceof \QueryBuilder)
            $qb = null;
        if (!is_string($sort))
            $sort = '';

        $ll = new \dclass\devups\Datatable\Lazyloading($entity);
        $ll->start(new QueryBuilder($entity));

        return $ll->lazyloading($entity, $qb, $sort);
    }

    public static $classname;
}
