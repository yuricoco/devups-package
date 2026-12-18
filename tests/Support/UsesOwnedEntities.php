<?php

namespace Devups\Tests\Support;

/**
 * Tables et configuration des entites d'essai (OwnedEntities.php), le temps d'une classe de
 * tests : un DDL validerait la transaction du test, et des tables restantes feraient
 * echouer les tests qui comparent la base aux entites.
 */
trait UsesOwnedEntities
{
    private const ENTITIES = ['Testproject', 'Testplace', 'Testtask', 'Testasset'];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (getenv('DEVUPS_TEST_SKIP_DB') === '1')
            return;
        global $em, $global_config;
        (new \Doctrine\ORM\Tools\SchemaTool($em))->createSchema(array_map(fn($name) => $em->getClassMetadata($name), self::ENTITIES));
        foreach (self::ENTITIES as $name)
            $global_config[$name] = ['name' => $name, 'label' => $name, 'namespace_name' => '\\' . $name];
    }

    public static function tearDownAfterClass(): void
    {
        if (getenv('DEVUPS_TEST_SKIP_DB') !== '1') {
            global $global_config;
            foreach (array_reverse(self::ENTITIES) as $name) {
                \Model::pdo()->exec('DROP TABLE IF EXISTS ' . strtolower($name));
                unset($global_config[$name]);
            }
        }
        parent::tearDownAfterClass();
    }
}
