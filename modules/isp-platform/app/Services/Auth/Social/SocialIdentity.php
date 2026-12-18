<?php
namespace App\Services\Auth\Social;

/**
 * What a provider tells us about the person who signed in. The subject is the provider's own account id and is the
 * only thing an identity is keyed on: an e-mail address may be missing (Facebook without the e-mail permission),
 * unverified, or change, while the subject never does.
 */
final class SocialIdentity
{
    /** @param array<string,mixed> $profile the provider's own profile answer, kept for the administrator's audit trail. */
    public function __construct(
        public readonly string $provider,
        public readonly string $subject,
        public readonly ?string $email,
        public readonly bool $emailVerified,
        public readonly ?string $name,
        public readonly ?string $avatar,
        public readonly array $profile = [],
    ) {
    }

    /**
     * @param array<string,mixed> $profile
     * @throws SocialAuthException when the provider did not identify the account.
     */
    public static function make(string $provider, mixed $subject, mixed $email, bool $emailVerified, mixed $name, mixed $avatar, array $profile = []): self
    {
        $subject = trim((string)$subject);
        if ($subject === '') { throw new SocialAuthException('The provider did not return an account id.'); }
        $email = strtolower(trim((string)$email));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 190) { $email = null; }
        $name = trim((string)$name);
        $avatar = trim((string)$avatar);
        return new self($provider, mb_substr($subject, 0, 191), $email, $emailVerified && $email !== null, $name === '' ? null : mb_substr($name, 0, 190), $avatar === '' ? null : mb_substr($avatar, 0, 500), $profile);
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return ['provider' => $this->provider, 'subject' => $this->subject, 'email' => $this->email, 'email_verified' => $this->emailVerified, 'name' => $this->name, 'avatar' => $this->avatar];
    }
}
