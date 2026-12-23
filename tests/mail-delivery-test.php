<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/public/api/mail-delivery.php';

function assert_true(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$primary = ovia_primary_recipients();
$additional = ovia_additional_recipients();
$all = ovia_all_recipients();

assert_true($primary === ['oviatech.ca@gmail.com', 'bhupindersinght20@gmail.com'], 'primary recipients stay the two existing Gmail inboxes');
assert_true($additional === ['allen@oviatech.com'], 'additional recipient is allen@oviatech.com');
assert_true($all === ['oviatech.ca@gmail.com', 'bhupindersinght20@gmail.com', 'allen@oviatech.com'], 'combined list keeps both Gmail inboxes and adds allen@');

putenv('RESEND_API_KEY');
$calls = [];
$sender = function (array $payload) use (&$calls): array {
    $calls[] = $payload['to'];
    return ['ok' => true, 'detail' => 'mock'];
};

$result = ovia_deliver_enquiry([
    'from' => 'Ovia Tech Leads <leads@oviatech.com>',
    'reply_to' => 'Tester <tester@example.com>',
    'subject' => 'Mock enquiry',
    'html' => '<p>Mock</p>',
    'text' => 'Mock',
], $sender);

assert_true(!empty($result['ok']), 'delivery reports success when the primary send succeeds');
assert_true(count($calls) === 2, 'mail() / Resend path sends twice: primary inboxes, then allen@');
assert_true($calls[0] === $primary, 'first send still goes only to the two existing Gmail recipients');
assert_true($calls[1] === $additional, 'second send goes to allen@ without replacing the Gmail recipients');

$calls = [];
$failAdditional = function (array $payload) use (&$calls, $additional): array {
    $calls[] = $payload['to'];
    if ($payload['to'] === $additional) {
        return ['ok' => false, 'detail' => 'mock additional failure'];
    }
    return ['ok' => true, 'detail' => 'mock'];
};

$result = ovia_deliver_enquiry([
    'from' => 'Ovia Tech Leads <leads@oviatech.com>',
    'reply_to' => 'Tester <tester@example.com>',
    'subject' => 'Mock enquiry',
    'html' => '<p>Mock</p>',
    'text' => 'Mock',
], $failAdditional);

assert_true(!empty($result['ok']), 'existing Gmail delivery still succeeds if the allen@ copy fails');
assert_true($calls[0] === $primary, 'failed additional send does not retry or replace the primary Gmail send');

$calls = [];
$failPrimary = function (array $payload) use (&$calls): array {
    $calls[] = $payload['to'];
    return ['ok' => false, 'detail' => 'mock primary failure'];
};

$result = ovia_deliver_enquiry([
    'from' => 'Ovia Tech Leads <leads@oviatech.com>',
    'reply_to' => 'Tester <tester@example.com>',
    'subject' => 'Mock enquiry',
    'html' => '<p>Mock</p>',
    'text' => 'Mock',
], $failPrimary);

assert_true(empty($result['ok']), 'overall delivery fails when the original Gmail send fails');
assert_true(count($calls) === 1, 'allen@ is not attempted when the primary Gmail send fails');

echo "All mail delivery tests passed without sending email.\n";
