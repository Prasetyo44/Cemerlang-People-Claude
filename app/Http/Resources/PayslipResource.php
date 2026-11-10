<?php

namespace App\Http\Resources;

use App\Models\PayrollLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PayrollLine
 */
class PayslipResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'period_label' => $this->payrollRun->periodLabel(),
            'period_start' => $this->payrollRun->period_start->toDateString(),
            'period_end' => $this->payrollRun->period_end->toDateString(),
            'pay_date' => $this->payrollRun->pay_date->toDateString(),
            'status' => $this->payrollRun->status->value,
            'status_label' => $this->payrollRun->status->getLabel(),
            'days_worked' => $this->days_worked,
            'earnings' => [
                'base_pay' => $this->base_pay,
                'fixed_allowance' => $this->fixed_allowance,
                'extra_allowance' => $this->extra_allowance,
                'extra_allowance_note' => $this->extra_allowance_note,
                'overtime_hours' => $this->overtime_hours,
                'overtime_pay' => $this->overtime_pay,
                'meal_allowance' => $this->meal_allowance,
                'holiday_bonus' => $this->holiday_bonus,
                'holiday_name' => $this->payrollRun->holiday_name,
                'adjustment' => $this->adjustment_addition,
                'total' => $this->gross_pay,
            ],
            'deductions' => [
                'bpjs_health' => $this->bpjs_health_employee,
                'bpjs_jht' => $this->bpjs_jht_employee,
                'bpjs_jp' => $this->bpjs_jp_employee,
                'pph21' => $this->pph21,
                'deduction' => $this->deduction,
                'deduction_note' => $this->deduction_note,
                'cooperative' => $this->cooperative_deduction,
                'adjustment' => $this->adjustment_deduction,
                'loan' => $this->loan_deduction,
                'total' => $this->totalDeductions(),
            ],
            'net_pay' => $this->net_pay,
            'bank_account_number' => $this->bank_account_number,
        ];
    }
}
