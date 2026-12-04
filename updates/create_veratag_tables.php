<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Updates;

use Illuminate\Database\Schema\Blueprint;
use October\Rain\Database\Updates\Migration;
use Schema;

final class CreateVeratagTables extends Migration
{
    public function up(): void
    {
        Schema::create('kladero_veratag_batches', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('site_key', 64)->index();
            $table->dateTime('retrieved_at');
            $table->longText('snapshot_json');
            $table->index(['site_key', 'retrieved_at']);
        });
        Schema::create('kladero_veratag_pages', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('site_key', 64);
            $table->unsignedBigInteger('batch_id');
            $table->string('page_url', 512);
            $table->longText('payload_json');
            $table->index(['site_key', 'batch_id']);
            $table->index(['site_key', 'page_url'], 'veratag_page_url_idx');
        });
        Schema::create('kladero_veratag_content_items', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('site_key', 64);
            $table->unsignedBigInteger('page_id');
            $table->string('content_id', 190);
            $table->string('content_type', 128);
            $table->string('disclosure_type', 128)->nullable();
            $table->boolean('is_disclosed')->nullable();
            $table->longText('payload_json');
            $table->unique(['site_key', 'page_id', 'content_id'], 'veratag_content_identity');
            $table->index(['site_key', 'content_type']);
        });
        Schema::create('kladero_veratag_content_item_issues', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('site_key', 64);
            $table->unsignedBigInteger('content_item_id');
            $table->string('impact', 100);
            $table->longText('payload_json');
            $table->index(['site_key', 'content_item_id'], 'veratag_issue_item_idx');
        });
        Schema::create('kladero_veratag_content_overview', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('site_key', 64);
            $table->unsignedBigInteger('content_item_id');
            $table->string('page_url', 512);
            $table->string('content_type', 128);
            $table->string('disclosure_type', 128)->nullable();
            $table->boolean('is_disclosed')->nullable();
            $table->longText('payload_json');
            $table->index(['site_key', 'content_item_id']);
        });
        foreach (['configurations', 'placements', 'text_templates'] as $resource) {
            Schema::create('kladero_veratag_' . $resource, static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->string('site_key', 64);
                $table->string('reference', 190);
                $table->longText('payload_json');
                $table->unique(['site_key', 'reference'], 'veratag_resource_identity');
            });
        }
        Schema::create('kladero_veratag_render_scripts', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('site_key', 64);
            $table->string('file_name', 190);
            $table->string('required_version', 190);
            $table->string('cached_version', 190)->nullable();
            $table->string('sha256', 64)->nullable();
            $table->unsignedInteger('byte_size')->nullable();
            $table->unique(['site_key', 'file_name']);
        });
        Schema::create('kladero_veratag_render_script_fetch_statuses', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('site_key', 64);
            $table->string('file_name', 190);
            $table->boolean('last_fetch_ok');
            $table->text('last_fetch_error_message')->nullable();
            $table->dateTime('last_fetch_at');
            $table->unique(['site_key', 'file_name'], 'veratag_fetch_status_file_uq');
        });
        Schema::create('kladero_veratag_push_received_log', static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('site_key', 64);
            $table->dateTime('received_at');
            $table->string('instruction', 100);
            $table->string('reference', 190)->nullable();
            $table->boolean('applied_successfully');
            $table->text('error_message')->nullable();
            $table->index(['site_key', 'received_at']);
        });
    }

    public function down(): void
    {
        foreach (
            [
            'push_received_log', 'render_script_fetch_statuses', 'render_scripts',
            'text_templates', 'placements', 'configurations', 'content_overview',
            'content_item_issues', 'content_items', 'pages', 'batches',
            ] as $resource
        ) {
            Schema::dropIfExists('kladero_veratag_' . $resource);
        }
    }
}
