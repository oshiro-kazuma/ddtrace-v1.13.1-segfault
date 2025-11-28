# ddtrace + parallel SegFault再現テスト

ddtrace v1.13.1 と PHP parallel拡張の組み合わせで発生するSegFaultを再現するためのテスト環境。

## 前提条件

- Docker

## クイックスタート

### ビルド

```bash
# v1.13.1 (SegFaultするはず)
docker build -t segfault-test:v1131 --build-arg DDTRACE_VERSION=1.13.1 .

# v1.13.0 (正常動作するはず)
docker build -t segfault-test:v1130 --build-arg DDTRACE_VERSION=1.13.0 .
```

### 実行

```bash
# v1.13.1 でテスト (ビルド込み)
make test-v1131

# v1.13.0 でテスト (ビルド込み)
make test-v1130

# イテレーション数とスレッド数を指定
docker run --rm segfault-test:v1131 php test_aggressive.php 500 8
```

## テストスクリプト

### test_aggressive.php

ddtrace v1.13.1で変更された機能を集中的にテスト:
- 例外処理（exception_serialize.c）
- リソースのオープン/クローズ（closed resource handling）
- 高速なスレッド作成/破棄（interrupt count reset）
- parallel + exec パターン

```bash
php test_aggressive.php [iterations] [threads]
```

## 再現結果

| バージョン | 結果 |
|-----------|------|
| ddtrace v1.13.0 | 正常完了 |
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

### v1.13.0 (正常完了)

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

### ddtraceを無効にした場合

ddtraceを無効にするとSegFaultは発生しません：

```bash
docker run --rm -e DD_TRACE_ENABLED=0 segfault-test:v1131
```

## スタックトレース

### 取得方法

```bash
docker run --rm segfault-test:v1131 gdb -batch \
    -ex "set pagination off" \
    -ex "run test_aggressive.php 200 8" \
    -ex "bt full" \
    -ex "thread apply all bt" \
    php
```

### 結果

クラッシュはスレッド終了時にDatadog sidecarの共有メモリリーダーで発生しています：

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

parallelスレッドが終了時に `php_request_shutdown()` を呼び出すと、ddtraceの `RSHUTDOWN` ハンドラがトリガーされます。このハンドラが共有メモリ（`OneWayShmReader`）を読み取ろうとしますが、他のスレッドが同時にシャットダウンしているため、競合状態（race condition）により無効な状態のメモリにアクセスしてクラッシュしていると考えられます。

## 参考情報

- [ddtrace v1.13.1 リリースノート](https://github.com/DataDog/dd-trace-php/releases/tag/1.13.1)
