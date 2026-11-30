# Security policy

## Supported versions

The library is currently under development on `main`; no stable release or support window has been published. Development revisions are not a substitute for a supported release.

## Reporting a vulnerability

Use [GitHub private vulnerability reporting](https://github.com/componenta/number/security/advisories/new) if it is enabled for this repository. If unavailable, contact a repository maintainer privately through their GitHub profile or an existing trusted contact channel. Do not post exploit details or sensitive inputs in a public issue.

Please include the affected commit or version, PHP version and native integer width, a minimal reproducible example, expected and actual behavior, and the impact. Do not include real credentials, tokens or customer data.

## Resource boundaries

Decimal divisibility checks enforce a configurable input-length budget; unlimited mode is for trusted input only. Other parsers and comparators support long decimal representations, and sequences are lazy but may contain many values. Apply application-level request-size, work and time limits to untrusted input. Never deserialize untrusted PHP objects. Floating-point calculations are not a replacement for an arbitrary-precision financial or accounting library.
