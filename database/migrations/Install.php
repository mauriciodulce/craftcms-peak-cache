<?php

use CraftCms\Cms\Database\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use MauricioDulce\PeakCache\Changes;
use MauricioDulce\PeakCache\Models\Page;

return new class extends Migration
{
    public function up(): void
    {
        $this->down();

        Schema::create(Page::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('siteId')->index();
            $table->char('hash', 32)->unique();
            $table->text('url');
            $table->text('uri');
            $table->string('query')->default('');
            $table->string('folder', 1024);
            $table->unsignedInteger('size')->default(0);
            $table->string('skipped', 40)->nullable();
            $table->dateTime('dateCached')->nullable();
            $table->dateTime('dateExpires')->nullable()->index();
            $table->dateTime('dateQueued')->nullable()->index();
            // When it entered the queue, while a process is generating it.
            $table->dateTime('dateClaimed')->nullable()->index();
        });

        Schema::create(Page::TAGS_TABLE, function (Blueprint $table): void {
            $table->foreignId('pageId')->constrained(Page::TABLE)->cascadeOnDelete();
            $table->string('tag', 191)->index();
            $table->primary(['pageId', 'tag']);
        });

        Schema::create(Changes::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->string('tag', 191)->index();
            $table->dateTime('dateCreated')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(Changes::TABLE);
        Schema::dropIfExists(Page::TAGS_TABLE);
        Schema::dropIfExists(Page::TABLE);
    }
};
