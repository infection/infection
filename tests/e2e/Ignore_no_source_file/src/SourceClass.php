<?php

declare(strict_types=1);

namespace Infection\E2ETests\Ignore_no_source_file;

class SourceClass
{
    public function hello(): string
    {
        return 'hello';
    }
}
