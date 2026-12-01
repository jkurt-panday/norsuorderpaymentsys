<?php

namespace Database\Seeders;

use App\Models\BankAccountInfo;
use Illuminate\Database\Seeder;

class BankAccountInfoSeeder extends Seeder
{
    /**
     * Seed the bank accounts used by order-of-payment imports.
     */
    public function run(): void
    {
        $bankAccounts = [
            [
                'account_name' => 'NORSU Special Trust Fund 164-Miscellaneous',
                'fund_cluster' => 'M-164',
                'bank_name' => 'DBP-Dumaguete',
                'account_num' => '0740-012653-080',
            ],
            [
                'account_name' => 'NORSU Special Trust Fund 164-Tuition',
                'fund_cluster' => 'T-164',
                'bank_name' => 'DBP-Dumaguete',
                'account_num' => '0740-012637-032',
            ],
            [
                'account_name' => 'NORSU Miscellaneous Trust Fund 163',
                'fund_cluster' => 'M-163',
                'bank_name' => 'DBP-Dumaguete',
                'account_num' => '0740-012652-080',
            ],
            [
                'account_name' => 'BTr-Regular Fund/NORSU-Dumaguete',
                'fund_cluster' => 'GF-101',
                'bank_name' => 'LBP-Dumaguete',
                'account_num' => '2029-9000-13',
            ],
            [
                'account_name' => 'NORSU-Tuition ADA',
                'fund_cluster' => 'T-ADA',
                'bank_name' => 'LBP-Dumaguete',
                'account_num' => '0292-1076-41',
            ],
        ];

        foreach ($bankAccounts as $bankAccount) {
            BankAccountInfo::updateOrCreate(
                ['account_num' => $bankAccount['account_num']],
                $bankAccount,
            );
        }
    }
}
