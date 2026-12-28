<?php

namespace devupsfront\ModuleOAuth\Service;

use devupsfront\ModuleOAuth\Entity\Oauth_client;

/**
 * Lookup/creation Oauth_client + User commun a tous les fournisseurs OAuth
 * (Google, Apple...) - factorise ce qui etait duplique entre
 * UserFrontController::googleAuth()/appleAuth() avant l'extraction de
 * ModuleOAuth.
 */
final class OauthLinker
{
    public static function findLinkedUser(string $client, string $userExtId): ?\User
    {
        $oauth = Oauth_client::where([
            'client' => $client,
            'user_ext_id' => $userExtId,
        ])->firstOrNull();

        return $oauth ? \User::find($oauth->user_id) : null;
    }

    public static function link(string $client, string $userExtId, \User $user): void
    {
        Oauth_client::create([
            'client' => $client,
            'user_ext_id' => $userExtId,
            'user_id' => $user->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function response(\User $user, bool $isNewAccount): array
    {
        $user = \User::find($user->id);

        return [
            'success' => true,
            'newuser_id' => $user->id,
            'user' => $user,
            'jwt' => \Auth::getJWT($user),
            'detail' => 'ok',
            'isNewAccount' => $isNewAccount,
        ];
    }
}
