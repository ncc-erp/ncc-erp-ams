<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDashboardCountIndexes extends Migration
{
    public function up()
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->index(
                ['deleted_at', 'is_external', 'rtd_location_id', 'purchase_date'],
                'assets_dashboard_count_index'
            );
        });

        Schema::table('accessories', function (Blueprint $table) {
            $table->index(['location_id', 'category_id', 'purchase_date'], 'accessories_dashboard_count_index');
        });

        Schema::table('consumables', function (Blueprint $table) {
            $table->index(['location_id', 'category_id', 'purchase_date'], 'consumables_dashboard_count_index');
        });

        Schema::table('tools', function (Blueprint $table) {
            $table->index(
                ['location_id', 'category_id', 'status_id', 'purchase_date'],
                'tools_dashboard_count_index'
            );
        });

        Schema::table('digital_signatures', function (Blueprint $table) {
            $table->index(
                ['location_id', 'category_id', 'status_id', 'purchase_date'],
                'digital_signatures_dashboard_count_index'
            );
        });

        Schema::table('action_logs', function (Blueprint $table) {
            $table->index(['item_type', 'created_at'], 'action_logs_dashboard_created_index');
        });
    }

    public function down()
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropIndex('assets_dashboard_count_index');
        });
        Schema::table('accessories', function (Blueprint $table) {
            $table->dropIndex('accessories_dashboard_count_index');
        });
        Schema::table('consumables', function (Blueprint $table) {
            $table->dropIndex('consumables_dashboard_count_index');
        });
        Schema::table('tools', function (Blueprint $table) {
            $table->dropIndex('tools_dashboard_count_index');
        });
        Schema::table('digital_signatures', function (Blueprint $table) {
            $table->dropIndex('digital_signatures_dashboard_count_index');
        });
        Schema::table('action_logs', function (Blueprint $table) {
            $table->dropIndex('action_logs_dashboard_created_index');
        });
    }
}
