<?php

namespace Tests\Unit;

use App\Enums\PtkpStatus;
use App\Services\Pph21Calculator;
use PHPUnit\Framework\TestCase;

class Pph21CalculatorTest extends TestCase
{
    private Pph21Calculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new Pph21Calculator;
    }

    public function test_ter_category_follows_ptkp_status(): void
    {
        $this->assertSame(['tax' => 200_000, 'rate' => 2.0], $this->calculator->monthly(PtkpStatus::Tk0, 10_000_000));
        $this->assertSame(['tax' => 150_000, 'rate' => 1.5], $this->calculator->monthly(PtkpStatus::K1, 10_000_000));
        $this->assertSame(['tax' => 150_000, 'rate' => 1.5], $this->calculator->monthly(PtkpStatus::K3, 10_000_000));
        $this->assertSame(0, $this->calculator->monthly(PtkpStatus::Tk0, 5_400_000)['tax']);
        $this->assertSame(0.25, $this->calculator->terRate(PtkpStatus::Tk0, 5_400_001));
        $this->assertSame(34.0, $this->calculator->terRate(PtkpStatus::Tk0, 2_000_000_000));
    }

    public function test_every_ter_table_is_sorted_and_ends_open(): void
    {
        foreach (Pph21Calculator::TER_MONTHLY as $category => $rows) {
            $limits = array_column(array_slice($rows, 0, -1), 0);
            $sorted = $limits;
            sort($sorted);

            $this->assertSame($sorted, $limits, "Tabel TER {$category} harus urut.");
            $this->assertNull($rows[array_key_last($rows)][0], "Baris terakhir TER {$category} harus tanpa batas.");
        }
    }

    public function test_ptkp_amounts(): void
    {
        $this->assertSame(54_000_000, PtkpStatus::Tk0->annualAmount());
        $this->assertSame(63_000_000, PtkpStatus::K1->annualAmount());
        $this->assertSame(72_000_000, PtkpStatus::K3->annualAmount());
    }

    public function test_annual_tax_uses_position_cost_ptkp_and_progressive_rates(): void
    {
        $this->assertSame(2_880_000, $this->calculator->annual(PtkpStatus::Tk0, 120_000_000, 2_400_000));
        $this->assertSame(44_000_000, $this->calculator->annual(PtkpStatus::Tk0, 360_000_000, 0));
        $this->assertSame(0, $this->calculator->annual(PtkpStatus::K0, 50_000_000, 0));
    }

    public function test_daily_worker_tax(): void
    {
        $this->assertSame(0, $this->calculator->daily(2_800_000, 7));
        $this->assertSame(15_000, $this->calculator->daily(3_000_000, 6));
        $this->assertNull($this->calculator->daily(15_000_000, 5));
    }
}
