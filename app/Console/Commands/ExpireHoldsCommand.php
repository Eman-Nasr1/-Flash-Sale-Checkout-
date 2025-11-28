<?php

namespace App\Console\Commands;

use App\Models\Hold;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ExpireHoldsCommand extends Command
{
    protected $signature = 'holds:expire';

    protected $description = 'Release stock for expired holds that were never used';

    public function handle(): int
    {
        $now = Carbon::now();

        // نجيب holds منتهية وغير مستخدمة
        Hold::where('expires_at', '<=', $now)
            ->where('used', false)
            ->chunkById(100, function ($holds) {
                foreach ($holds as $hold) {
                    DB::transaction(function () use ($hold) {
                        // نقفل hold من جديد داخل الترانزاكشن
                        $freshHold = Hold::lockForUpdate()->find($hold->id);

                        if (! $freshHold) {
                            return;
                        }

                        // ممكن تكون اتستخدمت بين وقت القراءة والدخول هنا
                        if ($freshHold->used || $freshHold->expires_at->isFuture()) {
                            return;
                        }

                        $product = Product::lockForUpdate()->find($freshHold->product_id);
                        if ($product) {
                            $product->stock += $freshHold->qty;
                            $product->save();
                        }

                        // نقدر نمسح hold أو نسيبه مع flag، هنمسحه لتبسيط الدنيا
                        $freshHold->delete();
                    });
                }
            });

        $this->info('Expired holds processed.');

        return Command::SUCCESS;
    }
}
