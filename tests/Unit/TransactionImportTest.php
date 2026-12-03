<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Bulk transaction import parsing (PR-2): the pure helpers in
 * includes/transaction_import.php that normalise M-Koba and our-template rows.
 * Uses real M-Koba values (Excel ".00" phones, "5,000.00" amounts, dd/mm/yyyy).
 */
class TransactionImportTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../includes/transaction_import.php';
    }

    public function testNormalizePhoneHandlesExcelAndPrefix(): void
    {
        $this->assertSame('767276015', mkoba_normalize_phone('255767276015.00')); // M-Koba Excel form
        $this->assertSame('712345678', mkoba_normalize_phone('0712345678'));
        $this->assertSame('712345678', mkoba_normalize_phone('255712345678'));
        $this->assertSame('712345678', mkoba_normalize_phone('+255 712 345 678'));
        $this->assertSame('', mkoba_normalize_phone(''));
    }

    public function testParseAmountStripsCommas(): void
    {
        $this->assertSame(5000.0, mkoba_parse_amount('"5,000.00"'));
        $this->assertSame(5000.0, mkoba_parse_amount('5,000.00'));
        $this->assertSame(285000.0, mkoba_parse_amount('285,000.00'));
        $this->assertSame(0.0, mkoba_parse_amount('0'));
    }

    public function testParseDate(): void
    {
        $this->assertSame('2026-02-28', mkoba_parse_date('28/02/2026 23:50'));
        $this->assertSame('2026-02-28', mkoba_parse_date('28/02/2026'));
        $this->assertNull(mkoba_parse_date(''));
        $this->assertNull(mkoba_parse_date('not a date'));
    }

    public function testIsContributionSkipsNonContributions(): void
    {
        $this->assertTrue(mkoba_is_contribution('Member Contribution'));
        $this->assertTrue(mkoba_is_contribution('App contribution'));
        $this->assertTrue(mkoba_is_contribution('contribute for other member'));
        $this->assertTrue(mkoba_is_contribution('App contribution on behalf'));
        $this->assertFalse(mkoba_is_contribution('Group Transfer'));
        $this->assertFalse(mkoba_is_contribution('Opening an account on cbs'));
        $this->assertFalse(mkoba_is_contribution(''));
    }

    public function testParseMkobaRowFromRealValues(): void
    {
        $row = mkoba_parse_row([
            'no' => '1', 'trans_id' => 'DBS9N7LOXOR', 'receipt' => 'DBS9N7LOXOR',
            'date' => '28/02/2026 23:50', 'member name' => 'CONSESA MUNISHI',
            'member id' => '255767276015.00', 'source' => '255767276015.00',
            'destination' => '60243499376.00', 'amount' => '5,000.00',
            'trans type' => 'Member Contribution',
        ]);
        $this->assertSame('767276015', $row['phone']);
        $this->assertSame(5000.0, $row['amount']);
        $this->assertSame('2026-02-28', $row['date']);
        $this->assertSame('DBS9N7LOXOR', $row['receipt']);
        $this->assertSame('CONSESA MUNISHI', $row['name']);
        $this->assertSame('monthly', $row['type']);
        $this->assertSame('M-Koba', $row['account']);
    }

    public function testParseMkobaRowSkipsNonContributionsAndZero(): void
    {
        $this->assertNull(mkoba_parse_row(['member id' => '255767276015.00', 'amount' => '5,000', 'trans type' => 'Group Transfer']));
        $this->assertNull(mkoba_parse_row(['member id' => '255767276015.00', 'amount' => '0', 'trans type' => 'Member Contribution']));
        $this->assertNull(mkoba_parse_row(['member id' => '', 'amount' => '5,000', 'trans type' => 'Member Contribution']));
    }

    public function testTemplateRowValidatesTypeAndAccount(): void
    {
        $ok = txn_template_parse_row([
            'receipt_number' => 'RCP-1', 'date' => '2026-06-27', 'member_phone' => '0712345678',
            'member_name' => 'Juma', 'amount' => '5000', 'type' => 'entrance', 'account' => 'Cash',
            'description' => 'fee',
        ]);
        $this->assertSame('712345678', $ok['phone']);
        $this->assertSame('2026-06-27', $ok['date']);
        $this->assertSame('entrance', $ok['type']);
        $this->assertSame('Cash', $ok['account']);
        $this->assertSame('fee', $ok['description']);

        // Bad type/account fall back safely.
        $bad = txn_template_parse_row(['member_phone' => '0712345678', 'amount' => '5000', 'type' => 'hacker', 'account' => 'Swiss Bank']);
        $this->assertSame('monthly', $bad['type']);
        $this->assertNull($bad['account']);
    }

    public function testUnmatchedRowsToCsvHasHeaderAndRows(): void
    {
        $csv = unmatched_rows_to_csv([
            [
                'name' => 'Consesa Munishi', 'phone' => '767276015', 'amount' => 5000.0,
                'date' => '2026-02-28', 'receipt' => 'DBS9N7LOXOR',
                'trans_type' => 'Member Contribution', 'reason' => 'No matching member',
            ],
        ]);
        $lines = array_values(array_filter(explode("\n", trim($csv)), fn($l) => $l !== ''));
        $this->assertSame('member_name,phone,amount,date,receipt,trans_type,reason', trim($lines[0]));
        $this->assertStringContainsString('Consesa Munishi', $lines[1]);
        $this->assertStringContainsString('767276015', $lines[1]);
        $this->assertStringContainsString('No matching member', $lines[1]);
    }

    public function testUnmatchedRowsToCsvHandlesMissingKeysAndEmptyList(): void
    {
        // Header-only when there are no rejects.
        $this->assertSame('member_name,phone,amount,date,receipt,trans_type,reason', trim(unmatched_rows_to_csv([])));

        // Missing keys don't fatal; reason defaults.
        $csv = unmatched_rows_to_csv([['phone' => '712345678']]);
        $this->assertStringContainsString('712345678', $csv);
        $this->assertStringContainsString('No matching member', $csv);
    }

    public function testAPaymentGoesToTheOneMemberWithThatPhone(): void
    {
        $this->assertSame([42, null], txn_pick_member([42]));
        $this->assertSame([42, null], txn_pick_member(['42', 42]), 'the same member twice is still one member');
    }

    public function testAPhoneNobodyHasIsUnmatched(): void
    {
        $this->assertSame([null, 'No matching member'], txn_pick_member([]));
    }

    public function testAPhoneSharedByTwoMembersIsNeverGuessed(): void
    {
        // UKUU has 15 phones shared by two members (often spouses): the old
        // LIMIT 1 credited whichever row came first, silently.
        [$id, $why] = txn_pick_member([7, 19]);
        $this->assertNull($id);
        $this->assertStringStartsWith('Phone shared by 2 members', $why);
    }

    public function testTheImportAsksForEveryMatchAndUsesTheRule(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../actions/import_contributions.php');
        $this->assertStringNotContainsString("c.phone LIKE ?\n        LIMIT 1", $src);
        // Every member on the phone comes back (the index keeps them all), and the rule decides.
        $this->assertStringContainsString('[$member_id, $whyUnmatched] = txn_pick_member($phoneIndex[$p[\'phone\']] ?? []);', $src);
        $this->assertStringContainsString('$phoneIndex = txn_phone_index(', $src);
        $this->assertStringContainsString("'reason'     => \$whyUnmatched,", $src);
    }
    public function testAMemberIsFoundByTheSecondPhoneAndTheMkobaNumber(): void
    {
        // UKUU: members who changed numbers pay from the old one and the new one.
        $index = txn_phone_index([
            ['customer_id' => 5, 'phone' => '0712345678', 'mobile' => '+255 754 111 222', 'mpesa_number' => '0688999000'],
        ]);
        $this->assertSame([5], $index['712345678']);
        $this->assertSame([5], $index['754111222'], 'the second phone matches');
        $this->assertSame([5], $index['688999000'], 'the M-Koba number matches');
    }

    public function testTheSameNumberTwiceOnOneMemberIsNotASharedPhone(): void
    {
        // The member import copied phone into mobile: that must not look like two members.
        $index = txn_phone_index([['customer_id' => 5, 'phone' => '0712345678', 'mobile' => '255712345678', 'mpesa_number' => null]]);
        $this->assertSame([5], $index['712345678']);
        $this->assertSame([5, null], txn_pick_member($index['712345678']));
    }

    public function testASecondPhoneThatIsAnotherMembersPhoneIsShared(): void
    {
        // One member's second number is another member's main number: never guess.
        $index = txn_phone_index([
            ['customer_id' => 1, 'phone' => '0711000001', 'mobile' => '0711000002'],
            ['customer_id' => 2, 'phone' => '0711000002', 'mobile' => ''],
        ]);
        $this->assertSame([1, 2], $index['711000002']);
        $this->assertNull(txn_pick_member($index['711000002'])[0]);
        $this->assertSame([1], $index['711000001']);
    }

    public function testTheImportReadsEveryNumberOfAMember(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../actions/import_contributions.php');
        $this->assertStringContainsString('SELECT c.customer_id, c.phone, c.mobile, c.mpesa_number FROM customers c', $src);
    }

    public function testTheEditMemberFormPostsToARoutedHandlerWithItsToken(): void
    {
        // It posted to a bare 'process_edit_customer.php', which no route serves: saving never worked.
        $form = (string) file_get_contents(__DIR__ . '/../../app/bms/customer/edit_customer.php');
        $this->assertStringContainsString("url: '<?= getUrl('api/process_edit_customer') ?>',", $form);
        $this->assertStringNotContainsString("url: 'process_edit_customer.php'", $form);
        $this->assertStringContainsString("formData.append('csrf_token'", $form);
        $this->assertStringContainsString('name="mobile"', $form);

        $roots = (string) file_get_contents(__DIR__ . '/../../roots.php');
        $this->assertStringContainsString("'api/process_edit_customer' => API_DIR . '/process_edit_customer.php'", $roots);

        $api = (string) file_get_contents(__DIR__ . '/../../api/process_edit_customer.php');
        $this->assertStringContainsString("require_once __DIR__ . '/../includes/require_csrf.php';", $api);
        // A field the form doesn't send (city, tax_id) keeps its value.
        $this->assertStringContainsString('array_key_exists($k, $_POST)', $api);
    }
}
