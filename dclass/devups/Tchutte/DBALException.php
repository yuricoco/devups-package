<?php

namespace dclass\devups\Tchutte;

/**
 * Erreur SQL levee par DBAL. Porte la requete et ses parametres pour le
 * diagnostic ; hors production, ils sont aussi repris dans le message. En
 * production le message est neutre, car il est souvent renvoye au client : le
 * detail est dans le journal et dans getPrevious().
 */
class DBALException extends \RuntimeException
{

    public $sql;
    public $param;

    public function __construct(string $message = "", int $code = 0, ?\Throwable $previous = null, ?string $sql = null, array $param = [])
    {
        parent::__construct($message, $code, $previous);
        $this->sql = $sql;
        $this->param = $param;
    }

    public static function fromThrowable(\Throwable $e, ?string $sql = null, array $param = []): self
    {
        $message = $e->getMessage();
        if (defined('__prod') && __prod)
            \Log::error("SQL : $message\nSQL: $sql"); // sans les valeurs : elles peuvent etre personnelles
        return new self(self::describe($message, $sql, $param, defined('__prod') && __prod), (int)$e->getCode(), $e, $sql, $param);
    }

    /** Message de l'exception : complet en developpement, neutre en production. */
    public static function describe(string $message, ?string $sql, array $param, bool $prod): string
    {
        if ($prod)
            return function_exists('t') ? t('database error') : 'database error';
        return $sql ? $message . "\nSQL: " . $sql . ($param ? "\nParams: " . json_encode($param) : '') : $message;
    }

}
