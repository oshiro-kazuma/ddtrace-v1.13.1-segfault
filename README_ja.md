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

## 参考情報

- [ddtrace v1.13.1 リリースノート](https://github.com/DataDog/dd-trace-php/releases/tag/1.13.1)
- [PR #3455: interrupt count reset](https://github.com/DataDog/dd-trace-php/pull/3455)
- [PR #3437: closed resource handling](https://github.com/DataDog/dd-trace-php/pull/3437)
