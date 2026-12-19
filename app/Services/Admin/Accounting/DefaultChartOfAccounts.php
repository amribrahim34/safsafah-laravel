<?php

namespace App\Services\Admin\Accounting;

use App\Models\Account;
use Illuminate\Support\Facades\DB;

/**
 * The starting chart of accounts. Safe to run again: accounts are matched by code and only
 * created when missing, so it never overwrites renames the owner made.
 */
class DefaultChartOfAccounts
{
    /**
     * [code, name_en, name_ar, type, system_key, is_cash, parent_code]
     *
     * @return array<int, array{0:string,1:string,2:string,3:string,4:?string,5:bool,6:?string}>
     */
    public static function accounts(): array
    {
        return [
            // Assets
            ['1010', 'Cash on hand',                 'الخزينة (نقدي)',                  'ASSET', 'CASH',        true,  null],
            ['1020', 'Bank account',                 'الحساب البنكي',                   'ASSET', 'BANK',        true,  null],
            ['1030', 'Mobile wallets & Instapay',    'المحافظ الإلكترونية وإنستاباي',   'ASSET', 'WALLET',      true,  null],
            ['1100', 'Courier COD receivable',       'مستحقات تحصيل شركة الشحن',        'ASSET', 'COD_RECEIVABLE', false, null],
            ['1200', 'Inventory',                    'المخزون',                          'ASSET', 'INVENTORY',   false, null],

            // Liabilities
            ['2010', 'Supplier payable',             'مستحقات الموردين',                'LIABILITY', 'SUPPLIER_PAYABLE',    false, null],
            ['2020', 'Commissions payable',          'عمولات المتعاونين المستحقة',      'LIABILITY', 'COMMISSIONS_PAYABLE', false, null],
            ['2030', 'Courier payable',              'مستحقات شركة الشحن',              'LIABILITY', 'COURIER_PAYABLE',     false, null],

            // Equity
            ['3010', 'Owner capital',                'رأس المال',                        'EQUITY', 'OWNER_CAPITAL',    false, null],
            ['3020', 'Owner drawings',               'مسحوبات المالك',                   'EQUITY', 'OWNER_DRAWINGS',   false, null],
            ['3030', 'Retained earnings',            'الأرباح المحتجزة',                 'EQUITY', 'RETAINED_EARNINGS', false, null],
            ['3900', 'Opening balance equity',       'رصيد افتتاحي',                     'EQUITY', 'OPENING_BALANCE_EQUITY', false, null],

            // Revenue
            ['4010', 'Sales revenue',                'إيرادات المبيعات',                 'REVENUE', 'SALES_REVENUE',   false, null],
            ['4020', 'Shipping income',              'إيراد الشحن',                      'REVENUE', 'SHIPPING_INCOME', false, null],
            ['4090', 'Sales discounts',              'خصومات المبيعات',                  'REVENUE', 'SALES_DISCOUNTS', false, null],

            // Cost of goods sold
            ['5010', 'Cost of goods sold',           'تكلفة البضاعة المباعة',            'COGS', 'COGS', false, null],

            // Expenses
            ['6010', 'Shipping expense',             'مصروفات الشحن',                    'EXPENSE', 'SHIPPING_EXPENSE',   false, null],
            ['6020', 'Commission expense',           'عمولات المتعاونين',                'EXPENSE', 'COMMISSION_EXPENSE', false, null],
            ['6030', 'Payment & COD fees',           'رسوم الدفع والتحصيل',              'EXPENSE', 'PAYMENT_FEES',       false, null],
            ['6100', 'Marketing',                    'التسويق',                          'EXPENSE', 'MARKETING',          false, null],
            ['6110', 'Meta ads',                     'إعلانات ميتا',                     'EXPENSE', null, false, '6100'],
            ['6120', 'Google ads',                   'إعلانات جوجل',                     'EXPENSE', null, false, '6100'],
            ['6130', 'TikTok ads',                   'إعلانات تيك توك',                  'EXPENSE', null, false, '6100'],
            ['6140', 'Influencers & collaborations', 'المؤثرون والتعاونات',              'EXPENSE', null, false, '6100'],
            ['6200', 'Packaging',                    'مواد التغليف',                     'EXPENSE', 'PACKAGING',          false, null],
            ['6210', 'Rent & utilities',             'الإيجار والمرافق',                 'EXPENSE', null, false, null],
            ['6220', 'Software & subscriptions',     'البرمجيات والاشتراكات',            'EXPENSE', null, false, null],
            ['6240', 'Inventory adjustments',        'تسويات المخزون',                   'EXPENSE', 'INVENTORY_ADJUSTMENT', false, null],
            ['6230', 'Salaries & wages',             'الرواتب والأجور',                  'EXPENSE', null, false, null],
            ['6290', 'Other expenses',               'مصروفات أخرى',                     'EXPENSE', 'OTHER_EXPENSE',      false, null],
        ];
    }

    public static function seed(): void
    {
        DB::transaction(function () {
            $ids = [];

            foreach (self::accounts() as [$code, $nameEn, $nameAr, $type, $key, $isCash, $parentCode]) {
                $account = Account::query()->where('code', $code)->first();

                if (! $account) {
                    $account = new Account([
                        'code'      => $code,
                        'name_en'   => $nameEn,
                        'name_ar'   => $nameAr,
                        'type'      => $type,
                        'parent_id' => $parentCode ? ($ids[$parentCode] ?? null) : null,
                        'is_cash'   => $isCash,
                        'is_active' => true,
                    ]);
                    $account->system_key = $key;
                    $account->save();
                }

                $ids[$code] = $account->id;
            }
        });
    }
}
