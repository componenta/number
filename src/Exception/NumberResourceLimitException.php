<?php

declare(strict_types=1);

namespace Componenta\Number\Exception;

/** An explicit caller-configurable work limit was exceeded. */
final class NumberResourceLimitException extends \RuntimeException implements NumberExceptionInterface {}
