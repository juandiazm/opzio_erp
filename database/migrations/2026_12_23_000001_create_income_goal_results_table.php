<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateIncomeGoalResultsTable extends Migration
{
    public function up()
    {
        Schema::create('income_goal_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('income_goal_id');
            $table->foreign('income_goal_id')->references('id')->on('income_goals');
            $table->unsignedInteger('frequency_months');
            $table->date('period_start_date');
            $table->date('period_end_date');
            $table->decimal('target_amount', 20, 2);
            $table->decimal('actual_amount', 20, 2);
            $table->timestamps();
            $table->unique(
                ['income_goal_id', 'period_start_date'],
                'income_goal_results_goal_period_unique'
            );
            $table->index('period_end_date');
        });
    }

    public function down()
    {
        Schema::dropIfExists('income_goal_results');
    }
}
