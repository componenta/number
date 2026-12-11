<?php

declare(strict_types=1);

namespace Componenta\Number;

/**
 * Result representation for finite native arithmetic.
 *
 * Checked preserves Number's strict integer arithmetic and float operations.
 * Omission or null at an arithmetic entry point has the same semantics as Checked.
 * PreferInteger keeps exact native integer arithmetic where mixed operands can
 * be represented as integers, but allows a finite binary64 result on integer
 * overflow. Two floating operands retain floating representation.
 */
enum NativeResultMode
{
    case Checked;
    case PreferInteger;
}
