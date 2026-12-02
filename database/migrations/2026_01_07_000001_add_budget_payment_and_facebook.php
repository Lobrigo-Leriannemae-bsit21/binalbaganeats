<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('facebook_url', 255)->nullable()->after('gcash_name');
            $table->index('facebook_url');
        });

        // Requests made before this update were all GCash requests, so "gcash" is the right default.
        Schema::table('buy_for_me_requests', function (Blueprint $table) {
            $table->string('payment_method', 10)->default('gcash')->after('delivery_fee');
        });
    }

    public function down(): void
    {
        Schema::table('buy_for_me_requests', function (Blueprint $table) {
            $table->dropColumn('payment_method');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['facebook_url']);
            $table->dropColumn('facebook_url');
        });
    }
};