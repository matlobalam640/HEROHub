<?php

use App\Models\HouseholdOrder;
use App\Models\Member;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('household_orders')) {
            return;
        }

        $old = 'hiwon26265@mitsibishi.com';
        $new = 'miquelosa@gmail.com';

        $order = HouseholdOrder::query()
            ->whereRaw('LOWER(payer_email) = ?', [$old])
            ->orderByDesc('id')
            ->first();

        if (! $order) {
            // Already corrected, or order never existed in this environment.
            return;
        }

        DB::transaction(function () use ($order, $old, $new) {
            $oldUser = $order->account_user_id
                ? User::query()->find($order->account_user_id)
                : User::query()->whereRaw('LOWER(email) = ?', [$old])->first();

            $existingNew = User::query()->whereRaw('LOWER(email) = ?', [$new])->first();

            if ($existingNew && $oldUser && (int) $existingNew->id !== (int) $oldUser->id) {
                if (method_exists($existingNew, 'hasRole') && ! $existingNew->hasRole('customer')) {
                    $existingNew->assignRole('customer');
                }

                $order->forceFill([
                    'payer_email' => $new,
                    'account_user_id' => $existingNew->id,
                ])->save();

                Membership::query()
                    ->where('household_order_id', $order->id)
                    ->update(['account_user_id' => $existingNew->id]);

                Member::query()
                    ->whereIn('membership_id', Membership::query()->where('household_order_id', $order->id)->pluck('id'))
                    ->whereRaw('LOWER(email) = ?', [$old])
                    ->update(['email' => $new]);

                return;
            }

            if ($existingNew && ! $oldUser) {
                $order->forceFill([
                    'payer_email' => $new,
                    'account_user_id' => $existingNew->id,
                ])->save();

                Membership::query()
                    ->where('household_order_id', $order->id)
                    ->update(['account_user_id' => $existingNew->id]);

                return;
            }

            if ($oldUser) {
                if (! $existingNew || (int) $existingNew->id === (int) $oldUser->id) {
                    $oldUser->forceFill(['email' => $new])->save();
                }
            }

            $order->forceFill([
                'payer_email' => $new,
                'account_user_id' => $oldUser?->id ?? $order->account_user_id,
            ])->save();

            Member::query()
                ->whereIn('membership_id', Membership::query()->where('household_order_id', $order->id)->pluck('id'))
                ->whereRaw('LOWER(email) = ?', [$old])
                ->update(['email' => $new]);
        });
    }

    public function down(): void
    {
        // Irreversible data correction.
    }
};
