<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Pingoline extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('pingoline/pingoline_model');
    }

    public function index()
    {
        redirect(admin_url('pingoline/calls'));
    }

    public function calls()
    {
        if (!staff_can('view', 'pingoline')) {
            access_denied('PingoLine Call Logs');
        }

        $db_prefix = db_prefix();
        $where     = [];
        $bindings  = [];

        $search    = trim((string) $this->input->get('search'));
        $direction = trim((string) $this->input->get('direction'));
        $staff_id  = (int) $this->input->get('staff_id');

        if ($search !== '') {
            $like = '%' . $search . '%';
            $where[] = '(c.phone LIKE ? OR c.extension LIKE ? OR l.name LIKE ? OR c.note LIKE ?)';
            $bindings = array_merge($bindings, [$like, $like, $like, $like]);
        }
        if ($direction !== '') {
            $where[] = 'c.direction = ?';
            $bindings[] = $direction;
        }
        if ($staff_id > 0) {
            $where[] = 'c.staff_id = ?';
            $bindings[] = $staff_id;
        }

        $where_sql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

        $sql = "
            SELECT c.*,
                   TRIM(CONCAT(s.firstname, ' ', s.lastname)) as staff_name,
                   l.name as lead_name
            FROM {$db_prefix}pingoline_calls c
            LEFT JOIN {$db_prefix}staff s ON s.staffid = c.staff_id
            LEFT JOIN {$db_prefix}leads l ON l.id = c.lead_id
            {$where_sql}
            ORDER BY COALESCE(c.started_at, c.created_at) DESC
            LIMIT 200
        ";

        $data['title']     = 'PingoLine Call Logs & Recordings';
        $data['calls']     = $this->db->query($sql, $bindings)->result_array();
        $data['staff']     = $this->db->select('staffid, firstname, lastname')->where('active', 1)->get($db_prefix . 'staff')->result_array();
        $data['search']    = $search;
        $data['direction'] = $direction;
        $data['staff_id']  = $staff_id;

        $this->load->view('pingoline/calls', $data);
    }

    public function settings()
    {
        if (!staff_can('settings', 'pingoline')) {
            access_denied('PingoLine Settings');
        }

        if ($this->input->post()) {
            if ($this->input->post('pingoline_settings')) {
                update_option('pingoline_enabled', $this->input->post('pingoline_enabled') ? '1' : '0');
                update_option('pingoline_live_popup_enabled', $this->input->post('pingoline_live_popup_enabled') ? '1' : '0');
                update_option('pingoline_base_url', rtrim(trim((string) $this->input->post('pingoline_base_url')), '/') ?: 'https://pingoline.com/api/v1');
                update_option('pingoline_api_token', trim((string) $this->input->post('pingoline_api_token')));
                update_option('pingoline_webhook_secret', trim((string) $this->input->post('pingoline_webhook_secret')));
                $sip_dom = trim((string) $this->input->post('pingoline_sip_domain')) ?: 'sip.pingoline.com';
                $ws_url  = trim((string) $this->input->post('pingoline_ws_url'));
                if ($ws_url === '') {
                    $ws_url = 'wss://' . $sip_dom . '/ws';
                }
                update_option('pingoline_ws_url', $ws_url);
                update_option('pingoline_sip_domain', $sip_dom);
                update_option('pingoline_status_confirm', (int) $this->input->post('pingoline_status_confirm'));
                update_option('pingoline_status_hold', (int) $this->input->post('pingoline_status_hold'));
                $res = get_option('pingoline_api_token') != '' ? $this->pingoline_model->refresh_status() : null;
                if ($res && !$res['success']) {
                    set_alert('warning', 'Saved, but PingoLine did not accept the key: ' . $res['error']);
                } else {
                    set_alert('success', 'PingoLine settings saved.');
                }
                redirect(admin_url('pingoline/settings'));
            }

            if ($this->input->post('save_extensions')) {
                $ext_map  = $this->input->post('staff_ext');
                $susr_map = $this->input->post('staff_sip_user') ?: [];
                $spwd_map = $this->input->post('staff_sip_pass') ?: [];
                if (is_array($ext_map)) {
                    $this->pingoline_model->save_staff_extensions($ext_map, $susr_map, $spwd_map);
                }
                set_alert('success', 'Staff extension mapping saved.');
                redirect(admin_url('pingoline/settings'));
            }
        }

        if (get_option('pingoline_api_token') != '') {
            $this->pingoline_model->refresh_status();
        }

        $db_prefix = db_prefix();
        $this->load->model('leads_model');
        $data['title']            = 'PingoLine Settings';
        $data['lead_statuses']    = $this->leads_model->get_status();
        $data['staff_members']    = $this->db->select('staffid, firstname, lastname, email')->where('active', 1)->order_by('firstname', 'ASC')->get($db_prefix . 'staff')->result_array();
        $data['staff_extensions'] = $this->pingoline_model->get_all_staff_extensions();
        $data['pbx_extensions']   = $this->pingoline_model->is_active() ? $this->pingoline_model->get_extensions() : [];

        $this->load->view('pingoline/settings', $data);
    }

    public function caller_context_ajax()
    {
        if (!staff_can('view', 'pingoline') && !staff_can('call', 'pingoline')) {
            echo json_encode(['success' => false]);
            exit;
        }
        $phone = trim((string) $this->input->post('phone'));
        $ctx = $phone !== '' ? $this->pingoline_model->lookup_caller_context($phone) : [];
        echo json_encode(['success' => true, 'context' => $ctx]);
        exit;
    }

    public function test_status_ajax()
    {
        if (!staff_can('settings', 'pingoline')) {
            echo json_encode(['success' => false, 'error' => 'Permission denied.']);
            exit;
        }

        $token = trim((string) $this->input->post('api_token'));
        $base  = trim((string) $this->input->post('base_url'));

        $res = $this->pingoline_model->check_status(
            $token !== '' ? $token : null,
            $base !== '' ? $base : null
        );
        echo json_encode($res);
        exit;
    }

    public function test_extension_ajax()
    {
        if (!staff_can('settings', 'pingoline')) {
            echo json_encode(['success' => false, 'error' => 'Permission denied.']);
            exit;
        }

        $staff_id = (int) $this->input->post('staff_id');
        $sip_user = trim((string) $this->input->post('sip_username'));
        $sip_pass = (string) $this->input->post('sip_password');

        if ($sip_pass === '' && $staff_id > 0) {
            $sip_pass = $this->pingoline_model->saved_sip_password($staff_id);
        }

        if ($sip_user === '' || $sip_pass === '') {
            echo json_encode(['success' => false, 'error' => 'Enter SIP Username and SIP Password first.']);
            exit;
        }

        $res = $this->pingoline_model->phone_login($sip_user, $sip_pass);
        echo json_encode($res['success'] ? [
            'success'   => true,
            'extension' => $res['data']['extension'],
            'domain'    => $res['data']['sip']['domain'] ?? '',
        ] : ['success' => false, 'error' => $res['error']]);
        exit;
    }

    public function sync_calls_ajax()
    {
        if (!staff_can('view', 'pingoline')) {
            echo json_encode(['success' => false, 'error' => 'Permission denied.']);
            exit;
        }

        $res = $this->pingoline_model->sync_calls();
        echo json_encode($res);
        exit;
    }

    public function originate_ajax()
    {
        if (!staff_can('call', 'pingoline')) {
            echo json_encode(['success' => false, 'error' => 'You do not have Click-to-Call permission.']);
            exit;
        }

        $phone     = trim((string) $this->input->post('phone'));
        $reference = trim((string) $this->input->post('reference'));
        if ($phone === '') {
            echo json_encode(['success' => false, 'error' => 'Phone number is required.']);
            exit;
        }

        $staff_id  = (int) get_staff_user_id();
        $extension = $this->pingoline_model->get_staff_extension($staff_id);

        if ($extension === '') {
            echo json_encode([
                'success' => false,
                'error'   => 'No PingoLine extension mapped to your staff account. Please map it in PingoLine > Settings & Extensions.',
            ]);
            exit;
        }

        $res = $this->pingoline_model->originate_call($extension, $phone, $reference);
        if ($res['success']) {
            $ctx = $this->pingoline_model->lookup_caller_context($phone);
            echo json_encode([
                'success'   => true,
                'message'   => 'Ringing your extension (' . $extension . ') to call ' . $phone,
                'extension' => $extension,
                'call_uid'  => $res['call_uid'] ?? '',
                'context'   => $ctx,
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'error'   => $res['error'] ?? 'Failed to originate call.',
            ]);
        }
        exit;
    }

    public function live_poll_ajax()
    {
        if (!staff_can('view', 'pingoline')) {
            echo json_encode(['success' => false]);
            exit;
        }

        $watch_phone = trim((string) $this->input->get('phone'));
        $watch_since = trim((string) $this->input->get('since'));

        $staff_id = (int) get_staff_user_id();
        $my_ext   = $this->pingoline_model->get_staff_extension($staff_id);
        if ($my_ext === '' || !$this->pingoline_model->is_active()) {
            echo json_encode(['success' => true, 'active_call' => null]);
            exit;
        }
        $live     = $this->pingoline_model->get_live_calls();

        $matched = null;
        foreach ($live as $c) {
            $ext = (string) ($c['extension'] ?? ($c['extension_number'] ?? ''));
            if ($ext === $my_ext) {
                $matched = $c;
                break;
            }
        }

        if ($matched) {
            $dir   = strtolower((string) ($matched['direction'] ?? 'inbound'));
            $phone = $dir === 'inbound'
                ? (string) ($matched['from'] ?? ($matched['caller'] ?? ''))
                : (string) ($matched['to'] ?? ($matched['callee'] ?? ''));

            $ctx = $this->pingoline_model->lookup_caller_context($phone);

            echo json_encode([
                'success'     => true,
                'active_call' => [
                    'call_uid' => $matched['id'] ?? ($matched['uniqueid'] ?? ''),
                    'state'    => strtoupper((string) ($matched['state'] ?? 'ACTIVE CALL')) . ' (' . strtoupper($dir) . ')',
                    'ended'    => false,
                    'phone'    => $phone,
                    'context'  => $ctx,
                ],
            ]);
            exit;
        }

        // If watching an outbound call and it's no longer in live calls, check CDR for final disposition
        if ($watch_phone !== '') {
            $cdr = $this->pingoline_model->check_recent_call_status($watch_phone, $watch_since ?: null);
            if ($cdr) {
                echo json_encode([
                    'success'    => true,
                    'ended_call' => $cdr,
                ]);
                exit;
            }
        }

        echo json_encode(['success' => true, 'active_call' => null]);
        exit;
    }

    public function save_call_note_ajax()
    {
        if (!staff_can('view', 'pingoline') && !staff_can('call', 'pingoline')) {
            echo json_encode(['success' => false, 'error' => 'Permission denied.']);
            exit;
        }

        $call_uid = trim((string) $this->input->post('call_uid'));
        $phone    = trim((string) $this->input->post('phone'));
        $note     = trim((string) $this->input->post('note'));

        if ($note === '') {
            echo json_encode(['success' => false, 'error' => 'Note cannot be empty.']);
            exit;
        }

        $this->pingoline_model->save_note($call_uid, $phone, $note);

        $ctx = $this->pingoline_model->lookup_caller_context($phone);
        if (!empty($ctx['lead_id'])) {
            $this->load->model('leads_model');
            $this->leads_model->log_lead_activity($ctx['lead_id'], 'PingoLine Call Note: ' . $note);
        }

        echo json_encode(['success' => true]);
        exit;
    }

    public function recording($call_uid)
    {
        if (!staff_can('view', 'pingoline')) {
            access_denied('PingoLine Recording');
        }
        $this->pingoline_model->proxy_recording(urldecode((string) $call_uid));
    }

    /**
     * Quick Confirm / Hold / Cancel lead & pending order from the live call popup
     */
    public function quick_lead_status_ajax()
    {
        if (!staff_can('view', 'pingoline') && !staff_can('call', 'pingoline')) {
            echo json_encode(['success' => false, 'error' => 'Permission denied.']);
            exit;
        }

        $action  = strtolower(trim((string) $this->input->post('action')));
        $lead_id = (int) $this->input->post('lead_id');
        $phone   = trim((string) $this->input->post('phone'));

        if (!in_array($action, ['confirm', 'hold', 'cancel'], true)) {
            echo json_encode(['success' => false, 'error' => 'Invalid action.']);
            exit;
        }

        if (!$lead_id && $phone !== '') {
            $ctx = $this->pingoline_model->lookup_caller_context($phone);
            $lead_id = (int) ($ctx['lead_id'] ?? 0);
        }

        if (!$lead_id) {
            echo json_encode(['success' => false, 'error' => 'No matching lead found for this call.']);
            exit;
        }

        $this->load->model('leads_model');
        if (!$this->leads_model->staff_can_access_lead($lead_id)) {
            echo json_encode(['success' => false, 'error' => 'You do not have access to this lead.']);
            exit;
        }

        $leads  = db_prefix() . 'leads';
        $orders = db_prefix() . 'ecomcore_orders';
        $update = ['last_status_change' => date('Y-m-d H:i:s')];

        if ($action === 'cancel') {
            $update['lost'] = 1;
        } else {
            // Which lead status means "confirmed" or "on hold" is each company's choice.
            $status = (int) get_option('pingoline_status_' . $action);
            if (!$status) {
                echo json_encode(['success' => false, 'error' => 'Choose the lead status for this button in PingoLine settings.']);
                exit;
            }
            $update += ['status' => $status, 'lost' => 0];
        }

        // Shops with the Ecomcore module: the lead's pending orders follow.
        if ($action !== 'hold' && $this->db->table_exists($orders)) {
            $pending = $this->db->where('lead_id', $lead_id)->where('status', 'pending')->get($orders)->result_array();
            if ($action === 'confirm' && $pending) {
                $this->load->model('ecomcore/ecomcore_model');
                foreach ($pending as $order) {
                    $this->ecomcore_model->set_order_status((int) $order['id'], 'confirmed');
                }
            } elseif ($pending) {
                $this->db->where('lead_id', $lead_id)->where('status', 'pending')
                    ->update($orders, ['status' => 'cancelled', 'updated_at' => date('Y-m-d H:i:s')]);
            }
        }

        $this->db->where('id', $lead_id)->update($leads, $update);
        $labels = ['confirm' => 'confirmed', 'hold' => 'put on hold', 'cancel' => 'cancelled'];
        $this->leads_model->log_lead_activity($lead_id, 'PingoLine call: ' . $labels[$action]);
        echo json_encode(['success' => true, 'message' => 'Lead ' . $labels[$action] . '.']);
        exit;
    }
}
