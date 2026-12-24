# Changelog

All notable public behavior changes are recorded here.

## [Unreleased]

### Changed

- Replace `NumericComparator::compare()` and `tryCompare()` with `compareDecimal()` and `tryCompareDecimal()`. The native methods retain their exact binary ordering.
- Object restoration requires the current encoding for floating-point values and an explicit limit field on `Divisor`. Before upgrading, load older records with their original reader and serialize them again with a version that writes the current format. Recover original values from the source if low precision already rounded them.

### Added

- `Componenta\Number\NumericEncoding` exposes the same lossless scalar representation for Number objects and their consumers. The stored format is unchanged.
- Divisor approximate matching supports an explicitly selected native rounded-quotient policy for consumers that require native reconstruction equality. Strict represented-quotient matching remains the default; exact matching and input budgets are unchanged.

## [1.1.0] - 2026-12-09

### Added

- DecimalThreshold prepares a finite reference once and compares repeated candidates with the same decimal ordering as NumericComparator.

## [1.0.0] - 2026-12-08

### Changed

- `Number::compareTo()` and `equals()` compare represented native values exactly, including integers above binary64's exact integer range. Decimal comparison remains available through `NumericComparator::compareDecimal()`; the existing `compare()` is a compatibility alias.
- Decimal divisibility applies a default 4096-byte bound to each original string operand. Pass an explicit custom bound, or `null` for trusted unlimited input. An exceeded bound raises `NumberResourceLimitException`.
- Floating sequences independently round the exact represented progression term; they no longer accumulate output rounding error or insert decimal endpoints.
- `NumberDivisionByZeroException` now extends `DomainException` rather than the native `DivisionByZeroError`. Catch the library exception type or `NumberExceptionInterface`.
- Mixed native arithmetic preserves lossy integer operand bits until final rounding. Affine operations, percentages, distances and cube roots use exact final rounding. Powers use bounded directed intervals, with the documented precision cap.

### Added

- `NumericAggregate` provides single-pass sums, averages, products and extrema. Floating arithmetic rounds from exact operands, products enforce a configurable coefficient budget, and extrema preserve the first matching value and its type.
- Explicit native and decimal comparison methods and regression coverage for their differing contracts.
- Configurable divisibility resource limits, including serialized limit preservation.
- Distribution exclusions, security reporting guidance, style baseline, and archive integrity checks.
- Independent numerical oracles for both integer widths and represented binary64 operands.

### Fixed

- Native comparisons on 32-bit PHP handle floating values adjacent to the integer boundaries without an out-of-range conversion.
- Git checkouts use LF for PHP source so the repository's style checks work on Windows.

No consumers have been migrated as part of these development changes.
