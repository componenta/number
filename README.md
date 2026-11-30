# Componenta Number

A dependency-free numeric foundation for PHP 8.4 and later in the PHP 8 series. Exact decimal comparison, strict parsing, checked native integer arithmetic, and explicitly approximate floating-point operations.

The package does not require BCMath or GMP. Exact comparison and divisibility of decimal strings are not limited to native integer or floating-point magnitudes. This is not a general-purpose arbitrary-precision arithmetic or money library.

## Installation

```sh
composer require componenta/number
```

## Quick start

```php
use Componenta\Number\Number;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;
use Componenta\Number\IntegerMath;
use Componenta\Number\NumericRange;
use Componenta\Number\NumericSequence;
use Componenta\Number\Divisor;
use Componenta\Number\Percentage;

NumberParser::parseInt('1.2500e2'); // 125
NumberParser::tryParseInt('1.25'); // null
NumericComparator::compare('9007199254740993', '9007199254740992'); // 1
(new Divisor('0.125'))->matches('0.375'); // true
IntegerMath::checkedMultiply(12, 3); // 36
(new NumericRange('0.1', '0.3'))->contains('0.2'); // true
iterator_to_array(NumericSequence::integers(1, 5, 2)); // [1, 3, 5]
Number::from('12')->add(2)->multiply(3)->value; // 42
Percentage::floorOf(1000, 2.9); // 29
```

## Public API

All classes are in `Componenta\Number`. Use the scalar contracts when an object wrapper is unnecessary.

### NumberParser

| Method | Result and contract |
|---|---|
| `parse(mixed $value): int\|float` | Integers and integer lexemes produce native integers; finite floats and decimal/exponent lexemes produce floats. Integer overflow is not silently promoted. |
| `parseInt(mixed $value): int` | Accepts mathematically integral decimal values and integral finite native floats, only within the native integer range. |
| `parseFloat(mixed $value): float` | Explicit floating-point conversion; rejects infinity and nonzero strings that underflow to zero. Long decimal inputs are normalized before conversion, including compensated exponents, while preserving the side of every binary64 rounding midpoint. |
| `tryParse(mixed $value): int\|float\|null` | Returns null for a library-defined parse failure. |
| `tryParseInt(mixed $value): ?int` | Non-throwing variant of parseInt. |
| `tryParseFloat(mixed $value): ?float` | Non-throwing variant of parseFloat. |

ASCII decimal digits, optional sign, optional decimal point and scientific notation are accepted, with surrounding ASCII numeric whitespace. Leading zeroes are decimal, not octal. Booleans, null, arrays, objects, grouping separators, numeric prefixes such as `0x`, partial parses, NaN and infinities are rejected.

### NumericComparator and Divisor

| Method | Contract |
|---|---|
| `compareDecimal(int\|float\|string $left, int\|float\|string $right): int` | Exact decimal order; canonical round-trip decimal for floats. |
| `tryCompareDecimal(mixed $left, mixed $right): ?int` | Returns null for invalid decimal operands. |
| `compareNative(int\|float $left, int\|float $right): int` | Exact represented native order; no lossy int-to-float conversion. |
| `tryCompareNative(mixed $left, mixed $right): ?int` | Returns null for invalid native operands, including strings. |
| `compare`, `tryCompare` | Compatibility aliases of the corresponding decimal methods. |
| `isNumeric(mixed $value): bool` | Valid finite decimal value, regardless of native representability. |
| `isIntegral(mixed $value): bool` | Mathematical integer, regardless of native representability. |
| `isEven(mixed $value): bool`, `isOdd(mixed $value): bool` | Integral parity; false for invalid or fractional values. |
| `isMultipleOf(mixed $value, int\|float\|string $divisor, ?int $maxInputLength = Divisor::DEFAULT_MAX_INPUT_LENGTH): bool` | Exact decimal divisibility with a configurable string-byte limit; invalid/zero divisor or exceeded limit throws. |
| `Divisor::__construct(int\|float\|string $divisor, ?int $maxInputLength = Divisor::DEFAULT_MAX_INPUT_LENGTH)` | Retains a nonzero decimal divisor and input-length budget for repeated checks. |
| `Divisor::matches(mixed $value): bool` | Exact decimal divisibility. |
| `Divisor::matchesApproximately(mixed $value): bool` | Exact decimal match first, then strictly bounded binary64 quotient tolerance; never relaxes string/integer inputs. |

Decimal comparisons, NumericRange, and divisibility interpret finite floats using their shortest round-trip decimal representation. This is intentional decimal validation semantics, not the order of actual represented native numbers. Integrality and parity of actual floats instead use the represented binary64 value, not its rounded decimal text. Decimal strings are compared without converting through floats, including very large exponents. Decimal comparisons involving two finite native floats use their equivalent native ordering; mixed decimal comparisons retain the decimal path. Use compareNative (or Number::compareTo/equals) for arithmetic-consistent native ordering. Consequently `0.3` and `'0.3'` compare equal, but the computed float `0.1 + 0.2` is not necessarily exactly equal to either. No ambient locale or PHP precision configuration is modified.

Divisibility can require quadratic work for long decimal coefficients (factorization and long division). Equal decimal scales use direct integer divisibility without extracting factors; negative normalized scale differences are rejected immediately. Positive-scale factorization processes bounded decimal limbs rather than allocating a new decimal string at every division. The resource limit remains necessary. The default limit is 4096 bytes **per original string operand**, including exponent and whitespace, checked before normalization. Native ints/floats do not consume the string budget. A positive custom limit is supported; explicitly pass null only for trusted, unlimited inputs. Exceeding the limit raises NumberResourceLimitException, not false or an approximation. Both matches and matchesApproximately enforce it. The limit is serialized with the divisor. For example, `new Divisor('0.125', maxInputLength: 256)` rejects a candidate longer than 256 bytes. This is a coarse input bound, not a wall-clock timeout; applications should still impose request-level resource limits.

Approximate divisibility is a separate, explicitly numerical predicate. After an unsuccessful exact decimal check, it accepts only a finite native float and a divisor whose shortest decimal representation survives conversion to float unchanged. Let `q` be the absolute exact quotient of those represented binary64 operands. Acceptance requires `0 < q <= 2^53`, a positive integer `n`, and `abs(q - n) <= min(1e-9, 8 * PHP_FLOAT_EPSILON * max(1, q))`. Constants are their represented binary64 values. Rounded division selects a candidate; exact bounded arithmetic makes the decision. A rounded integral quotient or equality with a rounded reconstructed product is not sufficient. This intentionally tightens the former Filter-style approximate shortcut at large magnitudes. `matches()` and `isMultipleOf()` retain their exact decimal semantics.

### IntegerMath

All operands and results are native signed integers.

| Operations | Contract |
|---|---|
| `checkedAdd`, `checkedSubtract`, `checkedMultiply`, `checkedPower` | Exact integer result or overflow exception. Exponent must be non-negative. |
| `saturatingAdd`, `saturatingSubtract`, `saturatingMultiply` | Saturate at PHP_INT_MIN or PHP_INT_MAX. |
| `negate`, `abs` | Throw if the mathematical result is not representable. |
| `divide`, `floorDiv`, `ceilDiv` | Quotient towards zero, negative infinity, or positive infinity, respectively. |
| `remainder`, `modulo` | Signed remainder, or nonnegative Euclidean residue. |
| `gcd`, `lcm` | Nonnegative greatest common divisor and least common multiple, with checked result. |
| `factorial`, `fibonacci` | Nonnegative input; checked result. |
| `round(int $value, int $precision = 0, RoundingMode $mode = RoundingMode::HalfAwayFromZero): int` | Exact decimal rounding with all eight native rounding modes; no float conversion. |

A zero divisor raises NumberDivisionByZeroException; PHP_INT_MIN divided by -1 raises NumberOverflowException. Integer remainder and modulo by -1 are valid even for PHP_INT_MIN. Intermediate integer arithmetic is never returned as a float.

### FloatMath

`add`, `subtract`, `multiply`, `divide`, `remainder`, `power`, `sqrt`, `cbrt`, `round`, `lerp`, `map`, `distance2D`, `distance3D`, and `isApproximatelyEqual` provide explicitly floating-point operations. Invalid domains and non-finite inputs/results are rejected; ordinary floating-point rounding remains possible. `power(float $base, int|float $exponent): float` preserves the full native integer exponent and its parity, including above 2^53. Apart from exact special cases and the native square-root operation, powers use bounded directed significand intervals across the entire binary64 range, not native libm pow. Half-integer powers round the square root of the bounded rational power directly; other nonintegral exponents use their exact dyadic decomposition and successive directed square-root bounds. Agreement of both interval endpoints certifies nearest-even rounding. Very small exponents whose exact positive-base power necessarily rounds to one are resolved directly. A 1024-bit precision cap limits resource use: if it cannot resolve a rounding boundary, the result is approximate rather than universally guaranteed correctly rounded. `round(float $value, int $precision = 0, RoundingMode $mode = RoundingMode::HalfAwayFromZero): float` rounds the shortest round-trip decimal representation with all eight rounding modes before returning a binary64 value; it rejects overflow, works for subnormals, and may differ from native PHP `round()` (for example upward rounding of `0.1 + 0.2` to one decimal place). `cbrt(float $value): float` accepts all finite real values, preserves signed zero and rounds the exact cube root once to nearest-even. A scaled native estimate is used only when exact cubed candidate comparisons certify its bracket. Unresolved power intervals at the documented precision cap remain approximate. Approximate equality accepts explicit relative and absolute tolerances. It tests the exact difference of the represented binary64 operands against the larger of the absolute tolerance and the exact product of the relative tolerance and maximum operand magnitude. When rounded values are equal, a bounded exact binary64 comparison resolves the boundary; this is not a comparison of decimal string representations. Interpolation and mapping evaluate the exact affine expression over the represented binary64 inputs and round the final result once to nearest-even, including cancellation, normal/subnormal transitions and overflowing source spans. Endpoints, constant values and identity mappings retain their selected representation; for opposite signed-zero target endpoints in a constant map, select the endpoint nearest to the source value by exact represented distance (left on a tie); an exact interior cancellation returns positive zero, while negative nonzero results that underflow retain negative zero. Euclidean distance validates all coordinates before calculation. Both distance operations round the square root of the exact sum of squared differences of the represented coordinates once to nearest-even, including ordinary values and range boundaries. An exact zero distance returns positive zero. `requireFinite` validates operands and `finiteResult` validates results.

### Number

An immutable native numeric value object with a public readonly `value` property. The constructor accepts int or finite float; `from(mixed $value): self` returns an existing Number unchanged or uses the strict parser for native inputs. Binary operations accept another Number or a native scalar; they do not parse strings. Arithmetic methods return immutable values; unchanged values may reuse the same instance.

- Arithmetic: `add`, `subtract`, `multiply`, `divide`, `integerDivide`, `remainder`, `modulo`, `power`, `negate`, `abs`, `sqrt`, `cbrt`.
- Rounding: `round`, `floor`, `ceil`, `trunc`.
- Comparison: `compareTo`, `equals`; predicates: `isInteger`, `isFloat`, `isIntegral`, `isEven`, `isOdd`, `isZero`, `isPositive`, `isNegative`, `sign`.
- Conversion: `toInt`, `toFloat`, string and JSON serialization.

Integer-only checked arithmetic uses IntegerMath. Mixed addition, subtraction, multiplication, ordinary division and remainder compute over the original represented operands and round the final result once to nearest-even; when a native integer cannot convert exactly to binary64, a bounded exact dyadic fallback preserves its bits. For example `(new Number(9007199254740993))->subtract(9007199254740992.0)->value` is `1.0` on 64-bit PHP. A rounded mixed remainder may equal the magnitude of its divisor when the exact remainder immediately below that magnitude is not representable. Ordinary division still returns a float even for two integer operands. Powers preserve a lossy integer base using bounded directed intervals, subject to the documented power accuracy limitation; square roots of nonnegative lossy integers round their exact roots once. Cube roots round the exact real root of the original native value once. Explicit conversions to float may lose precision. Number's compareTo/equals use exact represented native ordering, consistent with toInt() for representable integral floats. On 64-bit PHP the float `1000000000000000100.0` equals the integer `1000000000000000128`, not `1000000000000000100`. In contrast, NumericComparator::compareDecimal compares its shortest round-trip decimal to the latter. This is an intentional distinction. FloatMath::round still performs documented decimal rounding; neither decimal validation nor decimal rounding is native binary equality. String conversion round-trips both the native numeric type and finite value through NumberParser::parse, including signed zero, independently of PHP precision settings. The exact spelling of equivalent decimal representations is not guaranteed. JSON serialization returns the native scalar and therefore follows the caller's JSON encoder settings, not an arbitrary-precision interchange format.

### NumericAggregate

Single-pass arithmetic over finite native `int` and `float` values from any iterable. Keys are ignored; numeric strings, booleans, null, Number objects and non-finite floats are rejected with InvalidNumberException.

| Method | Contract |
|---|---|
| `sum(iterable $values): int\|float` | Exact integer sum or once-rounded binary64 sum. Empty input returns integer 0. |
| `product(iterable $values, int $maxCoefficientBits = NumericAggregate::DEFAULT_MAX_PRODUCT_BITS): int\|float` | Exact product, rounded only at output if any float occurs. Empty input returns integer 1. |
| `average(iterable $values): float` | Exact sum divided by the exact count, rounded once; does not overflow merely because the unscaled sum exceeds binary64. |
| `min(iterable $values): int\|float`, `max(iterable $values): int\|float` | Exact represented native ordering, first tied value retains its original type and signed zero. |

Integer-only sum and product return int or throw NumberOverflowException if the final result does not fit. Any float input makes the result float; final infinity throws NumberOverflowException. Exact zero sums and means use positive zero; negative nonzero results rounding to zero retain their sign. Product follows the XOR of operand signs, including negative zero. Empty average and extrema throw NumberDomainException. Source exceptions propagate.

Product's exact odd significand can grow with the number of factors, so the default coefficient limit is 65,536 bits (configurable, minimum native integer width). A multiplication may transiently require at most one native significand beyond that limit. Budget exhaustion is recorded while validation continues; a zero factor still determines the final result. For a nonzero mixed product, exhaustion raises NumberResourceLimitException, never an approximate result. Nonzero integer-only products exceeding this budget necessarily exceed the native integer range. Product and average reject counts beyond PHP_INT_MAX; the product's split exponent remains exact throughout that count range. None of these methods materializes the input iterable.

### Ranges and sequences

`NumericRange::__construct(int|float|string $minimum, int|float|string $maximum, bool $includeMinimum = true, bool $includeMaximum = true)` creates a non-empty interval. `contains(mixed $value): bool` uses exact decimal comparison. `clamp(int|float|string $value): int|float|string` is defined only for closed ranges.

`NumericSequence::integers(int $start, int $end, int $step = 1): self` and `NumericSequence::floats(float $start, float $end, float $step = 1.0): self` provide repeatable, lazy ascending or descending iteration. The endpoint is included only when reached. Steps must be nonzero and directed toward the end. Overflow stops an exhausted native sequence; a float step that can no longer advance raises a domain exception rather than looping indefinitely. Floating-point sequences independently round the exact represented value of start + i*step to nearest-even, without accumulating output rounding error. A finite rounded term is emitted only within the closed interval, and iteration ends when the rounded endpoint is reached. This is binary64 stepping, not exact decimal stepping: floats(0, 1, 0.1) ends at 1.0, whereas floats(1, 0, -0.1) ends at 0.09999999999999995 because the next exact term is negative. No tolerance or artificial endpoint is inserted. For decimal-tenth grids, use an integer sequence of tenths and divide each integer by 10.

### BaseConverter and Percentage

- `BaseConverter::parse(string $value, int $radix): int`, `format(int $value, int $radix): string`, `convert(string $value, int $fromRadix, int $toRadix): string`: exact signed integer conversion between bases 2 through 36 with overflow detection. The explicit radix determines the entire permitted digit alphabet. No whitespace or radix prefix is interpreted; for example `0xFF` is invalid in base 16 but consists of valid digits in base 36.
- `Percentage::of(float $value, float $percentage): float` and `ratio(float $part, float $total): float`: floating-point percentages. Both operations round the exact product/quotient of the represented operands once to nearest-even, across the entire finite range. Underflow to signed zero is permitted; a result rounding to infinity raises NumberOverflowException.
- `Percentage::floorOf(int $count, float $percentage): int`: exact floor of the count times the canonical decimal percentage divided by 100. Requires a nonnegative count and a finite percentage between 0 and 100.

### Exceptions and invariants

Catch `Componenta\Number\Exception\NumberExceptionInterface` for library-defined failures. Concrete exceptions distinguish invalid numbers (`InvalidNumberException`), overflow or strict-parser nonzero underflow (`NumberOverflowException`), invalid mathematical domains (`NumberDomainException`) division by zero (`NumberDivisionByZeroException`), and a configured work-budget violation (`NumberResourceLimitException`). All library-defined exceptions extend PHP Exception. NumberDivisionByZeroException is a DomainException, not a native DivisionByZeroError; catch the library type or NumberExceptionInterface. Invalid inputs are distinct from nonrepresentable results. Each throwing public method documents its library exceptions. For `tryParse*` and `tryCompare`, invalid input produces null as documented; predicates on mixed inputs produce false on invalid values. `Divisor` construction rejects a zero or invalid divisor before any value is checked. NumericSequence may report a domain exception during lazy iteration rather than construction when a finite float step stops advancing. PHP's call-site scalar coercion rules still apply to typed arguments; use the mixed-input parser for strict validation of arbitrary external values and enable strict types in calling code.

PHP object serialization of Number, Divisor, NumericRange and NumericSequence preserves the exact binary64 representation of floating-point fields, even when serialize_precision is reduced; native integers and strings retain their types. The serialized layout is internal, and earlier native-scalar payloads are still accepted. Constructors revalidate restored values and cached arithmetic state is never trusted. Do not deserialize untrusted PHP objects.

The Internal namespace is not public API. Divisibility has a configurable input-length bound (see Divisor). Other input sizes and sequence lengths are not restricted by an application-specific maximum; callers handling untrusted inputs should impose their own resource limits.

### Development

```sh
composer install
composer test
composer test:standalone
composer analyse
composer style
composer bench
composer bench:standalone
```

For numeric aggregation, `composer test:aggregate` runs the dependency-free checks; `python3 tools/verify_aggregate_oracle.py` compares all five public operations against exact Python Fraction arithmetic, including typed operands, bitwise results, native integer widths, signed zero, and coefficient-budget boundaries. `python3 tools/verify_aggregate_mutations.py` injects selected arithmetic and resource-policy faults into isolated sources. It requires explicit numerical mismatches, or for the two native integer-boundary mutations only, the precise PHP 8.5 out-of-range cast warning at the mutated cast site. These outcomes are reported separately and do not change the Pest score; arbitrary warnings, crashes and timeouts are not accepted. `php tools/benchmark_aggregate.php` measures repeated-product workloads using generators and checks the expected exceptions. `php tools/benchmark_aggregate_sum.php` measures summation and averaging of integral floats, mixed inputs and recovery after exact cancellation, verifying the result type and bits. Product batches native odd coefficients using checked integer bounds before merging them into the exact binary coefficient, without introducing rounding or changing the resource policy.

The reproducible mixed-arithmetic BigInt fixture is exercised in Pest and with `php tools/verify_mixed.php`. `python3 tools/verify_power_interior.py` checks a deterministic ordinary power sample bitwise against directed Decimal bounds (a regression target, not a proof that every bounded interval resolves). Independent numerical oracle checks are available with `python3 tools/verify_float_rounding.py`, `python3 tools/verify_affine.py`, `python3 tools/verify_percentage_boundaries.py`, `python3 tools/verify_tolerance.py`, `python3 tools/verify_distance.py`, `python3 tools/verify_cbrt.py`, `python3 tools/verify_power.py`, `python3 tools/verify_power_boundaries.py`, `python3 tools/verify_half_power.py`, `python3 tools/verify_fractional_power.py`, `python3 tools/verify_long_decimals.py`, and `python3 tools/verify_divisibility.py` (Python standard library only). `php tools/verify_precision.php` checks native text round trips and canonical decimal meaning at binary64 boundaries. `python3 tools/verify_shortest_decimal.py` additionally compares the public numeric text with CPython's independent shortest round-trip decimal representation across binary and decimal boundaries and seeded random binary64 patterns, checking exact decimal meaning, signed zero, and three precision settings. The dependency-free `php tools/verify.php` executes the native-width integer and decimal oracles. CI also includes a separate actual i386 PHP CLI run (asserting PHP_INT_SIZE === 4), not merely emulated 32-bit expected values on a 64-bit interpreter. Coverage and mutation commands are available when a suitable coverage driver is installed. CI aggregates every source shard, validates the generated mutation count per source file (zero only for unchanged reviewed empty declarations), shares one dependency lock across mutation jobs, verifies identical runtime and mutation-plugin metadata, validates detailed untested and uncovered mutation identities against its shard and counts, and requires at least 90% explicitly killed mutations across the complete generated set in addition to the official Pest score. Timeouts remain visible in Pest's official metric but cannot satisfy the independent test-quality gate. Mutation shards use a bounded FIFO concurrency queue per branch and shard rather than replacing an already pending job when a new revision arrives. Each complete score is still tied to one commit; ordinary CI checks retain their latest-revision cancellation policy. Pest's text report does not enumerate individual killed or timed-out mutation IDs. CI captures the actual complete mutation repository via a development-only PHP startup hook, checks every identity and status against Pest's totals and detailed survivors, retains all generated occurrences even when identical source changes share a Pest ID, reports repeated IDs separately, rejects conflicting fingerprints, and reports timeout identities, source diffs and durations. It separately replays every surviving mutation of the unsigned decimal, unsigned binary, dyadic arithmetic and numeric aggregate kernels using the generated source in network-disabled native i386 PHP containers, including calculations indirectly dependent on native width. This diagnostic job runs independently of the 64-bit mutation-score aggregation. Replay verifies the loaded class filename and the mutated source SHA-256 digest, and requires complete baseline check counts for successful runs. A native i386 smoke test confirms correct preload, detects an intentionally wrong decimal limb base, and rejects a missing class or incorrect digest. Small fixed arithmetic examples also require completion without PHP warnings; on PCNTL-enabled test runtimes a generous two-second deadline bounds each such operation. This test-only guard restores process handlers, does not impose a latency limit on arbitrary public inputs, and reports a deadline failure separately from an incorrect numeric value. Numerical mismatches, runtime errors and timeouts are distinguished; the replay does not add to or relax either 90% Pest gate. The separate `python3 tools/verify_policy_mutations.py` check injects selected divisibility policy faults in an isolated source copy and requires explicit numerical mismatches, including declaration mutations that line coverage may not execute. Its results are reported separately and never added to or used to relax the Pest mutation gate. `python3 tools/generate_power_near_one_oracle.py --check` independently certifies the committed power vectors immediately around asymmetric binary64 rounding midpoints near one. `python3 tools/verify_kernel_mutations.py` likewise executes selected restoring-root, decimal carry, dyadic identity and explicit-zero-exponent faults against independent arithmetic contracts on both actual PHP widths, requiring an explicit numerical mismatch rather than a crash or timeout. With PCNTL available, it also verifies that a reversed power-root loop counter is detected by the bounded-operation PHP deadline, separately from numerical mismatches. The style command enforces a lightweight repository baseline (strict types, LF, indentation, final newline, no trailing whitespace), not full PSR-12 conformance. CI verifies that git archives retain all runtime sources, licenses and public documentation but exclude development-only fixtures and tools. See [audit notes](docs/AUDIT.md) for verification scope. The exact numeric algorithms and their original regression vectors originate from Componenta Filter; see [NOTICE](NOTICE.md).
