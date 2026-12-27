<?php

/**
 * INSTALL-NOTES.md #1 : "Implicitly marking parameter as nullable is
 * deprecated" (PHP 8.4, ex. `function f(Type $x = null)` au lieu de
 * `function f(?Type $x = null)`) ecrivait ces avertissements en tete des
 * reponses d'une installation neuve (voir config/php_ini.php). Le nettoyage
 * des ~32 signatures existantes est un chantier a part (gros volume, voir
 * TODO.md) - dv_scan_implicit_nullable_params() sert seulement a EMPECHER
 * d'en ajouter de nouvelles, via `php -l` (qui compile donc declenche la
 * depreciation) sur chaque fichier des dossiers donnes.
 *
 * Fichier separe (meme raison que InstallAdminPassword.php) : builder.php
 * refait un require non protege de tout le bootstrap a chaque inclusion, ce
 * qui provoque une redeclaration fatale s'il est re-inclus dans un
 * processus qui a deja charge l'application (voir
 * tests/Integration/CheckNullableParamsTest.php).
 */

if (!function_exists('dv_scan_implicit_nullable_params')) {
    /**
     * @param string[] $dirs chemins absolus
     * @return array<string, string[]> fichier => messages de depreciation
     */
    function dv_scan_implicit_nullable_params(array $dirs): array
    {
        $offenders = [];
        foreach ($dirs as $dir) {
            if (!is_dir($dir))
                continue;
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (!preg_match('/\.php$/', $file->getFilename()))
                    continue;

                // -d force display_errors/error_reporting pour ce sous-processus :
                // la depreciation ne doit pas dependre du php.ini ambiant (ex.
                // display_errors=Off sur certains runners CI), seulement du code lui-meme.
                $output = [];
                exec(
                    escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -d error_reporting=E_ALL -l '
                        . escapeshellarg($file->getPathname()) . ' 2>&1',
                    $output
                );
                $messages = array_values(array_filter($output, fn($line) => str_contains($line, 'Implicitly marking parameter')));
                if ($messages)
                    $offenders[$file->getPathname()] = $messages;
            }
        }
        return $offenders;
    }
}
