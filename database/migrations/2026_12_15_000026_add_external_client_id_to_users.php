<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ID assigned by FITTINOX. It identifies a portal account independently
     * from the commercial name, email address, or tax identifier.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('external_client_id', 80)->nullable()->unique()->after('tax_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['external_client_id']);
            $table->dropColumn('external_client_id');
        });
    }
};
