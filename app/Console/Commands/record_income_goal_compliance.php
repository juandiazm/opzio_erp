<?php

namespace App\Console\Commands;

use App\Models\income;
use App\Models\income_advance;
use App\Models\income_goal;
use App\Models\income_goal_result;
use App\Models\income_payment;
use App\traits\incomes_trait;
use Carbon\Carbon;
use Illuminate\Console\Command;

class record_income_goal_compliance extends Command
{
    use incomes_trait;

    protected $signature = 'income-goals:record-compliance {--backfill : Record completed cycles from the first paid income}';

    protected $description = 'Record the results of completed income goal cycles';

    public function __construct()
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $isBackfill = (bool) $this->option('backfill');
        $closedThrough = Carbon::today(config('app.timezone'))->startOfMonth()->subDay()->endOfDay();
        $closedMonth = $isBackfill ? null : $closedThrough->copy()->startOfMonth();
        $firstIncomeDate = null;

        if ($isBackfill) {
            $firstIncomeDate = $this->getFirstIncomeDate();
            if ($firstIncomeDate === null || $firstIncomeDate->greaterThan($closedThrough)) {
                $this->info('No hay ingresos cobrados anteriores al último mes cerrado para iniciar el retroactivo.');

                return self::SUCCESS;
            }
        }

        $createdCount = 0;
        $goals = income_goal::query()->orderBy('id')->get();

        foreach ($goals as $goal) {
            $createdCount += $this->recordGoalPeriods(
                $goal,
                $closedThrough,
                $closedMonth,
                $firstIncomeDate
            );
        }

        $this->info("Se crearon {$createdCount} registros de cumplimiento de metas.");

        return self::SUCCESS;
    }

    private function recordGoalPeriods(
        income_goal $goal,
        Carbon $closedThrough,
        ?Carbon $closedMonth,
        ?Carbon $firstIncomeDate
    ): int {
        if (!$goal->start_date || !$goal->end_date || (int) $goal->frequency_months < 1) {
            $this->warn("Se omitió la meta {$goal->id}: le falta un rango o una frecuencia válida.");

            return 0;
        }

        $rangeStart = Carbon::parse($goal->start_date);
        $rangeEnd = Carbon::parse($goal->end_date);
        if ($rangeStart->day !== 1 || $rangeEnd->day !== $rangeEnd->copy()->endOfMonth()->day) {
            $this->warn("Se omitió la meta {$goal->id}: el rango no cubre meses completos.");

            return 0;
        }

        $frequencyMonths = (int) $goal->frequency_months;
        $goalStart = $rangeStart->startOfMonth();
        $goalEnd = $rangeEnd->endOfDay();
        $totalMonths = (($goalEnd->year - $goalStart->year) * 12)
            + ($goalEnd->month - $goalStart->month) + 1;

        if ($totalMonths % $frequencyMonths !== 0) {
            $this->warn("Se omitió la meta {$goal->id}: el rango no completa ciclos de {$frequencyMonths} meses.");

            return 0;
        }

        $createdCount = 0;
        $cycleCount = intdiv($totalMonths, $frequencyMonths);

        for ($cycleIndex = 0; $cycleIndex < $cycleCount; $cycleIndex++) {
            $periodStart = $goalStart->copy()->addMonths($cycleIndex * $frequencyMonths);
            $periodEnd = $periodStart->copy()
                ->addMonths($frequencyMonths)
                ->subDay()
                ->endOfDay();

            if ($periodEnd->greaterThan($goalEnd) || $periodEnd->greaterThan($closedThrough)) {
                break;
            }

            if ($firstIncomeDate !== null
                && $periodEnd->lessThan($firstIncomeDate->copy()->startOfMonth())) {
                continue;
            }

            if ($closedMonth !== null && $periodEnd->format('Y-m') !== $closedMonth->format('Y-m')) {
                continue;
            }

            $attributes = [
                'income_goal_id' => $goal->id,
                'period_start_date' => $periodStart->format('Y-m-d'),
            ];
            if (income_goal_result::query()->where($attributes)->exists()) {
                continue;
            }

            $paidEntries = $this->Income_StatisticGetPaidEntriesByDateRange($periodStart, $periodEnd);
            $actualAmount = round((float) $paidEntries->sum('amount'), 2);

            $result = income_goal_result::firstOrCreate($attributes, [
                'frequency_months' => $frequencyMonths,
                'period_end_date' => $periodEnd->format('Y-m-d'),
                'target_amount' => $goal->target_amount,
                'actual_amount' => $actualAmount,
            ]);

            if ($result->wasRecentlyCreated) {
                $createdCount++;
            }
        }

        return $createdCount;
    }

    private function getFirstIncomeDate(): ?Carbon
    {
        $eligibleIncomes = function ($query) {
            $query->whereNotIn('state', [1])->whereNull('deleted_at');
        };

        $firstDates = collect([
            income_advance::query()
                ->whereHas('income', $eligibleIncomes)
                ->min('payment_date'),
            income_payment::query()
                ->where('payment_state', 1)
                ->whereHas('income', $eligibleIncomes)
                ->min('payment_date'),
            income::query()
                ->whereIn('state', [3, 4])
                ->where('payment_state', 1)
                ->whereDoesntHave('income_advances')
                ->whereDoesntHave('income_payments', function ($query) {
                    $query->where('payment_state', 1);
                })
                ->min('payment_date'),
        ])->filter(function ($date) {
            return $date !== null && $date !== '';
        })->sort();

        $firstDate = $firstDates->first();

        return $firstDate !== null ? Carbon::parse($firstDate)->startOfDay() : null;
    }
}
