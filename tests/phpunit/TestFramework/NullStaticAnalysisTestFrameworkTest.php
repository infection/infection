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

namespace Infection\Tests\TestFramework;

use Infection\TestFramework\Contracts\InitialRunResults;
use Infection\TestFramework\Contracts\TestFramework;
use Infection\TestFramework\NullStaticAnalysisTestFramework;
use Infection\Tests\Mutant\MutantBuilder;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NullStaticAnalysisTestFramework::class)]
final class NullStaticAnalysisTestFrameworkTest extends TestCase
{
    private TestFramework $testFramework;

    #[Override]
    protected function setUp(): void
    {
        $this->testFramework = new NullStaticAnalysisTestFramework();
    }

    public function test_it_has_no_initial_analysis_to_run(): void
    {
        $this->testFramework->checkRequirements();

        $this->assertSame('None', $this->testFramework->getName());
        $this->assertSame('', $this->testFramework->getVersion());
        $this->assertEquals(new InitialRunResults('', memoryUsage: null), $this->testFramework->executeInitialRun());
    }

    public function test_it_cannot_create_a_mutant_process(): void
    {
        $mutant = MutantBuilder::withMinimalTestData()
            ->build()
        ;

        $this->expectExceptionObject(
            new LogicException('Cannot create a mutant process when static analysis is disabled.'),
        );

        $this->testFramework->test($mutant);
    }
}
