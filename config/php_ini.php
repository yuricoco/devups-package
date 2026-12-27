<?php

/*
 * En production, ne jamais afficher les erreurs PHP : les chemins du
 * serveur et les avertissements partiraient directement au client (API
 * comme backoffice), quelle que soit la configuration ambiante de
 * display_errors. Journalise a la place.
 *
 * Hors production, ne touche a rien (php.ini ambiant inchange) : certains
 * avertissements existants (voir TODO.md, INSTALL-NOTES.md #1) ne sont pas
 * encore corriges, et les faire apparaitre globalement ici casserait des
 * reponses qui en dependent ailleurs - hors de la portee de ce correctif.
 */

if (__prod) {
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    ini_set('log_errors', 1);
    ini_set('error_log', ROOT . 'database/log/php_errors.log');
}
