<?php

namespace App\Services;

use App\Enums\PtkpStatus;

/**
 * PPh 21 pegawai sesuai PP 58/2023 dan PMK 168/2023:
 * - Januari–November dan pegawai harian memakai Tarif Efektif Rata-rata (TER).
 * - Masa pajak terakhir (Desember) dihitung ulang setahun dengan tarif Pasal 17, dikurangi PPh 21 yang sudah dipotong.
 *
 * Tabel di bawah disalin dari lampiran PP 58/2023. Bila peraturan berubah, cukup ubah tabel ini (lihat tes Pph21CalculatorTest).
 */
class Pph21Calculator
{
    /**
     * Batas atas penghasilan bruto sebulan (rupiah) => tarif persen. Baris terakhir (null) berlaku untuk sisanya.
     *
     * @var array<string, list<array{0: int|null, 1: float}>>
     */
    public const TER_MONTHLY = [
        'A' => [
            [5_400_000, 0], [5_650_000, 0.25], [5_950_000, 0.5], [6_300_000, 0.75], [6_750_000, 1], [7_500_000, 1.25],
            [8_550_000, 1.5], [9_650_000, 1.75], [10_050_000, 2], [10_350_000, 2.25], [10_700_000, 2.5], [11_050_000, 3],
            [11_600_000, 3.5], [12_500_000, 4], [13_750_000, 5], [15_100_000, 6], [16_950_000, 7], [19_750_000, 8],
            [24_150_000, 9], [26_450_000, 10], [28_000_000, 11], [30_050_000, 12], [32_400_000, 13], [35_400_000, 14],
            [39_100_000, 15], [43_850_000, 16], [47_800_000, 17], [51_400_000, 18], [56_300_000, 19], [62_200_000, 20],
            [68_600_000, 21], [77_500_000, 22], [89_000_000, 23], [103_000_000, 24], [125_000_000, 25], [157_000_000, 26],
            [206_000_000, 27], [337_000_000, 28], [454_000_000, 29], [550_000_000, 30], [695_000_000, 31], [910_000_000, 32],
            [1_400_000_000, 33], [null, 34],
        ],
        'B' => [
            [6_200_000, 0], [6_500_000, 0.25], [6_850_000, 0.5], [7_300_000, 0.75], [9_200_000, 1], [10_750_000, 1.5],
            [11_250_000, 2], [11_600_000, 2.5], [12_600_000, 3], [13_600_000, 4], [14_950_000, 5], [16_400_000, 6],
            [18_450_000, 7], [21_850_000, 8], [26_000_000, 9], [27_700_000, 10], [29_350_000, 11], [31_450_000, 12],
            [33_950_000, 13], [37_100_000, 14], [41_100_000, 15], [45_800_000, 16], [49_500_000, 17], [53_800_000, 18],
            [58_500_000, 19], [64_000_000, 20], [71_000_000, 21], [80_000_000, 22], [93_000_000, 23], [109_000_000, 24],
            [129_000_000, 25], [163_000_000, 26], [211_000_000, 27], [374_000_000, 28], [459_000_000, 29], [555_000_000, 30],
            [704_000_000, 31], [957_000_000, 32], [1_405_000_000, 33], [null, 34],
        ],
        'C' => [
            [6_600_000, 0], [6_950_000, 0.25], [7_350_000, 0.5], [7_800_000, 0.75], [8_850_000, 1], [9_800_000, 1.25],
            [10_950_000, 1.5], [11_200_000, 1.75], [12_050_000, 2], [12_950_000, 3], [14_150_000, 4], [15_550_000, 5],
            [17_050_000, 6], [19_500_000, 7], [22_700_000, 8], [26_600_000, 9], [28_100_000, 10], [30_100_000, 11],
            [32_600_000, 12], [35_400_000, 13], [38_900_000, 14], [43_000_000, 15], [47_400_000, 16], [51_200_000, 17],
            [55_800_000, 18], [60_400_000, 19], [66_700_000, 20], [74_500_000, 21], [83_200_000, 22], [95_600_000, 23],
            [110_000_000, 24], [134_000_000, 25], [169_000_000, 26], [221_000_000, 27], [390_000_000, 28], [463_000_000, 29],
            [561_000_000, 30], [709_000_000, 31], [965_000_000, 32], [1_419_000_000, 33], [null, 34],
        ],
    ];

    /**
     * Tarif Pasal 17 setahun: batas atas PKP => tarif persen.
     *
     * @var list<array{0: int|null, 1: float}>
     */
    public const ANNUAL_BRACKETS = [
        [60_000_000, 5], [250_000_000, 15], [500_000_000, 25], [5_000_000_000, 30], [null, 35],
    ];

    /**
     * TER harian: sampai Rp450.000 sehari 0%, di atasnya sampai Rp2.500.000 sehari 0,5%.
     */
    public const DAILY_TAX_FREE_LIMIT = 450_000;

    public const DAILY_TER_RATE = 0.5;

    public const DAILY_TER_MAX = 2_500_000;

    public const POSITION_COST_RATE = 5;

    public const POSITION_COST_ANNUAL_MAX = 6_000_000;

    public function terRate(PtkpStatus $status, int $monthlyGross): float
    {
        foreach (self::TER_MONTHLY[$status->terCategory()] as [$upperLimit, $rate]) {
            if ($upperLimit === null || $monthlyGross <= $upperLimit) {
                return (float) $rate;
            }
        }

        return 0.0;
    }

    /**
     * @return array{tax: int, rate: float}
     */
    public function monthly(PtkpStatus $status, int $monthlyGross): array
    {
        $rate = $this->terRate($status, $monthlyGross);

        return ['tax' => intdiv($monthlyGross * (int) round($rate * 100), 10_000), 'rate' => $rate];
    }

    /**
     * PPh 21 pegawai harian dari rata-rata upah per hari. Di atas Rp2.500.000 sehari kembali ke TER bulanan, ditandai lewat null.
     */
    public function daily(int $gross, int $days): ?int
    {
        if ($days <= 0 || $gross <= 0) {
            return 0;
        }

        $perDay = intdiv($gross, $days);

        if ($perDay <= self::DAILY_TAX_FREE_LIMIT) {
            return 0;
        }

        if ($perDay > self::DAILY_TER_MAX) {
            return null;
        }

        return intdiv($gross * (int) round(self::DAILY_TER_RATE * 100), 10_000);
    }

    /**
     * PPh 21 setahun untuk masa pajak terakhir.
     *
     * @param  int  $annualGross  Bruto setahun (termasuk bulan ini)
     * @param  int  $annualPensionContribution  Iuran JHT + JP yang dibayar pegawai setahun
     * @param  int  $months  Jumlah bulan bekerja dalam tahun pajak; batas biaya jabatan Rp500.000 per bulan
     */
    public function annual(PtkpStatus $status, int $annualGross, int $annualPensionContribution, int $months = 12): int
    {
        return $this->annualBreakdown($status, $annualGross, $annualPensionContribution, $months)['tax'];
    }

    /**
     * Rincian perhitungan setahun, urut seperti baris 8–17 formulir 1721-A1.
     *
     * @return array{gross: int, position_cost: int, pension: int, net: int, ptkp: int, taxable_income: int, tax: int}
     */
    public function annualBreakdown(PtkpStatus $status, int $annualGross, int $annualPensionContribution, int $months = 12): array
    {
        $positionCostMax = intdiv(self::POSITION_COST_ANNUAL_MAX, 12) * max(1, min(12, $months));
        $positionCost = min(intdiv($annualGross * self::POSITION_COST_RATE, 100), $positionCostMax);
        $net = $annualGross - $positionCost - $annualPensionContribution;
        $ptkp = $status->annualAmount();
        $taxableIncome = intdiv(max(0, $net - $ptkp), 1000) * 1000;

        $tax = 0;
        $lowerLimit = 0;

        foreach (self::ANNUAL_BRACKETS as [$upperLimit, $rate]) {
            $slice = min($taxableIncome, $upperLimit ?? PHP_INT_MAX) - $lowerLimit;

            if ($slice <= 0) {
                break;
            }

            $tax += intdiv($slice * (int) $rate, 100);
            $lowerLimit = (int) $upperLimit;
        }

        return [
            'gross' => $annualGross,
            'position_cost' => $positionCost,
            'pension' => $annualPensionContribution,
            'net' => $net,
            'ptkp' => $ptkp,
            'taxable_income' => $taxableIncome,
            'tax' => $tax,
        ];
    }
}
