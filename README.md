# Componenta Number

Strict numeric parsing, exact decimal comparison, checked integer arithmetic and precision-oriented binary64 arithmetic for PHP 8.4+ (PHP 8 series). No runtime dependencies, BCMath or GMP.

This is a native numeric library, not an arbitrary-precision arithmetic or money library.

## Installation

```sh
composer require componenta/number
```

## Usage

```php
use Componenta\Number\Divisor;
use Componenta\Number\Number;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericAggregate;
use Componenta\Number\NumericComparator;
use Componenta\Number\NumericRange;
use Componenta\Number\NumericSequence;

NumberParser::parseInt('1.2500e2'); // 125
NumberParser::tryParseInt('1.25'); // null
NumericComparator::compareDecimal('9007199254740993', '9007199254740992'); // 1
(new Divisor('0.125'))->matches('0.375'); // true
Number::from('12')->add(2)->multiply(3)->value; // 42
NumericAggregate::sum([1e16, 1, -1e16]); // 1.0
NumericAggregate::average([PHP_FLOAT_MAX, PHP_FLOAT_MAX]); // PHP_FLOAT_MAX
(new NumericRange('0.1', '0.3'))->contains('0.2'); // true
iterator_to_array(NumericSequence::integers(1, 5, 2)); // [1, 3, 5]
```

## Numeric semantics

| Representation | Semantics |
|---|---|
| Native `int` | Exact signed integer within the platform's range. Checked arithmetic throws on overflow. |
| Native `float` | Finite binary64 value. Arithmetic uses represented operands, with ordinary binary64 rounding and possible underflow. |
| Decimal string | Exact decimal value for comparison, integrality, parity and divisibility. Conversion to a native type can lose precision or fail. |

Decimal operations interpret a float by its shortest round-trip decimal representation. Native comparison and arithmetic instead use the actual represented binary value. For example, on 64-bit PHP, the float written as `1000000000000000100.0` is exactly the integer `1000000000000000128` but its shortest decimal compares equal to `'1000000000000000100'`.

Use native comparison for arithmetic and decimal comparison for decimal validation. Explicit conversion to float can discard integer bits. Enable strict types in calling code; PHP's call-site scalar coercion rules still apply to typed parameters.

## Public API

All classes below are in `Componenta\Number`.

### NumericEncoding

`NumericEncoding::encode()` preserves integers and strings as supplied. It stores a float as a single `float` field containing 16 hexadecimal digits in big-endian order. `NumericEncoding::decode()` reverses this representation independently of `serialize_precision` and throws `InvalidNumberException` for malformed records, including untagged floats. Callers must still validate their domain, including numeric syntax, finiteness and any range restrictions.

### NumberParser

| Method | Contract |
|---|---|
| `parse(mixed $value): int\|float` | Integer lexemes produce integers; decimal/exponent lexemes produce floats. Integer overflow never promotes to float. |
| `parseInt(mixed $value): int` | Integral native values or exact integral decimals within the native range. |
| `parseFloat(mixed $value, bool $allowUnderflow = false): float` | Rejects infinity. Nonzero decimals rounding to zero require explicit permission. |
| `tryParse(mixed $value): int\|float\|null` | Returns null for a library-defined parse failure. |
| `tryParseInt(mixed $value): ?int` | Non-throwing variant of `parseInt`. |
| `tryParseFloat(mixed $value): ?float` | Non-throwing variant of `parseFloat`. |

Accepts ASCII decimal digits, optional sign, decimal point, scientific notation and surrounding ASCII numeric whitespace. Leading zeros are decimal. Rejects booleans, null, arrays, objects, partial parses, grouping separators, radix prefixes, NaN and infinity. Long compensated decimal exponents are normalized without losing the side of a binary64 rounding midpoint.

### NumericComparator

| Method | Contract |
|---|---|
| `compareDecimal(int\|float\|string $left, int\|float\|string $right): int` | Exact decimal order (-1, 0, 1), including very large decimal exponents. |
| `tryCompareDecimal(mixed $left, mixed $right): ?int` | Null for invalid operands. |
| `compareNative(int\|float $left, int\|float $right): int` | Exact represented native order without lossy integer-to-float conversion. |
| `tryCompareNative(mixed $left, mixed $right): ?int` | Null for invalid operands, including strings. |
| `isNumeric(mixed $value): bool` | Valid finite decimal or native number, irrespective of native representability. |
| `isIntegral(mixed $value): bool` | Mathematical integrality; actual floats use their represented value. |
| `isEven(mixed $value): bool`, `isOdd(mixed $value): bool` | Integral parity; false for invalid or fractional inputs. |
| `isMultipleOf(mixed $value, int\|float\|string $divisor, ?int $maxInputLength = Divisor::DEFAULT_MAX_INPUT_LENGTH): bool` | Exact decimal divisibility; uses the same policy as Divisor. |

### DecimalThreshold

Construct with a finite int, float or decimal string to prepare a reference once. Call `compare($candidate)` for repeated comparisons. The result is -1 below the reference, 0 at the reference, 1 above the reference or null for an invalid candidate. The constructor throws `InvalidNumberException` for an invalid reference.

### Divisor

A reusable prepared nonzero decimal divisor.

| Method | Contract |
|---|---|
| `__construct(int\|float\|string $divisor, ?int $maxInputLength = Divisor::DEFAULT_MAX_INPUT_LENGTH)` | Rejects an invalid or zero divisor and a nonpositive limit. |
| `matches(mixed $value): bool` | Exact decimal divisibility; false for invalid candidates. |
| `matchesApproximately(mixed $value, bool $useRoundedQuotient = false): bool` | Exact match first; otherwise bounded tolerance for finite native float candidates only. The optional flag selects native rounded-quotient matching. |

The default limit is 4096 bytes per original string operand (including whitespace and exponent), enforced before normalization. Exceeding it throws `NumberResourceLimitException` in either matching method. Pass a positive custom limit or explicitly use null for trusted unlimited input. Native numbers do not consume the string budget. Long decimal factorization and division can require quadratic work.

Approximate matching additionally requires that the configured divisor survive conversion to float with the same shortest decimal value. For the absolute exact quotient `q` of the represented operands, it requires `0 < q <= 2^53` and a positive integer `n` satisfying:

```text
abs(q - n) <= min(1e-9, 8 * PHP_FLOAT_EPSILON * max(1, q))
```

The constants are their represented binary64 values. Under the default strict policy, rounded division alone cannot establish acceptance. Integer and string candidates are never relaxed.

The default is the strict represented-quotient policy. Pass `useRoundedQuotient: true` to retain native PHP scalar conversion, `round()` of the native quotient, and acceptance when multiplying that rounded integer by the converted divisor reproduces the candidate exactly. Otherwise this opt-in policy compares the rounded quotient's distance from that integer with the same bounded tolerance. Both policies reject a zero candidate integer and enforce the `2^53` bound on their quotient checks; neither relaxes exact string or integer operands or permits a lossy decimal conversion of the divisor. The rounded mode is for compatibility with native floating-point predicates: a fractional exact quotient may round to an integer, particularly near the binary64 integer-resolution limit. Do not select this mode when strict divisibility is required.

### IntegerMath

Operands are native integers. Results are integers unless an operation supports explicit promotion.

| Operations | Contract |
|---|---|
| `add`, `subtract`, `multiply` | Exact integer result or overflow exception by default; explicit `NativeResultMode::PreferInteger` permits a finite float. |
| `checkedPower` | Exact integer result or overflow exception; exponent must be nonnegative. |
| `saturatingAdd`, `saturatingSubtract`, `saturatingMultiply` | Clamp overflow to the appropriate native limit. |
| `negate`, `abs` | Throw when the result is not representable. |
| `divide`, `floorDiv`, `ceilDiv` | Quotient toward zero, negative infinity or positive infinity. Only `divide` accepts `NativeResultMode::PreferInteger` to promote an overflowing quotient. |
| `remainder`, `modulo` | Dividend-signed remainder or nonnegative Euclidean residue. |
| `gcd`, `lcm` | Nonnegative checked greatest common divisor or least common multiple. |
| `factorial`, `fibonacci` | Nonnegative input and checked result. |
| `round(int $value, int $precision = 0, RoundingMode $mode = RoundingMode::HalfAwayFromZero, ?NativeResultMode $resultMode = null): int\|float` | Exact decimal rounding with all eight PHP rounding modes. Only `PreferInteger` permits a finite float when the rounded integer exceeds the native range. |

Division by zero throws a library exception. Dividing PHP_INT_MIN by -1 overflows; remainder and modulo by -1 are valid even at PHP_INT_MIN.

### FloatMath

Operations take finite floats unless specified otherwise. Non-finite results and invalid mathematical domains throw library exceptions; underflow and binary64 rounding are permitted.

| Operations | Contract |
|---|---|
| `add`, `subtract`, `multiply`, `divide`, `remainder`, `sqrt` | Native binary64 operations with input/domain/result validation. |
| `cbrt` | Real cube root, correctly rounded to nearest-even, preserving signed zero. |
| `power(float $base, int\|float $exponent): float` | Preserves native integer exponent bits and parity; real domain only. See precision limit below. |
| `round(float $value, int $precision = 0, RoundingMode $mode = RoundingMode::HalfAwayFromZero): float` | Rounds the shortest decimal representation using all eight PHP rounding modes, then converts to binary64. |
| `lerp`, `map` | Exact represented affine expression rounded once. Interpolation position is in [0, 1]; mapping requires an increasing nondegenerate source interval and a value inside it. |
| `distance2D`, `distance3D` | Square root of exact squared coordinate differences, rounded once. All coordinates validated before computation. |
| `isApproximatelyEqual` | Exact represented difference compared with the larger of absolute tolerance and relative tolerance times maximum operand magnitude. Defaults: absolute 0.0, relative 1e-12; relative in [0, 1]. |
| `requireFinite`, `finiteResult` | Validate operands or results. |

**Power precision.** Directed bounds certify nearest-even rounding when both endpoints round to the same binary64 value. Precision is capped at 1024 bits; a result may be approximate if the interval still straddles a rounding boundary. This is not a universal correct-rounding guarantee for power.

Decimal rounding can differ from PHP's native `round()`, particularly near decimal boundaries. Affine endpoints, constant values and identity mappings preserve their selected representations. For opposite signed-zero targets in a constant map, the nearest source endpoint determines the sign (left on an exact tie). Exact interior cancellation and exact zero distance return positive zero; a negative nonzero affine result rounding to zero retains its sign.

### Number

Immutable native numeric value object with a public readonly `int|float $value`. Construct from a native number, or use `Number::from(mixed $value): self` for strict parsing. Passing an existing Number to `from` returns the same instance.

| Operations | Methods |
|---|---|
| Arithmetic | `add`, `subtract`, `multiply`, `divide`, `integerDivide`, `remainder`, `modulo`, `power`, `negate`, `abs`, `sqrt`, `cbrt` |
| Rounding | `round`, `floor`, `ceil`, `trunc` |
| Comparison | `compareTo`, `equals` |
| Predicates | `isInteger`, `isFloat`, `isIntegral`, `isEven`, `isOdd`, `isZero`, `isPositive`, `isNegative`, `sign` |
| Conversion | `toInt`, `toFloat`, `__toString`, `jsonSerialize` |

Binary operations accept native scalars or Number objects, not strings. Arithmetic returns immutable values. Integer-only checked operations retain their type; ordinary division returns float. Mixed addition, subtraction, multiplication, division and remainder round the original represented operands once rather than narrowing a large integer first. A rounded mixed remainder may equal the magnitude of its divisor. Square and cube roots preserve the original native operand; power is subject to the FloatMath precision limit.

Comparison uses native ordering. String conversion round-trips the native type and value (including signed zero) through NumberParser independently of PHP precision settings. JSON serialization returns the native scalar, so the caller's encoder settings still apply.

### NumericAggregate

Single-pass arithmetic over any iterable of finite native integers and floats. Keys are ignored. Numeric strings, Number objects and other nonnative values are rejected.

| Method | Contract |
|---|---|
| `sum(iterable $values, ?NativeResultMode $mode = null): int\|float` | Exact sum, rounded once for float output. Empty input returns integer 0. |
| `average(iterable $values, ?NativeResultMode $mode = null): int\|float` | Exact sum divided by exact count before rounding. The default result is a float. |
| `product(iterable $values, int $maxCoefficientBits = NumericAggregate::DEFAULT_MAX_PRODUCT_BITS): int\|float` | Exact product, rounded once for float output; empty input returns integer 1. |
| `min(iterable $values): int\|float`, `max(iterable $values): int\|float` | Exact native ordering; first tied operand retains its type and zero sign. |

By default, sum and product return an integer for integer-only input and a float if any float occurs. Overflow is checked at the final result. With `NativeResultMode::PreferInteger`, sum and average first convert exactly representable integral floats to native integers. For example, `NumericAggregate::sum([1.0, 2], NativeResultMode::PreferInteger)` returns the integer `3`. A sum outside the integer range may return a finite float in this mode.

Exact zero sums and averages return positive zero. Negative nonzero underflow retains the negative sign. Product follows the XOR of all operand signs, including negative zero. Empty averages and extrema throw `NumberDomainException`.

The default product coefficient budget is 65,536 bits (minimum native integer width). A multiplication may transiently retain one additional native significand. Budget exhaustion for a nonzero mixed product raises `NumberResourceLimitException`; integer-only exhaustion implies overflow. All remaining inputs are still validated, and a later zero determines the product. Product and average reject counts above PHP_INT_MAX. Source exceptions propagate; the iterable is not materialized.

### Ranges and sequences

- `NumericRange::__construct(int|float|string $minimum, int|float|string $maximum, bool $includeMinimum = true, bool $includeMaximum = true)` creates an ordered, nonempty decimal interval. `contains(mixed $value): bool` uses decimal order; `clamp(int|float|string $value): int|float|string` requires a closed range and retains the chosen representation.
- `NumericSequence::integers(int $start, int $end, int $step = 1): self` and `NumericSequence::floats(float $start, float $end, float $step = 1.0): self` create repeatable lazy progressions. A nonzero step must point toward the end. Integer overflow stops iteration; a nonadvancing float step raises a domain exception.

Float sequence terms round the exact represented value of `start + i * step` independently; no accumulation of output rounding error or artificial endpoint. The rounded terms must lie in the closed interval. For example, `floats(0, 1, 0.1)` reaches 1.0; `floats(1, 0, -0.1)` does not reach zero. Use integer steps for exact decimal grids.

### BaseConverter and Percentage

| Method | Contract |
|---|---|
| `BaseConverter::parse(string $value, int $radix): int` | Exact signed integer parse in radix 2–36 with overflow detection. |
| `BaseConverter::format(int $value, int $radix): string` | Exact signed integer formatting. |
| `BaseConverter::convert(string $value, int $fromRadix, int $toRadix): string` | Checked conversion through native integer range. |
| `Percentage::of(float $value, float $percentage): float` | Exact represented product divided by 100, rounded once. |
| `Percentage::ratio(float $part, float $total): float` | Exact represented ratio times 100, rounded once; total must be nonzero. |
| `Percentage::floorOf(int $count, float $percentage): int` | Exact floor of count times the shortest decimal percentage divided by 100; count >= 0 and percentage in [0, 100]. |

BaseConverter interprets the entire digit alphabet of the specified radix. It does not interpret whitespace or prefixes; `0xFF` is invalid in base 16 but valid in base 36.

## Exceptions and resource limits

All library-defined failures implement `Componenta\Number\Exception\NumberExceptionInterface` and extend PHP Exception.

| Exception | Meaning |
|---|---|
| `InvalidNumberException` | Invalid operand or configuration. |
| `NumberOverflowException` | Nonrepresentable result or strict-parser nonzero underflow. |
| `NumberDomainException` | Invalid mathematical domain. |
| `NumberDivisionByZeroException` | Division by zero; a DomainException, not PHP's DivisionByZeroError. |
| `NumberResourceLimitException` | Configured work budget or item count exceeded. |

The `tryParse*` and `tryCompare*` methods return null on their documented invalid inputs. Mixed-input predicates return false for invalid values, subject to the explicit divisibility budget. Lazy iteration may throw during traversal.

PHP object serialization of Number, Divisor, DecimalThreshold, NumericRange and NumericSequence preserves binary64 bits and native types. Restoration revalidates the original operands and rebuilds any cached state. A floating-point field must carry its binary64 encoding. Divisor requires the limit field, including an explicit null for unlimited input. The serialized layout is internal. Do not deserialize untrusted PHP objects.

`Internal` is not public API. Input bounds are not wall-clock timeouts; impose application-level limits for untrusted strings, long sequences and iterables.

## Development

```sh
composer install
composer test
composer analyse
composer style
composer coverage
composer mutate
```

See the [development guide](https://github.com/componenta/number/blob/main/docs/DEVELOPMENT.md) for independent numerical oracles, benchmarks and mutation testing, and the [audit notes](https://github.com/componenta/number/blob/main/docs/AUDIT.md) for revision-specific results. See [NOTICE](NOTICE.md) for provenance and [SECURITY](SECURITY.md) for reporting security issues.

## Shared native arithmetic for dimensional values

`NativeMath` owns the scalar dispatch used by `Number` and adapters such as Byte. Omitting the result mode (or passing `null`) is equivalent to explicitly passing `NativeResultMode::Checked`: checked native integer arithmetic and binary64 ordinary division. `NativeResultMode::PreferInteger` keeps a native integer for mixed integral operands when both fit, preserves an exact native integer quotient, and converts an overflowing integer result directly from its exact represented operands to finite binary64. Two floating operands retain their floating type. Nonfinite inputs and results are rejected; remainder uses the dividend's sign.

`NativeMath::multiplyDivide()` evaluates the represented product divided by a nonzero divisor without overflowing or prematurely rounding the intermediate product. Integer-preferred mode retains an exact native integral result for native integral operands. `NativeMath::round()` uses the existing exact decimal rounding implementation in both modes.

`NumericAggregate::sum()` and `average()` accept the same optional result mode. Checked mode keeps the existing contracts. Integer-preferred mode normalizes exactly representable integral floats to integers, retains exact native integral results when possible, and rounds other finite results once from the shared exact accumulator. It does not approximate a large integer mean by first rounding the sum.

These contracts are developed on `refactor/unify-byte-number` from the exact Filter/Number candidate. They are not yet a published API.

The integer operations `IntegerMath::add()`, `subtract()` and `multiply()` now own the overflow policy directly. The old checked-only method names are removed, not aliases. NativeMath delegates integer operands, integral division and integer rounding to IntegerMath; expected promotion and intermediate product overflow do not throw and catch exceptions. The nullable integer parser and throwing integer parser use a single exact conversion path; a rejected nullable conversion does not construct an exception. NativeMath keeps the original mixed/floating kernels and explicit result mode. No new dependencies are introduced.

The strict default uses the native null default parameter rather than resolving an enum case at every call. This is not a third result mode: only explicit PreferInteger allows promotion; null and Checked retain identical value, type and failure semantics. The implementation retains one public operation and one overflow dispatcher. No compatibility alias is added.

Addition and subtraction prove the exact native result range with sign-aware bounds before evaluating the operator. Both checks are valid at either signed integer width, including a minimum-valued second operand. Only overflow reaches the common policy dispatcher. Multiplication retains the native result-type probe rather than adding repeated integer divisions to its successful path. The exact rounding kernel and all result modes are unchanged.

### Exact decimal scaling

`NumberParser::scaleDecimal(string $value, string $factor, bool $allowUnderflow = false)` multiplies the exact decimal coefficient by a positive canonical unsigned integer factor before native conversion. Integer lexemes retain an int when representable, otherwise a finite float; decimal and exponent lexemes retain float. The default rejects nonzero underflow to zero, like `parseFloat()`. `allowUnderflow: true` explicitly permits IEEE rounding to signed zero. This option is used by Byte's rate parser to retain its existing underflow policy. General numeric input validation remains strict by default. `NativeMath::multiplyDivide()` and `Percentage` now use the same exact scaled quotient kernel. The independent signed-zero fault injection remains active after the implementation move.

`NumberParser::scaleDecimalToInt()` uses the same exact decimal scaling as `scaleDecimal()` but requires an integral native result. It rejects fractions and out-of-range values before any floating-point conversion. A unit factor of `1` delegates directly to the existing parser. Both scaling methods share one coefficient/exponent transformation; consumers should provide exact decimal factors rather than rounded floating unit multipliers.

`NumericSequence::boundedAscending($start, $end, $step, $maxElements)` provides bounded native ascending iteration for materializing quantity adapters. Mixed operands that are all representable native integers use the same integer progression as `integers()`. Other operands use the same exact dyadic progression as `floats()`, retaining original represented operands. Integer start and step retain exact native integer terms while representable. It preflights the first forbidden index and independently enforces the bound during iteration; a resource limit error is distinct from an invalid range or a nonadvancing rounded step. Existing serialized homogeneous sequences retain their original contract.

Floating sequence iteration uses native addition only for a proven exact binary grid. With common exponent `g`, all progression terms are integer multiples of `2^g`; within magnitude `2^(g+53)` each is exactly representable. If both homogeneous floating endpoints fit, every accepted term is exact, and the next step outside the interval is rounded only once. Otherwise the existing exact dyadic accumulator is used. Mixed native operands retain exact comparison and integer-preferred behavior. This is a numeric optimization, not a tolerance or a change to endpoint semantics.

`NativeMath::scaleByPowerOfTen()` scales a represented native number by the exact mathematical decimal power, including negative powers, rounding only the final result. This is different from multiplying or dividing by a previously rounded `float` factor. Float inputs retain their representation and signed zero. Integer inputs retain checked multiplication by default; `PreferInteger` allows finite promotion and retains exact integral quotients. The native fast path applies when the factor is exactly representable. Beyond that, bounded dyadic products reuse the existing exact quotient kernel. Exponents outside the meaningful finite binary64 range are classified without allocating unbounded powers; underflow follows the existing arithmetic policy.

Scaled decimal conversion reuses its validated coefficient and exponent rather than reparsing the generated decimal. Small exact coefficient products use native integer arithmetic after a conservative digit-length proof. For noninteger short literals scaled by a positive native power of two, a source rounded strictly above the smallest normal binary64 magnitude may be shifted directly: the nearest-even rounding grid scales with it. The smallest-normal boundary, subnormal/zero sources, arbitrary factors, integer lexemes and long literals use the exact decimal path. Whole-integer conversion always uses exact coefficient arithmetic. Normalization of literals without an explicit exponent uses native string lengths, retaining the existing signed decimal scale representation and grammar.
