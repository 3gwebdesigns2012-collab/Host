<?php
namespace App\Services\Auth\Social;

/**
 * One social sign-in provider. The administrator enters the fields listed by fields(); the platform sends the
 * browser to authorizeUrl() and the provider answers on the callback route, where identity() exchanges the code
 * for the verified identity.
 *
 * $config is the stored row: ['client_id' => string, 'secrets' => array<string,string>, 'options' => array<string,string>].
 * $flow   is the per-request material: ['state' => string, 'nonce' => string, 'code_verifier' => string].
 */
abstract class SocialProvider
{
    abstract public function key(): string;

    abstract public function label(): string;

    /**
     * The fields the administrator fills in for this provider.
     *
     * @return list<array{key:string,label:string,type:string,secret:bool,hint:string}>
     */
    abstract public function fields(): array;

    /** Where the browser is sent to approve the sign-in. */
    abstract public function authorizeUrl(array $config, array $flow, string $redirectUri): string;

    /**
     * Exchange the callback parameters for the identity. $callback holds the query string and, for a provider that
     * posts back (Apple), the form fields.
     *
     * @throws SocialAuthException when the provider refuses the code or the answer cannot be verified.
     */
    abstract public function identity(array $config, array $callback, array $flow, string $redirectUri): SocialIdentity;

    /** A short, secret-free description of where the keys come from (shown in the administrator console). */
    abstract public function setup(): string;
}
