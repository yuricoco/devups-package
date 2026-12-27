<?php

/**
 * INSTALL-NOTES.md #6 : le compte admin seede a l'installation
 * (`php devups install`) avait un mot de passe fixe (dv_admin/admin, meme
 * hash sha1("admin") sur toute installation). dv_install_admin_sql()
 * remplace ce hash par un mot de passe aleatoire fraichement genere dans le
 * SQL de seed, affiche une seule fois a l'installation.
 *
 * Dvups_admin::verifyPassword() accepte encore l'ancien format sha1() et le
 * migre vers password_hash() au premier login (voir
 * src/devups/ModuleAdmin/Entity/Dvups_admin.php) : ecrire directement un
 * hash password_hash() ici ne casse donc rien.
 *
 * Fichier separe (plutot qu'une fonction de plus dans builder.php) pour
 * pouvoir etre teste seul : builder.php refait un require non protege de
 * tout le bootstrap (config/dependanceInjection.php...) a chaque inclusion,
 * ce qui provoque une redeclaration fatale s'il est re-inclus dans un
 * processus qui a deja charge l'application (voir
 * tests/Integration/InstallAdminPasswordTest.php).
 */

if (!function_exists('dv_install_admin_sql')) {
    /**
     * @return array{sql: string, password: string}
     */
    function dv_install_admin_sql(string $sql): array
    {
        $password = bin2hex(random_bytes(12));
        $hash = password_hash($password, PASSWORD_DEFAULT);

        return [
            'sql' => str_replace("'d033e22ae348aeb5660fc2140aec35850c4da997'", "'" . $hash . "'", $sql),
            'password' => $password,
        ];
    }
}
