<?php

// Chantier v8.2, LOT 6 (audit securite HTTP/Auth) : PHPSESSID (le cookie
// qui porte l'authentification admin) ne doit pas dependre des valeurs par
// defaut de php.ini de l'hebergeur - meme politique que Util::setcookie()
// (ETAPE K.3) pour tous les autres cookies applicatifs (ADMIN, "remember
// me"...), mais Util n'est pas encore autoloadable ici (vendor/autoload.php
// n'est charge que par config/dependanceInjection.php, requis plus bas) :
// detection HTTPS reecrite ici a l'identique de Util::isHttps().
session_set_cookie_params([
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
        || ($_SERVER['SERVER_PORT'] ?? null) == 443
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null) === 'https',
]);
session_start();

global $_start;
$_start = microtime(true);

const __cssversion = '1';
const __jsversion = '1';

require __DIR__ . '/config/dependanceInjection.php';
require __DIR__ . '/lang.php';
require 'src/requires.php';
Log::installGlobalHandler();
require 'route/WebService.php';
require 'route/App.php';
//require 'tests/ProductTest.php';

const assets = __env . 'web/assets/';
const webapp = __env . 'web/app/';
const __env_lang = 'front/';


global $viewdir, $dvlangs, $dlangs, $global_config, $pdocache;
$pdocache = [];
$dvlangs = [];
// E.7 : liste des langues actives mise en cache (cache/lang/active.php),
// plutot qu'une requete Dvups_lang::all() a chaque requete - voir
// Dvups_lang::cachedActiveDlangs()/invalidateActiveCache().
$dlangs = Dvups_lang::cachedActiveDlangs();
$viewdir = [web_dir . "views"];
$global_config = require ROOT.'config/dvups_configurations.php';