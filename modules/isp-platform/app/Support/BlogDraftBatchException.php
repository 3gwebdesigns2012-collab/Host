<?php

namespace App\Support;

use RuntimeException;

/** A safe, user-facing reason a generated blog batch could not be completed as requested. */
final class BlogDraftBatchException extends RuntimeException
{
}
