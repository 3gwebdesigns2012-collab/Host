<?php
namespace App\Services\Routeros;

/** Joins RouterOS `/export` reply rows (RouterOS 7 `=ret=` chunks, RouterOS 6 `=text=` lines) into one script. */
final class RouterExportText
{
    /** @param array<int, array<string,string>> $replies */
    public static function join(array $replies): string
    {
        $out = '';
        foreach ($replies as $row) {
            if (isset($row['ret'])) { $out .= $row['ret']; }
            elseif (isset($row['text'])) { $out .= $row['text']; $out .= "\n"; }
        }
        return $out;
    }

    /** Counts the configuration objects an export contains, for snapshot summaries and change detection. @return array<string,int> */
    public static function summarize(string $script): array
    {
        $summary = ['lines' => count(array_filter(explode("\n", $script), static fn(string $line) => trim($line) !== ''))];
        foreach (['/ppp/secret add', '/ppp/profile add', '/ip/hotspot/user add', '/ip/hotspot/profile add', '/ip/firewall/filter add', '/ip/firewall/nat add', '/ip/dhcp-server/lease add', '/ip/address add', '/interface/vlan add', '/queue/simple add', '/ip/ipbinding add', '/radius add'] as $needle) {
            $key = trim(str_replace(' add', '', $needle), '/');
            $summary[$key] = substr_count($script, $needle);
        }
        return $summary;
    }

    /** Line-level difference between two exports: added and removed lines (secrets are already masked by hide-sensitive). @return array{added:string[],removed:string[],unchanged:int} */
    public static function diff(string $old, string $new): array
    {
        $a = array_values(array_filter(array_map('trim', explode("\n", $old)), static fn(string $l) => $l !== ''));
        $b = array_values(array_filter(array_map('trim', explode("\n", $new)), static fn(string $l) => $l !== ''));
        $countOld = array_count_values($a); $countNew = array_count_values($b);
        $added = []; $removed = []; $unchanged = 0;
        foreach ($countNew as $line => $n) { $old = $countOld[$line] ?? 0; if ($n > $old) { $added = array_merge($added, array_fill(0, $n - $old, $line)); } $unchanged += min($n, $old); }
        foreach ($countOld as $line => $n) { $new = $countNew[$line] ?? 0; if ($n > $new) { $removed = array_merge($removed, array_fill(0, $n - $new, $line)); } }
        return ['added' => array_values($added), 'removed' => array_values($removed), 'unchanged' => $unchanged];
    }
}
