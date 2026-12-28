<?php

namespace devupsfront\ModuleOAuth\Service;

/**
 * Verification du idToken Google et liaison/creation du compte - extrait
 * de UserFrontController::googleAuth(). \Google\Client n'est reference
 * qu'a l'interieur des methodes : charger cette classe ne requiert pas
 * google/apiclient, seul verifyIdToken() en a besoin a l'execution.
 */
final class GoogleOAuthProvider
{
    /**
     * @return array<string, mixed>|null
     */
    public static function verifyIdToken(string $idToken): ?array
    {
        $allowedClientIds = [
            GOOGLE_CLIENT_ID,
            GOOGLE_CLIENT_ID_WEB,
            GOOGLE_CLIENT_ID_ANDROID,
            GOOGLE_CLIENT_ID_IOS,
        ];

        $client = new \Google\Client();
        $payload = $client->verifyIdToken($idToken);

        if (!$payload || !in_array($payload['aud'], $allowedClientIds)) {
            return null;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function authenticate(array $payload): array
    {
        $user = OauthLinker::findLinkedUser('google', $payload['sub']);
        $isNewAccount = false;

        if ($user) {
            $user->last_login = date('Y-m-d');
            if (!$user->email) {
                $user->username = $payload['name'];
                $user->email = $payload['email'];
                $user->avatar = $payload['picture'];
                $user->is_activated = 1;
                $user->__update();
            }
        } else {
            $existing = \User::where('this.email', $payload['email'])->firstOrNull();

            if ($existing) {
                $user = $existing;
                $user->username = $payload['name'];
                $user->email = $payload['email'];
                $user->avatar = $payload['picture'];
                $user->is_activated = 1;
                $user->last_login = date('Y-m-d');
                $user->__update();
            } else {
                $user = new \User();
                $user->username = $payload['name'];
                $user->email = $payload['email'];
                $user->avatar = $payload['picture'];
                $user->is_activated = 1;
                $user->__insert();
            }

            OauthLinker::link('google', $payload['sub'], $user);
            $isNewAccount = true;
        }

        return OauthLinker::response($user, $isNewAccount);
    }
}
