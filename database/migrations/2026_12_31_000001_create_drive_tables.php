<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row for each different content. Files with the same bytes share it.
        Schema::create('blobs', function (Blueprint $table) {
            $table->id();
            $table->char('sha256', 64)->unique();
            $table->char('md5', 32);
            $table->unsignedBigInteger('size');
            $table->boolean('has_thumbnail')->default(false);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamp('examined_at')->nullable();
            $table->timestamp('used_at')->index();
        });

        // What the search looks through. Apart, because it is long and rarely needed.
        Schema::create('blob_texts', function (Blueprint $table) {
            $table->foreignId('blob_id')->primary()->constrained()->cascadeOnDelete();
            $table->longText('body');
        });

        Schema::create('nodes', function (Blueprint $table) {
            $table->string('id', 28)->primary();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('parent_id', 28)->nullable();
            $table->boolean('is_folder');
            $table->string('name');
            $table->string('mime');
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('blob_id')->nullable()->constrained();
            $table->string('color', 20)->nullable();
            $table->text('description')->nullable();
            $table->json('properties')->nullable();
            $table->boolean('writers_can_share')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('trashed_at')->nullable();
            $table->string('trash_root', 28)->nullable()->index(); // the item somebody threw away, for all that is in it
            $table->timestamp('modified_at')->index();
            $table->timestamps();

            $table->index(['owner_id', 'parent_id', 'trashed_at']);
            $table->index(['parent_id', 'name']);
        });
        Schema::table('nodes', fn (Blueprint $table) => $table->foreign('parent_id')->references('id')->on('nodes')->cascadeOnDelete());

        Schema::create('versions', function (Blueprint $table) {
            $table->id();
            $table->string('node_id', 28);
            $table->foreignId('blob_id')->constrained();
            $table->string('mime');
            $table->string('name');
            $table->boolean('keep')->default(false);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at');

            $table->foreign('node_id')->references('id')->on('nodes')->cascadeOnDelete();
            $table->index(['node_id', 'id']);
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('node_id', 28);
            $table->string('type', 10); // user, anyone
            $table->string('role', 10); // reader, commenter, writer
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email')->nullable()->index(); // invited, has no account yet
            $table->string('password')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('node_id')->references('id')->on('nodes')->cascadeOnDelete();
            $table->unique(['node_id', 'user_id']);
            $table->unique(['node_id', 'email']);
            $table->index(['user_id', 'type']);
        });

        foreach (['stars', 'views'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('node_id', 28);
                $table->timestamp('at');

                $table->foreign('node_id')->references('id')->on('nodes')->cascadeOnDelete();
                $table->primary(['user_id', 'node_id']);
                $table->index(['user_id', 'at']);
            });
        }

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->string('node_id', 28);
            $table->foreignId('parent_id')->nullable()->constrained('comments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->foreign('node_id')->references('id')->on('nodes')->cascadeOnDelete();
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->string('node_id', 28);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);
            $table->json('data')->nullable();
            $table->timestamp('created_at');

            $table->foreign('node_id')->references('id')->on('nodes')->cascadeOnDelete();
            $table->index(['node_id', 'id']);
        });

        Schema::create('uploads', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('parent_id', 28)->nullable();
            $table->string('node_id', 28)->nullable(); // set when it replaces the content of a file
            $table->json('metadata');
            $table->unsignedBigInteger('size')->nullable();
            $table->unsignedBigInteger('received')->default(0);
            $table->string('result_id', 28)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->char('hash', 64)->unique();
            $table->boolean('read_only')->default(false);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value');
        });
    }

    public function down(): void
    {
        foreach (['settings', 'api_tokens', 'uploads', 'activities', 'comments', 'views', 'stars', 'permissions', 'versions', 'nodes', 'blob_texts', 'blobs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
