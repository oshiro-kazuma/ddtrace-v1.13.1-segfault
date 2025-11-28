# ddtrace + parallel SegFault Reproduction Test

[日本語版 (Japanese)](README_ja.md)

Test environment to reproduce the SegFault that occurs with the combination of ddtrace v1.13.1 and PHP parallel extension.

## Prerequisites

- Docker

## Quick Start

### Build

```bash
# v1.13.1 (should SegFault)
docker build -t segfault-test:v1131 --build-arg DDTRACE_VERSION=1.13.1 .

# v1.13.0 (should work)
docker build -t segfault-test:v1130 --build-arg DDTRACE_VERSION=1.13.0 .
```

### Run

```bash
# Test with v1.13.1 (includes build)
make test-v1131

# Test with v1.13.0 (includes build)
make test-v1130

# Specify iterations and threads
docker run --rm segfault-test:v1131 php test_aggressive.php 500 8
```

## Test Script

### test_aggressive.php

Intensively tests features changed in ddtrace v1.13.1:
- Exception handling (exception_serialize.c)
- Resource open/close (closed resource handling)
- Rapid thread creation/destruction (interrupt count reset)
- parallel + exec pattern

```bash
php test_aggressive.php [iterations] [threads]
```

## Reproduction Results

| Version | Result |
|---------|--------|
| ddtrace v1.13.0 | Completed successfully |
| ddtrace v1.13.1 | SegFault (exit code 139) |

### v1.13.1 (SegFault)

```
=== Aggressive SegFault Test ===
PHP: 7.4.33 (ZTS: Yes)
ddtrace: 1.13.1
parallel: 1.1.4

==================================================
Test 1: Exception handling in parallel threads
  OK
Test 2: Resource open/close in parallel threads
  OK
Test 3: Rapid thread creation/destruction
  OK (50 iterations)
(exit code 139)
```

### v1.13.0 (Completed successfully)

```
=== Aggressive SegFault Test ===
PHP: 7.4.33 (ZTS: Yes)
ddtrace: 1.13.0
parallel: 1.1.4

==================================================
Test 1: Exception handling in parallel threads
  OK
Test 2: Resource open/close in parallel threads
  OK
Test 3: Rapid thread creation/destruction
  OK (50 iterations)
Test 4: Parallel exec calls
  OK
Test 5: Mixed pattern
  Iteration 0/200
  ...
  OK
==================================================
All tests completed without SegFault!
```

### With ddtrace disabled

SegFault does not occur when ddtrace is disabled:

```bash
docker run --rm -e DD_TRACE_ENABLED=0 segfault-test:v1131
```

## References

- [ddtrace v1.13.1 Release Notes](https://github.com/DataDog/dd-trace-php/releases/tag/1.13.1)
- [PR #3455: interrupt count reset](https://github.com/DataDog/dd-trace-php/pull/3455)
- [PR #3437: closed resource handling](https://github.com/DataDog/dd-trace-php/pull/3437)
