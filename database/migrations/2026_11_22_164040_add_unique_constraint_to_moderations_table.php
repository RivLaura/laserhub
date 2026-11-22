
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('moderations', function (Blueprint $table) {
            $table->unique(
                'experience_revision_id',
                'moderations_revision_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('moderations', function (Blueprint $table) {
            $table->dropUnique('moderations_revision_unique');
        });
    }
};
