<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Enums\CandidateStage;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Candidate;
use App\Services\RecruitmentService;
use Filament\Resources\Pages\CreateRecord;
use Livewire\Attributes\Url;

class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    /**
     * Dibuka dari kandidat yang diterima (menu Rekrutmen): data diri diisi otomatis.
     */
    #[Url(as: 'kandidat')]
    public ?int $candidateId = null;

    protected function afterFill(): void
    {
        $candidate = $this->hiredCandidate();

        if ($candidate === null) {
            return;
        }

        $this->form->fill([
            ...$this->form->getRawState(),
            'name' => $candidate->name,
            'email' => $candidate->email,
            'phone' => $candidate->phone,
            'department_id' => $candidate->department_id,
            'join_date' => $candidate->planned_join_date?->toDateString(),
        ]);
    }

    protected function afterCreate(): void
    {
        $candidate = $this->hiredCandidate();

        if ($candidate !== null) {
            app(RecruitmentService::class)->linkEmployee($candidate, $this->record, auth()->user());
        }
    }

    private function hiredCandidate(): ?Candidate
    {
        if ($this->candidateId === null || ! auth()->user()->isHrd()) {
            return null;
        }

        return Candidate::query()
            ->whereKey($this->candidateId)
            ->where('stage', CandidateStage::Hired)
            ->whereNull('employee_id')
            ->first();
    }
}
