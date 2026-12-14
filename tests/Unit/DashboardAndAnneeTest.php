<?php

namespace Tests\Unit;

use App\Services\DashboardScope;
use App\Support\AnneeUniversitaire;
use PHPUnit\Framework\TestCase;

class DashboardAndAnneeTest extends TestCase
{
    public function test_only_global_dashboard_scope_is_global(): void
    {
        $this->assertTrue((new DashboardScope(DashboardScope::GLOBAL))->isGlobal());
        $this->assertFalse((new DashboardScope(DashboardScope::ETUDIANT))->isGlobal());
        $this->assertFalse((new DashboardScope(DashboardScope::ETUDIANT, []))->isGlobal());
        $this->assertFalse((new DashboardScope(DashboardScope::PARRAIN, [1]))->isGlobal());
        $this->assertFalse((new DashboardScope(DashboardScope::BUREAU, [1]))->isGlobal());
    }

    public function test_annee_universitaire_rejects_invalid_and_out_of_range_years(): void
    {
        foreach (['0000-0001', '0001-0002', '1899-1900', '2101-2102', '2026-2028', '2026', ''] as $invalid) {
            $this->assertNull(AnneeUniversitaire::fromLabel($invalid), "Expected {$invalid} to be rejected.");
        }

        $year = AnneeUniversitaire::fromLabel('2026-2027');
        $this->assertNotNull($year);
        $this->assertSame('2026-2027', $year->label());
        $this->assertSame('2026-09-01', $year->start());
        $this->assertSame('2027-08-31', $year->end());
        $this->assertCount(12, $year->months());
        $this->assertSame('2026-09', $year->months()[0]);
        $this->assertSame('2027-08', $year->months()[11]);
    }
}
