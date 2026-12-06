<?php

/**
 * Centralise la construction du tableau retourne par les actions de
 * controleur (CRUD admin et API front), avant que ce tableau soit
 * JSON-encode par le pipeline de dispatch existant (voir
 * Request::Controller()/Router::manageServe()) - cette classe ne fait
 * jamais d'echo/die elle-meme, sauf json_response() qui reste reserve
 * aux appelants hors pipeline (voir Api::run(), legacy).
 *
 * Forme produite, deja consommee cote JS (dclass/devupsjs/dform.js) :
 *  - success  : bool
 *  - detail   : message generique (toast/alerte), non lie a un champ
 *  - error    : tableau associatif champ => message, affiche inline
 *               dans le formulaire (voir dform.binderror())
 *  - redirect : url vers laquelle naviguer
 *  - reload   : bool, recharge la page courante
 *
 * ETAPE 7.x (v8.0) : voir TODO.md "Response - centralisation des
 * reponses controleur".
 */
class Response
{
    public static $data = ["success" => true];

    /**
     * Remet $data a son etat initial - utile entre deux tests PHPUnit,
     * le tableau statique survivant sinon d'un test a l'autre.
     */
    public static function reset(): void
    {
        self::$data = ["success" => true];
    }

    public static function set($key, $value): void
    {
        self::$data[$key] = $value;
    }

    /**
     * Message generique, non lie a un champ de formulaire (ex. toast).
     */
    public static function message($detail): void
    {
        self::$data["detail"] = $detail;
    }

    /**
     * Erreur de validation liee a un champ precis - toujours un tableau
     * associatif champ => message, jamais une simple chaine (dform.js
     * iterant error avec Object.keys/Object.values).
     */
    public static function error($field, $message): void
    {
        self::$data["success"] = false;
        self::$data["error"][$field] = $message;
    }

    /**
     * Echec generique, sans champ precis. $detail est affiche en toast
     * (cle "detail"), jamais fusionne dans "error".
     */
    public static function fail($detail = null): void
    {
        self::$data["success"] = false;
        if ($detail !== null) {
            self::$data["detail"] = $detail;
        }
    }

    public static function redirect($url): void
    {
        self::$data["redirect"] = $url;
    }

    public static function reload(): void
    {
        self::$data["reload"] = true;
    }

    /**
     * @deprecated legacy - seul appelant restant : Api::run() (classe
     * morte, jamais instanciee en dehors d'elle-meme). Les controleurs
     * CRUD passent par le retour de tableau standard, jamais par ici.
     */
    public static function json_response($options = 0, $depth = 512)
    {
        global $_start;
        $value = self::$data;

        if (is_array($value) && isset($_start)) {
            $_end = microtime(true);
            header("X-Exec-Time: " . ($_end - $_start));
        }
        echo json_encode($value, $options, $depth);
        die;
    }
}
