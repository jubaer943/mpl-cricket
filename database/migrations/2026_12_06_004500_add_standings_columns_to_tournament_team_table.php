<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tournament_team')
            ->whereNull('run_rate')
            ->orWhere('run_rate', '')
            ->update(['run_rate' => '0']);

        Schema::table('tournament_team', function (Blueprint $table) {
            $table->unsignedInteger('matches_played')->default(0)->after('group_name');
            $table->unsignedInteger('won')->default(0)->after('matches_played');
            $table->unsignedInteger('lost')->default(0)->after('won');
            $table->unsignedInteger('tied')->default(0)->after('lost');
            $table->unsignedInteger('no_result')->default(0)->after('tied');

            $table->decimal('run_rate', 8, 3)->default(0)->change();

            $table->unsignedInteger('runs_for')->default(0)->after('run_rate');
            $table->unsignedInteger('balls_faced')->default(0)->after('runs_for');
            $table->unsignedInteger('runs_against')->default(0)->after('balls_faced');
            $table->unsignedInteger('balls_bowled')->default(0)->after('runs_against');
        });
    }

    public function down(): void
    {
        Schema::table('tournament_team', function (Blueprint $table) {
            $table->dropColumn([
                'matches_played',
                'won',
                'lost',
                'tied',
                'no_result',
                'runs_for',
                'balls_faced',
                'runs_against',
                'balls_bowled',
            ]);

            $table->string('run_rate')->default('0')->change();
        });
    }
};
