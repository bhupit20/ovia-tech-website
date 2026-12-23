<?php
declare(strict_types=1);

require_once __DIR__ . '/mail-delivery.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

$payload = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}

$name = trim((string)($payload['name'] ?? ''));
$email = trim((string)($payload['email'] ?? ''));
$phone = trim((string)($payload['phone'] ?? 'Not provided'));
$company = trim((string)($payload['company'] ?? 'Not provided'));
$budget = trim((string)($payload['budget'] ?? 'Not provided'));
$timeline = trim((string)($payload['timeline'] ?? 'Not provided'));
$message = trim((string)($payload['message'] ?? ''));

if ($name === '' || $message === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Name and message are required']);
    exit;
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['error' => 'A valid email is required']);
    exit;
}

$from = 'Ovia Tech Leads <leads@oviatech.com>';
$subject = 'New Inquiry from ' . $name . ' - Ovia Tech';

$safeName = esc_html($name);
$safeEmail = esc_html($email !== '' ? $email : 'Not provided');
$safePhone = esc_html($phone !== '' ? $phone : 'Not provided');
$safeCompany = esc_html($company !== '' ? $company : 'Not provided');
$safeBudget = esc_html($budget !== '' ? $budget : 'Not provided');
$safeTimeline = esc_html($timeline !== '' ? $timeline : 'Not provided');
$safeMessage = nl2br(esc_html($message));

$html = <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="font-family:Arial,sans-serif;background:#f4f4f4;margin:0;padding:20px;">
  <div style="background:#fff;border-radius:12px;max-width:580px;margin:0 auto;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,.08);">
    <div style="background:#0f172a;padding:28px 32px;">
      <div style="display:inline-block;background:#eb4604;color:#fff;padding:4px 10px;border-radius:99px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;">New Inquiry</div>
      <h1 style="color:#fff;margin:12px 0 0;font-size:20px;">New Contact Form Submission</h1>
      <p style="color:rgba(255,255,255,.62);margin:6px 0 0;font-size:13px;">Received via oviatech.com contact form</p>
    </div>
    <div style="padding:28px 32px;color:#111;">
      <p><strong>Name:</strong> {$safeName}</p>
      <p><strong>Email:</strong> {$safeEmail}</p>
      <p><strong>Phone:</strong> {$safePhone}</p>
      <p><strong>Company:</strong> {$safeCompany}</p>
      <p><strong>Budget / Type:</strong> {$safeBudget}</p>
      <p><strong>Timeline:</strong> {$safeTimeline}</p>
      <p><strong>Message:</strong><br>{$safeMessage}</p>
    </div>
    <div style="background:#f8fafc;padding:16px 32px;text-align:center;color:#94a3b8;font-size:12px;">Sent via Ovia Tech Contact Form - oviatech.com</div>
  </div>
</body>
</html>
HTML;

$text = "New Contact Form Submission - Ovia Tech\n\n"
    . "Name: {$name}\n"
    . "Email: " . ($email !== '' ? $email : 'Not provided') . "\n"
    . "Phone: " . ($phone !== '' ? $phone : 'Not provided') . "\n"
    . "Company: " . ($company !== '' ? $company : 'Not provided') . "\n"
    . "Budget / Type: " . ($budget !== '' ? $budget : 'Not provided') . "\n"
    . "Timeline: " . ($timeline !== '' ? $timeline : 'Not provided') . "\n\n"
    . "Message:\n{$message}\n";

$replyTo = $email !== '' ? sanitize_header($name) . ' <' . $email . '>' : 'Ovia Tech <no-reply@oviatech.com>';
save_submission('contact', $payload);

$sent = ovia_deliver_enquiry([
    'from' => $from,
    'reply_to' => $replyTo,
    'subject' => $subject,
    'html' => $html,
    'text' => $text,
]);

if ($sent['ok']) {
    echo json_encode(['ok' => true]);
    exit;
}

http_response_code(500);
echo json_encode(['error' => 'Failed to send email', 'detail' => $sent['detail']]);

function esc_html(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sanitize_header(string $value): string {
    return trim(str_replace(["\r", "\n"], '', $value));
}

function send_resend_email(array $payload): array {
    $apiKey = getenv('RESEND_API_KEY');
    if (!$apiKey) {
        $viaScript = send_apps_script_email($payload);
        return $viaScript ?? send_local_mail($payload);
    }

    $ch = curl_init('https://api.resend.com/emails');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 15,
    ]);

    $response = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($response !== false && $status >= 200 && $status < 300) {
        return ['ok' => true, 'detail' => $response];
    }

    return ['ok' => false, 'detail' => $error !== '' ? $error : (string)$response];
}

// Fallback when no Resend key is configured: send via the host's sendmail.
function send_local_mail(array $payload): array {
    $boundary = 'b' . bin2hex(random_bytes(12));
    $fromAddress = 'leads@oviatech.com';
    if (preg_match('/<([^>]+)>/', $payload['from'], $m)) {
        $fromAddress = $m[1];
    }

    $headers = implode("\r\n", [
        'From: ' . sanitize_header($payload['from']),
        'Reply-To: ' . sanitize_header($payload['reply_to']),
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ]);

    $body = "--{$boundary}\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($payload['text']))
        . "--{$boundary}\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($payload['html']))
        . "--{$boundary}--\r\n";

    $subject = '=?UTF-8?B?' . base64_encode(sanitize_header($payload['subject'])) . '?=';
    $ok = mail(implode(', ', $payload['to']), $subject, $body, $headers, '-f' . $fromAddress);

    return ['ok' => $ok, 'detail' => $ok ? 'sent via mail()' : 'mail() failed'];
}

// Keep a copy of every submission outside the web root so nothing is lost if email fails.
function save_submission(string $kind, array $payload): void {
    $dir = dirname(__DIR__, 2) . '/form-submissions';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $entry = [
        'time' => date('c'),
        'type' => $kind,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
        'data' => $payload,
    ];
    @file_put_contents($dir . '/submissions.jsonl', json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}

// Send through a Google Apps Script web app (configured in ~/ovia-mail-config.php,
// outside the web root). Returns null when not configured so the caller can fall back.
function send_apps_script_email(array $payload): ?array {
    $configFile = dirname(__DIR__, 2) . '/ovia-mail-config.php';
    if (!is_file($configFile)) {
        return null;
    }
    $config = require $configFile;
    if (empty($config['apps_script_url']) || empty($config['apps_script_secret'])) {
        return null;
    }

    $ch = curl_init($config['apps_script_url']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode([
            'secret' => $config['apps_script_secret'],
            'subject' => $payload['subject'],
            'html' => $payload['html'],
            'text' => $payload['text'],
            'replyTo' => $payload['reply_to'],
            'to' => $payload['to'] ?? ovia_all_recipients(),
        ]),
        CURLOPT_TIMEOUT => 20,
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    $result = is_string($response) ? json_decode($response, true) : null;
    if (is_array($result) && !empty($result['ok'])) {
        return ['ok' => true, 'detail' => 'sent via Apps Script'];
    }

    return ['ok' => false, 'detail' => $error !== '' ? $error : (string)$response];
}
