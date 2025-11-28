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

## Stack Trace

### How to capture

```bash
docker run --rm segfault-test:v1131 gdb -batch \
    -ex "set pagination off" \
    -ex "run test_aggressive.php 200 8" \
    -ex "bt full" \
    -ex "thread apply all bt" \
    php
```

### Result

The crash occurs in the Datadog sidecar's shared memory reader during thread shutdown:

```
Thread 73 received signal SIGSEGV, Segmentation fault.
#0  datadog_sidecar::one_way_shared_memory::OneWayShmReader::read<...>()
    at libdatadog/datadog-sidecar/src/one_way_shared_memory.rs:125
#1  datadog_sidecar::agent_remote_config::AgentRemoteConfigReader::read<...>()
    at libdatadog/datadog-sidecar/src/agent_remote_config.rs:100
#2  ddog_agent_remote_config_read()
#3  ddtrace_try_read_agent_rate() at priority_sampling/priority_sampling.c:26
#4  dd_decide_on_sampling() at priority_sampling/priority_sampling.c:256
#5  ddtrace_fetch_priority_sampling_from_span() at priority_sampling/priority_sampling.c:373
#6  dd_close_entry_span_of_stack() at span.c:832
#7  ddtrace_close_span() at span.c:907
#8  ddtrace_close_all_open_spans() at span.c:1020
#9  dd_force_shutdown_tracing() at ddtrace.c:1811
#10 zm_deactivate_ddtrace() at ddtrace.c:1864
#11 zend_deactivate_modules()
#12 php_request_shutdown()
#13 php_parallel_scheduler_exit() at parallel/src/scheduler.c:94
#14 php_parallel_thread() at parallel/src/scheduler.c:439
```

The crash happens when a parallel thread calls `php_request_shutdown()` during thread termination, which triggers ddtrace's `RSHUTDOWN` handler. The handler attempts to read from shared memory (`OneWayShmReader`) that appears to be in an invalid state, possibly due to a race condition with other threads shutting down simultaneously.

## References

- [ddtrace v1.13.1 Release Notes](https://github.com/DataDog/dd-trace-php/releases/tag/1.13.1)
