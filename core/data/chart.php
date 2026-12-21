<?php

declare(strict_types=1);

use Openbalans\Core\Ledger\Actions\Accounts\AccountType;
use Openbalans\Core\Ledger\Actions\Accounts\NormalSide;
use Openbalans\Core\Ledger\Actions\Journals\JournalType;

// The default chart of ADR-0008: code, key of the name in the translations, type, normal side and the RGS 3.9 code it refers to.
// Numbers and names are our own. Every RGS code was looked up in RGS 3.9. The bookkeeper still has to review this list.
return [
    'shared' => [
        ['200', 'equipment', AccountType::Asset, NormalSide::Debit, 'BMvaBeiVvp'],
        ['210', 'equipment_depreciation', AccountType::Asset, NormalSide::Credit, 'BMvaBeiCae'],
        ['220', 'vehicles', AccountType::Asset, NormalSide::Debit, 'BMvaTevVvp'],
        ['230', 'vehicles_depreciation', AccountType::Asset, NormalSide::Credit, 'BMvaTevCae'],
        ['800', 'loans', AccountType::Liability, NormalSide::Credit, 'BLasSakLvl'],
        ['1000', 'cash', AccountType::Asset, NormalSide::Debit, 'BLimKasKas'],
        ['1100', 'bank', AccountType::Asset, NormalSide::Debit, 'BLimBanRba'],
        ['1110', 'bank_usd', AccountType::Asset, NormalSide::Debit, 'BLimBanRba'],
        ['1180', 'transfers', AccountType::Asset, NormalSide::Debit, 'BLimKruSto'],
        ['1190', 'currency_exchange', AccountType::Liability, NormalSide::Credit, 'BSchTusTov'],
        ['1300', 'receivables', AccountType::Asset, NormalSide::Debit, 'BVorDebHad'],
        ['1390', 'receivables_revaluation', AccountType::Asset, NormalSide::Debit, 'BVorDebHad'],
        ['1400', 'prepaid', AccountType::Asset, NormalSide::Debit, 'BVorOvaVof'],
        ['1410', 'other_receivables', AccountType::Asset, NormalSide::Debit, 'BVorOvrOvk'],
        ['1500', 'vat_standard', AccountType::Liability, NormalSide::Credit, 'BSchBepBla'],
        ['1510', 'vat_reduced', AccountType::Liability, NormalSide::Credit, 'BSchBepBlv'],
        ['1520', 'input_vat', AccountType::Liability, NormalSide::Debit, 'BSchBepBoo'],
        ['1590', 'vat_settlement', AccountType::Liability, NormalSide::Credit, 'BSchBepBtw'],
        ['1600', 'payables', AccountType::Liability, NormalSide::Credit, 'BSchCreHac'],
        ['1690', 'payables_revaluation', AccountType::Liability, NormalSide::Credit, 'BSchCreHac'],
        ['1700', 'other_payables', AccountType::Liability, NormalSide::Credit, 'BSchOvsOvs'],
        ['1710', 'accrued', AccountType::Liability, NormalSide::Credit, 'BSchOpaOop'],
        ['1790', 'suspense', AccountType::Liability, NormalSide::Credit, 'BSchTusTov'],
        ['4100', 'housing', AccountType::Expense, NormalSide::Debit, 'WBedHuiOhv'],
        ['4200', 'transport', AccountType::Expense, NormalSide::Debit, 'WBedAutOak'],
        ['4300', 'depreciation_equipment', AccountType::Expense, NormalSide::Debit, 'WAfsAmvBei'],
        ['4310', 'depreciation_vehicles', AccountType::Expense, NormalSide::Debit, 'WAfsAmvTev'],
        ['4400', 'selling', AccountType::Expense, NormalSide::Debit, 'WBedVkkOvr'],
        ['4500', 'office', AccountType::Expense, NormalSide::Debit, 'WBedKanOka'],
        ['4900', 'general', AccountType::Expense, NormalSide::Debit, 'WBedAlkOal'],
        ['4910', 'payment_differences', AccountType::Expense, NormalSide::Debit, 'WBedAdlBet'],
        ['4920', 'bank_charges', AccountType::Expense, NormalSide::Debit, 'WBedAlkOal'],
        ['7000', 'cost_of_sales', AccountType::Expense, NormalSide::Debit, 'WKprInhInh'],
        ['7100', 'subcontracting', AccountType::Expense, NormalSide::Debit, 'WKprKuwKuw'],
        ['8000', 'services_standard', AccountType::Revenue, NormalSide::Credit, 'WOmzNodOdh'],
        ['8010', 'services_reduced', AccountType::Revenue, NormalSide::Credit, 'WOmzNodOdl'],
        ['8020', 'services_eu', AccountType::Revenue, NormalSide::Credit, 'WOmzNodOdi'],
        ['8030', 'goods_outside_eu', AccountType::Revenue, NormalSide::Credit, 'WOmzNohOln'],
        ['8100', 'goods_standard', AccountType::Revenue, NormalSide::Credit, 'WOmzNohOlh'],
        ['8110', 'goods_reduced', AccountType::Revenue, NormalSide::Credit, 'WOmzNohOlv'],
        ['8120', 'goods_eu', AccountType::Revenue, NormalSide::Credit, 'WOmzNohOli'],
        ['8900', 'other_income', AccountType::Revenue, NormalSide::Credit, 'WOvbOvoOvo'],
        ['9000', 'interest_expense', AccountType::Expense, NormalSide::Debit, 'WFbeRlsRef'],
        ['9010', 'interest_income', AccountType::Revenue, NormalSide::Credit, 'WFbeRlmRlm'],
        ['9100', 'unrealized_exchange_result', AccountType::Expense, NormalSide::Debit, 'WFbeWisWil'],
        ['9110', 'realized_exchange_loss', AccountType::Expense, NormalSide::Debit, 'WFbeWisWil'],
        ['9120', 'realized_exchange_gain', AccountType::Revenue, NormalSide::Credit, 'WFbeWisWis'],
    ],
    'sole_trader' => [
        ['500', 'owners_equity', AccountType::Equity, NormalSide::Credit, 'BEivKapOnd'],
        ['530', 'private_withdrawals', AccountType::Equity, NormalSide::Debit, 'BEivKapPro'],
        ['540', 'private_deposits', AccountType::Equity, NormalSide::Credit, 'BEivKapPrs'],
    ],
    'private_limited_company' => [
        ['500', 'share_capital', AccountType::Equity, NormalSide::Credit, 'BEivGokGea'],
        ['510', 'share_premium', AccountType::Equity, NormalSide::Credit, 'BEivAgiAgi'],
        ['520', 'other_reserves', AccountType::Equity, NormalSide::Credit, 'BEivOvrOrs'],
        ['590', 'result_for_the_year', AccountType::Equity, NormalSide::Credit, 'BEivOreRvh'],
        ['1720', 'net_wages_payable', AccountType::Liability, NormalSide::Credit, 'BSchSalNet'],
        ['1730', 'payroll_tax', AccountType::Liability, NormalSide::Credit, 'BSchBepLhe'],
        ['1740', 'corporate_income_tax', AccountType::Liability, NormalSide::Credit, 'BSchBepVpb'],
        ['1750', 'dividend_payable', AccountType::Liability, NormalSide::Credit, 'BSchOvsTbd'],
        ['4000', 'wages', AccountType::Expense, NormalSide::Debit, 'WPerLesLon'],
        ['4010', 'social_security', AccountType::Expense, NormalSide::Debit, 'WPerSolPsv'],
        ['9500', 'corporate_income_tax_expense', AccountType::Expense, NormalSide::Debit, 'WBelBgrBgr'],
    ],
    // Code, type and, for the bank and cash, the key of the account.
    'journals' => [
        ['VRK', JournalType::Sales, null],
        ['INK', JournalType::Purchase, null],
        ['BNK', JournalType::Bank, 'bank'],
        ['KAS', JournalType::Cash, 'cash'],
        ['MEM', JournalType::General, null],
        ['BEG', JournalType::Opening, null],
    ],
];
