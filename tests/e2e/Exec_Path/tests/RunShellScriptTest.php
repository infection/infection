<?php

declare(strict_types=1);

namespace ExecPath\Test;

use ExecPath\RunShellScript;
use PHPUnit\Framework\TestCase;

final class RunShellScriptTest extends TestCase
{
    public function test_hello(): void
    {
    	$runner = new RunShellScript();
    	$this->assertSame('Program finished with flying colors!', $runner->hello());
    }
}
