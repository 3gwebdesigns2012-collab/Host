# Social sign-in (Google, Facebook, Apple)

Resellers can sign in to the console with a Google, Facebook or Apple account instead of typing a password. The
platform administrator decides which providers exist and enters their keys; nothing is offered on `/login` until a
provider is switched on **and** fully configured.

## Where the keys are entered

Platform console → **Settings → Social login** (section `social-login`). One card per provider:

| Field | Google | Facebook | Apple |
|---|---|---|---|
| Client ID | OAuth client ID (`…apps.googleusercontent.com`) | App ID | Services ID (`com.example.web`) |
| Secret | OAuth client secret | App secret | Private key (`.p8` file contents) |
| Extra | – | – | Team ID, Key ID |

* **Callback URL** – shown on the card; it is always `https://<platform hostname>/api/auth/social/<provider>/callback`.
  Register exactly that URL with the provider (Google: *Authorized redirect URIs*; Facebook: *Valid OAuth Redirect
  URIs*; Apple: *Return URLs* of the Services ID, with the platform hostname also under *Domains*).
* Secrets are **write-only**: they are stored encrypted, never sent back to the browser, and an empty secret field
  keeps the stored one. *Clear stored secret* removes it. Every change is written to the activity log without the
  values.
* *Allow new accounts* – when on, a first sign-in with an e-mail address nobody has yet creates a reseller account
  with a trial workspace. When off, only existing accounts can use the provider.

### Where each provider's keys come from

* **Google** – Google Cloud console → *APIs & Services → Credentials → Create credentials → OAuth client ID → Web
  application*. Add the callback URL, then copy the client ID and secret.
* **Facebook** – Meta for Developers → *My Apps → Create App → "Authenticate and request data from users with
  Facebook Login" → Facebook Login → Settings*. Add the callback URL, switch the app to **Live**, and add the
  `email` permission. The platform pins Graph API `v25.0` (supported until July 2028).
* **Apple** – Apple Developer account → *Certificates, Identifiers & Profiles → Identifiers* → create a **Services
  ID** with *Sign in with Apple*, add the platform hostname under *Domains* and the callback URL as a *Return URL*.
  Then *Keys* → create a key with *Sign in with Apple* → download the `.p8` file (it can be downloaded once only)
  and note its Key ID and the Team ID (*Membership*).

## What happens at sign-in

1. `/login` shows one button per available provider. The browser is sent to the provider with a single-use `state`,
   a PKCE challenge and (Google, Apple) a nonce.
2. The provider sends the browser back to the callback. Google and Facebook redirect (GET); Apple posts the code
   (POST, `response_mode=form_post`). The platform exchanges the code server-side and verifies the answer — for
   Apple the `id_token` signature is checked against Apple's public keys, plus issuer, audience, expiry and nonce.
3. The callback never puts a token in a URL: it redirects to `/auth/social/finish?ticket=…`, and that page exchanges
   the single-use ticket for a session over `POST /api/auth/social/finish`.

Account rules:

* An identity is keyed on the provider's own account id.
* A provider e-mail that matches an existing account connects that account **only if the provider verified it**.
  Facebook never states that, so a Facebook sign-in can never take over an existing account by e-mail alone; the
  person is told to sign in with their password and connect the provider on their security page.
* A provider that returns no e-mail address cannot sign in.
* Platform administrators are never reached through a provider (they use `/admin/login`).
* Two-factor is never skipped: an account with an authenticator gets a challenge, exactly as with a password.

A signed-in reseller connects or disconnects providers on **Security settings → Connected accounts**. Connecting is
only possible from that page, while signed in.

Reseller custom domains do not show the social buttons: the callback URL belongs to the platform hostname, so the
sign-in would end on the platform domain.
