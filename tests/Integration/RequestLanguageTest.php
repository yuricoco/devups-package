<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/** lang.php appelle local() avant que le routeur ne remplisse Request::$uri_get_param. */
final class RequestLanguageTest extends DatabaseTestCase
{
    private array $params;

    protected function setUp(): void
    {
        parent::setUp();
        $this->params = \Request::$uri_get_param;
        \Request::$uri_get_param = [];
    }

    protected function tearDown(): void
    {
        unset($_GET['lang']);
        \Request::$uri_get_param = $this->params;
        parent::tearDown();
    }

    public function testLanguageOfTheUrlIsReadBeforeRouting(): void
    {
        foreach (['en', 'fr'] as $lang) {
            $_GET['lang'] = $lang;
            $this->assertSame($lang, local());
        }
    }

    public function testUnknownLanguageIsIgnored(): void
    {
        $_GET['lang'] = '../../etc';
        $this->assertNotSame('../../etc', local());
    }
}
