<?php

namespace devupsfront\ModuleOAuth\Service;

/**
 * Decodage du identityToken Apple et liaison/creation du compte - extrait
 * de UserFrontController::appleAuth().
 */
final class AppleOAuthProvider
{
    /**
     * @return array<string, mixed>|null
     */
    public static function decodePayload(string $identityToken): ?array
    {
        $parts = explode('.', $identityToken);
        if (count($parts) !== 3) {
            return null;
        }

        return json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed>|null $appleUserData
     * @return array<string, mixed>
     */
    public static function authenticate(array $payload, ?array $appleUserData = null): array
    {
        $user = OauthLinker::findLinkedUser('apple', $payload['sub']);
        $isNewAccount = false;

        if ($user) {
            $user->last_login = date('Y-m-d');
            if (!$user->email && isset($payload['email'])) {
                $user->email = $payload['email'];
                $user->__update();
            }
        } else {
            $email = $payload['email'] ?? null;
            $existing = $email ? \User::where('this.email', $email)->firstOrNull() : null;

            // Apple n'envoie le nom qu'a la toute premiere connexion.
            $username = 'Apple User';
            if ($appleUserData && isset($appleUserData['name'])) {
                $firstName = $appleUserData['name']['firstName'] ?? '';
                $lastName = $appleUserData['name']['lastName'] ?? '';
                $username = trim("$firstName $lastName");
            }

            if ($existing) {
                $user = $existing;
                if ($username !== 'Apple User') {
                    $user->username = $username;
                }
                $user->is_activated = 1;
                $user->last_login = date('Y-m-d');
                $user->__update();
            } else {
                $user = new \User();
                $user->username = $username;
                $user->email = $email;
                $user->is_activated = 1;
                $user->__insert();
            }

            OauthLinker::link('apple', $payload['sub'], $user);
            $isNewAccount = true;
        }

        return OauthLinker::response($user, $isNewAccount);
    }
}
