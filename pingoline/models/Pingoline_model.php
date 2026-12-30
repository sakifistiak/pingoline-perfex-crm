<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Pingoline_model extends App_Model
{
    /** This request's own answer: Perfex's get_option() does not see an update made in the same request. */
    private ?bool $active = null;

    public function __construct()
    {
        parent::__construct();
    }

    private function base_url(): string
    {
        $url = trim((string) get_option('pingoline_base_url'));
        return rtrim($url !== '' ? $url : 'https://pingoline.com/api/v1', '/');
    }

    public function request(string $method, string $path, array $query = [], ?array $body = null, ?string $override_token = null, ?string $override_base = null): array
    {
        $token = $override_token !== null ? trim($override_token) : trim((string) get_option('pingoline_api_token'));
        $base  = $override_base !== null ? rtrim(trim($override_base), '/') : $this->base_url();

        if ($token === '') {
            return ['success' => false, 'status' => 0, 'error' => 'PingoLine API token is not configured.'];
        }

        $url = $base . '/' . ltrim($path, '/');
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }

        $headers = [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);

        if ($raw === false) {
            return ['success' => false, 'status' => 0, 'error' => 'cURL error: ' . $err];
        }

        $decoded = json_decode($raw, true);
        if ($code >= 200 && $code < 300) {
            return ['success' => true, 'status' => $code, 'data' => $decoded ?: []];
        }

        // The package is the licence: PingoLine says so on every request.
        if ($override_token === null && ($decoded['error']['code'] ?? '') === 'addon_required') {
            $this->set_active(false);
        }

        $msg = $decoded['error']['message'] ?? ($decoded['message'] ?? ('HTTP ' . $code));
        return ['success' => false, 'status' => $code, 'error' => $msg, 'data' => $decoded];
    }

    public function check_status(?string $token = null, ?string $base = null): array
    {
        return $this->request('GET', '/crm/status', [], null, $token, $base);
    }

    /**
     * Is the CRM integration on in the customer's PingoLine package? The last
     * known answer; refresh_status(), the webhook and every API call keep it true.
     */
    public function is_active(): bool
    {
        return $this->active ?? get_option('pingoline_crm_active') == '1';
    }

    public function set_active(bool $active): void
    {
        if ($this->is_active() !== $active) {
            update_option('pingoline_crm_active', $active ? '1' : '0');
        }
        $this->active = $active;
    }

    /** Ask PingoLine now. A network error keeps the last known answer. */
    public function refresh_status(): array
    {
        $res = $this->check_status();
        if ($res['success']) {
            $addon = $res['data']['data']['addon'] ?? [];
            $this->set_active(!empty($addon['active']));
            update_option('pingoline_crm_plan', (string) ($addon['plan'] ?? ''));
            update_option('pingoline_crm_expires', (string) ($addon['expires_at'] ?? ''));
        } elseif (in_array($res['status'], [401, 403], true)) {
            $this->set_active(false);
        }
        return $res;
    }

    public function get_extensions(): array
    {
        $res = $this->request('GET', '/crm/extensions');
        if ($res['success']) {
            return $res['data']['data'] ?? [];
        }
        return [];
    }

    public function get_staff_extension(int $staff_id): string
    {
        if (!$this->db->table_exists(db_prefix() . 'pingoline_staff_extensions')) {
            return '';
        }
        $row = $this->db->where('staff_id', $staff_id)
            ->get(db_prefix() . 'pingoline_staff_extensions')
            ->row();
        return $row ? trim((string) $row->extension_number) : '';
    }

    public function get_all_staff_extensions(): array
    {
        if (!$this->db->table_exists(db_prefix() . 'pingoline_staff_extensions')) {
            return [];
        }
        $rows = $this->db->get(db_prefix() . 'pingoline_staff_extensions')->result_array();
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['staff_id']] = [
                'extension_number' => $r['extension_number'] ?? '',
                'sip_username'     => $r['sip_username'] ?? '',
                'has_password'     => !empty($r['sip_password']),
            ];
        }
        return $map;
    }

    public function get_staff_sip_config(int $staff_id): ?array
    {
        if (!$this->db->table_exists(db_prefix() . 'pingoline_staff_extensions')) {
            return null;
        }
        $row = $this->db->where('staff_id', $staff_id)
            ->get(db_prefix() . 'pingoline_staff_extensions')
            ->row_array();
        if (!$row || empty($row['sip_username']) || empty($row['sip_password'])) {
            return null;
        }

        $password = $this->reveal((string) $row['sip_password']);
        if ($password === '') {
            return null;
        }

        $server = $this->sip_server($staff_id, trim((string) $row['sip_username']), $password);

        return [
            'extension'    => trim((string) $row['extension_number']),
            'sip_username' => $server['username'],
            'sip_password' => $password,
            'ws_url'       => $server['ws_url'],
            'sip_domain'   => $server['domain'],
            'ice_servers'  => $server['ice_servers'],
        ];
    }

    /**
     * Where the browser phone connects. Asked from PingoLine at most every ten
     * minutes per staff member, so it does not slow every admin page down.
     */
    private function sip_server(int $staff_id, string $username, string $password): array
    {
        $key    = 'pingoline_sip_' . $staff_id;
        $cached = $this->session->userdata($key);
        if (is_array($cached) && $cached['for'] === $username && $cached['until'] > time()) {
            return $cached;
        }

        $server = [
            'for'         => $username,
            'username'    => $username,
            'ws_url'      => trim((string) get_option('pingoline_ws_url')) ?: 'wss://sip.pingoline.com/ws',
            'domain'      => trim((string) get_option('pingoline_sip_domain')) ?: 'sip.pingoline.com',
            'ice_servers' => [['urls' => 'stun:stun.l.google.com:19302']],
        ];

        $res = $this->phone_login($username, $password);
        if ($res['success']) {
            $d = $res['data'];
            $server['username']    = $d['username'] ?? $server['username'];
            $server['ws_url']      = $d['sip']['ws_url'] ?? $server['ws_url'];
            $server['domain']      = $d['sip']['domain'] ?? $server['domain'];
            $server['ice_servers'] = !empty($d['sip']['ice_servers']) ? $d['sip']['ice_servers'] : $server['ice_servers'];
        }
        $server['until'] = time() + ($res['success'] ? 600 : 60);
        $this->session->set_userdata($key, $server);

        return $server;
    }

    /** Check a phone login with PingoLine; the answer has the phone's server settings. */
    public function phone_login(string $username, string $password): array
    {
        $ch = curl_init(preg_replace('#/api/v\d+$#', '', $this->base_url()) . '/api/mobile/v1/login');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_POSTFIELDS     => json_encode(['username' => $username, 'password' => $password]),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
        ]);
        $out  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $d    = json_decode((string) $out, true);

        if ($code >= 200 && $code < 300 && !empty($d['extension'])) {
            return ['success' => true, 'data' => $d];
        }

        return ['success' => false, 'error' => $out === false ? 'Could not reach PingoLine.' : ($d['message'] ?? 'HTTP ' . $code)];
    }

    /** SIP passwords are stored encrypted with the CRM's own key. */
    public function saved_sip_password(int $staff_id): string
    {
        $row = $this->db->where('staff_id', $staff_id)->get(db_prefix() . 'pingoline_staff_extensions')->row();
        return $row ? $this->reveal((string) $row->sip_password) : '';
    }

    private function reveal(string $stored): string
    {
        if (strpos($stored, 'enc:') !== 0) {
            return $stored; // saved by a version that did not encrypt
        }
        return (string) ($this->encryption->decrypt(substr($stored, 4)) ?: '');
    }

    public function save_staff_extensions(array $ext_map, array $sip_user_map = [], array $sip_pass_map = []): void
    {
        $table = db_prefix() . 'pingoline_staff_extensions';
        foreach ($ext_map as $staff_id => $ext) {
            $sid  = (int) $staff_id;
            $ext  = trim((string) $ext);
            $susr = trim((string) ($sip_user_map[$staff_id] ?? ''));
            $spwd = (string) ($sip_pass_map[$staff_id] ?? '');

            if ($sid <= 0) {
                continue;
            }
            $existing = $this->db->where('staff_id', $sid)->get($table)->row_array();
            if ($ext === '' && $susr === '') {
                if ($existing) {
                    $this->db->where('staff_id', $sid)->delete($table);
                }
                continue;
            }

            $save_data = [
                'extension_number' => $ext,
                'sip_username'     => $susr !== '' ? $susr : null,
            ];
            if ($spwd !== '') {
                $save_data['sip_password'] = 'enc:' . $this->encryption->encrypt($spwd);
            } elseif ($existing) {
                $save_data['sip_password'] = $existing['sip_password'] ?? null;
            }

            if ($existing) {
                $this->db->where('staff_id', $sid)->update($table, $save_data);
            } else {
                $save_data['staff_id'] = $sid;
                $this->db->insert($table, $save_data);
            }
        }
    }

    public function originate_call(string $extension, string $phone, string $reference = ''): array
    {
        $payload = [
            'extension' => $extension,
            'phone'     => $this->normalize_phone($phone),
        ];
        if ($reference !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $reference)) {
            $payload['reference'] = $reference;
        }

        $res = $this->request('POST', '/crm/calls/originate', [], $payload);

        if ($res['success']) {
            // Record initial outbound call attempt locally
            $uid = 'out_' . time() . '_' . mt_rand(1000, 9999);
            $lead_id = null;
            if (preg_match('/^lead_(\d+)$/', $reference, $m)) {
                $lead_id = (int) $m[1];
            } else {
                $ctx = $this->lookup_caller_context($phone);
                $lead_id = $ctx['lead_id'] ?? null;
            }

            $this->upsert_call_row([
                'call_uid'    => $uid,
                'lead_id'     => $lead_id,
                'staff_id'    => get_staff_user_id() ?: null,
                'extension'   => $extension,
                'phone'       => $payload['phone'],
                'direction'   => 'outbound',
                'disposition' => 'DIALING',
                'reference'   => $reference ?: null,
                'started_at'  => date('Y-m-d H:i:s'),
            ]);
            $res['call_uid'] = $uid;
        }

        return $res;
    }

    /**
     * Calls going on now. Shared by all staff for a few seconds, so many open
     * CRM tabs don't use up the API key's requests per minute.
     */
    public function get_live_calls(): array
    {
        $cached = json_decode((string) get_option('pingoline_live_cache'), true);
        if (is_array($cached) && ($cached['until'] ?? 0) >= time()) {
            return $cached['calls'];
        }

        $res   = $this->request('GET', '/crm/calls/live');
        $calls = $res['success'] ? ($res['data']['data'] ?? []) : [];
        update_option('pingoline_live_cache', json_encode(['until' => time() + ($res['success'] ? 3 : 15), 'calls' => $calls]), 0);

        return $calls;
    }

    public function forget_live_calls(): void
    {
        update_option('pingoline_live_cache', '', 0);
    }

    /**
     * Copy new and changed calls into the CRM, oldest change first, page by
     * page. The first run goes back 30 days.
     */
    public function sync_calls(): array
    {
        $since  = trim((string) get_option('pingoline_last_sync_at')) ?: gmdate('Y-m-d\TH:i:s\Z', time() - 30 * 86400);
        $latest = $since;
        $synced = 0;

        for ($page = 1; $page <= 20; $page++) {
            $res = $this->request('GET', '/crm/calls', ['updated_since' => $since, 'per_page' => 100, 'page' => $page]);
            if (!$res['success']) {
                return $res;
            }

            foreach ($res['data']['data'] ?? [] as $call) {
                $this->import_call($call);
                $latest = $call['updated_at'] ?? $latest;
                $synced++;
            }

            if ($page >= (int) ($res['data']['meta']['last_page'] ?? 1)) {
                break;
            }
        }

        if ($latest !== $since) {
            // One second back: calls changed in that same second are read again, never missed.
            update_option('pingoline_last_sync_at', gmdate('Y-m-d\TH:i:s\Z', strtotime($latest) - 1));
        }

        return ['success' => true, 'synced' => $synced];
    }

    /**
     * One call as PingoLine sends it (GET /crm/calls and the call.ended event).
     */
    public function import_call(array $c): void
    {
        $uid = (string) ($c['id'] ?? '');
        if ($uid === '') {
            return;
        }

        $dir   = (string) ($c['direction'] ?? 'outbound');
        $phone = (string) ($dir === 'inbound' ? ($c['from'] ?? '') : ($c['to'] ?? ''));
        $ext   = (string) ($c['extension'] ?? '');
        $ref   = (string) ($c['reference'] ?? '');

        $row = [
            'call_uid'    => $uid,
            'lead_id'     => preg_match('/^lead_(\d+)$/', $ref, $m) ? (int) $m[1] : $this->find_lead_id($phone),
            'staff_id'    => $this->find_staff_by_extension($ext),
            'extension'   => $ext ?: null,
            'phone'       => $phone ?: null,
            'direction'   => $dir,
            'disposition' => $c['disposition'] ?? null,
            'duration'    => (int) ($c['duration'] ?? 0),
            'billsec'     => (int) ($c['billed_seconds'] ?? 0),
            'reference'   => $ref ?: null,
        ];
        if (!empty($c['at'])) {
            $row['started_at'] = date('Y-m-d H:i:s', strtotime($c['at']));
        }
        if (!empty($c['ended_at'])) {
            $row['ended_at'] = date('Y-m-d H:i:s', strtotime($c['ended_at']));
        }
        // The call.ended event has no recording yet; the next sync brings it.
        if (array_key_exists('recording_url', $c)) {
            $row['has_recording'] = empty($c['recording_url']) ? 0 : 1;
            $row['recording_url'] = $c['recording_url'];
        }

        $this->upsert_call_row($row);
    }

    private function find_lead_id(string $phone): ?int
    {
        $suffix = $this->phone_suffix($phone);
        if ($suffix === '') {
            return null;
        }
        $row = $this->db->query('SELECT id FROM ' . db_prefix() . "leads
            WHERE RIGHT(REPLACE(REPLACE(REPLACE(phonenumber, '+', ''), ' ', ''), '-', ''), 10) = ?
            ORDER BY id DESC LIMIT 1", [$suffix])->row();
        return $row ? (int) $row->id : null;
    }

    /**
     * The row a call or note belongs to: by id, else the local "just started"
     * row (out_…) for the same number and extension around that time.
     */
    private function find_local_row(string $phone, ?string $extension, string $around)
    {
        $suffix = $this->phone_suffix($phone);
        if ($suffix === '' || !$extension) {
            return null;
        }
        $at = strtotime($around);
        return $this->db->like('call_uid', 'out_', 'after')
            ->where('extension', $extension)
            ->like('phone', $suffix, 'before')
            ->where('started_at >=', date('Y-m-d H:i:s', $at - 600))
            ->where('started_at <=', date('Y-m-d H:i:s', $at + 600))
            ->order_by('id', 'DESC')->limit(1)
            ->get(db_prefix() . 'pingoline_calls')->row();
    }

    public function save_note(string $call_uid, string $phone, string $note): void
    {
        $table = db_prefix() . 'pingoline_calls';
        $ext   = $this->get_staff_extension((int) get_staff_user_id());
        $row   = $call_uid !== '' ? $this->db->where('call_uid', $call_uid)->get($table)->row() : null;

        if (!$row && $this->phone_suffix($phone) !== '') {
            // The call log may have arrived already, under PingoLine's own id.
            $row = $this->db->where('extension', $ext)->like('phone', $this->phone_suffix($phone), 'before')
                ->where('started_at >=', date('Y-m-d H:i:s', time() - 7200))
                ->order_by('started_at', 'DESC')->limit(1)->get($table)->row();
        }

        if ($row) {
            $this->db->where('id', $row->id)->update($table, ['note' => $note, 'updated_at' => date('Y-m-d H:i:s')]);
            return;
        }

        $this->upsert_call_row([
            'call_uid'   => 'out_' . time() . '_' . mt_rand(1000, 9999),
            'lead_id'    => $this->find_lead_id($phone),
            'staff_id'   => get_staff_user_id() ?: null,
            'extension'  => $ext ?: null,
            'phone'      => $phone,
            'note'       => $note,
            'started_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function upsert_call_row(array $data): void
    {
        $table = db_prefix() . 'pingoline_calls';
        if (!$this->db->table_exists($table) || empty($data['call_uid'])) {
            return;
        }

        $existing = $this->db->where('call_uid', $data['call_uid'])->get($table)->row();
        if (!$existing && strpos($data['call_uid'], 'out_') !== 0 && !empty($data['started_at'])) {
            // The real call takes over the row made when the button was clicked, note included.
            $existing = $this->find_local_row((string) ($data['phone'] ?? ''), $data['extension'] ?? null, $data['started_at']);
        }
        if ($existing) {
            $data['updated_at'] = date('Y-m-d H:i:s');
            // Preserve existing non-empty note or staff_id
            if (empty($data['staff_id']) && !empty($existing->staff_id)) {
                unset($data['staff_id']);
            }
            if (empty($data['lead_id']) && !empty($existing->lead_id)) {
                unset($data['lead_id']);
            }
            $this->db->where('id', $existing->id)->update($table, $data);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $this->db->insert($table, $data);
        }
    }

    public function count_lead_calls(int $lead_id, string $phone = ''): int
    {
        return count($this->get_lead_calls($lead_id, $phone));
    }

    public function get_lead_calls(int $lead_id, string $phone = ''): array
    {
        $db_prefix = db_prefix();
        $table     = $db_prefix . 'pingoline_calls';
        if (!$this->db->table_exists($table)) {
            return [];
        }

        $suffix = $this->phone_suffix($phone);
        $where  = 'c.lead_id = ?';
        $params = [$lead_id];

        if ($suffix !== '') {
            $where = '(c.lead_id = ? OR RIGHT(REPLACE(REPLACE(REPLACE(c.phone, "+", ""), " ", ""), "-", ""), 10) = ?)';
            $params[] = $suffix;
        }

        $sql = "
            SELECT c.*, TRIM(CONCAT(s.firstname, ' ', s.lastname)) as staff_name
            FROM {$table} c
            LEFT JOIN {$db_prefix}staff s ON s.staffid = c.staff_id
            WHERE {$where}
            ORDER BY COALESCE(c.started_at, c.created_at) DESC
            LIMIT 30
        ";

        return $this->db->query($sql, $params)->result_array();
    }

    public function lookup_caller_context(string $phone): array
    {
        $db_prefix = db_prefix();
        $suffix    = $this->phone_suffix($phone);

        $ctx = [
            'customer_name'      => '',
            'lead_id'            => null,
            'client_id'          => null,
            'orders_count'       => 0,
            'orders_total'       => 0,
            'last_order_summary' => '',
            'courier_rate'       => null,
            'courier_delivered'  => 0,
            'courier_total'      => 0,
            // Shop details show only where a shop module keeps them.
            'has_orders'         => $this->db->table_exists($db_prefix . 'ecomcore_orders'),
            'has_courier'        => $this->db->table_exists($db_prefix . 'fraudcheck_lookups'),
        ];

        if ($suffix === '') {
            return $ctx;
        }

        // 1. Lead lookup
        $lead = $this->db->query("
            SELECT id, name, client_id
            FROM {$db_prefix}leads
            WHERE RIGHT(REPLACE(REPLACE(REPLACE(phonenumber, '+', ''), ' ', ''), '-', ''), 10) = ?
            ORDER BY id DESC LIMIT 1
        ", [$suffix])->row();

        if ($lead) {
            $ctx['lead_id']       = (int) $lead->id;
            $ctx['customer_name'] = $lead->name;
            $ctx['client_id']     = $lead->client_id ? (int) $lead->client_id : null;
        }

        // 2. Customer lookup: a contact's number, else the company's
        if (!$ctx['client_id'] || $ctx['customer_name'] === '') {
            $match  = "RIGHT(REPLACE(REPLACE(REPLACE(%s, '+', ''), ' ', ''), '-', ''), 10) = ?";
            $client = $this->db->query("SELECT userid, TRIM(CONCAT(firstname, ' ', lastname)) AS name FROM {$db_prefix}contacts
                WHERE " . sprintf($match, 'phonenumber') . ' ORDER BY is_primary DESC, id DESC LIMIT 1', [$suffix])->row()
                ?: $this->db->query("SELECT userid, company AS name FROM {$db_prefix}clients
                WHERE " . sprintf($match, 'phonenumber') . ' ORDER BY userid DESC LIMIT 1', [$suffix])->row();
            if ($client) {
                $ctx['client_id'] = $ctx['client_id'] ?: (int) $client->userid;
                if ($ctx['customer_name'] === '') {
                    $ctx['customer_name'] = $client->name;
                }
            }
        }

        // 3. Ecomcore orders lookup (if module installed)
        if ($this->db->table_exists($db_prefix . 'ecomcore_orders')) {
            $orders = $this->db->query("
                SELECT id, customer_name, total, status, created_at
                FROM {$db_prefix}ecomcore_orders
                WHERE RIGHT(REPLACE(REPLACE(REPLACE(customer_phone, '+', ''), ' ', ''), '-', ''), 10) = ?
                ORDER BY id DESC
            ", [$suffix])->result_array();

            if (!empty($orders)) {
                $ctx['orders_count'] = count($orders);
                $sum = 0.0;
                foreach ($orders as $o) {
                    $sum += (float) $o['total'];
                }
                $ctx['orders_total'] = round($sum, 2);
                $last = $orders[0];
                if ($ctx['customer_name'] === '' && !empty($last['customer_name'])) {
                    $ctx['customer_name'] = $last['customer_name'];
                }
                $ctx['last_order_summary'] = 'Order #' . $last['id'] . ' (' . strtoupper($last['status']) . ', ' . number_format((float) $last['total'], 0) . ' BDT)';
            }
        }

        // 4. Courier Fraud Check lookup (from tblfraudcheck_lookups or live BDCourier)
        if ($this->db->table_exists($db_prefix . 'fraudcheck_lookups')) {
            $fc = $this->db->query("
                SELECT *
                FROM {$db_prefix}fraudcheck_lookups
                WHERE RIGHT(REPLACE(REPLACE(REPLACE(phone, '+', ''), ' ', ''), '-', ''), 10) = ?
                ORDER BY id DESC LIMIT 1
            ", [$suffix])->row_array();

            if (!$fc && file_exists(FCPATH . 'modules/ecomcore/models/Fraudcheck_model.php')) {
                $this->load->model('ecomcore/fraudcheck_model');
                $live_fc = $this->fraudcheck_model->check($this->normalize_phone($phone));
                if (is_array($live_fc) && !empty($live_fc)) {
                    $fc = $live_fc;
                }
            }

            if ($fc) {
                $ctx['courier_total']     = (int) ($fc['total_parcels'] ?? ($fc['total'] ?? 0));
                $ctx['courier_delivered'] = (int) ($fc['delivered'] ?? ($fc['success'] ?? 0));
                $ctx['courier_cancelled'] = (int) ($fc['cancelled'] ?? ($fc['cancel'] ?? 0));
                if (isset($fc['delivery_rate']) && $fc['delivery_rate'] !== '') {
                    $ctx['courier_rate'] = (float) $fc['delivery_rate'];
                } elseif (isset($fc['success_ratio']) && $fc['success_ratio'] !== '') {
                    $ctx['courier_rate'] = (float) $fc['success_ratio'];
                } elseif ($ctx['courier_total'] > 0) {
                    $ctx['courier_rate'] = round(($ctx['courier_delivered'] / $ctx['courier_total']) * 100);
                }
            }
        }

        return $ctx;
    }

    /**
     * How the call a staff member just made ended (null while it is not in the call log yet).
     */
    public function check_recent_call_status(string $phone, ?string $since_iso = null): ?array
    {
        $norm = $this->normalize_phone($phone);
        $res  = $norm === '' ? null : $this->request('GET', '/crm/calls', ['phone' => $norm, 'per_page' => 1]);
        $call = $res['data']['data'][0] ?? null;

        if (!$call || ($since_iso !== null && strtotime($call['at']) < strtotime($since_iso) - 15)) {
            return null;
        }

        $this->import_call($call);

        return [
            'call_uid'    => $call['id'],
            'disposition' => $call['disposition'] ?? '',
            'duration'    => (int) ($call['duration'] ?? 0),
            'billsec'     => (int) ($call['billed_seconds'] ?? 0),
        ];
    }

    public function find_staff_by_extension(string $ext): ?int
    {
        if ($ext === '' || !$this->db->table_exists(db_prefix() . 'pingoline_staff_extensions')) {
            return null;
        }
        $row = $this->db->where('extension_number', $ext)
            ->get(db_prefix() . 'pingoline_staff_extensions')
            ->row();
        return $row ? (int) $row->staff_id : null;
    }

    public function proxy_recording(string $call_uid): void
    {
        $token = trim((string) get_option('pingoline_api_token'));
        $ch    = curl_init($this->base_url() . '/crm/calls/' . rawurlencode($call_uid) . '/recording');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
        ]);
        $audio = curl_exec($ch);
        $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctype = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);

        if ($code === 200 && $audio !== false && $audio !== '' && strpos($ctype, 'audio/') === 0) {
            header('Content-Type: ' . $ctype);
            header('Content-Length: ' . strlen($audio));
            echo $audio;
            exit;
        }

        show_404();
    }

    private function normalize_phone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (strlen($digits) === 10 && $digits[0] === '1') {
            return '0' . $digits;
        }
        if (strlen($digits) === 13 && substr($digits, 0, 3) === '880') {
            return '0' . substr($digits, 3);
        }
        return trim($phone);
    }

    private function phone_suffix(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        return strlen($digits) >= 10 ? substr($digits, -10) : '';
    }
}
