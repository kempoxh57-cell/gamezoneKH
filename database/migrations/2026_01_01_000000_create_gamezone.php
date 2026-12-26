<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->enum('role', ['admin', 'customer'])->default('customer')->index();
            $t->boolean('active')->default(true);
            $t->string('avatar')->nullable();
        });
        foreach (['categories', 'platforms'] as $name) {
            Schema::create($name, function (Blueprint $t) {
                $t->id();
                $t->string('name')->unique();
                $t->timestamps();
            });
        }
        Schema::create('games', function (Blueprint $t) {
            $t->id();
            $t->string('title')->unique();
            $t->string('slug')->unique();
            $t->string('summary');
            $t->text('description');
            $t->string('developer');
            $t->string('publisher');
            $t->string('region');
            $t->date('release_date')->index();
            $t->string('cover');
            $t->string('banner');
            $t->string('trailer', 500)->nullable();
            $t->unsignedInteger('price');
            $t->unsignedTinyInteger('discount')->default(0);
            $t->boolean('featured')->default(false);
            $t->boolean('active')->default(true)->index();
            $t->unsignedBigInteger('views')->default(0);
            $t->timestamps();
        });
        foreach (['category_game' => 'category', 'game_platforms' => 'platform'] as $table => $related) {
            Schema::create($table, function (Blueprint $t) use ($related) {
                $t->id();
                $t->foreignId('game_id')->constrained()->cascadeOnDelete();
                $t->foreignId($related.'_id')->constrained();
                $t->unique(['game_id', $related.'_id']);
                $t->timestamps();
            });
        }
        Schema::create('game_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('game_id')->constrained()->cascadeOnDelete();
            $t->string('path');
            $t->timestamps();
        });
        Schema::create('system_requirements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('game_id')->unique()->constrained()->cascadeOnDelete();
            $t->json('minimum');
            $t->json('recommended');
            $t->timestamps();
        });
        Schema::create('coupons', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->unsignedTinyInteger('percent');
            $t->unsignedInteger('max_uses');
            $t->dateTime('expires_at');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('carts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('cart_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $t->foreignId('game_platform_id')->constrained();
            $t->unsignedTinyInteger('quantity');
            $t->unique(['cart_id', 'game_platform_id']);
            $t->timestamps();
        });
        Schema::create('wishlists', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('game_id')->constrained();
            $t->unique(['user_id', 'game_id']);
            $t->timestamps();
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('reference')->unique();
            $t->foreignId('user_id')->constrained();
            $t->string('name');
            $t->string('email');
            $t->unsignedInteger('subtotal');
            $t->unsignedInteger('discount');
            $t->unsignedInteger('total');
            $t->string('status')->index();
            $t->dateTime('expires_at')->index();
            $t->dateTime('paid_at')->nullable()->index();
            $t->string('invoice')->nullable()->unique();
            $t->timestamps();
        });
        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->foreignId('game_platform_id')->constrained();
            $t->string('title');
            $t->string('platform');
            $t->unsignedInteger('price');
            $t->unsignedTinyInteger('quantity');
            $t->unique(['order_id', 'game_platform_id']);
            $t->timestamps();
        });
        Schema::create('game_keys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('game_platform_id')->constrained();
            $t->text('code');
            $t->char('fingerprint', 64)->unique();
            $t->foreignId('order_item_id')->nullable()->constrained();
            $t->dateTime('sold_at')->nullable();
            $t->index(['game_platform_id', 'order_item_id']);
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->unique()->constrained();
            $t->string('method')->default('KHQR');
            $t->unsignedInteger('amount');
            $t->enum('status', ['pending', 'paid', 'failed', 'expired', 'refunded'])->index();
            $t->string('bank_reference')->nullable()->unique();
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::create('coupon_usages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('coupon_id')->constrained();
            $t->foreignId('order_id')->unique()->constrained();
            $t->foreignId('user_id')->constrained();
            $t->unique(['coupon_id', 'user_id']);
            $t->timestamps();
        });
        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('game_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->unsignedTinyInteger('rating');
            $t->text('body');
            $t->boolean('approved')->default(false)->index();
            $t->unique(['game_id', 'user_id']);
            $t->timestamps();
        });
        foreach (['banners', 'flash_sales'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id();
                $t->foreignId('game_id')->unique()->constrained();
                $t->boolean('active')->default(true);
                if ($table === 'banners') {
                    $t->unsignedInteger('position')->default(1);
                } else {
                    $t->unsignedTinyInteger('percent');
                    $t->dateTime('starts_at');
                    $t->dateTime('ends_at')->index();
                }
                $t->timestamps();
            });
        }
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('action');
            $t->string('subject');
            $t->timestamps();
        });
        Schema::create('subscribers', function (Blueprint $t) {
            $t->id();
            $t->string('email')->unique();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (explode(' ', 'subscribers activity_logs settings notifications flash_sales banners reviews coupon_usages payments game_keys order_items orders wishlists cart_items carts coupons system_requirements game_images game_platforms category_game games platforms categories') as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'active', 'avatar']));
    }
};
