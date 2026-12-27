<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * dv_install_admin_sql() (dclass/generator/InstallAdminPassword.php,
 * INSTALL-NOTES.md #6) : le compte admin seede a l'installation
 * (`php devups install`) avait un mot de passe fixe (dv_admin/admin, meme
 * hash sur toute installation). Remplace par un mot de passe aleatoire a
 * chaque appel, affiche une seule fois.
 */
final class InstallAdminPasswordTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../../dclass/generator/InstallAdminPassword.php';
    }

    public function testTwoInstallsGenerateDifferentPasswords(): void
    {
        $sql = file_get_contents(__DIR__ . '/../../dclass/generator/config_data.sql');

        $first = dv_install_admin_sql($sql);
        $second = dv_install_admin_sql($sql);

        $this->assertNotSame($first['password'], $second['password']);
        $this->assertStringNotContainsString('d033e22ae348aeb5660fc2140aec35850c4da997', $first['sql']);
    }

    public function testTheDisplayedPasswordActuallyLogsIn(): void
    {
        $sql = file_get_contents(__DIR__ . '/../../dclass/generator/config_data.sql');
        $result = dv_install_admin_sql($sql);

        // meme requete que config_data.sql : TRUNCATE puis INSERT de dvups_admin,
        // avec le hash fraichement genere a la place du hash fixe.
        $pdo = \Model::pdo();
        $pdo->exec('DELETE FROM `dvups_admin` WHERE `login` = \'dv_admin\'');
        $pdo->exec($this->extractAdminInsert($result['sql']));

        $admin = \Dvups_admin::where('this.login', 'dv_admin')->firstOrNull();
        $this->assertNotNull($admin);
        $this->assertTrue($admin->verifyPassword($result['password']));
        $this->assertFalse($admin->verifyPassword('admin'), "l'ancien mot de passe fixe ne doit plus fonctionner");
    }

    private function extractAdminInsert(string $sql): string
    {
        preg_match('/INSERT INTO `dvups_admin`.*?;/s', $sql, $m);
        $this->assertNotEmpty($m, 'INSERT dvups_admin introuvable dans config_data.sql');
        return $m[0];
    }
}
