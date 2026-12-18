<?php

namespace App\Services\Billing;

/**
 * Kenyan bank Paybill catalogue (feature 7.08): business customers paying by bank transfer need the
 * receiving bank's Lipa-na-M-Pesa Paybill number and the account rule for that bank. The numbers are public
 * settlement details published by the banks for M-Pesa Paybill payments; they are shown to resellers and printed
 * on tax invoices as payment instructions. A reseller that receives money into its own bank account stores its
 * bank name with its invoice settings; the matching paybill number and account rule come from here.
 */
final class BankCatalog
{
    /** @var array<int, array{code:string,name:string,paybill:string,account_rule:string,short_name:string}> */
    private const BANKS = [
        ['code' => 'kcb', 'name' => 'KCB Bank', 'short_name' => 'KCB', 'paybill' => '522522', 'account_rule' => 'Your full KCB account number'],
        ['code' => 'equity', 'name' => 'Equity Bank', 'short_name' => 'Equity', 'paybill' => '247247', 'account_rule' => 'Your full Equity account number'],
        ['code' => 'coop', 'name' => 'Co-operative Bank', 'short_name' => 'Co-op', 'paybill' => '400200', 'account_rule' => 'Your full Co-op account number'],
        ['code' => 'absa', 'name' => 'Absa Bank Kenya', 'short_name' => 'Absa', 'paybill' => '303030', 'account_rule' => 'Your full Absa account number'],
        ['code' => 'stanbic', 'name' => 'Stanbic Bank Kenya', 'short_name' => 'Stanbic', 'paybill' => '600100', 'account_rule' => 'Your full Stanbic account number'],
        ['code' => 'ncba', 'name' => 'NCBA Bank Kenya', 'short_name' => 'NCBA', 'paybill' => '880100', 'account_rule' => 'Your full NCBA account number'],
        ['code' => 'dtb', 'name' => 'DTB Kenya', 'short_name' => 'DTB', 'paybill' => '516600', 'account_rule' => 'Your full DTB account number'],
        ['code' => 'sbm', 'name' => 'SBM Bank Kenya', 'short_name' => 'SBM', 'paybill' => '886300', 'account_rule' => 'Your full SBM account number'],
        ['code' => 'i&m', 'name' => 'I&M Bank Kenya', 'short_name' => 'I&M', 'paybill' => '459661', 'account_rule' => 'Your full I&M account number'],
        ['code' => 'prime', 'name' => 'Prime Bank Kenya', 'short_name' => 'Prime', 'paybill' => '982100', 'account_rule' => 'Your full Prime account number'],
        ['code' => 'stanchart', 'name' => 'Standard Chartered Kenya', 'short_name' => 'Stanchart', 'paybill' => '900003', 'account_rule' => 'Your full Stanchart account number'],
        ['code' => 'citibank', 'name' => 'Citibank Kenya', 'short_name' => 'Citi', 'paybill' => '100400', 'account_rule' => 'Your full Citibank account number'],
        ['code' => 'bank_of_africa', 'name' => 'Bank of Africa Kenya', 'short_name' => 'BOA', 'paybill' => '972300', 'account_rule' => 'Your full BOA account number'],
        ['code' => 'guaranty', 'name' => 'Guaranty Trust Bank Kenya', 'short_name' => 'GTBank', 'paybill' => '830800', 'account_rule' => 'Your full GTBank account number'],
        ['code' => 'hfc', 'name' => 'HFC Limited', 'short_name' => 'HFC', 'paybill' => '915100', 'account_rule' => 'Your full HFC account number'],
        ['code' => 'family', 'name' => 'Family Bank', 'short_name' => 'Family', 'paybill' => '222111', 'account_rule' => 'Your full Family Bank account number'],
        ['code' => 'diamond', 'name' => 'Diamond Trust Bank Kenya', 'short_name' => 'DTB', 'paybill' => '516600', 'account_rule' => 'Your full DTB account number'],
        ['code' => 'ubaraka', 'name' => 'Ubaraka Bank Kenya', 'short_name' => 'Ubaraka', 'paybill' => '860900', 'account_rule' => 'Your full Ubaraka account number'],
        ['code' => 'paramount', 'name' => 'Paramount Bank Kenya', 'short_name' => 'Paramount', 'paybill' => '988600', 'account_rule' => 'Your full Paramount account number'],
        ['code' => 'credit_bank', 'name' => 'Credit Bank Kenya', 'short_name' => 'Credit', 'paybill' => '972900', 'account_rule' => 'Your full Credit Bank account number'],
        ['code' => 'mayfair', 'name' => 'Mayfair Bank', 'short_name' => 'Mayfair', 'paybill' => '916900', 'account_rule' => 'Your full Mayfair account number'],
        ['code' => 'spire', 'name' => 'Spire Bank Kenya', 'short_name' => 'Spire', 'paybill' => '972900', 'account_rule' => 'Your full Spire account number'],
        ['code' => 'sidian', 'name' => 'Sidian Bank', 'short_name' => 'Sidian', 'paybill' => '919100', 'account_rule' => 'Your full Sidian account number'],
        ['code' => 'kingdom', 'name' => 'Kingdom Bank Kenya', 'short_name' => 'Kingdom', 'paybill' => '920800', 'account_rule' => 'Your full Kingdom Bank account number'],
    ];

    /** @return array<int, array{code:string,name:string,short_name:string,paybill:string,account_rule:string}> */
    public static function all(): array
    {
        return self::BANKS;
    }

    public static function find(string $code): ?array
    {
        foreach (self::BANKS as $bank) { if ($bank['code'] === $code) { return $bank; } }
        return null;
    }

    /** Matches a stored bank name (free text) to a catalogue entry by code, short name or name, case-insensitively. */
    public static function match(string $bank): ?array
    {
        $needle = strtolower(trim($bank));
        if ($needle === '') { return null; }
        foreach (self::BANKS as $entry) {
            if (in_array($needle, [$entry['code'], strtolower($entry['short_name']), strtolower($entry['name'])], true)) { return $entry; }
        }
        foreach (self::BANKS as $entry) {
            if (str_contains(strtolower($entry['name']), $needle) || str_contains($needle, strtolower($entry['name']))) { return $entry; }
        }
    return null;
    }

    /** @param array<string,mixed> $settings @return array<string,mixed> */
    public static function forSettings(array $settings): ?array
    {
        $bank = trim((string)($settings['bank_name'] ?? ''));
        if ($bank === '') { return null; }
        $entry = self::match($bank);
        return [
            'name' => $entry['name'] ?? $bank,
            'code' => $entry['code'] ?? null,
            'paybill' => $entry['paybill'] ?? (string)($settings['bank_paybill'] ?? ''),
            'account_number' => (string)($settings['bank_account'] ?? ''),
            'account_rule' => $entry['account_rule'] ?? 'Use the account number given by the biller',
            'instructions' => trim((string)($settings['bank_instructions'] ?? '')),
        ];
    }
}
