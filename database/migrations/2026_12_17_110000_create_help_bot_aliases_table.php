<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_bot_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('question', 500);
            $table->string('normalized', 500)->index();
            $table->string('doc_id');
            $table->string('doc_title')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('help_bot_questions', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->index()->after('helpful');
            $table->string('context_doc')->nullable()->after('doc_id');
            $table->string('page')->nullable()->after('area');
        });
    }

    public function down(): void
    {
        Schema::table('help_bot_questions', function (Blueprint $table) {
            $table->dropColumn(['status', 'context_doc', 'page']);
        });

        Schema::dropIfExists('help_bot_aliases');
    }
};
