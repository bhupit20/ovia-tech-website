<?php
declare(strict_types=1);

/**
 * Enquiry mail helpers shared by the contact and chatbot endpoints.
 *
 * Existing Gmail recipients stay on the primary send. allen@ is added on a
 * follow-up send so a provider rejection of the new address cannot block the
 * two inboxes that already receive enquiries.
 *
 * Recipient lists that live outside this repo:
 * - RESEND_API_KEY (environment): if set, Resend is used and the To list below is sent.
 * - ~/ovia-mail-config.php (outside the web root): Apps Script URL/secret only.
 *   The deployed Apps Script may still hardcode its own recipients.
 * - Netlify ADMIN_EMAIL / SMTP_* variables, if the site is ever served from Netlify.
 */

function ovia_primary_recipients(): array {
    return ['oviatech.ca@gmail.com', 'bhupindersinght20@gmail.com'];
}

function ovia_additional_recipients(): array {
    return ['allen@oviatech.com'];
}

function ovia_all_recipients(): array {
    return array_values(array_unique(array_merge(
        ovia_primary_recipients(),
        ovia_additional_recipients()
    )));
}

function ovia_apps_script_configured(): bool {
    $configFile = dirname(__DIR__, 2) . '/ovia-mail-config.php';
    if (!is_file($configFile)) {
        return false;
    }
    $config = require $configFile;
    return is_array($config)
        && !empty($config['apps_script_url'])
        && !empty($config['apps_script_secret']);
}

/**
 * Send to the original Gmail pair first. Only after that succeeds, send a
 * separate copy to allen@. Apps Script is a single call that includes the
 * full To list, because a second Apps Script call would duplicate mail if
 * the deployed script ignores the To field and uses hardcoded recipients.
 *
 * $sender is injectable for tests and must accept the same payload shape as
 * send_resend_email().
 */
function ovia_deliver_enquiry(array $payload, ?callable $sender = null): array {
    $sender = $sender ?? 'send_resend_email';
    $primary = ovia_primary_recipients();
    $additional = ovia_additional_recipients();

    if (!getenv('RESEND_API_KEY') && ovia_apps_script_configured()) {
        $payload['to'] = ovia_all_recipients();
        return $sender($payload);
    }

    $primaryPayload = $payload;
    $primaryPayload['to'] = $primary;
    $primaryResult = $sender($primaryPayload);
    if (empty($primaryResult['ok'])) {
        return $primaryResult;
    }

    $additionalPayload = $payload;
    $additionalPayload['to'] = $additional;
    $additionalResult = $sender($additionalPayload);
    if (empty($additionalResult['ok'])) {
        error_log('Additional enquiry recipient send failed: ' . (string)($additionalResult['detail'] ?? ''));
    }

    return $primaryResult;
}
