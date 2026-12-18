<?php

trait ModelTrait
{

    public $dvfetched = false;
    public $dvold = false;
    public $dvsoftdelete = false;
    public $dvinrelation = false;
    public $dvtranslate = false;
    /** true : valeurs recues controlees d'apres #[ORM\Column], cf. Controller::checkColumn() */
    public $dvvalidate = false;
    /** attributs et relations (['status', 'user']) ignores par hydrateWithJson() : poses par le serveur seulement */
    public $dvguarded = [];
    public $dvid_lang = false; // this attribute has an issue I've forgot the one but this note is just to remind me of that
    // in fact if the attribute is not setted the __get() method will throw a error: attribute not found! why Have i commented it?
    public $dvtranslated_columns = [];
    public $dvpersistence = [];
    public $dvserialised = [];
    protected $with = [];
    private static $dvkeys = ["dv_collection", "with", "dvserialised", "dvpersistence", "dvold", "dvid_lang", "dvfetched", "dvinrelation", "dvsoftdelete", "dvtranslate", "dvtranslated_columns", "dvvalidate", "dvguarded", "dvunloaded",];

    /** relations de $responseMapper que la requete n'a pas chargees, cf. DBAL::unloadedRelations() */
    public $dvunloaded = [];

    public $dv_collection = [];

    public function setId($val) {}

    /**
     * @inheritDoc
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        DBAL::warnUnloadedRelations($this);
        //        $data = get_object_vars($this);
        $data = [];
        //        foreach ($this as $key => $value) {
        foreach ($this->with as $key) {

            if (is_object($this->{$key})) {
                $data[$key] = $this->{$key}->jsonSerialize();
            }
            //            else if ($value)
            //                $data[$key] = $value;

        }

        return $data + $this->dvserialised;
    }

    /**
     * Construit `dvserialised` d'apres le mapping declare par l'entite. Sans mapping
     * (non declare ou vide), rien ne change.
     *
     *     class Contract extends \Model {
     *         public static $responseMapper = [
     *             'id', 'field', 'nbwells',           // colonne, ou valeur ajoutee par addColumn()
     *             'country_id',                       // cle etrangere
     *             'country' => ['id', 'name'],        // relation : charger avec with('country', ['name'])
     *         ];
     *         public function valField() { ... }      // facultatif : valeur calculee
     *     }
     *
     * Chaque cle du mapping est rendue, meme a null. La requete SQL n'est pas modifiee.
     * Appele a l'hydratation : poser le mapping avant de lire, et garder val<Attribut>()
     * sans requete. A declarer dans chaque entite : place dans Model, un seul tableau
     * serait partage par toutes.
     */
    public function applyResponseMapper(): void
    {
        $mapper = property_exists(static::class, 'responseMapper') ? static::$responseMapper : null;
        if (!$mapper)
            return;
        $this->dvserialised = $this->mapResponse($mapper);
        $this->with = []; // les relations demandees sont deja dans dvserialised
    }

    /** @return array les cles de $mapper, dans leur ordre ; cf. applyResponseMapper() */
    public function mapResponse(array $mapper): array
    {
        $data = [];
        foreach ($mapper as $key => $value) {
            [$name, $columns] = is_int($key) ? [$value, null] : [$key, $value];
            $data[$name] = self::mapResponseValue($this->responseValue($name), $columns);
        }
        return $data;
    }

    /** val<Attribut>() si elle existe, sinon la valeur de la base ; null si l'attribut n'existe pas. */
    private function responseValue(string $name)
    {
        if (method_exists($this, 'val' . $name))
            return $this->{'val' . $name}();
        if (str_ends_with($name, '_id')) {
            $key = substr($name, 0, -3);
            $relation = property_exists($this, $key) ? $this->{$key} : null;
            if (is_object($relation) && method_exists($relation, 'getId'))
                return $relation->getId();
        }
        return property_exists($this, $name) ? $this->{$name} : null; // __get() leve une exception
    }

    private static function mapResponseValue($value, ?array $columns)
    {
        if ($value instanceof \DateTimeInterface)
            return $value->format('Y-m-d H:i:s');
        if ($value instanceof \Model) {
            if (!$value->getId())
                return null;
            if ($columns !== null)
                return $value->mapResponse($columns);
            $value->applyResponseMapper();
            return $value->jsonSerialize();
        }
        if (is_array($value) && $columns !== null)
            return array_map(fn($item) => self::mapResponseValue($item, $columns), $value);
        return $value;
    }

    public function serialise(){
        $data =[];
        foreach ($this as $key => $value) {
            if(!in_array($key, self::$dvkeys))
                $data[$key] = $value;
        }
        return $data;
    }
    
    public function __get($attribut)
    {
        if (!property_exists($this, $attribut)) {
            $entityattribut = substr($attribut, 1, strlen($attribut) - 1);
            //var_dump($attribut);
            if ($attribut != "_" . $entityattribut) {
                // Colonne traduite pas encore hydratee (entite neuve, ou lue
                // sans sa langue) : valeur absente, pas une erreur.
                if (!empty($this->dvtranslated_columns) && in_array($attribut, $this->dvtranslated_columns, true))
                    return null;

                // ETAPE E.1 (v7.1) : attribut inconnu - levait un
                // trigger_error() (lui-meme un remplacement anterieur d'un
                // die(), qui tronquait silencieusement la page en cours
                // avec un statut 200) puis rendait null SANS JAMAIS
                // interrompre quoi que ce soit, meme en production ou le
                // trigger_error() n'etait pas emis du tout - une faute de
                // frappe ou une colonne renommee/supprimee passait
                // totalement inapercue. Leve desormais toujours
                // UndefinedPropertyException, journalisee et transformee en
                // reponse 500 par le gestionnaire global
                // (Log::installGlobalHandler()).
                $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);
                throw new UndefinedPropertyException(
                    'Propriété non-définie via __get() : ' . $attribut .
                        ' de la class ' . get_class($this) .
                        ' dans ' . ($trace[0]['file'] ?? '?') .
                        ' à la ligne ' . ($trace[0]['line'] ?? '?')
                );
            }
            if (is_object($this->{$entityattribut})) { //  && isset($this->{$entityattribut . "_id"})

                if ($this->{$entityattribut}->dvfetched)
                    return $this->{$entityattribut};

                $this->{$attribut} = $this->{$entityattribut}->hydrate($this->dvid_lang);
                unset($this->dvpersistence['this.' . $attribut]);
                //                    $classname = get_class($this->{$attribut});
                //                    $this->{"_".$attribut} = $classname::findrow($this->{$attribut . "_id"});

                return $this->{$attribut};
            }
            return null;
        }

        return $this->{$attribut};
    }
    public function __toUpdate__get($attribut)
    {
        global $em; //$global_config;
        //        dv_dump($this);
        //        $config = $global_config[get_class($this)];
        if (!property_exists($this, $attribut)) {

            if ($this->dvtranslate && in_array($attribut, $this->dvtranslated_columns)) {
                if (!$this->id)
                    return null;

                $classlang = get_class($this) . "_lang";

                $metadata = $em->getClassMetadata("\\" . $classlang);
                $cnl = $metadata->table['name'];
                //                $cnl = strtolower($classlang);
                if (property_exists($classlang, $attribut)) {
                    $idlang = DBAL::$id_lang_static;

                    if (!$idlang) {

                        (new DBAL())->setClassname(get_class($this))->getLangValues($this, [$attribut]);
                        return $this->{$attribut};
                    }
                    $sql = " SELECT $attribut FROM `$cnl` WHERE lang_id = $idlang AND " . strtolower(get_class($this)) . "_id = " . $this->id;
                    $data = (new DBAL())->executeDbal($sql, [], DBAL::$FETCH);

                    $this->{$attribut} = $data[0];
                    return $data[0];
                }
            } else {
                $entityattribut = substr($attribut, 1, strlen($attribut) - 1);
                //var_dump($attribut);
                if ($attribut != "_" . $entityattribut) {
                    $trace = debug_backtrace();
                    trigger_error(
                        'Propriété non-définie via __get() : ' . $attribut .
                            ' de la class ' . get_class($this) .
                            ' dans ' . $trace[0]['file'] .
                            ' à la ligne ' . $trace[0]['line'],
                        E_USER_NOTICE
                    );
                    die;
                }
                if (is_object($this->{$entityattribut})) { //  && isset($this->{$entityattribut . "_id"})

                    if ($this->{$entityattribut}->dvfetched)
                        return $this->{$entityattribut};

                    $this->{$attribut} = $this->{$entityattribut}->hydrate($this->dvid_lang);
                    //                    $classname = get_class($this->{$attribut});
                    //                    $this->{"_".$attribut} = $classname::findrow($this->{$attribut . "_id"});

                    return $this->{$attribut};
                }
            }
        } elseif (property_exists($this, $attribut)) { //$this->id &&

            /*
             * if id is defined and value of the attribut of this instance is null (problem with default value) and
             * if devups has never fetch it before then we hydrate the hole instance with it row in database
             */

            if (!$this->dvfetched && $attribut != "id") { // $this->id &&  && !$this->{$attribut}

                /*
                 * the fact is that by a mechanism I don't understand by now once the method detect an association
                 * it automatically makes request to the db what I don't want.
                 * by the way even if we do $entity = $object->imbricate; when the dev will do $entity->attrib it will
                 * automatically hydrate the entity what solve the problem (at least for the current use case)
                 */
                /*if (is_object($this->{$attribut}) && isset($this->{$attribut."_id"})){

                    $classname = get_class($this->{$attribut});
                    $this->{$attribut} = $classname::findrow($this->{$attribut."_id"});

                    return $this->{$attribut};
                }*/
                if (!isset($this->id))
                    return $this->{$attribut};

                /*$classlang = get_class($this);
                $metadata = $em->getClassMetadata("\\" . $classlang);
                $fieldNames = $metadata->fieldNames;
                $assiactions = array_keys($metadata->associationMappings);

                $cn = $metadata->table['name'];
                if (!$this->id)
                    return $this->{$attribut};

                $sql = " SELECT * FROM `$cn` WHERE id = " . $this->id;
                $data = (new DBAL())->executeDbal($sql, [], DBAL::$FETCH);
                //var_dump($classlang." - ".$attribut, $data, $fieldNames);
                foreach ($fieldNames as $k => $val) {
                    $this->{$k} = $data[$k];
                }
                foreach ($assiactions as $k) {
                    //if(isset($data[$k]))
                    $this->{$k}->id = $data[$k . "_id"];
                    $this->{$k . "_id"} = $data[$k . "_id"];
                }

                $this->dvfetched = true;*/
                //return $data[0];
            }
            return $this->{$attribut};
        }

        $trace = debug_backtrace();
        trigger_error(
            'Propriété non-définie via __get() : ' . $attribut .
                ' de la class ' . get_class($this) .
                ' dans ' . $trace[0]['file'] .
                ' à la ligne ' . $trace[0]['line'],
            E_USER_NOTICE
        );
        return null;
    }

    public function __set($name, $value)
    {
        if (str_contains($name, '_id')) {
            $attribut = str_replace('_id', '', $name);
            if (property_exists($this, $attribut) && is_object($this->{$attribut})) {
                $this->{$attribut}->id = $value;
                $this->dvpersistence['this.' . $attribut . '_id'] = $value;
            }
        }
        $this->dvpersistence['this.' . $name] = $value;
        $this->dvserialised[$name] = $value;
        // TODO: Implement __set() method.
        $this->{$name} = $value;
    }

    /**
     * create a new entry
     * @return integer
     */
    public function __insert()
    {
        if (isset($this->created_at))
            $this->created_at = date(\DClass\lib\Util::dateformat);

        $dbal = new DBAL();
        DBAL::$id_lang_static = $this->dvid_lang;
        $id = $dbal->createDbal($this);
        return $id;
    }

    /**
     * return the row as design in the database
     * @example http://easyprod.spacekola.com description
     * @param type $id
     * @return $this
     */
    public static function count($parameter = null, $value = null)
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        if (is_null($parameter))
            return $qb->select()->count();

        if (is_object($parameter) || is_array($parameter))
            return $qb->select()->where($parameter)->count();

        return $qb->select()->where($parameter, "=", $value)->count();
    }


    /**
     * return the firt
     * @example http://easyprod.spacekola.com description
     * @param type $id
     * @return $this
     */
    public static function first($id_lang = null)
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        $qb->setLang($id_lang);
        return $qb->select()->getInstance();
    }

    /**
     * return the firt
     * @example http://easyprod.spacekola.com description
     * @param type $id
     * @return $this
     */
    public static function firstOrCreate($constraint, $data = [], $id_lang = null)
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        $qb->setLang($id_lang);
        return $qb->firstOrCreate($constraint, $data, $id_lang);
    }

    /**
     * return the firt
     * @example http://easyprod.spacekola.com description
     * @param type $id
     * @return $this
     */
    public static function firstOrNull($id_lang = null)
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        $qb->setLang($id_lang);
        return $qb->firstOrNull($id_lang);
    }

    /**
     * return the firt
     * @example http://easyprod.spacekola.com description
     * @param type $id
     * @return $this
     */
    public static function firstOrNew($constraint, $data = [], $id_lang = null)
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        $qb->setLang($id_lang);
        return $qb->firstOrNew($constraint, $data, $id_lang);
    }

    /**
     * return the row as design in the database
     * @example http://easyprod.spacekola.com description
     * @param type $id
     * @return $this
     */
    public static function last($id_lang = null)
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        $qb->setLang($id_lang);
        return $qb->select()->orderby($qb->getTable() . ".id desc")->limit(1)->getInstance();
    }

    /**
     * return the row as design in the database
     * @example http://easyprod.spacekola.com description
     * @param type $id
     * @return $this
     */
    public static function lastrow()
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        return $qb->select()->orderby("id desc")->limit(1)->getInstance();
    }

    /**
     * return the row as design in the database
     * @example http://easyprod.spacekola.com description
     * @param type $id
     * @return $this
     */
    public static function index($index = 1, $id_lang = null)
    {
        $i = (int)$index;
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        return $qb->getIndex($index, $id_lang);
        /*if ($i < 0) {
            $nbel = $qb->count();
            if ($nbel == 1)
                return $entity;

            $i += $nbel;
            return $qb->select()->limit($i - 1, $i)->getInstance($recursif, $collect);
        }

        return $qb->select()->limit($i - 1, $i)->getInstance($recursif, $collect);*/
    }

    /**
     * return the attribut as design in the database
     * @example http://easyprod.spacekola.com description
     * @param string $attribut
     * @param int $id
     * @return mixed
     */
    public static function getattribut($attribut, $id)
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        return $qb->select($attribut)->where("this.id", $id)->getValue();
    }

    /**
     * return the attribut as design in the database
     * @example http://easyprod.spacekola.com description
     * @param string $attribut
     * @param string $value
     * @return $this
     */
    public static function getbyattribut($attribut, $value, $id_lang = false)
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        if ($id_lang)
            $entity->dvid_lang = $id_lang;

        $qb = new QueryBuilder($entity);
        $qb->setLang($id_lang);
        return $qb->select()->where($attribut, $value)->getInstance();
    }


    /**
     * @param ...$columns
     * @return QueryBuilder
     * @throws ReflectionException
     */
    public static function addColumns(...$columns)
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);

        $qb->custom_columns_array = [...$columns];
        //        $qb->custom_columns .= implode(", ", $columns);
        return $qb; // ->addColumns($columns)->getValue();
    }

    public static $columns = [];

    /**
     * @param ...$columns
     * @return QueryBuilder
     * @throws ReflectionException
     */
    public static function addColumn($column, $as = "")
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        if ($as) {
            if (!isset(Model::$columns[get_called_class()]))
                Model::$columns[get_called_class()] = [];

            $var = explode(':', $as);
            if (count($var) == 2) {
                Model::$columns[get_called_class()][] = $var;
                $as = $var[0];
            } else
                Model::$columns[get_called_class()][] = $as;

            $as = " AS $as";
        }
        $qb = new QueryBuilder($entity);
        $qb->custom_columns .= (" (" . $column . ") $as ");
        return $qb; // ->addColumns($columns)->getValue();

    }

    public static function addAttributes($entity)
    {
        $attrs = [];
        if (!isset(Model::$columns[get_called_class()]))
            return [];
        //dv_dump($entity, Model::$columns[get_called_class()]);
        foreach (Model::$columns[get_called_class()] as $att) {
            if (!isset($entity->{$att[0]}))
                continue;

            if (is_array($att)) {
                if ($att[1] == 'bool')
                    $attrs[$att[0]] = (bool)$entity->{$att[0]};
                elseif ($att[1] == 'int')
                    $attrs[$att[0]] = (int)$entity->{$att[0]};
                else
                    throw new Exception("The parsing key " . $att[1] . " is not recognized!");
            } else
                $attrs[$att] = $entity->{$att};
        }
        return $attrs;
    }

    /**
     * @param ...$columns
     * @return QueryBuilder
     * @throws ReflectionException
     */
    public static function addIndexColumn($columnOrder, $alias)
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        $qb->addIndex($columnOrder, $alias);
        return $qb; // ->addColumns($columns)->getValue();
    }

    /**
     * return the row as design in the database
     * @example http://easyprod.spacekola.com description
     * @param int $id
     * @return $this
     */
    public static function findrow($id, $id_lang = null, $qb = null)
    {

        $classname = get_called_class();
        $reflection = new ReflectionClass($classname);
        $entity = $reflection->newInstance();
        $entity->setId($id);

        if ($id_lang)
            $entity->dvid_lang = $id_lang;

        if (!$qb)
            $qb = new QueryBuilder($entity);
        $qb->setLang($id_lang);
        if (is_array($id)) {

            return $qb->where("this.id")->in($id)->get();
        }
        if ($entity->dvtranslate) {
            //            if (!$id_lang)
            //                $id_lang = Dvups_lang::defaultLang()->getId();

            return $qb //->select()
                //->leftjoinrecto($classname . "_lang")
                ->where("this.id", "=", $id)
                //->where($classname . "_lang.lang_id", "=", $id_lang)
                ->getInstance();
        } else
            return $qb->select()->where("this.id", "=", $id)->getInstance();
    }

    /**
     * return the entity
     * when recursif set to false, attribut as relation manyToOne has just their id hydrated
     * when recursif set to true, the DBAL does recursif request to hydrate the association entity and those of it.
     * @param integer | array $id the id of the entity
     * @param boolean $recursif [true] tell the DBAL to find all the data of the relation
     * @return $this | array
     */
    public static function find($id, $id_lang = null, $qb = null)
    {
        $classname = get_called_class();

        // ETAPE 8.7 (v8.1) : cache d'identite (DBAL::identityCacheGet/Put) -
        // uniquement pour le cas simple (pas de $qb fourni par l'appelant,
        // qui pourrait porter des _with()/jointures que le cache ne connait
        // pas, et pas un $id tableau - bulk/composite, hors perimetre ici).
        $useCache = !$qb && !is_array($id);
        if ($useCache) {
            $cached = DBAL::identityCacheGet($classname, $id, $id_lang);
            if ($cached !== null)
                return $cached;
        }

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        if ($id_lang)
            $entity->dvid_lang = $id_lang;

        if (!$qb)
            $qb = new QueryBuilder($entity);
        $qb->setLang($id_lang);
        if (is_array($id)) {
            if (is_string(array_key_first($id)))
                return $qb->where($id)->getInstance();

            return $qb->whereIn("this.id", $id)->get();
        } else
            $entity->setId($id);

        $instance = $qb->select()->where("this.id", "=", $id)
            ->getInstance();

        if ($useCache && $instance && $instance->getId())
            DBAL::identityCachePut($classname, $id, $id_lang, $instance);

        return $instance;
    }

    /**
     * return the entity
     * when recursif set to false, attribut as relation manyToOne has just their id hydrated
     * when recursif set to true, the DBAL does recursif request to hydrate the association entity and those of it.
     * @param integer | array $id the id of the entity
     * @param boolean $recursif [true] tell the DBAL to find all the data of the relation
     * @return $this | array
     */
    public static function findOrNull($id, $id_lang = null)
    {
        $classname = get_called_class();
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        if ($id_lang)
            $entity->dvid_lang = $id_lang;

        $qb = new QueryBuilder($entity);
        $qb->setLang($id_lang);
        if (is_array($id)) {
            if (is_string(array_key_first($id)))
                return $qb->where($id)->firstOrNull();

            return $qb->whereIn("this.id", $id)->get();
        }
        $entity->setId($id);

        return $qb->select()->where("this.id", "=", $id)
            ->firstOrNull();
    }

    private static $keyvalues = [];

    /**
     * create entity row and return id(s) of row(s)
     * @param ...$keyvalues
     * @return array|int|mixed
     */
    public static function create(...$keyvalues)
    {
        $ids = [];
        foreach ($keyvalues as $keyvalue) {
            self::$keyvalues = $keyvalue;
            $classname = get_called_class();
            $ids[] = DBAL::_createDbal($classname, $keyvalue);
        }
        if (count($ids) == 1)
            return $ids[0];

        return $ids;
    }

    public static function createInstance(...$keyvalues)
    {
        $ids = self::create($keyvalues);
        if (count($ids)) {
            $instances = [];
            foreach ($ids as $id) {
            }
        }
    }

    public static function createFrom($data, $table_targeted)
    {

        $classname = get_called_class();

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        return $qb->createFrom($data, $table_targeted);
    }

    /**
     * update a part or an entire entity
     * @example http://easyprod.spacekola.com description
     * @param Mixed $arrayvalues
     * @param Mixed $seton
     * @param Mixed $case id
     * @return \QueryBuilder
     */
    public static function update($arrayvalues, $primarykey, $where = "", $classname = "")
    {
        if (!$classname)
            $classname = \Model::shortClassName(get_called_class());

        foreach ($primarykey as $key => $value) {
            $where .= " AND $key = $value ";
        }

        return DBAL::_updateDbal($classname, $arrayvalues, $where);
    }

    /**
     * return the entity
     * when recursif set to false, attribut as relation manyToOne has just their id hydrated
     * when recursif set to true, the DBAL does recursif request to hydrate the association entity and those of it.
     * @param type $id the id of the entity
     * @param boolean $recursif [true] tell the DBAL to find all the data of the relation
     * @return \QueryBuilder
     */
    public static function delete($id = null, $force = false)
    {

        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        if (is_array($id)) {
            $qb = new QueryBuilder($entity);
            return $qb->whereIn("this.id", $id)->delete($force);
        } elseif (is_numeric($id)) {
            $entity->setId($id);
            $dbal = new DBAL();
            return $dbal->deleteDbal($entity, $force);
        } else {
            $qb = new QueryBuilder($entity);
            return $qb->delete($force);
        }
    }

    /**
     *
     * @param string $sort
     * @param type $order
     * @return type
     */
    public static function all($sort = 'id', $order = "asc", $id_lang = null)
    {
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        if ($entity->dvtranslate) {
            $qb->setLang($id_lang);
        }
        if ($sort == 'id')
            $sort = $qb->getTable() . "." . $sort;

        return $qb->select()->handlesoftdelete()->orderby($sort . " " . $order)->get();
    }

    /**
     * Return an array of rows as in database.
     * @example http://easyprod.spacekola.com/doc/#allrow
     * @param String $att the attribut you want to order by
     * @param String $order the ordering model ( ASC default, DESC, RAND() )
     * @return Array
     */
    public static function allrows($sort = 'id', $order = "", $id_lang = null)
    {
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        if ($entity->dvtranslate) {
            $qb->setLang($id_lang);
        }
        if ($sort == 'id')
            $sort = $qb->getTable() . "." . $sort;

        return $qb->select()
            //->handlesoftdelete()
            ->orderBy($sort . " " . $order)->get();
    }

    public static function trashed($sort = 'id', $order = "", $id_lang = null)
    {
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        if ($entity->dvtranslate) {
            $qb->setLang($id_lang);
        }
        if ($sort == 'id')
            $sort = $qb->getTable() . "." . $sort;

        return $qb->select()
            ->orderBy($sort . " " . $order)->trashed();
    }


    /**
     * return instance of \QueryBuilder white the select request sequence.
     * @param string $columns
     * @return \QueryBuilder
     * @example name, description, category if none has been set, all will be take.
     */
    public static function select($columns = '*', $id_lang = null, $defaultjoin = true)
    {
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity, $defaultjoin);
        if ($entity->dvtranslate) {

            $qb->setLang($id_lang);
        }

        return $qb->select($columns);
    }

    /**
     * @param $column
     * @return QueryBuilder
     */
    public static function selectSum($column)
    {
        return self::select("SUM($column)", false, false);
    }

    /**
     * @param $defaultjoin
     * @return QueryBuilder
     * @throws ReflectionException
     */
    public static function initQb($defaultjoin = true)
    {
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity, $defaultjoin);
        return $qb;
    }

    /**
     * @param $defaultjoin
     * @return QueryBuilder
     * @throws ReflectionException
     */
    public static function initBulk()
    {
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        return $qb->initBulk();
    }

    /**
     * Memes sentinelles que QueryBuilder::where(), transmises
     * TELLES QUELLES : `Model::where('col', 0)` doit atteindre l'instance
     * `where()` comme un appel a DEUX arguments (`$value` reste la
     * sentinelle), pas comme trois arguments explicites dont le troisieme
     * vaudrait `null` par defaut - sinon la distinction deux/trois
     * arguments que QueryBuilder::where() sait desormais faire serait
     * perdue avant meme d'y arriver.
     *
     * @param $column
     * @param mixed $operator
     * @param mixed $value
     * @return QueryBuilder
     */
    public static function where($column, $operator = QueryBuilder::NO_ARG, $value = QueryBuilder::NO_ARG, $id_lang = null)
    {
        return self::select("*", $id_lang)->where($column, $operator, $value);
    }

    /**
     * @param $column
     * @param null $operator
     * @param null $value
     * @return QueryBuilder
     */
    public static function whereId($id, $id_lang = null)
    {
        if (is_array($id)) {
            if (is_string(array_key_first($id)))
                return self::select("*", $id_lang)->where($id);

            return self::select("*", $id_lang)->whereIn("this.id", $id);
        }
        return self::select("*", $id_lang)->where("this.id", $id);
    }

    /**
     * @param $column
     * @param null $operator
     * @param null $value
     * @return QueryBuilder
     */
    public static function where_str($column, $link = "AND", $id_lang = null)
    {
        return self::select("*", $id_lang)->where_str($column, $link);
    }

    /**
     * @param $column
     * @param null $operator
     * @param null $value
     * @return QueryBuilder
     */
    public static function with($entity, $attr = [])
    {
        return self::select()->with($entity, $attr);
    }

    /**
     * @param $entity
     * @param callable $resolver fn(array $ids): array [id => valeur]
     * @return QueryBuilder
     */
    public static function withBatched($entity, callable $resolver)
    {
        return self::select()->withBatched($entity, $resolver);
    }

    /**
     * @param $classname
     * @param $alias
     * @param $constraint
     * @return QueryBuilder
     */
    public static function leftJoinOn($classname, $alias = "", $constraint = "")
    {
        return self::select()->leftJoinOn($classname, $alias = "", $constraint = "");
    }

    /**
     * @param $column
     * @param $collection
     * @return QueryBuilder
     */
    public static function whereIn($column, $collection)
    {
        return self::select()->whereIn($column, $collection);
    }

    /**
     * @param $column
     * @param $collection
     * @return QueryBuilder
     */
    public static function whereInReverse($value, $collection)
    {
        return self::select()->whereInReverse($value, $collection);
    }

    public static function join($classname, $classnameon = null, $id_lang = null)
    {
        return self::select("*", $id_lang)->leftjoin($classname, $classnameon);
    }

    /**
     * @param null $id
     * @param null $update
     * @return mixed
     * @throws ReflectionException
     */
    public static function dclone($id = null, $update = null)
    {
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        if ($id)
            return $qb->__dclone($update)->where("this.id", $id)->exec(DBAL::$INSERT);

        return $qb->__dclone($update);
    }

    /**
     * return instance of \QueryBuilder white the select request sequence.
     * @param string $columns
     * @return QueryBuilder
     * @example name, description, category if none has been set, all will be take.
     */
    public static function orderBy($column, $sort = "")
    {
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        return $qb->orderBy($column, $sort);
    }

    /**
     * return instance of \QueryBuilder white the select request sequence.
     * @param string $columns
     * @return float
     * @example name, description, category if none has been set, all will be take.
     */
    public static function sum($columns)
    {
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        return $qb->sum($columns);
    }

    public static function avg($columns, $as = "")
    {
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);

        return $qb->avg($columns, $as);
    }

    public static function max($columns, $as = "")
    {
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        return $qb->max($columns, $as);
    }

    public static function distinct($columns)
    {
        $reflection = new ReflectionClass(get_called_class());
        $entity = $reflection->newInstance();

        $qb = new QueryBuilder($entity);
        return $qb->distinct("$columns");
    }

    public function inCollectionOf($collection, $key_map = "")
    {

        if (!$this->getId())
            return [];

        $thisclass = \Model::shortClassName($this);
        $entityTable = $collection;
        $entity_id = "id";

        $dbal = new DBAL();
        if ($key_map) {
            // do nothing
            $entityTable = $key_map;
        } elseif ($dbal->tableExists($collection . '_' . $thisclass)) {
            $entityTable = $collection . '_' . $thisclass;
            $entity_id = $collection . "_id";
        } elseif ($dbal->tableExists($thisclass . "_" . $collection)) {
            $entityTable = $thisclass . "_" . $collection;
            $entity_id = $collection . "_id";
        }
        //        else {
        //            $association = false;
        //            $entityTable = $entityName;
        //            $direction = "lr";
        //        }

        $collection_ids = [];

        $dbal = new DBAL();
        $results = $dbal->executeDbal(strtolower(" select $entity_id from `$entityTable` where " . $thisclass . "_id = " . $this->getId()), [], DBAL::$FETCHALL);
        foreach ($results as $index => $values)
            $collection_ids[] = $values[0];
        //$result = $result[$index][0];

        return $collection_ids;
        //return implode(",", $collection_ids);
    }

    public function entityKeyInsert($fieldNames, $assiactions = [], $suffix = "", &$softdelete = null)
    {
        $keys = [];
        foreach ($assiactions as $key) {
            $keys[$key . '_id' . $suffix] = $this->{$key}->id;
        }

        foreach ($this as $key => $val) {
            if (array_key_exists($key, $fieldNames))
                $keys[$key . $suffix] = $val;
        }
        if (!isset($this->created_at))
            $keys['created_at' . $suffix] = date("Y-m-d H:i:s");

        return $keys;
    }

    public function entityKeyUpdate($fieldNames, $assiactions = [])
    {
        $keys = [];
        // sans etat lu (entite construite par id, jamais hydratee), toutes
        // les valeurs presentes sont considerees comme modifiees
        $old = is_object($this->dvold) ? $this->dvold : null;
        foreach ($assiactions as $key) {
            if ($old && $this->{$key}?->id == $old->{$key}?->id)
                continue;
            $keys[$key . '_id'] = $this->{$key}?->id;
        }
        foreach ($this as $key => $val) {
            if (!array_key_exists($key, $fieldNames))
                continue;
            if ($old) {
                if ($val != $old->{$key})
                    $keys[$key] = $val;
                continue;
            }
            // ETAPE F.2 (v7.1) : sans etat lu, un champ jamais renseigne par
            // l'appelant (new Entite($id) + quelques proprietes du formulaire,
            // le chemin de mise a jour utilise partout dans le framework -
            // CrudTrait::updateAction(), Dvups_adminController::updateAction())
            // garde sa valeur PHP par defaut null - l'inclure dans l'UPDATE
            // ecrasait silencieusement en base toute colonne NOT NULL absente
            // du formulaire (ex. `login` sur une mise a jour partielle de
            // Dvups_admin ne touchant que `name`) : invisible sous sql_mode
            // tolerant (UPDATE NULL -> defaut implicite + warning), erreur
            // 1048 sous sql_mode strict (MySQL 8, celui de la CI). Une valeur
            // jamais fournie n'est plus consideree comme "modifiee a null".
            if ($val !== null)
                $keys[$key] = $val;
        }
        /*dv_dump($this->dvtranslate, $keys);
        if ($this->dvtranslate){
            foreach ($this->dvtranslate as $key)
                unset($keys[$key]);
        }*/
        return $keys;
    }

    public function entityKey($fieldNames, $assiactions = [], $without = [], &$softdelete = null)
    {
        $keys = [];
        foreach ($assiactions as $key) {
            if (in_array($key, $without))
                continue;
            $keys[$key . '_id'] = $this->{$key}?->id;
        }
        foreach ($this as $key => $val) {
            if (in_array($key, $without))
                continue;
            if (array_key_exists($key, $fieldNames))
                $keys[$key] = $val;
        }
        return $keys;
    }

    public function entityKeyForm()
    {
        $keys = [];

        foreach ($this as $key => $val) {
            if (in_array($key, self::$dvkeys))
                continue;
            if (is_object($val)) {
                $keys[$key . '.id'] = $val->getId();
            } else
                $keys[$key] = $val;
        }
        return $keys;
    }

    public static function getIdentifyKey($classname = '')
    {

        global $em;
        if (!$classname)
            $classname = get_called_class();
        $metadata = $em->getClassMetadata("\\" . $classname);

        if (count($metadata->identifier) > 1) {
            $identifier = [];
            foreach ($metadata->identifier as $id) {
                $identifier[$id . "_id"] = $id . "_id";
            }
            return $identifier;
        }
        return array_combine($metadata->identifier, $metadata->identifier);
    }

    /**
     * ETAPE 8.6 (v8.1) : helper partage - colonne(s) => valeur(s) courante(s)
     * identifiant CETTE instance, construit sur getIdentifyKey() (les noms
     * de colonnes, deja agnostiques au simple/composite via
     * $metadata->identifier). Point unique vise par findByIdDbal(),
     * deleteDbal(), QueryBuilder::whereId()/set() pour remplacer le ".id"
     * code en dur qui ne marche que pour une cle simple nommee "id" -
     * chantier 3, point 3 (conventions implicites -> metadonnees Doctrine).
     *
     * Une colonne composite (ex. "tree_id") est portee soit par un champ
     * scalaire deja hydrate sur l'instance (dynamique, voir hydrateData()),
     * soit - avant toute hydratation - par l'objet de relation associe
     * (son id, potentiellement encore null sur une instance neuve).
     *
     * @return array colonne => valeur
     */
    public function entityIdentifier()
    {
        $values = [];
        foreach (static::getIdentifyKey() as $column) {
            if (property_exists($this, $column)) {
                $values[$column] = $this->{$column};
                continue;
            }

            $field = substr($column, -3) === '_id' ? substr($column, 0, -3) : $column;
            $values[$column] = isset($this->{$field}) ? $this->{$field}?->getId() : null;
        }

        return $values;
    }


    /**
     * @param $next
     * @param $perpage
     * @param $order
     * @param $debug
     * @return \dclass\devups\Datatable\Lazyloading|int|QueryBuilder
     * @throws ReflectionException
     */
    public static function lazyloading($order = "", $qb = null, $debug = false)
    { //
        $classname = get_called_class();
        $reflection = new ReflectionClass($classname);
        $entity = $reflection->newInstance();

        $ll = new \dclass\devups\Datatable\Lazyloading($entity);
        $ll->start(new QueryBuilder($entity));
        if ($debug)
            return $ll->renderQuery()->lazyloading($entity, $qb, $order);

        return $ll->lazyloading($entity, $qb, $order);
    }

    public static function importSanitizer($key, $value)
    {
        return $value;
    }

    public static function truncate()
    {

        $classname = strtolower(\Model::shortClassName(get_called_class()));
        $sql = "TRUNCATE `" . $classname . "`; ";
        $dbal = new DBAL();
        $dbal->executeDbal($sql);
    }

    public function hydrateMatch($flowDB, $entity, $with_lang)
    {

        //        echo "<pre><br>";
        //        var_dump($entity, $with_lang);
        if (isset($with_lang[$entity])) {
            (new DBAL($this))->getLangValues($this, $with_lang[$entity]);
        }

        foreach ($this as $key => $val) {

            if (isset($flowDB[$entity . '_' . $key])) {
                $this->{$key} = $flowDB[$entity . '_' . $key];
                $this->dvserialised[$key] = $flowDB[$entity . '_' . $key];

                //                echo "<pre><br>";
                //                var_dump($entity, $key,  $flowDB[$entity . '_' . $key]);
            } elseif (is_object($this->{$key})) {
                if (isset($flowDB[$entity . '_' . $key . '_id'])) {
                    $this->{$key}->id = $flowDB[$entity . '_' . $key . '_id'];
                    $this->dvserialised[$key . '_id'] = $flowDB[$entity . '_' . $key . '_id'];
                    $this->{$key}->hydrateMatch($flowDB, $entity . '_' . $key, $with_lang);

                    $this->with[] = $key;
                    //                  $this->dvserialised[$key] = $this->{$key}->jsonSerialize();
                }
            }
        }

        //        if (!$deep)
        //            return;

    }

    private function parseLang($str)
    {
        $result = [];

        preg_match_all('/\[(.*?)\](.*?)(?=\[|$)/', $str, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $lang = $match[1];
            $value = $match[2];
            $result[$lang] = $value;
        }

        return $result;
    }

    public function hydrateData(
        $flowBD,
        $id_lang,
        $without,
        $custom_column_keys,
        $with_lang
    ) {

        foreach ($this->dvtranslated_columns as $append) {

            //            if (get_class($this) == 'Tree_item')
            //                dv_dump($flowBD[$append]);
            if (isset($flowBD[$append])) {
                //                $this->{$append} = $flowBD[$append];
                if ($id_lang)
                    $this->{$append} = $this->dvserialised[$append] = $flowBD[$append];
                else
                    $this->{$append} = $this->dvserialised[$append] = $this->parseLang($flowBD[$append]);
                //                unset($this->dvtranslated_columns[$append]);
                unset($flowBD[$append]);
            }
        }

        foreach ($flowBD as $key => $value) {
            $this->{$key} = $value;
            if (!$value || in_array($key, $without)) {
                continue;
            }
            $this->dvserialised[$key] = $value;
        }

        foreach ($this as $key => $value) {

            //            var_dump($key);
            if (in_array($key, $without)) {
                continue;
            }
            if (array_key_exists($key . "_id", $flowBD) && is_object($value)) {

                $this->{$key . "_id"} = $flowBD[$key . "_id"];
                $this->dvserialised[$key . "_id"] = $flowBD[$key . "_id"];
                if (!$flowBD[$key . "_id"] || !($value)) {
                    if (array_key_exists($key, $flowBD))
                        $this->{$key} = $flowBD[$key];
                    continue;
                }

                $value->setId($flowBD[$key . "_id"]);
                $value->dvid_lang = $id_lang;
                $value->hydrateMatch($flowBD, $key, $with_lang);
                $this->{$key} = $value;

                $this->with[] = $key;
                //                  $this->dvserialised[$key] = $value->jsonSerialize();

            } elseif (isset($flowBD[$key])) {
                $this->{$key} = $flowBD[$key];
                $this->dvserialised[$key] = $flowBD[$key];
            }
        }
        $this->dvpersistence = [];

        return $this;
    }
}
