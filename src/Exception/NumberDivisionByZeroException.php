<?php

declare(strict_types=1);

namespace Componenta\Number\Exception;

final class NumberDivisionByZeroException extends \DivisionByZeroError implements NumberExceptionInterface {}
