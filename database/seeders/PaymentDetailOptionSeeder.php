<?php

namespace Database\Seeders;

use App\Models\PaymentDetailOption;
use Illuminate\Database\Seeder;

class PaymentDetailOptionSeeder extends Seeder
{
    /**
     * Seed the available payment detail options.
     */
    public function run(): void
    {
        $paymentDescriptions = PaymentDetailOption::CANONICAL_DESCRIPTIONS;

        // Imports and older admin screens may have left arbitrary rows behind.
        // This cleanup is intended for the rollout after dependent input data is truncated.
        PaymentDetailOption::withTrashed()
            ->whereNotIn('payment_desc', $paymentDescriptions)
            ->forceDelete();

        foreach ($paymentDescriptions as $paymentDescription) {
            $option = PaymentDetailOption::withTrashed()->firstOrCreate([
                'payment_desc' => $paymentDescription,
            ]);

            if ($option->trashed()) {
                $option->restore();
            }
        }

        $this->command?->info('Successfully seeded: Payment Detail Options');
    }
}
