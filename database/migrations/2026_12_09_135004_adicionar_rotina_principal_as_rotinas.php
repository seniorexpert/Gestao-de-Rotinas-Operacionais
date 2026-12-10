<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('rotinas', function (Blueprint $table) {
            $table->unsignedBigInteger('id_rotina_principal')->nullable()->index();
            $table->foreign('id_rotina_principal')->references('id_rotina')->on('rotinas');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rotinas', function (Blueprint $table) {
            $table->dropForeign(['id_rotina_principal']);
            $table->dropIndex(['id_rotina_principal']);
            $table->dropColumn('id_rotina_principal');
        });
    }
};
