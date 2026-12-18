<?php
namespace App\Services\Routeros;

use RuntimeException;

/** The router could not be connected to or logged into (as opposed to a RouterOS trap on a command). */
final class RouterUnreachableException extends RuntimeException
{
}
