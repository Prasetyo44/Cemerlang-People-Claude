<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Jenis evaluasi: akhir masa percobaan atau akhir kontrak (PKWT).
 */
enum EvaluationKind: string implements HasLabel
{
    case Probation = 'percobaan';
    case ContractEnd = 'akhir_kontrak';

    public function getLabel(): string
    {
        return match ($this) {
            self::Probation => 'Akhir masa percobaan',
            self::ContractEnd => 'Akhir kontrak',
        };
    }

    /**
     * Pilihan rekomendasi/keputusan yang cocok untuk jenis evaluasi ini.
     *
     * @return list<EvaluationOutcome>
     */
    public function outcomes(): array
    {
        return match ($this) {
            self::Probation => [EvaluationOutcome::Pass, EvaluationOutcome::ExtendProbation, EvaluationOutcome::End],
            self::ContractEnd => [EvaluationOutcome::RenewContract, EvaluationOutcome::MakePermanent, EvaluationOutcome::End],
        };
    }
}
