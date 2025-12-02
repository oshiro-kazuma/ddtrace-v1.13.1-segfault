<?php
/**
 * Aggressive SegFault reproduction test
 *
 * Tests features changed in ddtrace v1.13.1:
 * 1. Interrupt count reset (PR #3455)
 * 2. Closed resource handling (PR #3437)
 * 3. Exception serialization
 */

$iterations = $argv[1] ?? 100;
$threads = $argv[2] ?? 4;

echo "=== Aggressive SegFault Test ===\n";
echo "PHP: " . PHP_VERSION . " (ZTS: " . (PHP_ZTS ? 'Yes' : 'No') . ")\n";

if (extension_loaded('ddtrace')) {
    echo "ddtrace: " . phpversion('ddtrace') . "\n";
}
echo "parallel: " . phpversion('parallel') . "\n\n";

// Test 1: Exception handling in parallel threads
function testExceptionInParallel(int $numThreads): void
{
    echo "Test 1: Exception handling in parallel threads\n";

    $futures = [];
    for ($i = 0; $i < $numThreads; $i++) {
        $runtime = new \parallel\Runtime();
        $futures[] = $runtime->run(function($data) {
            $id = $data['id'];
            // Throw and catch exceptions (ddtrace's exception_serialize.c processes these)
            for ($j = 0; $j < 10; $j++) {
                try {
                    throw new Exception("Test exception $id-$j");
                } catch (Exception $e) {
                    // ddtrace attempts to serialize this exception
                }
            }
            return "done-$id";
        }, [
            ['id' => $i]
        ]);
    }

    foreach ($futures as $future) {
        $future->value();
    }
    echo "  OK\n";
}

// Test 2: Resource open/close
function testResourceHandling(int $numThreads): void
{
    echo "Test 2: Resource open/close in parallel threads\n";

    $futures = [];
    for ($i = 0; $i < $numThreads; $i++) {
        $runtime = new \parallel\Runtime();
        $futures[] = $runtime->run(function($data) {
            $id = $data['id'];
            // Create and immediately close resources
            for ($j = 0; $j < 20; $j++) {
                $fp = fopen("php://memory", "r+");
                fwrite($fp, "test data $id-$j");
                fclose($fp);
                // Closed resources are processed by ddtrace
            }
            return "done-$id";
        }, [
            ['id' => $i]
        ]);
    }

    foreach ($futures as $future) {
        $future->value();
    }
    echo "  OK\n";
}

// Test 3: Rapid thread creation/destruction
function testRapidThreadCreation(int $iterations): void
{
    echo "Test 3: Rapid thread creation/destruction\n";

    for ($i = 0; $i < $iterations; $i++) {
        $runtime = new \parallel\Runtime();
        $future = $runtime->run(function($data) {
            // Minimal processing
            return $data['id'] * 2;
        }, [
            ['id' => $i]
        ]);
        $result = $future->value();
        // Runtime is destroyed when out of scope
        // This is when ddtrace's interrupt count reset occurs
    }
    echo "  OK ($iterations iterations)\n";
}

// Test 4: Multiple threads executing exec simultaneously
function testParallelExec(int $numThreads): void
{
    echo "Test 4: Parallel exec calls\n";

    $futures = [];
    for ($i = 0; $i < $numThreads; $i++) {
        $runtime = new \parallel\Runtime();
        $futures[] = $runtime->run(function($data) {
            $id = $data['id'];
            $output = [];
            $result = 0;
            // Execute exec multiple times
            for ($j = 0; $j < 5; $j++) {
                exec("echo test-$id-$j", $output, $result);
            }
            return count($output);
        }, [
            ['id' => $i]
        ]);
    }

    foreach ($futures as $future) {
        $future->value();
    }
    echo "  OK\n";
}

// Test 5: Mixed pattern
function testMixedPattern(int $iterations, int $threads): void
{
    echo "Test 5: Mixed pattern\n";

    for ($iter = 0; $iter < $iterations; $iter++) {
        $futures = [];
        $results = [];

        // Run tasks in parallel
        for ($i = 0; $i < $threads; $i++) {
            $runtime = new \parallel\Runtime();
            $futures[$i] = $runtime->run(function($taskData) {
                // Exception handling
                try {
                    if (rand(1, 5) === 1) {
                        throw new Exception("Random exception");
                    }
                } catch (Exception $e) {
                    // catch
                }

                // Resource handling
                $fp = fopen("php://memory", "r");
                fclose($fp);

                // exec call
                $output = [];
                exec("echo task-" . $taskData['id'], $output, $result);

                return ['id' => $taskData['id'], 'result' => $result];
            }, [
                ['id' => $iter * 100 + $i]
            ]);
        }

        // Collect results
        foreach ($futures as $id => $future) {
            $results[$id] = $future->value();
        }

        if ($iter % 10 === 0) {
            echo "  Iteration $iter/$iterations\n";
        }
    }
    echo "  OK\n";
}

// Main test execution
echo str_repeat("=", 50) . "\n";

try {
    testExceptionInParallel($threads);
    testResourceHandling($threads);
    testRapidThreadCreation(50);
    testParallelExec($threads);
    testMixedPattern($iterations, $threads);

    echo str_repeat("=", 50) . "\n";
    echo "All tests completed without SegFault!\n";
} catch (Throwable $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
}
