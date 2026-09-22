<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createActivityLog();
        $this->createTags();
        $this->createAudits();
        $this->createMedia();
    }

    public function down(): void
    {
        $this->dropTable('media');
        $this->dropTable('audits', config('audit.drivers.database.connection'));
        $this->dropTable('taggables');
        $this->dropTable('tags');
        $this->dropTable('activity_log');
    }

    private function createActivityLog(): void
    {
        if (Schema::hasTable('activity_log')) {
            return;
        }

        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            $table->string('log_name')->nullable()->index();
            $table->text('description');
            $table->nullableMorphs('subject', 'subject');
            $table->string('event')->nullable();
            $table->nullableMorphs('causer', 'causer');
            $table->json('attribute_changes')->nullable();
            $table->json('properties')->nullable();
            $table->timestamps();
        });
    }

    private function createTags(): void
    {
        if (Schema::hasTable('tags')) {
            return;
        }

        $jsonType = commerce_json_column_type('commerce-support', 'jsonb');

        commerce_schema_create_if_missing('tags', function (Blueprint $table) use ($jsonType): void {
            $table->uuid('id')->primary();
            $table->string('type')->nullable()->index();
            $table->{$jsonType}('name');
            $table->{$jsonType}('slug')->nullable();
            $table->{$jsonType}('description')->nullable();
            $table->unsignedInteger('order_column')->nullable();
            $table->timestampsTz();
        });

        commerce_schema_create_if_missing('taggables', function (Blueprint $table): void {
            $table->foreignUuid('tag_id');
            $table->foreignUuid('taggable_id');
            $table->string('taggable_type');
            $table->unique(['tag_id', 'taggable_id', 'taggable_type']);
            $table->index(['taggable_id', 'taggable_type']);
        });
    }

    private function createAudits(): void
    {
        $connection = config('audit.drivers.database.connection') ?: config('database.default');
        $tableName = config('audit.drivers.database.table') ?: 'audits';
        $schema = Schema::connection($connection);

        if ($schema->hasTable($tableName)) {
            return;
        }

        $schema->create($tableName, function (Blueprint $table): void {
            $morphPrefix = config('audit.user.morph_prefix', 'user');

            $table->bigIncrements('id');
            $table->string($morphPrefix.'_type')->nullable();
            commerce_morph_key($table, $morphPrefix);
            $table->morphs('auditable');
            $table->string('event');
            $table->text('old_values')->nullable();
            $table->text('new_values')->nullable();
            $table->text('url')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent', 1023)->nullable();
            $table->string('tags')->nullable();
            $table->timestampsTz();
            $table->index([$morphPrefix.'_id', $morphPrefix.'_type']);
        });
    }

    private function createMedia(): void
    {
        if (Schema::hasTable('media')) {
            return;
        }

        Schema::create('media', function (Blueprint $table): void {
            $table->id();
            $table->morphs('model');
            $table->uuid()->nullable()->unique();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable()->index();
            $table->nullableTimestamps();
        });
    }

    private function dropTable(string $table, ?string $connection = null): void
    {
        $schema = Schema::connection($connection ?: config('database.default'));

        if ($schema->hasTable($table)) {
            $schema->drop($table);
        }
    }
};
