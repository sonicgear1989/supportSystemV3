<?php

namespace App\Domain\Reporting\Enums;

enum ReportType: string
{
    case CaseSummary = 'case-summary';
    case CaseResponse = 'case-response';
    case JobSummary = 'job-summary';
    case JobSummaryInternal = 'job-summary-internal';
    case MonthlyByCase = 'monthly-by-case';
    case MonthlyByJob = 'monthly-by-job';

    public function label(): string
    {
        return match ($this) {
            self::CaseSummary => 'Case Summary',
            self::CaseResponse => 'Case Response',
            self::JobSummary => 'Job Summary',
            self::JobSummaryInternal => 'Job Summary — Internal',
            self::MonthlyByCase => 'Monthly Service By Case',
            self::MonthlyByJob => 'Monthly Service By Job',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::CaseSummary => 'Case ownership, state and customer detail for the selected period.',
            self::CaseResponse => 'Acknowledgement time and first-response performance by case.',
            self::JobSummary => 'Customer-facing work, duration and acceptance summary.',
            self::JobSummaryInternal => 'Operational job detail including remarks, discounts and engineer.',
            self::MonthlyByCase => 'Printable monthly record grouped around customer cases.',
            self::MonthlyByJob => 'Printable monthly record grouped around completed job sheets.',
        };
    }

    public function format(): string
    {
        return match ($this) {
            self::MonthlyByCase, self::MonthlyByJob => 'pdf',
            default => 'xlsx',
        };
    }

    public function group(): string
    {
        return $this->format() === 'pdf' ? 'Monthly PDF' : 'Spreadsheet';
    }

    public function isInternal(): bool
    {
        return $this === self::JobSummaryInternal;
    }

    public function isCaseReport(): bool
    {
        return in_array($this, [self::CaseSummary, self::CaseResponse, self::MonthlyByCase], true);
    }

    public function isMonthly(): bool
    {
        return in_array($this, [self::MonthlyByCase, self::MonthlyByJob], true);
    }
}
