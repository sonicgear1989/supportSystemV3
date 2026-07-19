<?php

namespace Tests\Unit\Support;

use App\Support\UiText;
use PHPUnit\Framework\TestCase;

class UiTextTest extends TestCase
{
    public function test_record_numbers_are_displayed_without_a_hash_prefix(): void
    {
        $this->assertSame('CASE-202607-000001', UiText::recordNumber('CASE-202607-000001'));
        $this->assertSame('JS-2026-000001', UiText::recordNumber('#JS-2026-000001'));
        $this->assertSame('', UiText::recordNumber('  '));
    }
}
