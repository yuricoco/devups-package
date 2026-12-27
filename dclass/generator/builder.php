<?php

if (!function_exists('dv_lang_scan_keys')) {
    /**
     * Parcourt src/, dclass/, admin/ et web/ a la recherche des appels
     * t('...')/tt('...') a cle LITTERALE (lang:scan/lang:missing), via le
     * tokenizer PHP (token_get_all()) plutot qu'une regex : un appel dont
     * la cle est construite (concatenation, variable - ex. t("prefix" .
     * $var)) est repere mais volontairement IGNORE (ne peut pas etre
     * pre-rempli sans executer le code) ; la liste de ces appels ignores
     * est deposee dans $GLOBALS['__dv_lang_scan_ignored'] pour affichage
     * (cf. case 'lang:scan' ci-dessous).
     */
    function dv_lang_scan_keys(): array
    {
        $keys = [];
        $ignored = [];
        $dirs = [ROOT . 'src', ROOT . 'dclass', ROOT . 'admin', ROOT . 'web'];
        foreach ($dirs as $dir) {
            if (!is_dir($dir))
                continue;
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (!preg_match('/\.(php|blade\.php)$/', $file->getFilename()))
                    continue;

                dv_lang_scan_tokens(file_get_contents($file->getPathname()), $file->getPathname(), $keys, $ignored);
            }
        }

        $keys = array_keys($keys);
        sort($keys);
        $GLOBALS['__dv_lang_scan_ignored'] = $ignored;
        return $keys;
    }

    /** Premier index >= 0, a partir de $i en avancant de $step, qui n'est pas un espace/commentaire ; null si fin de flux. */
    function dv_lang_skip_trivia(array $tokens, int $i, int $step): ?int
    {
        $count = count($tokens);
        while ($i >= 0 && $i < $count) {
            $token = $tokens[$i];
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $i += $step;
                continue;
            }
            return $i;
        }
        return null;
    }

    function dv_lang_unquote(string $raw): string
    {
        $quote = $raw[0];
        $inner = substr($raw, 1, -1);
        return $quote === "'"
            ? str_replace(["\\'", '\\\\'], ["'", '\\'], $inner)
            : stripcslashes($inner);
    }

    /** Tokenize $content et accumule dans $keys (cle litterale simple) / $ignored (cle construite, rapportee pas remplie). */
    function dv_lang_scan_tokens(string $content, string $path, array &$keys, array &$ignored): void
    {
        $tokens = @token_get_all($content);
        if (!$tokens)
            return;
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (!is_array($token) || $token[0] !== T_STRING || !in_array($token[1], ['t', 'tt'], true))
                continue;

            // ignore $obj->t(...), Classe::t(...) (methode, pas la fonction globale)
            $prev = dv_lang_skip_trivia($tokens, $i - 1, -1);
            if ($prev !== null && is_array($tokens[$prev]) && in_array($tokens[$prev][0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON], true))
                continue;

            $open = dv_lang_skip_trivia($tokens, $i + 1, 1);
            if ($open === null || $tokens[$open] !== '(')
                continue;

            $arg = dv_lang_skip_trivia($tokens, $open + 1, 1);
            if ($arg === null || !is_array($tokens[$arg]) || $tokens[$arg][0] !== T_CONSTANT_ENCAPSED_STRING)
                continue;

            $cle = dv_lang_unquote($tokens[$arg][1]);

            $after = dv_lang_skip_trivia($tokens, $arg + 1, 1);
            $isSimpleCall = $after !== null && ($tokens[$after] === ')' || $tokens[$after] === ',');

            if ($isSimpleCall) {
                $keys[$cle] = true;
            } else {
                // ex. t("prefix" . $var) : cle construite, pas litterale -
                // signalee en sortie de lang:scan, jamais ajoutee automatiquement.
                $line = is_array($token) ? $token[2] : 0;
                $ignored[] = $path . ':' . $line . ' - "' . mb_substr($cle, 0, 40) . '..."';
            }
        }
    }
}

if (!function_exists('dv_doctrine_command')) {
    /**
     * Commande Doctrine portable (Windows, Linux, macOS) : appelle
     * vendor/bin/doctrine avec l'interpreteur PHP courant.
     */
    function dv_doctrine_command(string $args): string
    {
        $bin = __DIR__ . '/../../vendor/bin/doctrine';
        if (!file_exists($bin))
            $bin = __DIR__ . '/../../bin/doctrine';
        return escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($bin) . ' ' . $args . ' 2>&1';
    }
}

require_once __DIR__ . '/CheckNullableParams.php';
require_once __DIR__ . '/InstallAdminPassword.php';


//require __DIR__ . '/../../config/constante.php';

use dclass\devups\Tchutte\DB_dumper;

define('__debug', false);

require __DIR__ . '/../../config/dependanceInjection.php';
require __DIR__ . '/../../lang.php';

require __DIR__ . '/GeneratorFileGuard.php';
require __DIR__ . '/BackendGenerator.php';
require __DIR__ . '/android/BackendGeneratorJava.php';
require __DIR__ . '/RequestGenerator.php';
require __DIR__ . '/Traitement.php';
require __DIR__ . '/__Generator.php';
require __DIR__ . '/android/__Generatorjava.php';


global $separator, $isWindows;
$isWindows = false;
$separator = '/';

//If the first three characters PHP_OS are equal to "WIN",
//then PHP is running on a Windows operating system.
if (strcasecmp(substr(PHP_OS, 0, 3), 'WIN') == 0) {
    $isWindows = true;
    $separator = '\\';
}

$module_entities = [];

function getproject($namespace)
{
    global $separator;
    // get all components building the global project
    $components = Core::buildOriginCore();

    $ns = explode($separator, $namespace);
    return __Generator::findproject($components, $ns[0]);
}

function getcomponent($namespace)
{
    global $separator;
    // get all components building the global project
    $components = Core::getComponentCore();

    $ns = explode($separator, $namespace);
    return __Generator::findproject($components, $ns[0]);

}

function recurse_copy_dir(string $src, string $dest): int
{
    $count = 0;

    // ensure that $src and $dest end with a slash so that we can concatenate it with the filenames directly
    $src = rtrim($src, "/\\") . "/";
    $dest = rtrim($dest, "/\\") . "/";

    // use dir() to list files
    $list = dir($src);

    // create $dest if it does not already exist
    @mkdir($dest);

    // store the next file name to $file. if $file is false, that's all -- end the loop.
    while (($file = $list->read()) !== false) {
        if ($file === "." || $file === "..") continue;
        if (is_file($src . $file)) {
            copy($src . $file, $dest . $file);
            $count++;
        } elseif (is_dir($src . $file)) {
            $count += recurse_copy_dir($src . $file, $dest . $file);
        }
    }

    return $count;
}

if ($argv[1] === 'serve'){
    $port = __env_port;
    /*if (isset($argv[2])) {
        $argp = explode("=", $argv[2]);
        if ($argp[0] !="--port"){
            echo "you mean --port= ?";
        }
        if (!isset($argp[1])){
            echo "you post specify the port";
            die;
        }
        if (!is_numeric($argp[1])){
            echo "you post specify a valid port";
            die;
        }else
            $port = $argp[1];
    }*/

    exec("php -S 127.0.0.1$port", $result);

    echo __env;
    echo "\n";
    echo __env."admin/";
    die;
}

if ($argv[1] === 'tests') {

    $result = [];
    exec(__DIR__."\\..\\..\\vendor\\bin\\phpunit tests", $result);

    echo implode("\n ", $result);

    die;

}

if ($argv[1] === 'schema:update') {

    $result = [];
    exec(dv_doctrine_command("orm:schema:update --dump-sql"), $result);

    //
    /*$em = DBAL::getEntityManager();

    $listentities = ["Cmscontent"];
    foreach ($listentities as $entity){
        $lc_entity = strtolower($entity);
        $migrationlang = ROOT."database/langs/migration_$lc_entity.json";
        if(!file_exists($migrationlang)) {
            \DClass\lib\Util::writein("{}", $migrationlang);
        }
        $dbal = new DBAL();
        $sql = "";
        $tableexist = $dbal->tableExists($lc_entity."_lang");
        if(!$tableexist){
            // todo: create table
            $sql = "
CREATE TABLE `$lc_entity\_lang` (
  `$lc_entity\_id` int(10) UNSIGNED NOT NULL,
  `lang_id` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
";
            $dbal->executeDbal($sql);
        }
        $migrationlang = json_decode(file_get_contents($migrationlang), true);
        $attrs = $migrationlang["attrs"];
        if($attrs != $entity::langs)
            continue;

        $sql .= "ALTER TABLE $lc_entity\_lang ";
        $ec = $em->getClassMetadata("\\" . $entity);
        $attribtodelete = array_diff($attrs, $entity::langs);
        $attribtoadd = array_diff($entity::langs, $attrs);
        foreach($attribtodelete as $attr){
            // todo: alter table drop
            $sql .= " DROP COLUMN $attr varchar(255)";
        }
        foreach($attribtoadd as $attr){
            // todo: alter table
            $sql .= " ADD $attr varchar(255)";
        }
        $sql .= ";";

        $dbal->executeDbal($sql);

    }*/

    $action = "--dump-sql";
    if (isset($argv[2]))
        $action = $argv[2];

    switch ($action) {
        case '--dump-sql':

            echo implode("\n ", $result);
            break;

        case '--force':
            // ETAPE 7.x : remplace l'ancienne execution directe (ALTER/
            // CREATE joues a la main sur la connexion, sans fichier ni
            // tracking dvups_migration - debt documentee TODO.md "D8" :
            // "schema:update --force peut repondre success sans appliquer
            // un renommage d'index - passer par une migration reste la
            // parade"). Desormais : le diff Doctrine est ecrit dans un
            // VRAI fichier de database/migration/ (meme format qu'une
            // migration ecrite a la main), puis joue via
            // MigrationRunner::run(['force' => true]) - memes garanties
            // que `migrate --force` (tracking dans dvups_migration,
            // idempotence, apercu automatique). Enchaine en UNE commande
            // tout le flux documente en 6.5 (schema:update --dump-sql ->
            // fichier de migration -> migrate --force) : accelere le
            // developpement, au prix de la relecture humaine du SQL
            // avant execution (reprise de donnees, ordre des DROP entre
            // tables liees par FK) - choix assume, le fichier genere
            // reste sur disque pour une relecture APRES coup si besoin.
            $migrationFile = \dclass\devups\Migration\MigrationRunner::writeMigrationFromSqlDump($result);

            if ($migrationFile === null) {
                echo "Rien a faire, le schema est deja aligne avec les entites.\n";
                break;
            }

            echo "Migration generee : database/migration/" . $migrationFile . "\n\n";

            $confirm = function ($migration) {
                echo "\n[ATTENTION] '" . $migration . "' contient une instruction destructive (DROP/TRUNCATE/DELETE).\n";
                echo "Tapez « oui » pour confirmer son execution (ou relancez avec --force) : ";
                $answer = trim((string)fgets(STDIN));
                return strtolower($answer) === 'oui';
            };

            $result = \dclass\devups\Migration\MigrationRunner::run([
                'force' => true,
                'confirm' => $confirm,
            ]);

            if ($result['dry_run']) {
                echo "Apercu (--force) :\n";
                foreach ($result['dry_run'] as $entry) {
                    echo "-- " . $entry['migration'] . ($entry['destructive'] ? " (DESTRUCTIVE)" : "") . " --\n";
                    echo ($entry['sql'] ?? "(migration PHP - SQL non affichable en dry-run)") . "\n\n";
                }
            }

            foreach ($result['ran'] as $file)
                echo "[OK] " . $file . "\n";

            foreach ($result['refused_destructive'] as $file)
                echo "[REFUSE] " . $file . " - migration destructive non confirmee.\n";

            foreach ($result['failed'] as $entry)
                echo "[ECHEC] " . $entry['migration'] . " - " . $entry['error'] . "\n";

            echo count($result['ran']) . " migration(s) jouee(s).\n";

            break;
        default:
            echo " \n Enter the option --force to persist the query ";

            echo implode("\n ", $result);
            break;

            break;
    }
    echo "\n";
    die;

}

if ($argv[1] === 'upgrade:entities') {

    // LOT 1.3 (v8.0) : convertit les entites Doctrine d'un projet
    // utilisateur (docblocks annotations -> attributs PHP 8), avec le MEME
    // convertisseur que celui utilise pour migrer le framework lui-meme
    // (ETAPE 1.2 - voir TODO.md). `--dry-run` liste les fichiers qui
    // seraient modifies sans rien ecrire. Cible par defaut : src/ a la
    // racine du projet ; un chemin peut etre passe en $argv[2] (sauf si
    // c'est l'option --dry-run elle-meme).
    require __DIR__ . '/EntityAttributeConverter.php';

    $dryRun = in_array('--dry-run', $argv, true);
    $target = ROOT . 'src';
    if (isset($argv[2]) && $argv[2] !== '--dry-run') {
        $target = $argv[2];
    }

    if (!is_dir($target)) {
        echo "\n > repertoire introuvable : $target\n";
        die;
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS));
    $changed = [];
    $unchanged = 0;
    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $path = $file->getPathname();
        if (EntityAttributeConverter::convertFile($path, $dryRun)) {
            $changed[] = $path;
        } else {
            $unchanged++;
        }
    }

    echo "\n" . ($dryRun ? "[dry-run] " : "") . count($changed) . " fichier(s) converti(s) (annotations -> attributs), $unchanged inchange(s) :\n";
    foreach ($changed as $path) {
        echo " - $path\n";
    }
    echo "\n";
    die;
}

if ($argv[1] === 'bench') {
    // ETAPE 8.x : mesure le temps de reponse d'un jeu de routes sur un
    // serveur DEJA LANCE (php devups serve) et ecrit l'instantane sous
    // benchmarks/<version>.json, pour comparer plus tard deux versions
    // avec `bench:compare` sans avoir a rejouer les memes mesures a la
    // main a chaque fois (CHANGELOG.md dit CE qui a change, bench dit DE
    // COMBIEN c'est plus rapide/lent).
    require __DIR__ . '/../devups/Bench/BenchRunner.php';

    $version = null;
    $routes = null;
    $n = 20;
    $baseUrl = null;
    foreach (array_slice($argv, 2) as $arg) {
        if (str_starts_with($arg, '--routes='))
            $routes = array_values(array_filter(array_map('trim', explode(',', substr($arg, 9)))));
        elseif (str_starts_with($arg, '--n='))
            $n = (int)substr($arg, 4);
        elseif (str_starts_with($arg, '--base-url='))
            $baseUrl = substr($arg, 11);
        elseif (substr($arg, 0, 2) !== '--')
            $version = $arg;
    }

    try {
        $result = \dclass\devups\Bench\BenchRunner::run(array_filter([
            'version' => $version,
            'routes' => $routes,
            'n' => $n,
            'base_url' => $baseUrl,
        ], fn($v) => $v !== null));
    } catch (\RuntimeException $exception) {
        echo "\n[ECHEC] " . $exception->getMessage() . "\n";
        die;
    }

    $file = \dclass\devups\Bench\BenchRunner::writeResult($result);

    echo "\nBenchmark '" . $result['version'] . "' (" . $result['n'] . " requete(s)/route, commit " . ($result['commit'] ?? '?') . ") :\n\n";
    foreach ($result['routes'] as $route => $stats)
        echo "  " . $route . " : mediane " . $stats['median_ms'] . " ms (min " . $stats['min_ms'] . ", p95 " . $stats['p95_ms'] . ", moyenne " . $stats['mean_ms'] . ")\n";

    echo "\nEcrit dans " . $file . "\n";
    die;
}

if ($argv[1] === 'bench:compare') {
    require __DIR__ . '/../devups/Bench/BenchRunner.php';

    if (!isset($argv[2], $argv[3])) {
        echo "\n > usage : php devups bench:compare <version-avant> <version-apres>\n";
        die;
    }

    try {
        $diff = \dclass\devups\Bench\BenchRunner::compare($argv[2], $argv[3]);
    } catch (\RuntimeException $exception) {
        echo "\n[ECHEC] " . $exception->getMessage() . "\n";
        die;
    }

    echo "\n" . $diff['before']['version'] . " (" . ($diff['before']['date'] ?? '?') . ")"
        . "  ->  " . $diff['after']['version'] . " (" . ($diff['after']['date'] ?? '?') . ")\n\n";

    foreach ($diff['routes'] as $route => $row) {
        if ($row['before_median_ms'] === null || $row['after_median_ms'] === null) {
            echo "  " . $route . " : absent d'un des deux instantanes, ignore.\n";
            continue;
        }
        $sign = $row['delta_ms'] > 0 ? '+' : '';
        echo "  " . $route . " : " . $row['before_median_ms'] . " ms -> " . $row['after_median_ms'] . " ms "
            . "(" . $sign . $row['delta_ms'] . " ms, " . $sign . $row['delta_pct'] . "%)\n";
    }

    echo "\n";
    die;
}

if ($argv[1] === 'transaction:rollback') {

    $lastdump = ROOT . 'database/dump/dump_' . $argv[2] . '.sql';
    if (!file_exists($lastdump)) {
        echo "\n > dump_" . $argv[2] . " file not exist! rollback aborded!!!\n";
        die;
    }
    $root_path = ROOT . 'database/transaction/transaction_' . $argv[2] . '.data';
    if (!file_exists($root_path)) {
        echo "\n > transaction_" . $argv[2] . " file not exist! rollback aborded!!!\n";
        die;
    }

    $db_dump = new DB_dumper();
    $db_dump->dump(true);
    echo " > current version of .\n\n" . dbname . " has been dumped successfully ...\n";

    RequestGenerator::databasecreate(dbname); //,
    echo " > Creating Database.\n\n" . dbname . ": created with success ...\n";

    $rqg = new Database();
    $dvupsadminsql = file_get_contents($lastdump);
    $rqg->link()->prepare($dvupsadminsql)->execute();

    echo "\n\n > Last stable version of database has been imported successfully ... \n\n";

    //$db_dump = new \dclass\devups\DB_dumper();
    $db_dump->rollback($argv[2]);
    echo "\n\n > " . $argv[2] . "'s transaction successfully rollback :) \n\n";

    die;
}

$project = null;
// ETAPE V : $argv[2] n'est un nom de projet que s'il ne commence pas par
// "--" - sinon (ex. "php devups migrate --dry-run") c'est un flag de la
// commande elle-meme (gere plus bas, cf. case 'migrate') et il ne faut
// pas tenter de le resoudre comme projet (getproject() echouerait avec
// un message trompeur, "projectCore '--dry-run' not found").
if (isset($argv[2]) && substr($argv[2], 0, 2) !== '--') {
    $project = getproject($argv[2]);

    chdir('src/' . $project->name);

    // --force et printSummary() pour TOUTES les
    // commandes core:g:* d'un coup (onze d'entre elles passaient deja par
    // la garde sans jamais pouvoir forcer ni savoir ce qui avait ete
    // renomme). Cherche n'importe ou dans $argv, pas a un index fixe : la
    // position du flag n'est pas la meme d'une commande a l'autre
    // (core:g:entity utilise deja $argv[3] pour --lang, core:g:crud pour la
    // variante java). GeneratorFileGuard::$force ne change le comportement
    // d'aucune commande hors core:g:*, qui n'appelle jamais cette classe.
    if (in_array('--force', $argv, true)) {
        GeneratorFileGuard::$force = true;
    }

    switch ($argv[1]) {

        case 'entity:e:data':
            break;

        case 'entity:g:core':
            require ROOT . 'src/requires.php';
            if (isset($argv[3]) && $argv[3] == "--sync")
                __Generator::core($argv[2], true); //,
            else
                __Generator::core($argv[2]); //,

            echo $argv[2] . ": Core generated with success";
            break;

        case 'entity:g:postmandoc':
            __Generator::postmandoc($argv[2], $project); //,
            echo $argv[2] . ": Postmandoc generated with success";
            break;

        case 'core:g:views':
            __Generator::views($argv[2], $project); //,
            echo $argv[2] . ": Views generated with success";
            break;

        case 'core:g:genesis':
            __Generator::genesis($argv[2], $project); //,
            echo $argv[2] . ": Genesis generated with success";
            break;

        case 'core:g:controller':
            __Generator::controller($argv[2], $project); //,
            echo $argv[2] . ": Controller generated with success";
            break;

        case 'core:g:frontcontroller':
            __Generator::frontcontroller($argv[2], $project); //,
            echo $argv[2] . ": Front Controller generated with success";
            break;

        case 'core:g:form':
            __Generator::form($argv[2], $project); //,
            echo $argv[2] . ": Form generated with success";
            break;

        case 'core:g:table':
            __Generator::table($argv[2], $project); //,
            echo $argv[2] . ": Table generated with success";
            break;

        case 'core:g:formwidget':
            __Generator::formwidget($argv[2], $project); //,
            echo $argv[2] . ": Form widget generated with success";
            break;

        case 'core:g:viewswidget':
            __Generator::detailwidget($argv[2], $project); //,
            echo $argv[2] . ": Detail widget generated with success";
            break;

        case 'core:g:entity':

            if (isset($argv[3])) {
                if ($argv[3] == "--lang") {
                    __Generator::entityLang($argv[2], $project); //,
                    echo $argv[2] . ": Entity lang generated with success";
//                }
//                elseif(isset($argv[4])){
//                    __Generatorjava::entity($argv[2], $project, $argv[4]); //,$argv[4] for package
//                    echo $argv[2] . ": Entity java generated with success";
                } else
                    echo "warning: did you mean --lang?";
            } else {
                __Generator::entity($argv[2], $project); //,
                echo $argv[2] . ": Entity generated with success";
            }
            break;

        case 'core:g:crud':
            // isset($argv[3]) signifiait jusqu'ici
            // "variante java" sans condition - --force (detecte plus haut,
            // n'importe ou dans $argv, voir backoffice-socle5-0c) en est
            // explicitement exclu pour ne pas detourner ce branchement
            // existant.
            if (isset($argv[3]) && $argv[3] !== '--force') {
                if (isset($argv[4])) {
                    __Generatorjava::crud($argv[2], $project, $argv[4]); //,$argv[4] for package
                    echo $argv[2] . ": Entity java generated with success";
                } else
                    echo "warning: package missing!";
            } else {
                __Generator::crud($argv[2], $project); //,
                echo $argv[2] . ": CRUD generated with success";
            }
            break;

        case 'core:g:dependencies':
            __Generator::__entitydependencies($argv[2], $project); //,
            echo $argv[2] . ": Dependencies generated with success";
            break;

        case 'core:g:module':
            __Generator::module($project, $argv[2]); //,
            echo $argv[2] . ": Module generated with success";
            break;

        case 'core:g:moduleendless':
            __Generator::__moduleendless($project, $argv[2]); //,
            echo $argv[2] . ": Moduleendless generated with success";
            break;

        case 'core:g:moduledependencies':
            __Generator::__dependencies($project, $argv[2]); //,
            echo $argv[2] . ": Dependencies generated with success";
            break;

        case 'core:g:moduleindex':
            __Generator::__index($project, $argv[2]); //,
            echo $argv[2] . ": Index generated with success";
            break;

        case 'core:g:moduleservices':
            __Generator::__services($project, $argv[2]); //,
            echo $argv[2] . ": Services generated with success";
            break;

        case 'core:g:moduleressources':
            __Generator::__ressources($project, $argv[2]); //,
            echo $argv[2] . ": Resources generated with success";
            break;

        case 'core:g:component':
            __Generator::component(Core::getComponentCore($argv[2])); //,
            echo $project->name . ": component generated with success";
            break;

        default :
            __Generator::help();
            break;
    }

    // une seule fois pour les treize commandes
    // core:g:* de ce switch, plutot que repetee dans chacune.
    GeneratorFileGuard::printSummary();

    chdir('../../');
} else {

    // require_once (ETAPE H) : lang.php (require a la ligne 126 plus haut)
    // declenche desormais l'autoload de Dvups_lang (dv_valid_lang() ->
    // cachedActiveDlangs()) - un require nu ici re-declarerait la classe.
    require_once __DIR__ . '/../../src/devups/ModuleLang/Entity/Dvups_lang.php';
    require_once __DIR__ . '/../../src/devups/ModuleAdmin/Entity/Dvups_role.php';
    require_once __DIR__ . '/../../src/devups/ModuleAdmin/Entity/Dvups_action.php';
    require_once __DIR__ . '/../../src/devups/ModuleAdmin/Entity/Dvups_privilege.php';
    require_once __DIR__ . '/../../src/devups/ModuleConfig/Entity/Dvups_entity.php';
    require_once __DIR__ . '/../../src/devups/ModuleConfig/Entity/Dvups_entity_lang.php';

    switch ($argv[1]) {

        case 'init:caches':

            if (!file_exists("cache")) {
                echo " > /cache folders created with success ...\n";
                mkdir('cache', 0777);
                mkdir('cache/views', 0777);
                mkdir('cache/trees', 0777);
                mkdir('cache/local', 0777);
                mkdir('cache/local/admin', 0777);
                mkdir('cache/local/front', 0777);
            }
            if (!file_exists("database")) {
                echo " > /database folders created with success ...\n";
                mkdir('database', 0777);
                mkdir('database/dump', 0777);
                mkdir('database/log', 0777);
                mkdir('database/migration', 0777);
                mkdir('database/transaction', 0777);
            }

            break;
        case 'build':

            $dir = __DIR__ . '/../../build';

// we delete the previews version
            if (!file_exists($dir . ''))
                mkdir($dir . '', 777, true);

            if (file_exists($dir . '/' . __project_id . '.zip'))
                unlink($dir . '/' . __project_id . '.zip');

            recurse_copy_dir(ROOT . "src", ROOT . "build/src");
            recurse_copy_dir(ROOT . "dclass", ROOT . "build/dclass");
            //$files = scanDir::scan(ROOT, [], true);

            HZip::zipDir($dir, $dir . '/' . __project_id . '.zip');

            echo 'succes de la compression';
            break;
        case 'deploy':

            $dir = __DIR__ . '/../../build';
            $file = $dir . '/' . __project_id . '.zip';

            $zip = new ZipArchive;
            if ($zip->open($file) === TRUE) {

                echo 'unzip start';
                $zip->extractTo('./');
                $zip->close();

                echo 'succes de la décompression';
            } else {
                echo 'échec de la décompression de ' . $file . '.zip';
            }
            break;
        case 'install':

            if (!file_exists("cache")) {
                echo " > /cache folders created with success ...\n";
                mkdir('cache', 0777);
                mkdir('cache/views', 0777);
                mkdir('cache/trees', 0777);
                mkdir('cache/local', 0777);
                mkdir('cache/local/admin', 0777);
                mkdir('cache/local/front', 0777);
            }

            if (!file_exists("database")) {
                echo " > /database folders created with success ...\n";
                mkdir('database', 0777);
                mkdir('database/dump', 0777);
                mkdir('database/log', 0777);
                mkdir('database/migration', 0777);
                mkdir('database/transaction', 0777);
            }

            if (!__prod) {
                RequestGenerator::databasecreate(dbname); //,
                echo " > Creating Database.\n\n" . dbname . ": created with success ...\n";
                $result = [];
                exec(dv_doctrine_command("orm:schema:create"), $result);

                echo "\n > Update database schema (DOCTRINE ORM).\n\n" . implode("\n", $result);

                $rqg = new Database();
                $path = __DIR__ . '/config_data.sql';
                ['sql' => $dvupsadminsql, 'password' => $installPassword] = dv_install_admin_sql(file_get_contents($path));

                $dvupsadminsql .= "
            TRUNCATE `configuration`;
            INSERT INTO `configuration` ( `_key`, `_value`, `_type`) VALUES
                    (\"PROJECT_NAME\", \"" . PROJECT_NAME . "\", 'string'),
                    (\"LANG\", \"en\", 'string'),
                    (\"__lang\", \"en\", 'string'),
                    (\"JSON_ENCODE_DEPTH\", 512, 'integer');
            ";
 
                try {
                    $rqg->link()->prepare($dvupsadminsql)->execute();
                } catch (Exception $e) {
                    dv_dump($e->getMessage());
                }

                echo "\n\n > Set the master admin.\n\nData master admin initialized with success.\ncredential\nlogin: dv_admin\npassword: " . $installPassword . "
            \nNote this password now - it will not be shown again.";
            }else{
                echo "\nEscape Database creation in production\n ";
            }

            Dvups_lang::cacheData();

            // ETAPE Q.4 : une installation neuve construit deja le schema
            // COMPLET depuis les entites actuelles (orm:schema:create
            // ci-dessus) - les fichiers de database/migration/ existants
            // sont donc marques joues sans etre executes (les rejouer
            // produirait des erreurs SQL, colonnes/tables deja presentes).
            // Seule une base EXISTANTE (anterieure a cette installation)
            // doit vraiment les executer, via `php devups migrate`.
            if (!__prod) {
                $baselined = \dclass\devups\Migration\MigrationRunner::markAllAsBaseline();
                echo "\n > " . $baselined . " migration(s) existante(s) marquee(s) comme base de depart (deja incluses dans le schema cree ci-dessus).\n";
            }

            echo "\n\nYour project is ready to use. Do your best :)
            \n>php devups serve";
            break;

        case 'database:create':
            RequestGenerator::databasecreate(dbname); //,
            $result = [];
            exec(dv_doctrine_command("orm:schema:create"), $result);

            echo dbname . ": created with success\n\n " . implode("\n", $result);
            break;

        case 'dvups_:admin':
            $rqg = new DBAL();
            $path = __DIR__ . '/config_data.sql';
            $dvupsadminsql = file_get_contents($path);
            $rqg->executeDbal($dvupsadminsql);
            echo "Data admin initialized with success";
            break;

        case 'dvups_:implement':
            Core::updateDvupsTable();
            echo "Data admin updated with success";
            break;

        case 'dvups_:update':
            if (Core::updateDvupsTable())
                echo "Data admin updated with success";
            else
                echo "Data admin already uptodate";
            break;

        case 'rights:sync':
            $result = Dvups_action::sync();
            echo $result['created'] . "/" . $result['total'] . " action(s) synchronisee(s) ("
                . $result['created'] . " creee(s), le reste deja en base).\n";

            // ETAPE V.4 : trouve en testant l'application reelle - le menu
            // lateral (sidebar.blade.php) ne lit jamais dvups_action /
            // config/dvups_configurations.php directement, il lit
            // Dvups_role::getConfigs() (colonne `configs`, un JSON
            // materialise par Dvups_role::updateConfigs(), jusqu'ici
            // uniquement appele - et sauvegarde - quand un role est cree ou
            // modifie depuis l'ecran Roles). Sans ce rafraichissement ici,
            // tout changement de dvups_action (nouvelle action creee par ce
            // sync, ou action retiree par une migration de nettoyage)
            // restait invisible dans le menu de TOUS les roles existants
            // jusqu'a leur prochaine sauvegarde manuelle via l'ecran Roles.
            $rolesRefreshed = 0;
            $roleIds = Model::pdo()->query('SELECT id FROM dvups_role')->fetchAll(\PDO::FETCH_COLUMN);
            foreach ($roleIds as $roleId) {
                $role = (new Dvups_role((int)$roleId))->hydrate();
                $role->updateConfigs();
                $role->__update();
                $rolesRefreshed++;
            }
            echo $rolesRefreshed . " role(s) : menu rafraichi (Dvups_role::configs).\n";
            break;

        case 'lang:scan':
            $keys = dv_lang_scan_keys();
            $added = 0;
            foreach (glob(LANG_DIR . '*.php') ?: [] as $file) {
                $translations = require $file;
                foreach ($keys as $cle) {
                    if (array_key_exists($cle, $translations))
                        continue;
                    dv_lang_write_missing_key($file, $cle);
                    $added++;
                }
            }
            echo count($keys) . " cle(s) trouvee(s) dans le code, " . $added . " ajout(s) dans les fichiers lang/*.php.\n";
            $ignored = $GLOBALS['__dv_lang_scan_ignored'] ?? [];
            if ($ignored) {
                echo count($ignored) . " appel(s) ignore(s) (cle construite par concatenation, a traiter a la main si besoin) :\n";
                foreach ($ignored as $line)
                    echo "  - " . $line . "\n";
            }
            break;

        case 'location:seed':
            $result = Country::seed();
            echo $result['total'] . " pays references (" . $result['created'] . " cree(s), "
                . $result['updated'] . " mis a jour).\n";
            break;

        case 'lang:missing':
            $keys = dv_lang_scan_keys();
            foreach (glob(LANG_DIR . '*.php') ?: [] as $file) {
                $translations = require $file;
                $missing = [];
                foreach ($keys as $cle) {
                    if (!array_key_exists($cle, $translations) || $translations[$cle] === $cle)
                        $missing[] = $cle;
                }
                echo basename($file) . " : " . count($missing) . " cle(s) non traduite(s)\n";
                foreach ($missing as $cle)
                    echo "  - " . $cle . "\n";
            }
            break;

        case 'check:nullable':
            // INSTALL-NOTES.md #1 : passerelle CI - voir le commentaire de
            // dv_scan_implicit_nullable_params() ci-dessus. N'existe pas
            // encore en 8.4/8.5+ : src/devupstest/ est gitignore (absent en
            // CI hors generation locale), jamais livre.
            $offenders = dv_scan_implicit_nullable_params([
                ROOT . 'src',
                ROOT . 'dclass',
                ROOT . 'route',
            ]);
            if (!$offenders) {
                echo "Aucun parametre implicitement nullable (PHP 8.4+) trouve.\n";
                break;
            }
            echo count($offenders) . " fichier(s) avec un parametre implicitement nullable (PHP 8.4+) :\n\n";
            foreach ($offenders as $file => $messages) {
                foreach ($messages as $message)
                    echo "  " . $message . "\n";
            }
            exit(1);

        case 'migrate':
            // ETAPE Q.1/Q.2 : rejoue dans l'ordre les fichiers de
            // database/migration/ non encore enregistres dans
            // dvups_migration (MigrationRunner). --dry-run affiche le SQL
            // sans l'executer ; --step attribue un lot distinct a chaque
            // migration (au lieu d'un seul lot pour tout le batch) ;
            // --force saute la confirmation d'une migration destructive
            // (DROP/TRUNCATE/DELETE) - en production (__prod), seul
            // --force passe, jamais la confirmation interactive "oui".
            // --force affiche aussi l'apercu (comme --dry-run) juste avant
            // d'executer pour de vrai, en UNE commande : evite le double
            // appel manuel "migrate --dry-run" puis "migrate" documente en
            // 6.5 pour qui veut aller vite ; sans --force, l'etape par
            // etape (dry-run seul, puis migrate seul) reste possible.
            $dryRun = in_array('--dry-run', $argv, true);
            $force = in_array('--force', $argv, true);
            $step = in_array('--step', $argv, true);

            $confirm = function ($migration) {
                echo "\n[ATTENTION] '" . $migration . "' contient une instruction destructive (DROP/TRUNCATE/DELETE).\n";
                echo "Tapez « oui » pour confirmer son execution (ou relancez avec --force) : ";
                $answer = trim((string)fgets(STDIN));
                return strtolower($answer) === 'oui';
            };

            $result = \dclass\devups\Migration\MigrationRunner::run([
                'dry_run' => $dryRun,
                'force' => $force,
                'step' => $step,
                'confirm' => $confirm,
            ]);

            if ($dryRun) {
                if (!$result['dry_run']) {
                    echo "Aucune migration en attente.\n";
                    break;
                }
                foreach ($result['dry_run'] as $entry) {
                    echo "-- " . $entry['migration'] . ($entry['destructive'] ? " (DESTRUCTIVE)" : "") . " --\n";
                    echo ($entry['sql'] ?? "(migration PHP - SQL non affichable en dry-run)") . "\n\n";
                }
                break;
            }

            // --force : MigrationRunner::run() a rempli 'dry_run' (apercu)
            // au fil de l'execution reelle - on l'affiche ici avant les
            // resultats, pour obtenir en UNE commande le meme
            // enchainement que "migrate --dry-run" puis "migrate".
            if ($force && $result['dry_run']) {
                echo "Apercu (--force) :\n";
                foreach ($result['dry_run'] as $entry) {
                    echo "-- " . $entry['migration'] . ($entry['destructive'] ? " (DESTRUCTIVE)" : "") . " --\n";
                    echo ($entry['sql'] ?? "(migration PHP - SQL non affichable en dry-run)") . "\n\n";
                }
            }

            foreach ($result['ran'] as $file)
                echo "[OK] " . $file . "\n";

            foreach ($result['refused_destructive'] as $file)
                echo "[REFUSE] " . $file . " - migration destructive non confirmee (--force, ou repondez « oui » a l'invite, hors production).\n";

            foreach ($result['failed'] as $entry)
                echo "[ECHEC] " . $entry['migration'] . " - " . $entry['error'] . "\n";

            if (!$result['ran'] && !$result['refused_destructive'] && !$result['failed'])
                echo "Aucune migration en attente.\n";
            else
                echo count($result['ran']) . " migration(s) jouee(s).\n";
            if ($result['failed'] || $result['refused_destructive'])
                exit(1); // le job d'integration continue doit s'arreter en erreur
            break;

        case 'migrate:status':
            $rows = \dclass\devups\Migration\MigrationRunner::status();
            if (!$rows) {
                echo "Aucun fichier de migration trouve dans database/migration/.\n";
                break;
            }
            foreach ($rows as $row) {
                $state = $row['played']
                    ? ("jouee (lot " . $row['batch'] . ", " . $row['executed_at'] . ")")
                    : "en attente";
                echo $row['migration'] . " : " . $state . "\n";
            }
            break;

        case 'api:doc':
            // ETAPE N.1 : meme generateur que documentation/api.php (parsing
            // statique, aucune classe PHP chargee) - ecrit un instantane a
            // la racine du projet.
            require_once __DIR__ . '/OpenApiGenerator.php';
            $spec = dv_build_openapi_spec(ROOT);
            $outFile = ROOT . 'openapi.json';
            file_put_contents($outFile, json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            echo "openapi.json genere (" . count($spec['paths']) . " chemin(s)) : $outFile\n";
            break;

        case 'doc:guide':
            // ETAPE N.2 : meme generateur que documentation/guide.php - ecrit
            // une page HTML statique par module/entite sous documentation/guide/.
            require_once __DIR__ . '/DocGuideGenerator.php';
            $guideData = dv_build_doc_guide(ROOT);
            $guideDir = ROOT . 'documentation/guide';
            if (!is_dir($guideDir))
                mkdir($guideDir, 0777, true);

            $pageCount = 0;
            foreach ($guideData['components'] as $component) {
                foreach ($component['modules'] as $module) {
                    $modDir = $guideDir . '/' . $component['name'] . '/' . $module['name'];
                    if (!is_dir($modDir))
                        mkdir($modDir, 0777, true);

                    foreach ($module['entities'] as $entity) {
                        $page = dv_render_doc_guide_entity_page($guideData, $entity);
                        file_put_contents($modDir . '/' . $entity['key'] . '.html', $page);
                        $pageCount++;
                    }
                }
            }
            echo $pageCount . " page(s) de guide generee(s) sous documentation/guide/\n";
            break;

        default :
            __Generator::help();
            break;
    }
}

echo "\n";



