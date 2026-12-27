<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;

/**
 * Extraction de ModuleOAuth (ex-ModuleUser) : Oauth_client vit desormais
 * sous devupsfront\ModuleOAuth\Entity, pas devupsfront\ModuleUser\Entity.
 * Verifie le CRUD de base sous le nouveau namespace, et que les alias de
 * compatibilite (bare name + ancien FQCN) resolvent bien vers la meme
 * classe - voir TODO.md.
 */
final class OAuthModuleExtractionTest extends DatabaseTestCase
{
    public function testOauthClientCanBeCreatedAndFoundUnderNewNamespace(): void
    {
        $user = new \User();
        $user->username = 'oauth_module_' . uniqid();
        $user->email = $user->username . '@example.test';
        $userId = $user->__insert();

        $oauth = new \devupsfront\ModuleOAuth\Entity\Oauth_client();
        $oauth->client = 'google';
        $oauth->user_ext_id = 'ext-' . uniqid();
        $oauth->user_id = $userId;
        $id = $oauth->__insert();

        $reloaded = \devupsfront\ModuleOAuth\Entity\Oauth_client::find($id);
        $this->assertSame('google', $reloaded->client);
        $this->assertSame($userId, (int)$reloaded->user_id);
    }

    public function testBareAliasResolvesToTheNewNamespace(): void
    {
        $this->assertTrue(class_exists('Oauth_client'));
        $this->assertInstanceOf(\devupsfront\ModuleOAuth\Entity\Oauth_client::class, new \Oauth_client());
    }

    public function testOldFqcnAliasResolvesToTheNewNamespace(): void
    {
        $this->assertTrue(class_exists('devupsfront\\ModuleUser\\Entity\\Oauth_client'));
        $old = new \devupsfront\ModuleUser\Entity\Oauth_client();
        $this->assertInstanceOf(\devupsfront\ModuleOAuth\Entity\Oauth_client::class, $old);
    }
}
