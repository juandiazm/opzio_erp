<?php

namespace App\Services;

use App\Models\client;
use App\Models\income;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class ClientAccountStatementService
{
    private const INCOME_COLUMNS = [
        'id',
        'client_id',
        'state',
        'unique_id',
        'bill_name',
        'client_identification',
        'client_name',
        'description',
        'total',
        'bill_final_value',
        'payment_state',
        'timely_payment',
        'cutoff_date',
        'created_at',
    ];

    public function summarizeForClients(array $clientIds, Carbon $asOf): array
    {
        $clientIds = array_values(array_filter(
            array_unique(array_map('intval', $clientIds)),
            function ($clientId) {
                return $clientId > 0;
            }
        ));
        $summary = [];

        foreach ($clientIds as $clientId) {
            $summary[$clientId] = [
                'pending_total' => 0.0,
                'overdue_total' => 0.0,
            ];
        }

        if ($clientIds === []) {
            return $summary;
        }

        $incomes = $this->approvedIncomesQuery($clientIds)->get(self::INCOME_COLUMNS);

        foreach ($incomes as $income) {
            $balance = $this->outstandingBalance($income);
            if ($balance <= 0) {
                continue;
            }

            $clientId = (int) $income->client_id;
            $summary[$clientId]['pending_total'] += $balance;

            if ($this->isOverdue($income, $asOf)) {
                $summary[$clientId]['overdue_total'] += $balance;
            }
        }

        foreach ($summary as &$totals) {
            $totals['pending_total'] = round($totals['pending_total'], 2);
            $totals['overdue_total'] = round($totals['overdue_total'], 2);
        }
        unset($totals);

        return $summary;
    }

    public function buildStatement(client $client, Carbon $asOf): array
    {
        $overdueIncomes = [];
        $pendingIncomes = [];
        $incomes = $this->approvedIncomesQuery([(int) $client->id])
            ->orderBy('cutoff_date', 'asc')
            ->orderBy('id', 'asc')
            ->get(self::INCOME_COLUMNS);

        foreach ($incomes as $income) {
            $balance = $this->outstandingBalance($income);
            if ($balance <= 0) {
                continue;
            }

            $statementIncome = $this->mapStatementIncome($income, $balance, $asOf);
            if ($this->isOverdue($income, $asOf)) {
                $overdueIncomes[] = $statementIncome;
            } else {
                $pendingIncomes[] = $statementIncome;
            }
        }

        $overdueTotal = $this->sumOutstanding($overdueIncomes);
        $notOverdueTotal = $this->sumOutstanding($pendingIncomes);

        return [
            'statement_date' => $asOf->format('Y-m-d'),
            'overdue_incomes' => $overdueIncomes,
            'pending_incomes' => $pendingIncomes,
            'overdue_total' => $overdueTotal,
            'not_overdue_total' => $notOverdueTotal,
            'pending_total' => round($overdueTotal + $notOverdueTotal, 2),
            'invoice_count' => count($overdueIncomes) + count($pendingIncomes),
        ];
    }

    private function approvedIncomesQuery(array $clientIds): Builder
    {
        return income::query()
            ->whereIn('client_id', $clientIds)
            ->where('state', 2)
            ->withSum('income_advances as advances_paid', 'amount')
            ->withSum([
                'income_payments as payments_paid' => function (Builder $query) {
                    $query->where('payment_state', 1);
                },
            ], 'total');
    }

    private function outstandingBalance(income $income): float
    {
        if ($this->isPaid($income)) {
            return 0.0;
        }

        $paidAmount = (float) ($income->advances_paid ?? 0)
            + (float) ($income->payments_paid ?? 0);

        return round(max($this->invoiceTotal($income) - $paidAmount, 0), 2);
    }

    private function invoiceTotal(income $income): float
    {
        return (float) $income->total;
    }

    private function isPaid(income $income): bool
    {
        return in_array((int) $income->state, [3, 4], true)
            && (int) $income->payment_state === 1
            && is_numeric($income->bill_final_value)
            && (float) $income->bill_final_value > 0;
    }

    private function isOverdue(income $income, Carbon $asOf): bool
    {
        if (!$income->cutoff_date) {
            return false;
        }

        return Carbon::parse($income->cutoff_date)
            ->startOfDay()
            ->lessThan($asOf->copy()->startOfDay());
    }

    private function mapStatementIncome(income $income, float $balance, Carbon $asOf): array
    {
        $today = $asOf->copy()->startOfDay();
        $timelyPayment = $income->timely_payment
            ? Carbon::parse($income->timely_payment)->startOfDay()
            : null;
        $overdue = $this->isOverdue($income, $asOf);
        $daysOverdue = $overdue && $timelyPayment && $timelyPayment->lessThan($today)
            ? (int) $timelyPayment->diffInDays($today)
            : 0;
        $invoiceNumber = trim((string) $income->bill_name);

        return [
            'number' => $invoiceNumber !== '' ? $invoiceNumber : substr((string) $income->unique_id, -10),
            'unique_id' => $income->unique_id,
            'description' => trim(strip_tags((string) $income->description)),
            'issue_date' => $income->created_at
                ? Carbon::parse($income->created_at)->format('Y-m-d')
                : null,
            'timely_payment' => $timelyPayment ? $timelyPayment->format('Y-m-d') : null,
            'cutoff_date' => $income->cutoff_date
                ? Carbon::parse($income->cutoff_date)->format('Y-m-d')
                : null,
            'total_amount' => round($this->invoiceTotal($income), 2),
            'paid_amount' => round(max($this->invoiceTotal($income) - $balance, 0), 2),
            'balance_pending' => $balance,
            'days_overdue' => $daysOverdue,
        ];
    }

    private function sumOutstanding(array $incomes): float
    {
        return round(array_sum(array_column($incomes, 'balance_pending')), 2);
    }
}
