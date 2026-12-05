<?php
/**
 * includes/member_phones.php — give members their second phone, and fold a member
 * entered twice into one record (bin/member_phones.php).
 *
 * Why: some members changed numbers and pay M-Koba from either; the leaders asked to
 * keep both (UKUU, 2026-12). M-Koba payments are matched by phone, main or second
 * (includes/transaction_import.php), so the second number goes in `mobile`.
 * A member entered twice under one name ("same person, keep both numbers") keeps one
 * record; the other is set Dormant so its number no longer competes for payments.
 *
 * The file a person prepares (CSV, one row per member):
 *   source_ref    the member's row in the member import (member_import_log)
 *   member        their name, as a check that the row is the right person
 *   second_phone  the number to add (0…, 255… or 9 digits), or empty
 *   merge_ref     source_ref of the duplicate record to fold into this one, or empty
 *
 * Nothing here touches the database: mp_plan() decides, the script applies.
 */

require_once __DIR__ . '/entrance_fee_import.php'; // efi_tokens()

if (!function_exists('mp_columns')) {
    function mp_columns(): array
    {
        return ['source_ref', 'member', 'second_phone', 'merge_ref'];
    }
}

if (!function_exists('mp_phone')) {
    /** A Tanzanian mobile number as 255XXXXXXXXX, or '' when it isn't one. */
    function mp_phone(string $raw): string
    {
        $d = preg_replace('/\D/', '', $raw);
        if (strlen($d) === 10 && $d[0] === '0') {
            $d = '255' . substr($d, 1);
        } elseif (strlen($d) === 9) {
            $d = '255' . $d;
        }
        return preg_match('/^255[67]\d{8}$/', $d) ? $d : '';
    }
}

if (!function_exists('mp_same_person')) {
    /** Do two names share a word (after cleaning)? A guard against a wrong row. */
    function mp_same_person(string $a, string $b): bool
    {
        return (bool) array_intersect(efi_tokens($a), efi_tokens($b));
    }
}

if (!function_exists('mp_plan')) {
    /**
     * What to change, row by row. A row with any problem changes nothing.
     *
     * @param array $rows    each ['source_ref','member','second_phone','merge_ref']
     * @param array $members source_ref => ['id','name','phone','mobile','user_id','contributions']
     * @param array $owners  255… => customer ids of ACTIVE members using that number
     * @return array{actions: array, problems: string[]}
     */
    function mp_plan(array $rows, array $members, array $owners): array
    {
        $actions = [];
        $problems = [];
        $touched = [];
        foreach ($rows as $r) {
            $ref = trim((string) ($r['source_ref'] ?? ''));
            $name = trim((string) ($r['member'] ?? ''));
            $rawPhone = trim((string) ($r['second_phone'] ?? ''));
            $mergeRef = trim((string) ($r['merge_ref'] ?? ''));
            $label = "$ref $name";

            $m = $members[$ref] ?? null;
            if ($m === null) {
                $problems[] = "$label: not in this group";
                continue;
            }
            if (!mp_same_person($m['name'], $name)) {
                $problems[] = "$label: the group has \"{$m['name']}\" on this row";
                continue;
            }
            if (isset($touched[$m['id']])) {
                $problems[] = "$label: this member is already on another row";
                continue;
            }

            $dup = null;
            if ($mergeRef !== '') {
                $dup = $members[$mergeRef] ?? null;
                if ($dup === null) {
                    $problems[] = "$label: the duplicate $mergeRef is not in this group";
                    continue;
                }
                if ($dup['id'] === $m['id']) {
                    $problems[] = "$label: a record can't be merged into itself";
                    continue;
                }
                if (!mp_same_person($m['name'], $dup['name'])) {
                    $problems[] = "$label: \"{$dup['name']}\" ($mergeRef) doesn't look like the same person";
                    continue;
                }
                if ((int) ($dup['contributions'] ?? 0) > 0) {
                    $problems[] = "$label: \"{$dup['name']}\" ($mergeRef) already has {$dup['contributions']} contribution(s); move them first";
                    continue;
                }
                if (isset($touched[$dup['id']])) {
                    $problems[] = "$label: the duplicate $mergeRef is already on another row";
                    continue;
                }
            }

            $setMobile = null;
            if ($rawPhone !== '') {
                $p = mp_phone($rawPhone);
                if ($p === '') {
                    $problems[] = "$label: '$rawPhone' is not a mobile number";
                    continue;
                }
                $main = mp_phone((string) $m['phone']);
                $second = mp_phone((string) $m['mobile']);
                if ($second === $main) {
                    $second = ''; // the main number repeated: no second phone yet
                }
                if (!in_array($p, [$main, $second], true)) {
                    if ($second !== '') {
                        $problems[] = "$label: already has a second phone ({$m['mobile']})";
                        continue;
                    }
                    $others = array_diff($owners[$p] ?? [], [$m['id'], $dup['id'] ?? 0]);
                    if ($others) {
                        $problems[] = "$label: $p is another member's number";
                        continue;
                    }
                    $setMobile = $p;
                }
            }

            if ($setMobile === null && $dup === null) {
                $problems[] = "$label: nothing to change";
                continue;
            }
            $touched[$m['id']] = true;
            if ($dup !== null) {
                $touched[$dup['id']] = true;
            }
            $actions[] = [
                'id' => $m['id'], 'name' => $m['name'], 'mobile' => $setMobile,
                'retire' => $dup === null ? null : ['id' => $dup['id'], 'name' => $dup['name'], 'user_id' => $dup['user_id']],
            ];
        }
        return ['actions' => $actions, 'problems' => $problems];
    }
}
