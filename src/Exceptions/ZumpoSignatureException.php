<?php

declare(strict_types=1);

namespace Zumpo\Exceptions;

/**
 * Thrown when webhook signature verification or payload parsing fails.
 *
 * Callers must reject the incoming webhook request whenever this exception is raised.
 */
final class ZumpoSignatureException extends ZumpoException
{
}
