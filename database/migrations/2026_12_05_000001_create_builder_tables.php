<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('name');
            $t->string('city');
            $t->json('social_links')->nullable();
            $t->string('gmb_url', 1000)->nullable();
            $t->text('notes')->nullable();
            $t->string('status')->default('draft');        // draft | review | editing
            $t->json('candidates')->nullable();            // web-search business candidates
            $t->integer('selected_candidate')->nullable(); // index, -1 = "none of these"
            $t->json('skipped_keys')->nullable();          // questions the owner chose not to answer
            $t->json('log')->nullable();                   // analysis log shown in the UI
            $t->string('theme')->default('ocean');
            $t->string('slug')->nullable()->unique();
            $t->longText('published_json')->nullable();    // immutable snapshot served publicly
            $t->timestamp('published_at')->nullable();
            $t->timestamp('analyzed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('type');                            // file | image | url | search | manual
            $t->string('label');
            $t->string('url', 1000)->nullable();
            $t->string('path')->nullable();
            $t->string('mime')->nullable();
            $t->string('status')->default('pending');      // ok | partial | blocked | failed | pending
            $t->text('error')->nullable();
            $t->longText('text')->nullable();
            $t->json('meta')->nullable();
            $t->timestamps();
        });

        Schema::create('facts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            $t->string('key', 40);
            $t->string('label')->nullable();
            $t->text('value');
            $t->text('quote')->nullable();
            $t->string('origin')->default('ai');           // ai | user
            $t->string('status')->default('pending');      // pending | confirmed | unverified | rejected
            $t->timestamps();
            $t->index(['project_id', 'key']);
        });

        Schema::create('sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('type');
            $t->unsignedInteger('position')->default(0);
            $t->json('content');
            $t->json('warnings')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sections');
        Schema::dropIfExists('facts');
        Schema::dropIfExists('sources');
        Schema::dropIfExists('projects');
    }
};
