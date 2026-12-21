<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La cola de invitaciones vive en la base: se ve en el panel, se puede detener y no se pierde si Redis se reinicia.
        Schema::table('accounts', function (Blueprint $table) {
            $table->timestamp('invitation_queued_at')->nullable()->index();
            $table->unsignedSmallInteger('invitation_attempts')->default(0);
            $table->string('invitation_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropIndex(['invitation_queued_at']);
            $table->dropColumn(['invitation_queued_at', 'invitation_attempts', 'invitation_error']);
        });
    }
};
