<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('records', function (Blueprint $table) {

            $table->text('remarks')
                ->nullable()
                ->after('status');

            $table->unsignedBigInteger('leave_note_id')
                ->nullable()
                ->after('remarks');

            $table->foreign('leave_note_id')
                ->references('id')
                ->on('student_leave_notes')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('records', function (Blueprint $table) {

            $table->dropForeign(['leave_note_id']);

            $table->dropColumn([
                'remarks',
                'leave_note_id',
            ]);
        });
    }
};