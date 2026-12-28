<?php

namespace Devups\Tests\Integration;

use Devups\Tests\Support\DatabaseTestCase;
use devupsfront\ModuleOAuth\Service\AppleOAuthProvider;
use devupsfront\ModuleOAuth\Service\GoogleOAuthProvider;

/**
 * ModuleOAuth, etape 2/5 : la logique Google/Apple Sign-In est deplacee de
 * UserFrontController::googleAuth()/appleAuth() vers
 * devupsfront\ModuleOAuth\Service\{Google,Apple}OAuthProvider - verifie le
 * comportement des providers en appelant directement authenticate() avec un
 * payload deja decode, sans passer par le SDK Google (verifyIdToken()
 * exige un vrai idToken et un appel reseau, hors de portee d'un test
 * d'integration).
 */
final class OAuthProviderServiceTest extends DatabaseTestCase
{
    public function testGoogleAuthenticateCreatesANewAccountAndLinksIt(): void
    {
        $sub = 'google-sub-' . uniqid();
        $result = GoogleOAuthProvider::authenticate([
            'sub' => $sub,
            'email' => $sub . '@example.test',
            'name' => 'Google New User',
            'picture' => 'https://example.test/avatar.png',
        ]);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['isNewAccount']);
        $this->assertSame('Google New User', $result['user']->username);
        $this->assertSame(
            1,
            $this->countRows('oauth_client', 'client = ? and user_ext_id = ?', ['google', $sub])
        );
    }

    public function testGoogleAuthenticateReusesTheLinkedAccountOnReturn(): void
    {
        $sub = 'google-sub-' . uniqid();
        $first = GoogleOAuthProvider::authenticate([
            'sub' => $sub,
            'email' => $sub . '@example.test',
            'name' => 'Google Returning User',
            'picture' => 'https://example.test/avatar.png',
        ]);

        $second = GoogleOAuthProvider::authenticate([
            'sub' => $sub,
            'email' => $sub . '@example.test',
            'name' => 'Google Returning User',
            'picture' => 'https://example.test/avatar.png',
        ]);

        $this->assertFalse($second['isNewAccount']);
        $this->assertSame($first['user']->id, $second['user']->id);
        $this->assertSame(
            1,
            $this->countRows('oauth_client', 'client = ? and user_ext_id = ?', ['google', $sub])
        );
    }

    public function testGoogleAuthenticateLinksAnExistingAccountFoundByEmail(): void
    {
        $email = 'google_existing_' . uniqid() . '@example.test';
        $userId = \User::create(['username' => 'already here', 'email' => $email]);

        $result = GoogleOAuthProvider::authenticate([
            'sub' => 'google-sub-' . uniqid(),
            'email' => $email,
            'name' => 'Google Merged Name',
            'picture' => 'https://example.test/avatar.png',
        ]);

        $this->assertTrue($result['isNewAccount']);
        $this->assertSame($userId, $result['user']->id);
        $this->assertSame('Google Merged Name', $result['user']->username);
    }

    public function testAppleDecodePayloadRejectsATokenWithoutThreeParts(): void
    {
        $this->assertNull(AppleOAuthProvider::decodePayload('not-a-jwt'));
    }

    public function testAppleDecodePayloadDecodesTheMiddleSegment(): void
    {
        $payload = ['sub' => 'apple-sub-123', 'email' => 'a@example.test'];
        $segment = strtr(base64_encode(json_encode($payload)), '+/', '-_');
        $token = 'header.' . $segment . '.signature';

        $this->assertSame($payload, AppleOAuthProvider::decodePayload($token));
    }

    public function testAppleAuthenticateCreatesANewAccountWithNameFromFirstLogin(): void
    {
        $sub = 'apple-sub-' . uniqid();
        $result = AppleOAuthProvider::authenticate(
            ['sub' => $sub, 'email' => $sub . '@example.test'],
            ['name' => ['firstName' => 'Ada', 'lastName' => 'Lovelace']]
        );

        $this->assertTrue($result['isNewAccount']);
        $this->assertSame('Ada Lovelace', $result['user']->username);
        $this->assertSame(
            1,
            $this->countRows('oauth_client', 'client = ? and user_ext_id = ?', ['apple', $sub])
        );
    }

    public function testAppleAuthenticateDefaultsToApplePlaceholderNameWithoutFirstLoginData(): void
    {
        $sub = 'apple-sub-' . uniqid();
        $result = AppleOAuthProvider::authenticate(['sub' => $sub, 'email' => $sub . '@example.test']);

        $this->assertSame('Apple User', $result['user']->username);
    }

    public function testAppleAuthenticateReusesTheLinkedAccountOnReturn(): void
    {
        $sub = 'apple-sub-' . uniqid();
        $first = AppleOAuthProvider::authenticate(
            ['sub' => $sub, 'email' => $sub . '@example.test'],
            ['name' => ['firstName' => 'Ada', 'lastName' => 'Lovelace']]
        );

        $second = AppleOAuthProvider::authenticate(['sub' => $sub, 'email' => $sub . '@example.test']);

        $this->assertFalse($second['isNewAccount']);
        $this->assertSame($first['user']->id, $second['user']->id);
        // Le nom n'est renvoye par Apple qu'a la premiere connexion : un
        // retour sans profil ne doit pas ecraser le nom deja enregistre.
        $this->assertSame('Ada Lovelace', $second['user']->username);
    }

    public function testAppleAuthenticateLinksAnExistingAccountFoundByEmail(): void
    {
        $email = 'apple_existing_' . uniqid() . '@example.test';
        $userId = \User::create(['username' => 'already here', 'email' => $email]);

        $result = AppleOAuthProvider::authenticate(['sub' => 'apple-sub-' . uniqid(), 'email' => $email]);

        $this->assertTrue($result['isNewAccount']);
        $this->assertSame($userId, $result['user']->id);
    }
}
