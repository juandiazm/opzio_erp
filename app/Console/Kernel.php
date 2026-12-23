<?php

namespace App\Console;

use App\Jobs\monitor_ai_development_jira_statuses;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('command:send_queued_mails')
            ->cron('*/10 * * * *')
            ->withoutOverlapping(9);
        $schedule->command('notifications:process-sms')
            ->cron('*/10 * * * *')
            ->withoutOverlapping(9);
        $schedule->command('notifications:process-whatsapp')
            ->cron('*/10 * * * *')
            ->withoutOverlapping(9);
        $schedule->command('command:create_month_incomes')->cron('0 8 * * *');
        $schedule->command('command:update_licenses_remaining_days')->cron('0 4 * * *');
        $schedule->command('income-goals:record-compliance')
            ->monthlyOn(1, '00:15')
            ->timezone('America/Bogota')
            ->withoutOverlapping(60);
        $schedule->command('contracts:process-recurrences')
            ->dailyAt('00:05')
            ->withoutOverlapping(30);
        $schedule->command('command:send_pay_remaining')
            ->cron('0 7 * * *')
            ->withoutOverlapping(60);
        $schedule->command('servers:send-monthly-report')
            ->cron('0 7-23 1 * *')
            ->timezone('America/Bogota')
            ->withoutOverlapping(120);
        $schedule->command('jira:sync --incremental --days=1')
            ->everyMinute()
            ->timezone('America/Bogota')
            ->withoutOverlapping(2);
        $schedule->job(new monitor_ai_development_jira_statuses())
            ->everyMinute()
            ->timezone('America/Bogota')
            ->withoutOverlapping(2);
        $schedule->command('jira:automation:scan --expire')
            ->everyTenMinutes()
            ->timezone('America/Bogota')
            ->withoutOverlapping(30);
        $schedule->command('jira:process-recurrences')
            ->dailyAt('00:10')
            ->timezone('America/Bogota')
            ->withoutOverlapping(120);
        $schedule->command('tenders:sync --source=all --mode=incremental')
            ->everyThirtyMinutes()
            ->timezone('America/Bogota')
            ->withoutOverlapping(120);
        $schedule->command('db:backup')->cron('0 2 * * *');
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
