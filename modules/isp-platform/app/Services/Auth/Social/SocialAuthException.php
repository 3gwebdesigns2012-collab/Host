<?php
namespace App\Services\Auth\Social;

use RuntimeException;

/**
 * A social sign-in could not be completed. The message is written for the operator's log; the browser is always
 * sent a short, generic reason (SocialLoginService::loginUrl) so nothing about accounts or keys leaks to a visitor.
 */
final class SocialAuthException extends RuntimeException
{
}
