<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class UiSentenceCaseTest extends TestCase
{
    public function test_shared_labels_and_titles_use_title_case_without_damaging_acronyms(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-page-header title="page title" />
            <x-field label="contact / PIC" for="field"><input id="field"></x-field>
            <x-status value="pending_acceptance" label="pending acceptance" />
            <x-status value="pending_acceptance" />
            <x-empty-state title="empty state" />
            <x-record-header back-href="#" back-label="all records" avatar="UI" title="record title" />
        BLADE);

        $this->assertStringContainsString('Page Title', $html);
        $this->assertStringContainsString('Contact / PIC', $html);
        $this->assertStringContainsString('Pending Acceptance', $html);
        $this->assertStringContainsString('Empty State', $html);
        $this->assertStringContainsString('All Records', $html);
        $this->assertStringContainsString('Record Title', $html);
    }
}
