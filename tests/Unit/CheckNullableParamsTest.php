<?php

namespace Devups\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * dv_scan_implicit_nullable_params() (dclass/generator/CheckNullableParams.php,
 * INSTALL-NOTES.md #1) : detecte les signatures PHP 8.4+ "implicitement
 * nullable" (ex. `function f(Type $x = null)`) via `php -l` sur chaque
 * fichier d'un dossier - passerelle CI pour ne pas en ajouter de nouvelles.
 */
final class CheckNullableParamsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../../dclass/generator/CheckNullableParams.php';
        $this->dir = sys_get_temp_dir() . '/dv_nullable_check_' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*.php') ?: [] as $file)
            unlink($file);
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function testFlagsAFileWithAnImplicitlyNullableParameter(): void
    {
        // la depreciation elle-meme n'existe qu'a partir de PHP 8.4 ; sous
        // 8.3, `php -l` (lance avec PHP_BINARY, l'interpreteur courant) ne
        // peut rien detecter quel que soit le code teste.
        if (PHP_VERSION_ID < 80400)
            $this->markTestSkipped('Depreciation "implicitly nullable" introduite en PHP 8.4');

        file_put_contents($this->dir . '/Bad.php', "<?php\nclass Bad {\n    public function f(\\DateTime \$x = null) {}\n}\n");

        $offenders = dv_scan_implicit_nullable_params([$this->dir]);
        $byBasename = array_combine(array_map('basename', array_keys($offenders)), $offenders);

        $this->assertArrayHasKey('Bad.php', $byBasename);
        $this->assertStringContainsString('Implicitly marking parameter', $byBasename['Bad.php'][0]);
    }

    public function testDoesNotFlagAnExplicitNullableParameter(): void
    {
        file_put_contents($this->dir . '/Good.php', "<?php\nclass Good {\n    public function f(?\\DateTime \$x = null) {}\n}\n");

        $offenders = dv_scan_implicit_nullable_params([$this->dir]);
        $byBasename = array_combine(array_map('basename', array_keys($offenders)), $offenders);

        $this->assertArrayNotHasKey('Good.php', $byBasename);
    }

    public function testMissingDirectoryIsSkippedSilently(): void
    {
        $offenders = dv_scan_implicit_nullable_params([$this->dir . '/does-not-exist']);

        $this->assertSame([], $offenders);
    }
}
