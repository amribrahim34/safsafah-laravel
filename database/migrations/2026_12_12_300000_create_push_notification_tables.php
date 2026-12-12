<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Push notifications (Firebase Cloud Messaging). New tables only: nothing existing changes.
 *
 * - device_tokens: one row per app install (FCM registration token), linked to a user while signed in.
 * - device_token_topics: the FCM topics each token is subscribed to right now (kept by the backend).
 * - push_notifications: log of what the admin sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('token', 255)->unique();
            $table->string('platform', 20)->default('android');
            $table->string('locale', 5)->default('ar');
            $table->string('app_version', 50)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('topics_synced_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
        });

        Schema::create('device_token_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_token_id')->constrained()->cascadeOnDelete();
            $table->string('topic', 100);
            $table->timestamps();

            $table->unique(['device_token_id', 'topic']);
            $table->index('topic');
        });

        Schema::create('push_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('title');
            $table->text('body');
            $table->string('image_url', 1024)->nullable();
            $table->string('link', 1024)->nullable();
            // topic | condition | user
            $table->string('target_type', 20);
            $table->string('topic', 100)->nullable();
            $table->json('topics')->nullable();
            $table->string('condition', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('audience_estimate')->nullable();
            // sent | partial | failed
            $table->string('status', 20);
            $table->unsignedInteger('success_count')->default(0);
            $table->unsignedInteger('failure_count')->default(0);
            $table->string('fcm_message_id')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_notifications');
        Schema::dropIfExists('device_token_topics');
        Schema::dropIfExists('device_tokens');
    }
};
