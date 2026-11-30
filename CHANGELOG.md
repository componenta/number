# Changelog

All notable public behavior changes are recorded here. No stable version has been released.

## Unreleased

### Changed

- `Number::compareTo()` and `equals()` compare represented native values exactly, including integers above binary64's exact integer range. Decimal comparison remains available through `NumericComparator::compareDecimal()`; the existing `compare()` is a compatibility alias.
- Decimal divisibility applies a default 4096-byte bound to each original string operand. Pass an explicit custom bound, or `null` for trusted unlimited input. An exceeded bound raises `NumberResourceLimitException`.
- Floating sequences independently round the exact represented progression term; they no longer accumulate output rounding error or insert decimal endpoints.
- `NumberDivisionByZeroException` now extends `DomainException` rather than the native `DivisionByZeroError`. Catch the library exception type or `NumberExceptionInterface`.
- Mixed native arithmetic preserves lossy integer operand bits until final rounding. Affine operations, percentages, distances and cube roots use exact final rounding. Powers use bounded directed intervals, with the documented precision cap.

### Added

- Explicit native and decimal comparison methods and regression coverage for their differing contracts.
- Configurable divisibility resource limits, including serialized limit preservation.
- Distribution exclusions, security reporting guidance, style baseline, and archive integrity checks.
- Independent numerical oracles for both integer widths and represented binary64 operands.

No consumers have been migrated as part of these development changes.
