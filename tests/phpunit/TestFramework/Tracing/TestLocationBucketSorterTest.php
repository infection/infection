<?php
/**
 * This code is licensed under the BSD 3-Clause License.
 *
 * Copyright (c) 2017, Maks Rafalko
 * All rights reserved.
 *
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions are met:
 *
 * * Redistributions of source code must retain the above copyright notice, this
 *   list of conditions and the following disclaimer.
 *
 * * Redistributions in binary form must reproduce the above copyright notice,
 *   this list of conditions and the following disclaimer in the documentation
 *   and/or other materials provided with the distribution.
 *
 * * Neither the name of the copyright holder nor the names of its
 *   contributors may be used to endorse or promote products derived from
 *   this software without specific prior written permission.
 *
 * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS"
 * AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE
 * IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
 * DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT HOLDER OR CONTRIBUTORS BE LIABLE
 * FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL
 * DAMAGES (INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR
 * SERVICES; LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER
 * CAUSED AND ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY,
 * OR TORT (INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE
 * OF THIS SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
 */

declare(strict_types=1);

namespace Infection\Tests\TestFramework\Tracing;

use function abs;
use function array_map;
use function array_reverse;
use function array_slice;
use ArrayIterator;
use function extension_loaded;
use Infection\AbstractTestFramework\Coverage\TestLocation;
use Infection\TestFramework\Tracing\TestLocationBucketSorter;
use Infection\TestFramework\Tracing\TestRunOrderResolver;
use Infection\Tests\Fixtures\TestFramework\PhpUnit\Coverage\JUnitTimes;
use function iterator_to_array;
use function microtime;
use const PHP_SAPI;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use function Pipeline\take;
use function usort;

/**
 * Tagged as integration because it can be quite slow.
 */
#[Group('integration')]
#[CoversClass(TestLocationBucketSorter::class)]
final class TestLocationBucketSorterTest extends TestCase
{
    /**
     * Used for floating point comparisons.
     */
    private const float EPSILON = 0.0001;

    public function test_it_sorts(): void
    {
        $testLocation = new TestLocation('', '', 0.0);

        $sortedTestLocations = iterator_to_array(
            TestLocationBucketSorter::bucketSort([$testLocation]),
            preserve_keys: false,
        );

        $this->assertSame([$testLocation], $sortedTestLocations);
    }

    public function test_it_detects_precision_boundary(): void
    {
        $testLocations = [
            new TestLocation('', '', 0.124),
            new TestLocation('', '', 0.125),
            new TestLocation('', '', 0.499),
            new TestLocation('', '', 0.500),
            new TestLocation('', '', 1.499),
            new TestLocation('', '', 1.500),
            new TestLocation('', '', 3.999),
            new TestLocation('', '', 4.000),
        ];

        $sortedTestLocations = iterator_to_array(
            TestLocationBucketSorter::bucketSort(array_reverse($testLocations)),
            preserve_keys: false,
        );

        $this->assertSame($testLocations, $sortedTestLocations);
    }

    public function test_it_detects_second_precision_boundary(): void
    {
        $testLocation1 = new TestLocation('', '', 0.124);
        $testLocation2 = new TestLocation('', '', 0.125);

        $sortedTestLocations = iterator_to_array(
            TestLocationBucketSorter::bucketSort([$testLocation2, $testLocation1]),
            preserve_keys: false,
        );

        $this->assertSame([$testLocation1, $testLocation2], $sortedTestLocations);
    }

    /**
     * @param list<float|null> $times
     * @param list<float|null> $expectedTimes
     */
    #[DataProvider('fastestFirstProvider')]
    public function test_it_puts_the_fastest_test_location_first(
        array $times,
        array $expectedTimes,
    ): void {
        /** @var non-empty-array<TestLocation> $testLocations */
        $testLocations = array_map(
            static fn (?float $time): TestLocation => new TestLocation('', '', $time),
            $times,
        );

        $actualTimes = take(TestLocationBucketSorter::bucketSort($testLocations))
            ->cast(static fn (TestLocation $location): ?float => $location->getExecutionTime())
            ->toList()
        ;

        $this->assertSame($expectedTimes, $actualTimes);
    }

    public static function fastestFirstProvider(): iterable
    {
        yield 'within a 4 seconds bucket' => [
            [11.0, 8.1],
            [8.1, 11.0],
        ];

        yield 'within an eighth of a second bucket' => [
            [0.1, 0.01],
            [0.01, 0.1],
        ];

        // Only the fastest test is moved to the front, the rest of the bucket stays unsorted
        yield 'fastest test added last' => [
            [0.1, 0.05, 0.01],
            [0.01, 0.1, 0.05],
        ];

        yield 'fastest test added first' => [
            [0.01, 0.1, 0.05],
            [0.01, 0.1, 0.05],
        ];

        yield 'test without execution time added last' => [
            [0.05, null],
            [null, 0.05],
        ];

        yield 'test without execution time added first' => [
            [null, 0.05],
            [null, 0.05],
        ];
    }

    public function test_it_keeps_the_order_of_test_locations_with_the_same_time(): void
    {
        $testLocation1 = new TestLocation('first', '', 0.05);
        $testLocation2 = new TestLocation('second', '', 0.05);

        $sortedTestLocations = iterator_to_array(
            TestLocationBucketSorter::bucketSort([$testLocation1, $testLocation2]),
            preserve_keys: false,
        );

        $this->assertSame([$testLocation1, $testLocation2], $sortedTestLocations);
    }

    /**
     * @param ArrayIterator<array-key, TestLocation> $uniqueTestLocations
     */
    #[DataProvider('locationsArrayProvider')]
    public function test_it_sorts_correctly(ArrayIterator $uniqueTestLocations): void
    {
        /** @var non-empty-array<TestLocation> $uniqueTestLocations */
        $uniqueTestLocations = $uniqueTestLocations->getArrayCopy();

        $sortedTestLocations = iterator_to_array(
            TestLocationBucketSorter::bucketSort($uniqueTestLocations),
            preserve_keys: false,
        );

        $this->assertTrue(
            self::areConstraintsOrderValid($sortedTestLocations),
            'Bucket sort failed order check',
        );
    }

    /**
     * Sanity check
     *
     * @param ArrayIterator<array-key, TestLocation> $uniqueTestLocations
     */
    #[DataProvider('locationsArrayProvider')]
    public function test_quicksort_sorts_correctly(ArrayIterator $uniqueTestLocations): void
    {
        $uniqueTestLocations = $uniqueTestLocations->getArrayCopy();

        self::quicksort($uniqueTestLocations);

        $this->assertTrue(
            self::areConstraintsOrderValid($uniqueTestLocations),
            'Quicksort failed order check',
        );
    }

    /**
     * @param ArrayIterator<array-key, TestLocation> $uniqueTestLocations
     */
    #[DataProvider('locationsArrayProvider')]
    public function test_it_sorts_faster_than_quicksort(ArrayIterator $uniqueTestLocations): void
    {
        if (extension_loaded('xdebug') || PHP_SAPI === 'phpdbg') {
            $this->markTestSkipped('Benchmarks under xdebug or phpdbg are brittle');
        }

        $uniqueTestLocations = $uniqueTestLocations->getArrayCopy();

        /** @var non-empty-array<TestLocation> $uniqueTestLocations */
        if (self::areConstraintsOrderValid($uniqueTestLocations)) {
            // Ignore silently as to not pollute to the log.
            $this->expectNotToPerformAssertions();

            return;
        }

        $tries = 100;

        // Benchmark bucket sort
        $totalBucketSort = 0;

        for ($i = 0; $i < $tries; ++$i) {
            $start = microtime(as_float: true);
            $dummy = iterator_to_array(
                TestLocationBucketSorter::bucketSort($uniqueTestLocations),
                preserve_keys: false,
            );
            $totalBucketSort += microtime(as_float: true) - $start;
        }

        // Benchmark quicksort
        $totalQuickSort = 0;

        for ($i = 0; $i < $tries; ++$i) {
            $start = microtime(as_float: true);
            // Updates by reference
            $locationsCopy = $uniqueTestLocations;
            self::quicksort($locationsCopy);
            $totalQuickSort += microtime(as_float: true) - $start;
        }

        $this->assertGreaterThanOrEqual(self::EPSILON, self::getRelativeError($totalQuickSort, $totalBucketSort));
    }

    public static function locationsArrayProvider(): iterable
    {
        $locations = array_map(
            static fn (float $executionTime): TestLocation => new TestLocation('', '', $executionTime),
            JUnitTimes::JUNIT_TIMES,
        );

        yield 'Ten times the minimal amount of locations' => [new ArrayIterator(array_slice($locations, 0, TestRunOrderResolver::USE_BUCKET_SORT_AFTER * 10))];

        yield 'All locations' => [new ArrayIterator($locations)];
    }

    /**
     * Finds relative error.
     *
     * @see https://floating-point-gui.de/errors/comparison/
     * @see https://stackoverflow.com/questions/4915462/how-should-i-do-floating-point-comparison
     */
    private static function getRelativeError(float $a, float $b): float
    {
        // We do not expect A or B to be extremely small or large: these are edge cases,
        // and they will need special handling which we avoid simplicity sake.
        self::assertGreaterThan(self::EPSILON, abs($a));
        self::assertGreaterThan(self::EPSILON, abs($b));

        return abs($a - $b) / (abs($a) + abs($b));
    }

    /**
     * @param TestLocation[] $uniqueTestLocations
     */
    private static function quicksort(array &$uniqueTestLocations): void
    {
        usort(
            $uniqueTestLocations,
            static fn (TestLocation $a, TestLocation $b): int => $a->getExecutionTime() <=> $b->getExecutionTime(),
        );
    }

    /**
     * We assume locations should be ordered within an order of magnitude.
     *
     * @param TestLocation[] $sortedTestLocations
     */
    private static function areConstraintsOrderValid(array $sortedTestLocations): bool
    {
        // Minimal precision: there's no sort below this number
        $minimalPrecisionTime = 0.125;
        $lastSeenTime = null;

        foreach ($sortedTestLocations as $location) {
            if ($lastSeenTime === null) {
                // Don't enable checks unless a to-be-sorted value is seen
                if ($location->getExecutionTime() > $minimalPrecisionTime) {
                    $lastSeenTime = $location->getExecutionTime();
                }

                continue;
            }

            // Previously seen time must not be 10 times as large as current
            if ($lastSeenTime / $location->getExecutionTime() > 10.) {
                return false;
            }

            $lastSeenTime = $location->getExecutionTime();
        }

        return true;
    }
}
