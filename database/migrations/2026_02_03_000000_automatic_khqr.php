<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $legacy = Schema::hasColumn('payments', 'receipt');
        if ($legacy) {
            // Retain historical audit data privately without any web routes to it.
            Schema::create('legacy_payment_audits', function (Blueprint $t) {
                $t->unsignedBigInteger('payment_id')->primary();
                $t->string('document_path')->nullable();
                $t->unsignedBigInteger('operator_id')->nullable();
            });
            DB::table('legacy_payment_audits')->insertUsing(['payment_id', 'document_path', 'operator_id'],
                DB::table('payments')->select('id', 'receipt', 'reviewer_id')
                    ->whereNotNull('receipt')->orWhereNotNull('reviewer_id'));
            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE payments MODIFY status VARCHAR(32) NOT NULL');
            }
        }

        Schema::table('payments', function (Blueprint $t) {
            $t->string('provider', 20)->default('legacy');
            $t->string('merchant_id', 64)->nullable();
            $t->string('currency', 3)->default('USD');
            $t->string('transaction_id', 32)->nullable()->unique();
            $t->text('qr_payload')->nullable();
            $t->index(['provider', 'status']);
        });
        if (! $legacy) {
            return;
        }

        // An old static QR cannot be verified by querying a newly generated transaction.
        DB::transaction(function () {
            DB::table('orders')->where('status', 'rejected')->update(['status' => 'failed']);
            DB::table('orders')->whereNotIn('status', ['paid', 'refunded', 'failed', 'expired'])
                ->chunkById(200, function ($orders) {
                    $ids = $orders->pluck('id');
                    DB::table('game_keys')->whereNull('sold_at')->whereIn('order_item_id',
                        DB::table('order_items')->select('id')->whereIn('order_id', $ids))->update(['order_item_id' => null]);
                    DB::table('coupon_usages')->whereIn('order_id', $ids)->delete();
                    DB::table('orders')->whereIn('id', $ids)->update(['status' => 'expired']);
                    DB::table('payments')->whereIn('order_id', $ids)->update([
                        'note' => 'Previous checkout closed. If you sent money, contact support with your order reference before paying again.',
                    ]);
                });
            DB::table('payments')->update(['status' => DB::raw('(SELECT status FROM orders WHERE orders.id = payments.order_id)')]);
            DB::table('notifications')->where('data', 'like', '%Receipt received for%')->orderBy('id')
                ->each(function ($row) {
                    $data = json_decode($row->data, true);
                    $data['text'] = 'Your previous checkout has closed. See the order for details.';
                    DB::table('notifications')->where('id', $row->id)->update(['data' => json_encode($data)]);
                });
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->dropForeign(['reviewer_id']);
            $t->dropColumn(['receipt', 'reviewer_id']);
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE payments MODIFY status ENUM('pending','paid','failed','expired','refunded') NOT NULL");
        }
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['transaction_id']);
            $table->dropIndex(['provider', 'status']);
            $table->dropColumn(['provider', 'merchant_id', 'currency', 'transaction_id', 'qr_payload']);
        });
    }
};
