<?php

namespace Database\Seeders;

use App\Models\AccessRequest;
use App\Models\User;
use App\Services\CreditLedger;
use Illuminate\Database\Seeder;

/**
 * A ready-to-use, already-approved customer for trying the app on a dev machine.
 * Run:  php artisan db:seed --class=DemoCustomerSeeder   (safe to re-run)
 * Local development only: never seed this on the live server.
 */
class DemoCustomerSeeder extends Seeder
{
    public const EMAIL = 'customer@fitness.test';

    public const PASSWORD = 'Customer-demo-2026';

    public function run(CreditLedger $ledger): void
    {
        $user = User::firstOrNew(['email' => self::EMAIL]);
        $user->name = 'Demo Customer';
        $user->password = self::PASSWORD;
        $user->save();

        AccessRequest::updateOrCreate(
            ['user_id' => $user->id],
            ['etsy_order_id' => '1000000001', 'status' => AccessRequest::APPROVED, 'reviewed_at' => now()],
        );

        $ledger->setTo($user, 20, 'Demo customer credits');
    }
}
