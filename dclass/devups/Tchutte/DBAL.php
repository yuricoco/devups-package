<?php

use dclass\devups\Tchutte\DB_dumper;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;

/**
 * Description of DBAL 3.1.0 *
 * Abstraction database layer implement object \DateTime structire
 * nullable value for many to one relation
 *
 * @author Atemkeng Azankang
 */
class DBAL extends Database
{
    /**
     * Cle UNIQUE du cache de connexion
     * ($pdocache global). Avant ce correctif, la cle etait $this->objectName
     * (nom de l'entite passee au constructeur) - `new DBAL()` sans argument
     * (chemin de Model::__insert()/__update()) tombait sur la cle `null`,
     * tandis que `new QueryBuilder($entity)` (chemin de Model::find(),
     * QueryBuilder etend DBAL et transmet l'entite au parent) tombait sur le
     * nom de la classe reelle - autant de cles que d'entites lues plus une
     * pour toutes les ecritures confondues, verifie empiriquement par
     * spl_object_id() : Agency::find() et Service::find() donnaient deja
     * deux connexions PDO distinctes entre elles, et une troisieme distincte
     * pour toute ecriture. Une seule connexion pour tout le projet : la cle
     * ne doit plus jamais varier avec l'entite traitee.
     */
    private const SHARED_CONNECTION_KEY = '__dbal_shared_connection__';

    protected $defaultjoin = "";
    public $custom_columns = "";
    public $custom_columns_array = [];
    public $custom_column_keys = [];
    protected $collect = [];
    public $_join_table = [];
    public $_with = [];
    public $_withBatched = [];
    public $_without = [];
    public $_with_lang = [];
    public $_query_values = [];
    public $_query_params = [];
    /**
     *
     * @var type
     */
    protected $object;
    protected $classmetadata;

    /**
     *
     * @var string
     */
    protected $objectName;
    protected $table;

    /**
     * @return mixed
     */
    public function getTable()
    {
        return $this->table;
    }

    protected $instanceid;

    protected $cache_key;
    /**
     *
     * @var type
     */
    protected $objectVar;
    /**
     *
     * @var type
     */
    protected $id_lang;
    public static $id_lang_static;

    /**
     *
     * @var type
     */
    protected $objectValue;

    /**
     *
     * @var type
     */
    protected $nbVar;

    /**
     * collection d'objet utilisé dans les relations de n:n et dans les relations 1:n bidirectionnelles
     * @var type
     */
    protected $listeEntity;
    protected $objectCollection;

    /**
     *
     * @var type
     */
    protected $softdelete = false;
    protected $dvtrashed = false;

    /**
     *
     * @var type
     */
    private $select;

    /**
     *
     * @var type
     */
    private $en;

    /**
     * liste des entités en relation de 1:n et 1:1
     * @var type
     */
    protected $entity_link_list;
    protected $fieldNames;
    protected $associations;
    private $iterat;
    private $update = false;

    public function __construct($object = null, $id_lang = null)
    {

        $this->id_lang = $id_lang;
        $this->instanciateVariable($object);
        //        echo "DBAL ".$this->objectName;

        global $pdocache;
        if (isset($pdocache[self::SHARED_CONNECTION_KEY]))
            $this->link = $pdocache[self::SHARED_CONNECTION_KEY];
        else {
            parent::__construct();
            $pdocache[self::SHARED_CONNECTION_KEY] = $this->link;
        }
        //        global $em;
        //        $this->em = $em;

    }

    /**
     * Connexion PDO UNIQUE, partagee par toute lecture et toute
     * ecriture passant par DBAL/QueryBuilder/Model - jamais une seconde
     * connexion fabriquee a cote. Doctrine (`getEntityManager()`) ne sert
     * qu'a la lecture de metadonnees (mapping des entites, migrations de
     * schema) : il n'execute aucune requete metier dans ce framework, sa
     * propre connexion reste donc volontairement separee et n'a pas a
     * apparaitre ici.
     *
     * Construit paresseusement au premier appel (comme toute utilisation
     * normale de DBAL), puis relit du meme cache `$pdocache` que le
     * constructeur - un seul et meme objet PDO pour toute la duree de la
     * requete, quel que soit l'appelant (verifie par spl_object_id() depuis
     * plusieurs FrontController et depuis Model::find()/->__insert()).
     */
    public static function pdo(): \PDO
    {
        global $pdocache;
        if (!isset($pdocache[self::SHARED_CONNECTION_KEY])) {
            new self();
        }
        return $pdocache[self::SHARED_CONNECTION_KEY];
    }

    //    public static function getEntityManager() {
    public static function getEntityManager()
    {
        global $enittycollection;

        $global_navigation = Core::buildOriginCore();
        $enittyfoldes = [];
        $enittyfoldes[] = ROOT . "dclass/extends";

        foreach ($global_navigation as $key => $project) {
            if (is_object($project)) {
                foreach ($project->listmodule as $key => $module) {
                    if (is_object($module)) {
                        if (file_exists($rep = ROOT . "src/" . $project->name . "/" . $module->name . "/Entity")) {
                            $enittyfoldes[] = $rep;
                            foreach ($module->listentity as $key => $entity) {
                                if (is_object($entity))
                                    //var_dump($entity);
                                    $enittycollection[strtolower($entity->name)] = ROOT . "src/" . $project->name . "/" . $module->name;
                            }
                        }
                    }
                }
            }
        }

        // Create a simple "default" Doctrine ORM configuration for Attributes
        $isDevMode = true;
        $config = ORMSetup::createAttributeMetadataConfig($enittyfoldes, $isDevMode);
        // L'EntityManager n'est utilise ici que pour les metadonnees
        // (getClassMetadata/isTransient - voir DBAL::getDoctrineMetadata()) :
        // aucune entite Doctrine n'est jamais persistee/chargee via lui (Tchutte
        // reste le seul ORM d'execution), donc aucune proxy n'est reellement
        // generee - mais le constructeur d'EntityManager (ORM 3) exige quand
        // meme un repertoire de proxy configure.
        $config->setProxyDir(sys_get_temp_dir());
        $config->setProxyNamespace('DevupsDoctrineProxies');
        // database configuration parameters
        $conn = array(
            'driver' => 'pdo_mysql',
            'dbname' => dbname,
            'user' => dbuser,
            'password' => dbpassword,
            'host' => dbhost,
            'charset' => 'utf8mb4', // T93 : sinon Doctrine cree toute nouvelle table en utf8mb3
            //    'path' => __DIR__ . '/db.sqlite',
        );

        // obtaining the entity manager
        return new EntityManager(DriverManager::getConnection($conn, $config), $config);
    }


    public function setCollect(array $collect)
    {
        foreach ($collect as $el) {
            $this->collect[] = str_replace("this.", "`" . $this->table . "`.", $el);
        }
        //$this->collect = $collect;
    }

    protected $em;

    public function is_doctrine_entity($className)
    {
        //        $this->em = $this->getEntityManager();
        return !$this->em->getMetadataFactory()->isTransient("\\" . $className);
    }

    public function getDoctrineMetadata($className)
    {

        if ($this->is_doctrine_entity($className))
            return $this->em->getClassMetadata("\\" . $className);

        return null;
    }

    /**
     * persiste les entités issue d'un attribut en relation de n:n
     *
     * @param integer $id l'id de l'entité proprietère de la relation
     */
    private function manyToManyAdd($id, $update = false, $change_collection = [])
    {
        /**
         * on traite chaque attribut de maniere unique, attribut qui est lui aussi une liste d'entité
         */
        $success = true;
        foreach ($this->objectCollection as $index => $listentity) {

            /**
             * on isole chaque entité contenu dans la liste des entités
             */
            $association = true;
            foreach ($listentity as $entity) {

                if (!is_object($entity))
                    continue;

                if (!$entity->getId())
                    break;
                /**
                 * chaque entité est persistée
                 */
                // valeur des attributs de la table
                $values = [];
                $keyvalue = [];
                $entityName = strtolower(Model::shortClassName($entity));

                if ($this->tableExists($entityName . '_' . $this->objectName)) {
                    $entityTable = $entityName . "_" . $this->objectName;
                    $direction = "ld";
                } elseif ($this->tableExists($this->objectName . "_" . $entityName)) {
                    $entityTable = $this->objectName . "_" . $entityName;
                    $direction = "rl";
                } else {
                    $association = false;
                    $entityTable = $entityName;
                    $direction = "lr";
                }
                $entityTable = strtolower($entityTable);

                /**
                 * on instantie la class $entityTable trop cool
                 */
                $persistecollection = true;

                if ($direction == "lr") {

                    $persistecollection = false;
                    // ETAPE 8.1 : $id et $entity->getId() lies en parametre
                    // au lieu d'etre concatenes directement dans le SQL -
                    // seul endroit du fichier qui construisait encore un
                    // UPDATE par concatenation pure. $entityTable et
                    // $this->table restent interpoles : ce sont des NOMS DE
                    // TABLE/COLONNE (identifiants SQL), pas des valeurs,
                    // construits plus haut a partir du nom de classe de
                    // l'entite (jamais d'une entree utilisateur directe).
                    $sql = "update `" . $entityTable . "` set " . $this->table . "_id = :lr_parent_id where id = :lr_entity_id";

                    $query = $this->link->prepare($sql);
                    $success = $query->execute(['lr_parent_id' => $id, 'lr_entity_id' => $entity->getId()])
                        or die(Bugmanager::getError(__CLASS__, __METHOD__, __LINE__, $query->errorInfo(), $sql, $values, $entityTable));
                    // ETAPE 8.3 (v8.1) : le "$this->link = null;" ici ne fermait pas
                    // la connexion partagee (voir executeDbal()) et cassait toute
                    // 2e entite "lr" rencontree dans la meme boucle objectCollection
                    // ci-dessus (prepare() sur null).
                } else {

                    $keyvalue[strtolower(Model::shortClassName($entity)) . "_id"] = $entity->getId();
                    $keyvalue[$this->table . "_id"] = $this->object->getId();
                    DBAL::_createDbal($entityTable, $keyvalue);
                }

                if ($persistecollection) {
                    $success = true;
                }
            }
        }

        return $success;
    }

    /**
     * cette methode est utilisé lors de l'update et non lors du delete mais il se peut que il ait une
     * moyen de faire son update sans les supprimer. mais je ne l'ai pas encore trouvé donc sa rester une
     * hypothèse
     *
     * @param type $id
     * @return type
     */
    private function manyToManyDelete($id, $change_collection = [])
    {

        $sql = "";
        $success = "";
        if (!$change_collection)
            return true;

        foreach ($change_collection as $i => $listentity) {

            if (!empty($listentity['todrop'])) {

                $entityName = strtolower(Model::shortClassName($listentity['todrop'][0]));
                $objectarray = (array)$listentity['todrop'][0];
                $arrayvalues = array_values($objectarray);
                foreach ($arrayvalues as $value) {

                    foreach ($listentity['todrop'] as $entity) {
                        if ($this->tableExists($entityName . '_' . $this->objectName)) {
                            $entityTable = strtolower($entityName . "_" . $this->objectName);
                        } elseif ($this->tableExists($this->objectName . "_" . $entityName)) {
                            $entityTable = strtolower($this->objectName . "_" . $entityName);
                        } else {
                            $entityTable = $entityName;
                        }

                        $sql .= "delete from " . $entityTable . "  where " . $entityName . "_id = " . $entity->getId() . " and " . $this->objectName . "_id = $id; ";
                    }
                }
            } else {
                $success = TRUE;
            }
        }

        if ($sql != "") {

            $success = $this->executeDbal($sql);
            //            $success = $query->execute() or die(Bugmanager::getError(__CLASS__, __METHOD__, __LINE__, $query->errorInfo(), $sql));
            //            $this->link = null;
        }
        return $success;
    }

    /**
     * ETAPE 8.7 (v8.1) : cache d'identite par cycle (requete HTTP/script),
     * cle "Classe:id:lang" - evite de requeter N fois le MEME id quand N
     * appels Model::find($id) distincts le demandent (ex. 50 commandes
     * referencant 10 clients distincts -> 10 requetes au lieu de 50 si le
     * code applicatif fait Client::find($id) dans une boucle plutot qu'un
     * _with() groupe). Branche sur find()/getInstance() - le seul chemin
     * "une ligne par id" reellement exerce aujourd'hui : belongto() (meme
     * principe, meme lazy-load) et l'astuce __get() "$this->_relation"
     * (ModelTrait.php) sont tous deux confirmes sans appelant/abandonnes,
     * donc pas la bonne cible actuellement.
     *
     * Ne partage jamais l'instance elle-meme entre appelants - identityCacheGet()
     * retourne un clone (jamais la reference cachee), donc muter l'objet
     * recu par un appelant ne se repercute jamais sur un autre ni sur
     * l'entree du cache : aucun changement de semantique par rapport a
     * l'actuel "chaque find() recree un objet independant". Ne resout PAS
     * le cas ou les ids demandes sont tous distincts (voir
     * Log::reportSuspiciousQueryCount() pour ce cas, qui reste un vrai N+1).
     */
    private static array $identityCache = [];

    public function hasColumn(string $column): bool
    {
        return in_array($column, $this->objectVar, true);
    }

    /** Reinitialise le cache d'identite - utile entre deux tests d'un meme processus PHP. */
    public static function resetIdentityCache(): void
    {
        self::$identityCache = [];
    }

    private static function identityCacheKey($classname, $id, $id_lang = null)
    {
        return $classname . ':' . $id . ':' . ($id_lang ?: '0');
    }

    public static function identityCacheGet($classname, $id, $id_lang = null)
    {
        $key = self::identityCacheKey($classname, $id, $id_lang);
        return array_key_exists($key, self::$identityCache) ? clone self::$identityCache[$key] : null;
    }

    public static function identityCachePut($classname, $id, $id_lang, $instance): void
    {
        self::$identityCache[self::identityCacheKey($classname, $id, $id_lang)] = $instance;
    }

    /**
     * ETAPE 8.7 (v8.1) : invalide toutes les entrees (toutes langues) du
     * cache d'identite pour CET objet - a appeler sur tout chemin
     * d'ecriture mono-ligne (updateDbal(), deleteDbal(), QueryBuilder::
     * update() avec $arrayvalues) pour qu'un find() ulterieur dans le MEME
     * cycle ne retourne pas une version perimee. $bulk : ecriture par un
     * WHERE quelconque, dont les ids ne sont pas connus ; toutes les
     * entrees de la classe sont retirees.
     *
     * ETAPE 8.8 (v8.1) : passe par entityIdentifier() plutot que getId() -
     * une entite a cle composite (Project_member, voir
     * CompositeKeyFixtureTest) n'a pas de colonne "id" et getId() y leve
     * UndefinedPropertyException. Une cle composite (plus d'une colonne)
     * n'est de toute facon jamais mise en cache par find() (voir
     * ModelTrait::find(), $useCache exclut $id tableau) : rien a invalider
     * dans ce cas, on sort tot.
     */
    public static function invalidateIdentityCache($object, bool $bulk = false): void
    {
        if (!$object)
            return;

        if ($bulk) {
            foreach (array_keys(self::$identityCache) as $key)
                if (str_starts_with($key, get_class($object) . ':'))
                    unset(self::$identityCache[$key]);
            return;
        }

        $identifier = $object->entityIdentifier();
        if (count($identifier) !== 1)
            return;

        $id = reset($identifier);
        if (!$id)
            return;

        $prefix = get_class($object) . ':' . $id . ':';
        foreach (array_keys(self::$identityCache) as $key) {
            if (str_starts_with($key, $prefix))
                unset(self::$identityCache[$key]);
        }
    }

    public function belongto($entity, $relation)
    {

        if (is_object($relation)) {
            if ($relation->getId())
                return $relation->__show();
            else {
                $obarray = (array)$entity;
                $relationname = strtolower(Model::shortClassName($relation));

                if (isset($obarray[$relationname . "_id"]))
                    $id = $obarray[$relationname . "_id"];
                else {
                    return $relation;
                }
            }
        } elseif (!is_object($relation)) {

            $obarray = (array)$entity;
            if (isset($obarray[$relation . "_id"]))
                $id = $obarray[$relation . "_id"];
            elseif (isset($obarray[$relation]))
                $id = $obarray[$relation]->getId();
            else {
                foreach ($obarray as $obkey => $value) {
                    //$key = str_replace(get_class($entity), '', $obkey);
                    //$key = str_replace('*', '', $key);

                    if (is_object($value) && strtolower(Model::shortClassName($value)) == $relation) {

                        $id = $obarray[$obkey]->getId();
                        break;
                    }
                }
            }

            $reflection = new ReflectionClass($relation);
            $relation = $reflection->newInstance();
        }

        $qb = new QueryBuilder($relation);
        return $qb->select()->where("id", "=", $id)->first();
    }

    public function hasmany($entity, $collection, $exec = true, $incollectionof = null, $id_lang = null)
    {

        $collectionName = strtolower(Model::shortClassName($collection));

        $this->id_lang = $id_lang;
        if ($incollectionof != null) {

            $qb = new QueryBuilder($collection);
            $qb->select()
                ->where("this.id") //$collectionName .
                ->in(
                    (new QueryBuilder(new $incollectionof))->select($collectionName . "_id")
                        ->where($entity)
                        ->close($qb)
                );

            if ($exec)
                return $qb->get();
            else
                return $qb;
        } else {
            $objectName = strtolower(Model::shortClassName($entity));

            if ($this->tableExists($collectionName . '_' . $objectName)) {
                $entityTable = $collectionName . '_' . $objectName;
            } elseif ($this->tableExists($objectName . "_" . $collectionName)) {
                $entityTable = $objectName . "_" . $collectionName;
            } elseif ($this->tableExists($collectionName)) {

                $qb = new QueryBuilder($collection);
                $qb->select()
                    ->where($entity);

                if ($exec)
                    return $qb->get();
                else
                    return $qb;
            }
        }

        $tableinstance = ucfirst($entityTable);

        $qb = new QueryBuilder($collection);
        $qb->select()
            ->where($collectionName . ".id")
            ->in(
                (new QueryBuilder(new $tableinstance))->select($collectionName . "_id")
                    ->where($entity)
                    ->close($qb)
            );


        if ($exec)
            return $qb->get();
        else
            return $qb;
    }

    /**
     * createDbal
     * persiste les entités en base de données.
     *
     * @param object $object
     * @return int l'id de l'entité persisté
     */
    public function insertBulk($object = null, $listentity = [])
    {
        if ($object)
            $this->instanciateVariable($object);

        $sql = "INSERT INTO `" . $this->table . '` ( `' . implode('` ,`', $this->objectVar) . "`)  VALUES ";
        //$sql = "insert into ".$this->objectName." value ";
        $sql .= implode(",", $this->_query_values) . ';';
        //        dv_dump($sql, $this->_query_params);
        $result = $this->executeDbal($sql, $this->_query_params, self::$INSERT);
        //die(var_dump($sql));
        return $result;
    }

    /**
     * createDbal
     * persiste les entités en base de données.
     *
     * @param object $object
     * @return int l'id de l'entité persisté
     */
    public function updateserialiseDbal($table, $var, $arrayvalues)
    {

        if (is_object($table))
            $table = strtolower(Model::shortClassName($table));

        $ids = array_keys($arrayvalues);
        $sql = "";
        if (count($arrayvalues) == 1) {
            $sql = " update " . $table . " set $var = '" . $arrayvalues[$ids[0]] . "' WHERE id = " . $ids[0] . "; ";
        } else {
            $parameterQuery = "";
            foreach ($arrayvalues as $key => $value) {
                //$parameterQuery .= " WHEN $key THEN $value ";
                $sql .= " update " . $table . " set $var = '" . $value . "' WHERE id = " . $key . "; ";
            }
        }

        return $sql;
    }

    /**
     * createDbal
     * persiste les entités en base de données.
     *
     * @param object $object
     * @return int l'id de l'entité persisté
     */
    public function deleteserialiseDbal($object, $listid)
    {
        if ($object)
            $this->instanciateVariable($object);

        $sql = "DELETE from `" . $this->table . "` WHERE id IN (" . implode(",", $listid) . ")";

        return $sql;
    }

    private $fetch_option = PDO::FETCH_DEFAULT;
    public static $NOTHING = 0;
    public static $INSERT = 1;
    public static $UPDATE = 1.1;
    public static $DELETE = -1;
    public static $FETCHALL = 2;
    public static $FETCHROW = 7;
    public static $FETCHNAMEDS = 8;
    public static $FETCHALLOBJECT = 5;
    public static $FETCHCOLUMN = 6;
    public static $FETCHOBJECT = 3;
    public static $FETCH = 4;

    /**
     * ETAPE 8.5 (v8.1) : compteur de requetes SQL executees, partage par
     * toutes les instances DBAL du cycle courant (requete HTTP ou script
     * CLI) - detecte le N+1 (hydratation dispersee, sans _with()) qui ne
     * provoque aucune erreur, juste un cycle anormalement couteux en
     * requetes. Voir Log::installGlobalHandler() pour le seuil et le log.
     */
    private static int $queryCount = 0;

    public static function queryCount(): int
    {
        return self::$queryCount;
    }

    /** Reinitialise le compteur - utile entre deux tests d'un meme processus PHP. */
    public static function resetQueryCount(): void
    {
        self::$queryCount = 0;
    }

    /**
     * createDbal
     * persiste les entités en base de données.
     *
     * @param object $object
     * @return int l'id de l'entité persisté
     */
    public function executeDbal($sql, $values = [], $action = 0, $force = false)
    {
        self::$queryCount++;

        try {
            $query = $this->link->prepare($sql);
            $return = $query->execute($values);

            if ($action == self::$NOTHING) {
                // nothing

                if (dbtransaction) {
                    $bd_dump = new DB_dumper();
                    $bd_dump->transaction($this->table, $sql, $values);
                }
            } elseif ($action == self::$FETCH) {

                //                try {
                $return = $query->fetch($this->fetch_option);
                /*} catch (Exception $exception) {
                    if (__prod)
                        return $this->object;

                    die(Bugmanager::getError(__CLASS__, __METHOD__, $exception->getMessage(), $query->errorInfo(), $sql, $values));
                }*/
                //$return = 33;
            } elseif ($action == self::$INSERT) {
                if (count($this->identifier) > 1) {
                    //dump($this->identifier);
                    $return = $this->identifier;
                } else {
                    $req = $this->link->prepare("select @@IDENTITY as id");
                    $req->execute();
                    $id = $req->fetch() or die(Bugmanager::getError(__CLASS__, __METHOD__, __LINE__, $query->errorInfo(), $sql, $values));
                    $return = $id['id'];
                    if ($this->object){
                        $this->object->setId($id['id']);
                        $this->object->dvserialised['id'] = $id['id'];
                    }
                }
                if (dbtransaction) {
                    $bd_dump = new DB_dumper();
                    $bd_dump->transaction($this->table, $sql, $values, $return);
                }
            } elseif ($action == self::$UPDATE) {

                if (dbtransaction) {
                    $bd_dump = new DB_dumper();
                    $bd_dump->transaction($this->table, $sql, $values);
                }
            } elseif ($action == self::$DELETE) {

                if (dbtransaction) {
                    $bd_dump = new DB_dumper();
                    $bd_dump->transaction($this->table, $sql, $values);
                }
            } elseif ($action == self::$FETCHALL) {
                $return = $query->fetchAll($this->fetch_option);
            } elseif ($action == self::$FETCHROW) {

                $return = $query->fetch(PDO::FETCH_NAMED);
            } elseif ($action == self::$FETCHCOLUMN) {

                $return = $query->fetchColumn(); // or die(Bugmanager::getError(__CLASS__, __METHOD__, __LINE__, $query->errorInfo(), $sql));
            } elseif ($action == self::$FETCHOBJECT) {
                $return = $query->fetchObject($this->objectName);
            } elseif ($action == self::$FETCHALLOBJECT) {

                $return = $query->fetchAll($this->fetch_option, $this->objectName);
            }

            return $return;
        } catch (\dclass\devups\Tchutte\DBALException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            // Jamais de dump + die : l'appelant (controleur, API, test) doit
            // pouvoir intercepter l'erreur. Hors production, le message porte
            // la requete et ses parametres.
            throw \dclass\devups\Tchutte\DBALException::fromThrowable($exception, $sql, (array)$values);
        }
        // ETAPE 8.3 (v8.1) : le "finally { $this->link = null; }" retire ici ne
        // fermait jamais reellement la connexion - $pdocache[SHARED_CONNECTION_KEY]
        // (constructeur, plus haut) en garde sa propre reference pour toute la
        // duree de la requete, donc le prochain `new DBAL()` recuperait le MEME
        // objet PDO encore ouvert (verifie par spl_object_id(), voir pdo()).
        // Seul effet reel : casser toute instance DBAL reutilisee pour une 2e
        // requete (__cursor(), ou l'ancien orm() recursif retire en ETAPE 8.4)
        // avec `Call to a member function prepare() on null`. La connexion partagee (SHARED_CONNECTION_KEY) est deja le
        // bon mecanisme pour limiter le nombre de connexions ouvertes ; PHP
        // libere lui-meme la connexion a la fin du cycle de vie de la requete/du
        // script, quand $pdocache disparait.
    }

    /**
     * createDbal
     * persiste les entités en base de données.
     *
     * @param object $object
     * @return int l'id de l'entité persisté
     */
    public function createDbal($object = null)
    {
        $this->id_lang = self::$id_lang_static;
        if ($object)
            $this->instanciateVariable($object);

        $values = [];
        $parameterQuery = ':' . implode(", :", $this->objectVar);

        $sql = " INSERT INTO `" . $this->table . "` (`" . strtolower(implode('` ,`', $this->objectVar)) . "`) 
        VALUES (" . strtolower($parameterQuery) . ");
        ";

        $id = $this->executeDbal($sql, $this->objectKeyValue, 1);
        // dv_dump($id, $sql, $this->objectKeyValue);

        // implement translation if anabled in class
        if ($this->object->dvtranslate) {

            $objarray = (array)$this->object;

            $langs = Dvups_lang::allrows();
            // ETAPE F.2 (v7.1) : la langue par defaut (Dvups_lang::defaultLang(),
            // colonne `main`), utilisee comme repli avant la chaine vide
            // ci-dessous - voir la boucle qui suit.
            $defaultLang = Dvups_lang::defaultLang();
            $defaultIso = $defaultLang ? $defaultLang->getIso_code() : null;

            foreach ($langs as $lang) {

                $keyvalue = [];
                foreach ($this->object->dvtranslated_columns as $key) {
                    // ETAPE F.2 (v7.1) : avant ce correctif, une colonne
                    // traduite jamais fournie par l'appelant (`$objarray[$key]`
                    // absent) etait entierement omise du tableau - omise de
                    // l'INSERT qui en decoule, donc "doesn't have a default
                    // value" sous MySQL 8/sql_mode strict (jamais vu en local,
                    // MariaDB n'etant pas strict par defaut). Chaque colonne
                    // traduite recoit desormais systematiquement une valeur :
                    // celle fournie pour cette langue, sinon celle fournie
                    // pour la langue par defaut, sinon une chaine vide -
                    // jamais plus une colonne manquante de l'INSERT.
                    // ETAPE 8.1 : repli calcule par resolveTranslatedValue(),
                    // point UNIQUE partage par les 4 sites (voir sa doc).
                    $keyvalue[$key] = self::resolveTranslatedValue($objarray[$key] ?? null, $lang->getIso_code(), $defaultIso);
                }
                $keyvalue["lang_id"] = $lang->getId();
                $keyvalue[$this->table . "_id"] = $id;
                // ETAPE V : _createDbal() utilise ce premier argument comme
                // un NOM DE CLASSE PHP (getClassMetadata(), new $object) -
                // $this->table est TOUJOURS en minuscules (strtolower()),
                // alors que la classe compagnon reelle garde la casse de la
                // classe entite (ex. Country -> Country_lang, jamais
                // country_lang) ; l'autoload composer (classmap) echoue sur
                // la version minuscule si la classe n'a pas deja ete chargee
                // par ailleurs ("Class 'xxx_lang' does not exist" - trouve
                // en executant Country::seed() pour de vrai, ETAPE V.3).
                DBAL::_createDbal($this->objectName . "_lang", $keyvalue);
            }
        }

        if (isset($this->objectCollection) && is_array($this->objectCollection) && !empty($this->objectCollection)) {
            $this->manyToManyAdd($id, false, null);
        }

        //        $eventListners = \dclass\devups\Controller\Controller::$eventListners["after"]["create"];

        /*if (isset($eventListners[$this->objectName])) {
            $methods = $eventListners[$this->objectName];
            foreach ($methods as $method) {
                if (is_array($method))
                    $this->object->{$method[0]}();
                else
                    $this->object->{$method}();
            }
        }*/

        /*if ($this->object->dvtranslate) {
            foreach ($this->object->dvtranslated_columns as $column) {
                if (isset($this->object->{$column}[$this->id_lang]))
                    $this->object->{$column} = $this->object->{$column}[$this->id_lang];
            }
        }
        if ($this->entity_link_list) {
            foreach ($this->object->dvtranslated_columns as $column) {
                if (isset($this->object->{$column}[$this->id_lang]))
                    $this->object->{$column} = $this->object->{$column}[$this->id_lang];
            }
        }*/
        return $id;
        //        return $this->object->getId();
    }

    /**
     * createDbal
     * persiste les entités en base de données.
     *
     * @param string $object
     * @return int l'id de l'entité persisté
     */
    public static function _createDbal($object, $keyvalue)
    {

        global $em;

        $metadata = $em->getClassMetadata("\\" . $object);

        $table = $metadata->table["name"];
        $objectinst = new $object;

        // ETAPE F.2 (v7.1) : Model::create() (seul appelant de cette
        // methode statique) ne transmet dans $keyvalue que les colonnes
        // explicitement fournies par l'appelant - toute colonne NOT NULL
        // sans defaut SQL mais avec un defaut PHP non nul sur l'entite
        // (ex. Country::$iso3 = '') et non fournie par l'appelant etait
        // donc absente de l'INSERT lui-meme (jamais un NULL explicite) :
        // invisible sous sql_mode tolerant (MariaDB, utilise en local),
        // erreur 1364 sous sql_mode strict (MySQL 8, celui de la CI).
        // Complete $keyvalue avec les valeurs par defaut non nulles
        // declarees sur l'entite, mais UNIQUEMENT pour les colonnes NOT
        // NULL (`nullable === false` dans le mapping Doctrine) absentes de
        // $keyvalue - $keyvalue (fourni par l'appelant) reste toujours
        // prioritaire. Se limiter aux colonnes NOT NULL est deliberement
        // conservateur : une colonne nullable omise par l'appelant doit
        // continuer a recevoir NULL en base (comportement existant,
        // observe sur User::$lang = "en" - nullable=true - dont de
        // nombreux appelants attendent explicitement NULL quand `lang`
        // n'est pas fourni, jamais le defaut PHP "en").
        // Passe par entityKey() (deja utilisee par le chemin d'instance
        // createDbal()) plutot que par un cast (array) direct : $objectinst
        // est protected/private sur ses colonnes, un cast depuis cette
        // classe (hors de la hierarchie de l'entite) ne verrait que des
        // cles prefixees (\0*\0iso3), jamais le nom de colonne reel.
        $defaults = array_filter(
            $objectinst->entityKey($metadata->fieldNames),
            function ($val, $key) use ($metadata) {
                return $val !== null
                    && isset($metadata->fieldMappings[$key]['nullable'])
                    && $metadata->fieldMappings[$key]['nullable'] === false;
            },
            ARRAY_FILTER_USE_BOTH
        );
        $keyvalue = array_merge($defaults, $keyvalue);
        // ETAPE F.2 (v7.1) : voir castEmptyFormStrings() - un appelant de
        // Model::create() peut transmettre '' pour une colonne numerique/
        // booleenne/temporelle (ex. un formulaire rejoue tel quel), meme
        // chemin que createDbal()/mappingProd() ci-dessus.
        $keyvalue = self::castEmptyFormStrings($keyvalue, $metadata, $object);

        if (isset($objectinst->dvtranslate) && $objectinst->dvtranslate) {
            $objarray = $keyvalue;
            $values = [];

            foreach ($objectinst->dvtranslated_columns as $key) {
                unset($objarray[$key]);
            }

            $id = self::_createAction($table, $objarray, $objectinst);
            $objarray = $keyvalue;
            // ETAPE I.4 : cache des langues ACTIVES (Dvups_lang::cachedActiveDlangs(),
            // meme cache que lang.php/dv_valid_lang() - cf. ETAPE H) plutot
            // que Dvups_lang::all() (une requete SQL a chaque creation d'une
            // entite traduite). Le cache est un tableau plat iso_code<->id
            // (iso_code => id, iso_code.'/' => id, id => iso_code) : on ne
            // retient que les entrees iso_code => id (cle string, qui ne finit
            // pas par '/').
            // ETAPE F.2 (v7.1) : meme repli qu'au-dessus (createDbal()) -
            // valeur fournie pour cette langue, sinon celle de la langue par
            // defaut, sinon une chaine vide ; jamais une colonne omise de
            // l'INSERT (voir le commentaire detaille plus haut).
            $defaultLang = Dvups_lang::defaultLang();
            $defaultIso = $defaultLang ? $defaultLang->getIso_code() : null;

            $activeLangs = Dvups_lang::cachedActiveDlangs();
            foreach ($activeLangs as $iso => $langId) {
                if (!is_string($iso) || substr($iso, -1) === '/')
                    continue;

                $keyvalue = [];
                foreach ($objectinst->dvtranslated_columns as $key) {
                    // ETAPE 8.1 : repli calcule par resolveTranslatedValue(),
                    // point UNIQUE partage par les 4 sites (voir sa doc).
                    $keyvalue[$key] = self::resolveTranslatedValue($objarray[$key] ?? null, $iso, $defaultIso);
                }
                $keyvalue["lang_id"] = $langId;
                $keyvalue[$table . "_id"] = $id;
                self::_createAction($table . "_lang", $keyvalue, $objectinst);
            }
        } else {
            /*$objectvar = array_keys($keyvalue);
            $parameterQuery = ':' . implode(", :", $objectvar);
            $sql = "INSERT INTO `" . $table . "` (`" . strtolower(implode('` ,`', $objectvar)) . "`) VALUES (" . strtolower($parameterQuery) . ")";

            $db = new DBAL();
            $id = $db->executeDbal($sql, $keyvalue, 1);*/
            $id = self::_createAction($table, $keyvalue, $objectinst);
        }
        return $id;
    }

    /**
     * ETAPE F.2 (v7.1) : un formulaire HTML (ou du JSON permissif) soumet
     * toujours des chaines - un champ numerique/booleen/temporel (type
     * Doctrine "integer"/"smallint"/"bigint"/"float"/"decimal"/"boolean"/
     * "date"/"datetime"/"time") laisse vide arrive donc ici comme '' (ex.
     * CountryForm, `phonecode`). MySQL non strict (MariaDB en local)
     * convertissait silencieusement '' en 0/false/une date "zero" pour une
     * telle colonne ; sql_mode strict (MySQL 8, celui de la CI) le refuse
     * (erreur 1366 "Incorrect integer value", ou 1292 sous NO_ZERO_DATE).
     * Plutot que de laisser une erreur SQL illisible remonter, resout '' en
     * amont, dans l'ordre : NULL si la colonne est nullable ; sinon le
     * defaut PHP declare sur l'entite (ex. Country::$iso3 = '') s'il en
     * existe un ; sinon, pour un type numerique/booleen, un zero-equivalent
     * (0 / false - replique le comportement implicite dont le framework
     * dependait jusque-la) ; pour un type temporel (date/datetime/time)
     * SANS defaut PHP ni nullable, il n'existe aucune valeur "vide" sure
     * (inventer une date serait trompeur, et NO_ZERO_DATE interdit
     * precisement la date "zero") : leve une erreur de validation lisible
     * plutot que de laisser filer un INSERT/UPDATE voue a l'echec SQL.
     * Chemin partage par createDbal()/mappingProd() et _createDbal().
     */
    /**
     * ETAPE 8.1 : repli ETAPE F.2 (v7.1) - la valeur fournie par l'appelant
     * pour CETTE langue, sinon celle fournie pour la langue par defaut,
     * sinon une chaine vide - desormais en UN SEUL point partage par les
     * quatre endroits qui en avaient chacun leur propre copie (createDbal(),
     * _createDbal(), updateDbal(), QueryBuilder::set()). Avant ce correctif,
     * seuls les deux premiers (chemin INSERT) avaient reçu le repli ETAPE
     * F.2 ; les deux derniers (chemin UPDATE) faisaient encore un acces de
     * tableau "nu" ($objarray[$key][$iso]) - une langue non fournie par
     * l'appelant y produisait un avertissement PHP "undefined array key"
     * (INSERT) ou ecrivait silencieusement NULL (UPDATE) au lieu du repli
     * attendu. Centraliser ferme cette divergence et empeche qu'elle se
     * reproduise sur un futur cinquieme site d'ecriture.
     *
     * @param mixed $perLangValue $objarray[$key] tel que fourni par
     *        l'appelant - normalement un tableau {iso_code => valeur}, mais
     *        traite comme "aucune valeur par langue" pour toute autre forme.
     */
    protected static function resolveTranslatedValue($perLangValue, string $iso, ?string $defaultIso): string
    {
        $perLang = is_array($perLangValue) ? $perLangValue : [];
        return $perLang[$iso]
            ?? ($defaultIso !== null ? ($perLang[$defaultIso] ?? null) : null)
            ?? '';
    }

    private static function castEmptyFormStrings(array $keys, $metadata, string $class): array
    {
        $numeric = ['integer', 'smallint', 'bigint', 'float', 'decimal'];
        $temporal = ['date', 'datetime', 'time'];
        $relevant = array_merge($numeric, $temporal, ['boolean']);

        $defaults = null;
        foreach ($keys as $key => $val) {
            if ($val !== '')
                continue;
            $type = $metadata->fieldMappings[$key]['type'] ?? null;
            if (!in_array($type, $relevant, true))
                continue;

            if (!empty($metadata->fieldMappings[$key]['nullable'])) {
                $keys[$key] = null;
                continue;
            }

            if ($defaults === null)
                $defaults = (new $class)->entityKey($metadata->fieldNames);
            $default = $defaults[$key] ?? null;
            if ($default !== null && $default !== '') {
                $keys[$key] = $default;
                continue;
            }

            if (in_array($type, $temporal, true)) {
                throw new \InvalidArgumentException(
                    "Le champ '" . $key . "' est obligatoire : valeur vide non autorisee pour une colonne de type '" . $type . "'."
                );
            }

            $keys[$key] = $type === 'boolean' ? false : 0;
        }
        return $keys;
    }

    private static function _createAction($table, $keyvalue, $objectinst = null)
    {
        $objectvar = array_keys($keyvalue);
        $parameterQuery = ':' . implode(", :", $objectvar);
        $sql = "INSERT INTO `" . $table . "` (`" . strtolower(implode('` ,`', $objectvar)) . "`) ";
        $sql .= " VALUES (" . strtolower($parameterQuery) . ")";

        // todo: avoid instance here due to direct insertion

        //        dv_dump( $objectinst );
        $db = new DBAL($objectinst);
        //        $db->object = $objectinst;
        return $db->executeDbal($sql, $keyvalue, 1);
    }

    /**
     * updateDbal
     * met à jour l'entité passé en parametre. et celon la valeur de $change_collection, la collection d'objet de l'entité en question.
     *
     * @param object $object l'entité a persister
     * @param array $change_collection Autorise la modification de la collection d'objet en bd true par defaut
     * @return \stdClass
     * @throws Exception
     */
    public function updateDbal($object = null)
    {

        global $_ENTITY_COLLECTION;

        $this->action = 'update';
        if ($object):
            $this->instanciateVariable($object);
        endif;
        //        dv_dump($this->objectVar);
        $parameterQuery = [];
        foreach ($this->objectVar as $var) {
            $parameterQuery[] = ' `' . $var . '`= :' . $var;
        }

        $sql = " UPDATE `" . $this->table . "` SET " . strtolower(implode(',', $parameterQuery)) . " WHERE 1 ";

        if ($this->identifier) {
            //            for ($i = 0; $i < $this->nbVar; $i++) {
            //                if (in_array($this->objectVar[$i], $this->identifier))
            //                    continue;
            foreach ($this->identifier as $key => $idf) {
                $sql .= " AND $key = :$key ";
                $this->objectKeyValue[$key] = $idf;
            }
        } else {
            $this->objectKeyValue['id'] = $this->instanceid;
            $sql .= " AND id = :id ";
        }
        //        try {

        //            $query = $this->link->prepare($sql);
        //            $result = $query->execute($this->objectKeyValue);
        // aucune colonne modifiee : rien a ecrire, ce n'est pas une erreur
        $result = $parameterQuery ? $this->executeDbal($sql, $this->objectKeyValue, self::$UPDATE) : true;

        // implement translation if anabled in class
        if ($this->object->dvtranslate) {
            $objarray = (array)$this->object;
            if ($this->object->dvid_lang) {
                $parameterQuery = [];
                $keyvalue = [];
                foreach ($this->object->dvtranslated_columns as $key) {
                    if (!isset($objarray[$key]))
                        continue;

                    $parameterQuery[] = ' `' . $key . '`= :' . $key;
                    $keyvalue[$key] = $objarray[$key];
                }
                $this->updateLangValue($keyvalue, $parameterQuery, $this->object->dvid_lang);
            } else {
                //dv_dump($objarray);
                // ETAPE 8.1 : avant ce correctif, l'acces etait "nu"
                // ($objarray[$key][$lang->getIso_code()]) - une colonne
                // fournie par l'appelant mais sans valeur pour CETTE langue
                // ecrivait silencieusement NULL au lieu du repli ETAPE F.2
                // (langue par defaut, puis chaine vide) deja applique au
                // chemin INSERT (createDbal()/_createDbal() ci-dessus).
                // resolveTranslatedValue() ferme cette divergence - le
                // garde-fou isset() ci-dessous est conserve tel quel : une
                // colonne entierement absente de $objarray reste omise de
                // l'UPDATE (mise a jour partielle), seule sa valeur PAR
                // LANGUE beneficie desormais du repli.
                $langs = Dvups_lang::allrows();
                $defaultLang = Dvups_lang::defaultLang();
                $defaultIso = $defaultLang ? $defaultLang->getIso_code() : null;
                foreach ($langs as $lang) {
                    $parameterQuery = [];
                    $keyvalue = [];
                    foreach ($this->object->dvtranslated_columns as $key) {
                        if (!isset($objarray[$key]))
                            continue;
                        $parameterQuery[] = ' `' . $key . '`= :' . $key;
                        $keyvalue[$key] = self::resolveTranslatedValue($objarray[$key], $lang->getIso_code(), $defaultIso);
                    }
                    $this->updateLangValue($keyvalue, $parameterQuery, $lang->getId());
                }
            }
        }

        $this->manyToManyDelete($this->objectValue[0] ?? $object->getId(), $_ENTITY_COLLECTION);

        if (isset($this->objectCollection) && is_array($this->objectCollection) && !empty($this->objectCollection)) {

            $this->manyToManyAdd($object->getId(), false, null);
        }

        self::invalidateIdentityCache($this->object);

        return $result;
    }

    protected function updateLangValue($keyvalue, $parameterQuery, $id_lang)
    {
        //

        $keyvalue["lang_id"] = $id_lang;
        $keyvalue[$this->table . "_id"] = $this->object->getId();

        $sql = "UPDATE {$this->table}_lang SET  " . implode(",", $parameterQuery) . " 
                WHERE lang_id = :lang_id AND {$this->table}_id = :{$this->table}_id ";

        (new DBAL())->executeDbal($sql, $keyvalue, DBAL::$NOTHING);
    }

    /**
     * createDbal
     * persiste les entités en base de données.
     *
     * @param string $object
     * @return int l'id de l'entité persisté
     */
    public static function _updateDbal($object, $keyvalue, $where = '')
    {

        $parameterQuery = [];
        $objectvar = array_keys($keyvalue);
        foreach ($objectvar as $v)
            $parameterQuery[] = '`' . $v . '` = :' . $v;

        $sql = " UPDATE `" . strtolower($object) . "` SET " . strtolower(implode(', ', $parameterQuery)) . " WHERE 1 $where ";

        $db = new DBAL();
        return $db->executeDbal($sql, $keyvalue, 1);
    }

    /**
     * createDbal
     * persiste les entités en base de données.
     *
     * @param string $object
     * @return int l'id de l'entité persisté
     */
    public static function _deleteDbal($object, $where = "1")
    {

        $values = [];
        //        $objectvar = array_keys($keyvalue);
        //        $parameterQuery = ':' . implode(", :", $objectvar);

        $sql = " DELETE FROM `" . strtolower($object) . "` WHERE " . $where;

        $db = new DBAL();
        return $db->executeDbal($sql, [], 1);
    }

    public function findByIdDbal($object = null, $recursif = true, $collection = false, $id_lang = null)
    {
        $this->defaultjoin = "";
        if ($object):
            $this->instanciateVariable($object);
        endif;
        $join = "";
        $columns = "{$this->table}.`" . implode("`, {$this->table}.`", $this->objectVar) . "`";
        // ETAPE 8.2 (v8.1) : objectVar[0] n'est pas forcement "id" - entityKey()
        // (ModelTrait.php) liste d'abord les associations ("<relation>_id"), donc
        // pour toute entite avec >= 1 relation ManyToOne/OneToOne, ce where filtrait
        // sur la mauvaise colonne et ne trouvait jamais la ligne demandee.
        // ETAPE 8.6 (v8.1) : remplace le ".id" fixe par entityIdentifier()
        // (ModelTrait.php) - lit $metadata->identifier (Doctrine) au lieu de
        // supposer une cle simple nommee "id", sans changer le comportement
        // actuel (seul cas existant aujourd'hui) - prepare le terrain pour
        // une cle composite (chantier distinct).
        $identifier = $object->entityIdentifier();
        $values = array_values($identifier);
        $where = ' where ' . implode(' and ', array_map(
            fn($column) => "`{$this->table}`.`$column` = ?",
            array_keys($identifier)
        )) . ' ';
        if ($id_lang)
            $this->id_lang = $id_lang;
        if ($object->dvtranslate && $this->id_lang) {

            $thislang = $this->table . "_lang";
            $columns .= ", `" . $thislang . "`.`" . implode("`, $thislang.`", $object->dvtranslated_columns) . "`";
            $join .= " left join $thislang on $thislang.{$this->table}_id = `{$this->table}`.id ";
            $where .= " and $thislang.lang_id = {$this->id_lang} ";
        }

        $select = "select $columns from `" . $this->table . '`';

        if ($this->softdelete)
            $where .= ' and `' . $this->table . '`.deleted_at is null ';

        // ETAPE 8.4 (v8.1) : remplace l'ancien chemin __findOne()/djoin()/orm()
        // (recursion retiree en ETAPE 8.2, les 3 methodes elles-memes retirees
        // ici car __findOne() n'avait plus que cet unique appelant) par
        // __findOneRow()/dbrow() - le meme chemin d'hydratation que
        // getInstance()/Model::find(). hydrateData() (ModelTrait.php) positionne
        // deja value->setId($flowBD[$key.'_id']) pour toute relation ManyToOne/
        // OneToOne : orm() ne faisait rien de plus pour ce cas, en moins generique.
        $flowBD = $this->__findOneRow($select . $join . $where, $values);
        if (!$flowBD)
            $flowBD = $this->object;

        $flowBD->dvfetched = true;

        return $flowBD;
    }

    public function deleteDbal($object = null, $force = false)
    {

        if ($object):
            $this->instanciateVariable($object);
        endif;

        // ETAPE 8.6 (v8.1) : remplace le ".id" fixe par entityIdentifier()
        // (ModelTrait.php) - meme raisonnement que findByIdDbal().
        $identifier = ($object ?? $this->object)->entityIdentifier();
        $where = implode(' and ', array_map(fn($column) => "`$column` = ?", array_keys($identifier)));

        if ($this->softdelete && $force == false)
            $sql = "UPDATE `" . $this->table . "` SET deleted_at = NOW() WHERE $where";
        else
            $sql = "DELETE FROM `" . $this->table . "` WHERE $where";

        $result = $this->executeDbal($sql, array_values($identifier), self::$DELETE);
        self::invalidateIdentityCache($object ?? $this->object);

        return $result;
    }

    protected function __count($sql, $values = [])
    {
        return $this->executeDbal($sql, $values, self::$FETCHCOLUMN);
    }


    private function extractNestedData(string $className, array $data): array
    {
        $prefix = strtolower($className) . '_';
        $filteredData = [];

        foreach ($data as $key => $value) {
            if (strpos($key, $prefix) === 0) {
                $filteredData[substr($key, strlen($prefix))] = $value;
            }
        }

        return $filteredData;
    }

    /**
     * ETAPE 8.10 (v8.1) : batching/dataloader (point 4 audit hydratation) -
     * precharge en UNE requete (whereIn) toutes les entites liees dont
     * dbrow() a besoin pour un lot de lignes, au lieu d'une requete par
     * ligne. Ne couvre que le cas courant : colonnes par defaut ("*"/vide),
     * via la convention "<entity>_id" - une relation avec callback reste
     * volontairement par ligne (le callback choisit lui-meme ce qu'il
     * execute sur le QueryBuilder/la ligne qu'on lui passe, impossible a
     * batcher generiquement). dbrow() retombe sur l'ancienne requete par
     * ligne si une entite n'a pas ete prechargee ici (ex. __findOneRow()/
     * __cursor(), qui n'appellent pas cette methode).
     */
    private function preloadRelations(array $rows, $global_config = []): array
    {
        $preloaded = [];

        if (empty($this->_with) || empty($rows))
            return $preloaded;

        foreach ($this->_with as $entityKey => $columns) {
            if (is_callable($columns) || ($columns && $columns !== '*'))
                continue;

            extract(EntityCore::parseEntity($entityKey));
            if (!isset($global_config[ucfirst($classentity)]))
                continue;

            $fkColumn = $classentity . '_id';
            $ids = [];
            foreach ($rows as $row) {
                $id = $row[$fkColumn] ?? null;
                if (is_array($id))
                    $id = reset($id);
                if ($id)
                    $ids[$id] = true;
            }

            if (!$ids)
                continue;

            $entity_magic = $global_config[ucfirst($classentity)]['namespace_name'];
            $q = $entity_magic::whereId(array_keys($ids), $this->id_lang);
            foreach ($relations as $relation => $cols)
                $q->with($relation, $cols);

            $byId = [];
            foreach ($q->get() as $instance)
                $byId[$instance->getId()] = $instance;

            $preloaded[$entityKey] = $byId;
        }

        return $preloaded;
    }

    /**
     * ETAPE 8.12 (v8.1) : pendant de preloadRelations() pour withBatched()
     * (QueryBuilder.php) - la relation avec callback que preloadRelations()
     * skippait volontairement (point 7 ci-dessus). Le $resolver, fourni par
     * l'appelant, recoit en UN appel tous les ids distincts "<entity>_id" du
     * lot et renvoie une map id => valeur ; aucune notion d'entite Doctrine/
     * $global_config necessaire ici, le resolver est entierement
     * autonome.
     */
    private function preloadBatchedRelations(array $rows): array
    {
        $preloaded = [];

        if (empty($this->_withBatched) || empty($rows))
            return $preloaded;

        foreach ($this->_withBatched as $entity => $resolver) {
            $fkColumn = $entity . '_id';
            $ids = [];
            foreach ($rows as $row) {
                $id = $row[$fkColumn] ?? null;
                if (is_array($id))
                    $id = reset($id);
                if ($id)
                    $ids[$id] = true;
            }

            if (!$ids)
                continue;

            $preloaded[$entity] = $resolver(array_keys($ids));
        }

        return $preloaded;
    }

    /** @var array<string,true> relations deja signalees par warnUnloadedRelations() */
    private static $unloadedRelations = [];

    /** Relations dont $responseMapper demande des colonnes et que la requete n'a pas chargees : elles sortiront a null. */
    private function unloadedRelations($entity): array
    {
        $class = get_class($entity);
        $unloaded = [];
        foreach (property_exists($class, 'responseMapper') ? ($class::$responseMapper ?: []) : [] as $relation => $columns) {
            if (!is_string($relation) || !is_array($columns) || $columns === ['id']
                || method_exists($entity, 'val' . $relation)
                || !property_exists($entity, $relation . '_id') || !$entity->{$relation . '_id'})
                continue;
            foreach ([...array_keys($this->_with), ...array_keys($this->_withBatched)] as $loaded)
                if (preg_match('/^' . preg_quote($relation, '/') . '\b/', $loaded))
                    continue 2;
            $unloaded[] = $relation;
        }
        return $unloaded;
    }

    /** Developpement : signale une fois ces relations, quand l'entite est rendue en JSON (les lectures internes n'en ont pas besoin). */
    public static function warnUnloadedRelations($entity): void
    {
        foreach ($entity->dvunloaded as $relation) {
            $key = get_class($entity) . ".$relation";
            if (isset(self::$unloadedRelations[$key]))
                continue;
            self::$unloadedRelations[$key] = true;
            \Log::warning('responseMapper : ' . get_class($entity) . " demande $relation, ajouter ->with('$relation', [...]) a la requete");
        }
    }

    private function dbrow($flowBD, $global_config = [], $preloaded = [], $preloadedBatched = [])
    {

        // if ($this->object->dvtranslate && !$this->id_lang) {
        //     $flowBD = (object)$flowBD;
        //     $this->getLangValues($flowBD, $this->object->dvtranslated_columns);
        //     $flowBD = (array)$flowBD;
        // }

        $classname = get_class($this->object);
        $instance = new $classname;

        //        if ($this->table == 'postimage')
        $flowBD = $instance->hydrateData(
            $flowBD,
            $this->id_lang,
            $this->_without,
            $this->custom_column_keys,
            $this->_with_lang
        );

        foreach ($this->_with as $entity => $columns) {
            if (!$columns || $columns === '*' || is_callable($columns)) {
                // todo: why not do this : $classname = get_class($this->object->{$entity});
                extract(EntityCore::parseEntity($entity));
                $cname = $entity;
                $entity = $classentity;
                if (!isset($global_config[ucfirst($entity)]))
                    continue;
                //                $entity = $global_config[ucfirst($entity)];
                //                $flowBD->{"$entity"} = $global_config[ucfirst($entity)]['namespace_name']::find($flowBD->{$entity . "_id"}, $this->id_lang);

                if (is_callable($columns)) {
                    $entity_config = $global_config[ucfirst($classentity)];
                    $entity_magic = $entity_config['namespace_name'];
                    if($cname != $entity)
                        $valuedata = $columns($flowBD);
                    else if (isset($flowBD->{$entity . "_id"}))
                        $valuedata = $columns($entity_magic::whereId($flowBD->{$entity . "_id"}));
                    else
                        $valuedata = $columns($entity_magic::where($this->objectName . "_id", $flowBD->{"id"}));
                } else {
                    $entity_magic = $global_config[ucfirst($classentity)]['namespace_name'];
                    $fkId = $flowBD->{$entity . "_id"};
                    if ($fkId && isset($preloaded[$cname][$fkId])) {
                        $valuedata = clone $preloaded[$cname][$fkId];
                    } else if ($fkId) {
                        $q = $entity_magic::whereId($fkId);

                        foreach ($relations as $relation => $cols) {

                            $q->with($relation, $cols);
                        }
                        $valuedata = $q->first($this->id_lang);
                    } else
                        $valuedata = new $entity_magic();
                    // dv_dump($entity, $valuedata);
                }
                $flowBD->{"$cname"} = $valuedata;
                $flowBD->dvserialised[$cname] = $flowBD->{"$cname"};
            }
            ///$flowBD->{"$entity"}->hydrate($this->id_lang);
        }

        foreach ($this->_withBatched as $entity => $resolver) {
            $fkId = $flowBD->{$entity . "_id"} ?? null;
            if (!$fkId)
                $valuedata = null;
            else if (isset($preloadedBatched[$entity]) && array_key_exists($fkId, $preloadedBatched[$entity]))
                $valuedata = $preloadedBatched[$entity][$fkId];
            else {
                $result = $resolver([$fkId]);
                $valuedata = $result[$fkId] ?? null;
            }
            $flowBD->{"$entity"} = $valuedata;
            $flowBD->dvserialised[$entity] = $valuedata;
        }

        if (!__prod)
            $flowBD->dvunloaded = $this->unloadedRelations($flowBD);
        $flowBD->applyResponseMapper();

        $flowBD->dvold = clone $flowBD;
        //        foreach ($this->_with as $entity){
        //            $flowBD->{"$entity"}->hydrate($this->id_lang);
        //        }

        $flowBD->dvfetched = true;
        $flowBD->dvinrelation = true;
        if ($this->object->dvtranslated_columns) {
            $flowBD->dvtranslate = true;
            $flowBD->dvtranslated_columns = $this->object->dvtranslated_columns;
        }
        $flowBD->dvpersistence = [];
        return $flowBD;
    }

    /**
     * Return the row of the database map with the object.
     *
     * @param String $sql
     * @param Array $values
     * @return Object
     */
    protected function __findOneRow($sql, $values = [])
    {

        if (empty($this->entity_link_list) and empty($this->objectCollection) and empty($this->_withBatched)) {

            $flowBD = $this->executeDbal($sql, $values, self::$FETCHOBJECT);
            if (!$flowBD)
                return null;

            if ($this->object->dvtranslate) {
                $this->getLangValues($flowBD, $this->object->dvtranslated_columns);
                $flowBD->dvtranslated_columns = $this->object->dvtranslated_columns;
            }

            $flowBD->dvserialised = $flowBD->serialise();
            $flowBD->applyResponseMapper();
            $flowBD->dvfetched = true;
            $flowBD->dvold = clone $flowBD;
            return $flowBD;
        }

        $this->fetch_option = PDO::FETCH_NAMED;
        $flowBD = $this->executeDbal($sql, $values, self::$FETCH);

        if (!$flowBD) {
            return null;
        }

        global $global_config;
        return $this->dbrow($flowBD, $global_config);
    }

    public function getLangValues(&$flowBD, $columns)
    {

        $flowBD->dvid_lang = $this->id_lang;
        if ($this->id_lang)
            return null;

        // var_dump($flowBD->id);
        $sql = " SELECT a." . implode(', a.', $columns) . ", dl.iso_code FROM {$this->table}_lang a
            LEFT JOIN  dvups_lang dl ON dl.id = a.lang_id
            WHERE {$this->table}_id = {$flowBD->id} ";

        $values = (new DBAL())->executeDbal($sql, [], DBAL::$FETCHALL);

        /*$sql = " SELECT * FROM dvups_lang  ";
        $langs = (new DBAL())->executeDbal($sql, [], DBAL::$FETCHALL);*/

        // this code add dvserialised in data of entities with dvtranslate = true
        // but it is important for deep hydrate when entity with dvtranslate = true is an imbricated entity
        // find the way to handle it better.
        foreach ($columns as $item) {
            $flowBD->{$item} = [];
            // dvserialised[$item] must be reset too: the main select already aliases
            // a GROUP_CONCAT('[iso_code]value...') string into this same column name,
            // so without this reset the per-lang merge below tries to offset-write
            // into that string instead of a fresh array.
            $flowBD->dvserialised[$item] = [];

            if ($values)
                foreach ($values as $value) {
                    $flowBD->{$item}[$value['iso_code']] = $value[$item];
                    $flowBD->dvserialised[$item][$value['iso_code']] = $value[$item];
                }
            else
                foreach (['fr', 'en'] as $value) {
                    $flowBD->{$item}[$value] = "";
                    $flowBD->dvserialised[$item][$value] = "";
                }/*foreach ($langs as $value) {
                    $flowBD->{$item}[$value['iso_code']] = "";
                }*/
        }
    }

    /**
     * Return array of base entity
     *
     * @param type $sql
     * @param type $values
     * @return type
     */
    protected function __findAllRow($sql, $values = [], $callbackexport = null)
    {
        /*$result = [];
        try {*/

        //            $query = $this->link->prepare($sql);
        //            $query->execute($values) or die(Bugmanager::getError(__CLASS__, __METHOD__, __LINE__, $query->errorInfo(), $sql, $values));

        if (is_callable($callbackexport)) {
            $this->fetch_option = PDO::FETCH_NAMED;
            $rows = $this->executeDbal($sql, $values, self::$FETCHALL);
            foreach ($rows as $row) {
                $callbackexport($row, $this->objectName);
            }
            return true;
        }

        //            if (empty($this->entity_link_list) and empty($this->objectCollection))
        //                return $query->fetchAll(PDO::FETCH_CLASS, $this->objectName);

        $this->fetch_option = PDO::FETCH_NAMED;
        $rows = $this->executeDbal($sql, $values, self::$FETCHALL);

        return $rows;
        /* } catch (Exception $exception) {

             dv_dump($exception, $query->errorInfo(), $sql, $values);
             return [];
         }*/
    }

    /**
     * Return array of base entity
     *
     * @param type $sql
     * @param type $values
     * @return type
     */
    protected function __findAll($sql, $values = [], $callbackexport = null)
    {
        $result = [];

        if (is_callable($callbackexport)) {

            $this->fetch_option = PDO::FETCH_NAMED;
            $rows = $this->executeDbal($sql, $values, self::$FETCHALL);
            foreach ($rows as $row) {
                $callbackexport($row, $this->objectName);
            }
            return true;
        }

        /* if (empty($this->entity_link_list) and empty($this->objectCollection) && !$this->object->dvtranslate) {
             $this->fetch_option = PDO::FETCH_CLASS;
             return  $this->executeDbal($sql, $values, self::$FETCHALLOBJECT);
             foreach ($data as $i => $row) {
                 $data[$i]->dvserialised = $row;
             }

             dv_dump($data);
             return $data;
 //            return $query->fetchAll(PDO::FETCH_CLASS, $this->objectName);
         }*/

        //        $rows = $query->fetchAll(PDO::FETCH_GROUP);

        $this->fetch_option = PDO::FETCH_NAMED;
        $rows = $this->executeDbal($sql, $values, self::$FETCHALL);

        global $global_config;
        $preloaded = $this->preloadRelations($rows, $global_config);
        $preloadedBatched = $this->preloadBatchedRelations($rows);
        foreach ($rows as $row) {
            $result[] = $this->dbrow($row, $global_config, $preloaded, $preloadedBatched);
        }

        return $result;
    }

    protected function __cursor($sql, $values, $callback = null, $return_collection = false)
    {

        if ($this->cache_key) {
            global $devups_cache;
        }

        try {

            $query = $this->link->prepare($sql);
            $query->execute($values);
        } catch (\Throwable $e) {
            throw \dclass\devups\Tchutte\DBALException::fromThrowable($e, $sql, (array)$values);
        }

        if (is_callable($callback)) {
            $retour = [];
            $i = 0;
            $arg = \DClass\lib\Util::get_func_argNames($callback);

            while ($row = $query->fetch(PDO::FETCH_NAMED)) {
                $row = $this->dbrow($row);
                //$row = $this->djoin($row, $this->object, false, false);

                if (count($arg) > 1)
                    $callback($row, $i);
                else
                    $callback($row);

                if ($this->cache_key) {
                    $devups_cache[$this->cache_key][] = $row;
                }
                if ($return_collection)
                    $retour[] = $row;

                $i++;
            }
            //            while ($row = $query->fetch(PDO::FETCH_OBJ)) {
            //                $callback($row);
            //            }
            if (!$return_collection)
                return;
        } elseif (empty($this->entity_link_list)) {
            $this->fetch_option = PDO::FETCH_CLASS;
            return $this->executeDbal($sql, $values, self::$FETCHALLOBJECT);
            //            $retour = $query->fetchAll(PDO::FETCH_CLASS, $this->objectName);
        } elseif ($arraybd = $query->fetchAll(PDO::FETCH_NAMED)) {
            return $arraybd;
        } else
            $retour = array();

        //            $this->ResetObject();
        return $retour;
    }


    // ETAPE 8.4 (v8.1) : inarray4()/orm()/djoin() retires - leur seul appelant,
    // __findOne() (lui-meme retire), a ete remplace par __findOneRow()/dbrow()
    // dans findByIdDbal(). $iteration/$limit_iteration (proprietes ci-dessus,
    // et QueryBuilder::first()) n'avaient plus aucun lecteur une fois la
    // recursion d'orm() deja retiree en ETAPE 8.2 - supprimes avec le reste.

    public $hasrelation = false;
    public $objectKeyValue = [];
    public $identifier = [];
    public $action = '';
    public $has_multiple_identifier = false;

    public function setClassname($objectname)
    {

        $array = explode("\\", $objectname);
        $this->objectName = $array[count($array) - 1];
        $this->table = strtolower($this->objectName);
        return $this;
    }

    private function mappingProd($object, $objectarray)
    {

        global $em;

        $this->object = $object;
        $this->softdelete = $object->dvsoftdelete;

        $this->objectName = get_class($object);

        $metadata = $em->getClassMetadata("\\" . $this->objectName);

        $this->table = $metadata->table["name"];

        $this->fieldNames = $metadata->fieldNames;
        $this->associations = array_keys($metadata->associationMappings);

        if ($this->action === 'update') {
            $keys = $object->entityKeyUpdate($this->fieldNames, $this->associations, $metadata->identifier);

            if (count($metadata->identifier) > 1)
                foreach ($metadata->identifier as $ident) {
                    //                    if (key_exists($ident . '_id', $keys))
                    $this->identifier[$ident . '_id'] = $object->{$ident . '_id'};
                    //                    $keys[$ident . '_id'] = $object->{$ident . '_id'};
                }
            else {
                //                $keys["id"] = $object->id;
                $this->instanceid = $object->id;
            }
        } else {
            $keys = $object->entityKey($this->fieldNames, $this->associations, $this->_without);

            $this->identifier = [];
            if (key_exists("id", $keys))
                $this->instanceid = $keys["id"];
            else {
                foreach ($metadata->identifier as $ident) {
                    if (key_exists($ident . '_id', $keys))
                        $this->identifier[$ident . '_id'] = $keys[$ident . '_id'] ?? null;
                }
            }
        }

        foreach ($metadata->associationMappings as $key => $maps) {

            //var_dump($val);
            $classnamespace = explode("\\", $maps['targetEntity']);
            $classnamespace = strtolower($classnamespace[count($classnamespace) - 1]);
            $this->entity_link_list[($classnamespace . ":" . $key)] = $objectarray[$key];
            // fix issue while creating an entity then try to access a foreign key user this->key_id. previously throw an exception
            // $this->object->{$key . '_id'} = $val->getId();

        }

        foreach ($object->dv_collection as $key) {

            $val = $object->{$key};
            if (is_array($val))
                $this->objectCollection[] = $val;
        }

        // ETAPE F.2 (v7.1) : voir castEmptyFormStrings() - un formulaire
        // HTML soumet toujours des chaines, un champ numerique/booleen/
        // temporel laisse vide (ex. CountryForm, `phonecode`) arrive donc
        // ici comme ''.
        $keys = self::castEmptyFormStrings($keys, $metadata, $this->objectName);

        $this->objectVar = array_keys($keys);
        $this->objectValue = array_values($keys);
        $this->objectKeyValue = $keys;
        $this->hasrelation = !empty($this->entity_link_list);
        $this->nbVar = count($this->objectVar);
    }

    /**
     * methode qui initialise les variables d'instance. elle est notament utilisé pour permetre de persister
     * des entités en utilisant directement les methodes du dbal sans passé par le dao comme ça se faisait
     * avant.
     *
     * @param type $object
     */
    protected function instanciateVariable($object)
    {
        global $em;

        $this->entity_link_list = [];
        $this->listeEntity = [];
        $this->objectCollection = [];
        $this->objectKeyValue = [];
        $this->select = false;
        if (is_object($object)) {
            $objectarray = (array)$object;
            $this->mappingProd($object, $objectarray);
        }
    }

    /**
     * Réinitialise l'instance du DBAL
     * c'est notament utile pour la persistance des objets avec des attributs null dans le cas d'une relation 1:n
     */
    private function ResetObject()
    {
        $link = $this->link;
        foreach ($this as $key => $value) {
            unset($this->$key);
        }
        $this->link = $link;
    }

    /**
     * Check if a table exists in the current database.
     *
     * @param PDO $pdo PDO instance connected to a database.
     * @param string $table Table to search for.
     * @return bool TRUE if table exists, FALSE if no table found.
     */
    public function tableExists($table, $pdo = null)
    {

        // Try a select statement against the table
        // Run it in try/catch in case PDO is in ERRMODE_EXCEPTION.
        try {
            $query = $this->link->query("SELECT 1 FROM `" . strtolower($table) . "` LIMIT 1");
        } catch (Exception $e) {
            // We got an exception == table not found
            return FALSE;
        }
        // Result is either boolean FALSE (no table found) or PDOStatement Object (table found)
        if ($query) {
            $result = $query->fetch();
            return true;
        } else {
            return false;
        }
    }
}
