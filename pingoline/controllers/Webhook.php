<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Live call events from PingoLine: POST /pingoline/webhook/events
 *
 * Public, so every request must carry a valid X-XPBX-Signature (HMAC-SHA256 of
 * the raw body with the webhook secret). No secret saved = nothing is accepted.
 */
class Webhook extends App_Controller
{
    private const MAX_CLOCK_SKEW = 600;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('pingoline/pingoline_model');
    }

    public function events()
    {
        $raw    = (string) file_get_contents('php://input');
        $secret = trim((string) get_option('pingoline_webhook_secret'));
        $sent   = (string) ($_SERVER['HTTP_X_XPBX_SIGNATURE'] ?? '');

        if ($secret === '' || $sent === '' || !hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $sent)) {
            $this->reply(401, 'Bad signature');
        }

        $event = json_decode($raw, true);
        if (!is_array($event) || empty($event['event'])) {
            $this->reply(422, 'Bad payload');
        }

        switch ($event['event']) {
            case 'addon.changed':
                // Replaying an old "active" must not unlock anything.
                if (empty($event['at']) || abs(time() - strtotime((string) $event['at'])) > self::MAX_CLOCK_SKEW) {
                    $this->reply(422, 'Stale event');
                }
                $this->pingoline_model->set_active(!empty($event['active']));
                break;

            case 'call.ringing':
            case 'call.answered':
                // The next popup check asks PingoLine again instead of using the cached list.
                $this->pingoline_model->forget_live_calls();
                break;

            case 'call.ended':
                $this->pingoline_model->forget_live_calls();
                if ($this->pingoline_model->is_active()) {
                    $this->pingoline_model->import_call($event);
                }
                break;
        }

        $this->reply(200, 'ok');
    }

    private function reply(int $status, string $message): void
    {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($status);
        echo json_encode(['ok' => $status === 200, 'message' => $message]);
        exit;
    }
}
