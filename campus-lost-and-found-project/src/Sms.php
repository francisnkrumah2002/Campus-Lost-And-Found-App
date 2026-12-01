<?php
declare(strict_types=1);

interface SmsSender
{
    public function send(string $to, string $message): bool;
}

// External service: SMS. One class, three providers (set SMS_PROVIDER in .env):
//   console          writes the text to the PHP error log and the sms_log table (default, no account, nothing reaches a phone)
//   arkesel          sends real texts through Arkesel (Ghana). Needs ARKESEL_API_KEY and a registered SMS_SENDER_ID
//   africastalking   sends through Africa's Talking (AT_USERNAME=sandbox only reaches their simulator)
// A failed SMS never stops the app: the reason is saved in sms_log.status.
final class Sms implements SmsSender
{
    /** @param callable|null $http function(string $url, array $headers, string $body): array{status:int, body:string}  (tests pass a fake) */
    public function __construct(private PDO $db, private array $cfg, private $http = null) {}

    public function send(string $to, string $message): bool
    {
        try {
            switch (strtolower($this->cfg['provider'])) {
                case 'arkesel':
                    $this->sendArkesel($to, $message);
                    $this->log($to, $message, 'sent');
                    break;
                case 'africastalking':
                    $this->sendAfricasTalking($to, $message);
                    $this->log($to, $message, 'sent');
                    break;
                default:
                    error_log("[SMS to $to] $message");
                    $this->log($to, $message, 'console');
            }
            return true;
        } catch (Throwable $e) {
            $this->log($to, $message, 'failed: ' . $e->getMessage());
            return false;
        }
    }

    private function sendArkesel(string $to, string $message): void
    {
        if (($this->cfg['arkesel_key'] ?? '') === '') throw new RuntimeException('ARKESEL_API_KEY is not set in .env');
        $r = $this->post(
            $this->cfg['arkesel_url'] ?? 'https://sms.arkesel.com/api/v2/sms/send',
            ['api-key: ' . $this->cfg['arkesel_key'], 'Content-Type: application/json', 'Accept: application/json'],
            json_encode([
                'sender'     => mb_substr($this->cfg['sender'] ?: 'CampusLF', 0, 11),
                'message'    => $message,
                'recipients' => [$to],
            ])
        );
        $json = json_decode($r['body'], true);
        // Arkesel can answer HTTP 200 with status "error" (for example: no credit, or sender name not approved)
        if ($r['status'] < 200 || $r['status'] >= 300 || !is_array($json) || ($json['status'] ?? '') !== 'success') {
            $why = is_array($json) && isset($json['message']) ? (string) $json['message'] : 'HTTP ' . $r['status'];
            throw new RuntimeException('Arkesel refused the message: ' . $why);
        }
    }

    private function sendAfricasTalking(string $to, string $message): void
    {
        $user = $this->cfg['at_username'] ?: 'sandbox';
        $base = $user === 'sandbox' ? 'https://api.sandbox.africastalking.com' : 'https://api.africastalking.com';
        $r = $this->post(
            $base . '/version1/messaging',
            ['apiKey: ' . $this->cfg['at_key'], 'Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
            http_build_query(['username' => $user, 'to' => $to, 'message' => $message])
        );
        if ($r['status'] < 200 || $r['status'] >= 300) throw new RuntimeException('SMS provider returned ' . $r['status']);
    }

    private function post(string $url, array $headers, string $body): array
    {
        $call = $this->http ?? [$this, 'curlPost'];
        return $call($url, $headers, $body);
    }

    private function curlPost(string $url, array $headers, string $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
                                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
        $out = curl_exec($ch);
        if ($out === false) throw new RuntimeException('Could not reach the SMS provider: ' . curl_error($ch));
        return ['status' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'body' => (string) $out];
    }

    private function log(string $to, string $message, string $status): void
    {
        try {
            $this->db->prepare('INSERT INTO sms_log(to_phone, message, status) VALUES (?, ?, ?)')
                     ->execute([$to, $message, mb_substr($status, 0, 255)]);
        } catch (Throwable $e) {
            error_log('Could not write sms_log: ' . $e->getMessage());
        }
    }
}
