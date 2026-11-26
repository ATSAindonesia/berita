<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('search_sessions', function (Blueprint $table) {
            $table->unsignedSmallInteger('requested_references')
                ->default(8)
                ->after('prompt');
        });
    }

    public function down(): void
    {
        Schema::table('search_sessions', function (Blueprint $table) {
            $table->dropColumn('requested_references');
        });
    }
};
