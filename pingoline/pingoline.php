<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: PingoLine for Perfex CRM
Description: Click-to-call, browser phone, incoming call popup, call logs and recordings inside Perfex CRM. Free module, no licence key: works while your PingoLine package includes the CRM integration.
Version: 1.1.0
Requires at least: 2.3.4
Author: PingoLine
Author URI: https://pingoline.com
*/

define('PINGOLINE_MODULE_NAME', 'pingoline');
define('PINGOLINE_VERSION', '1.1.0');

register_activation_hook(PINGOLINE_MODULE_NAME, 'pingoline_activation_hook');
function pingoline_activation_hook(): void
{
    require __DIR__ . '/install.php';
}

hooks()->add_action('app_init', 'pingoline_load_resources');
hooks()->add_action('admin_init', 'pingoline_register_menu');
hooks()->add_action('admin_init', 'pingoline_register_permissions');
hooks()->add_action('after_cron_run', 'pingoline_handle_cron');
hooks()->add_action('after_lead_lead_tabs', 'pingoline_lead_calls_tab');
hooks()->add_action('after_lead_tabs_content', 'pingoline_lead_calls_tab_content');
hooks()->add_action('app_admin_footer', 'pingoline_admin_footer_widget');

function pingoline_load_resources(): void
{
    $CI = &get_instance();
    $CI->load->model(PINGOLINE_MODULE_NAME . '/pingoline_model');
}

function pingoline_register_permissions(): void
{
    register_staff_capabilities(PINGOLINE_MODULE_NAME, [
        'capabilities' => [
            'view'     => 'View Call Logs & Recordings',
            'call'     => 'Make Click-to-Call',
            'settings' => 'Manage PingoLine Settings & Extensions',
        ],
    ], 'PingoLine PBX');
}

function pingoline_register_menu(): void
{
    if (!staff_can('view', PINGOLINE_MODULE_NAME) && !staff_can('settings', PINGOLINE_MODULE_NAME)) {
        return;
    }

    $CI = &get_instance();
    $CI->app_menu->add_sidebar_menu_item(PINGOLINE_MODULE_NAME, [
        'name'     => 'PingoLine Calls',
        'icon'     => 'fa fa-phone-square',
        'position' => 31,
    ]);

    if (staff_can('view', PINGOLINE_MODULE_NAME)) {
        $CI->app_menu->add_sidebar_children_item(PINGOLINE_MODULE_NAME, [
            'slug'     => 'pingoline-calls',
            'name'     => 'Call Logs & Recordings',
            'href'     => admin_url('pingoline/calls'),
            'position' => 1,
        ]);
    }

    if (staff_can('settings', PINGOLINE_MODULE_NAME)) {
        $CI->app_menu->add_sidebar_children_item(PINGOLINE_MODULE_NAME, [
            'slug'     => 'pingoline-settings',
            'name'     => 'Settings & Extensions',
            'href'     => admin_url('pingoline/settings'),
            'position' => 2,
        ]);
    }
}

function pingoline_handle_cron(): void
{
    if (get_option('pingoline_enabled') != '1' || empty(get_option('pingoline_api_token'))) {
        return;
    }

    $CI = &get_instance();
    $CI->load->model(PINGOLINE_MODULE_NAME . '/pingoline_model');
    $CI->pingoline_model->refresh_status();
    if ($CI->pingoline_model->is_active()) {
        $CI->pingoline_model->sync_calls();
    }
}

function pingoline_lead_calls_tab($lead): void
{
    if (!$lead || empty($lead->id)) {
        return;
    }

    $CI = &get_instance();
    if (!$CI->db->table_exists(db_prefix() . 'pingoline_calls')) {
        return;
    }

    $count = $CI->pingoline_model->count_lead_calls((int) $lead->id, (string) ($lead->phonenumber ?? ''));

    echo '<li role="presentation">';
    echo '<a href="#tab_pingoline_lead_calls" aria-controls="tab_pingoline_lead_calls" role="tab" data-toggle="tab">';
    echo '<i class="fa fa-phone"></i> Call Logs (' . (int) $count . ')';
    echo '</a>';
    echo '</li>';
}

function pingoline_lead_calls_tab_content($lead): void
{
    if (!$lead || empty($lead->id)) {
        return;
    }

    $CI = &get_instance();
    if (!$CI->db->table_exists(db_prefix() . 'pingoline_calls')) {
        return;
    }

    $lead_id = (int) $lead->id;
    $phone   = (string) ($lead->phonenumber ?? '');
    $calls   = $CI->pingoline_model->get_lead_calls($lead_id, $phone);

    echo '<div role="tabpanel" class="tab-pane" id="tab_pingoline_lead_calls" style="padding: 15px 0;">';

    if ($phone !== '' && staff_can('call', PINGOLINE_MODULE_NAME) && $CI->pingoline_model->is_active()) {
        echo '<div class="mbot15 text-right">';
        echo '<button type="button" class="btn btn-success btn-sm pingoline-call-btn" data-phone="' . e($phone) . '" data-reference="lead_' . $lead_id . '">';
        echo '<i class="fa fa-phone"></i> Call ' . e($phone) . ' via PingoLine</button>';
        echo '</div>';
    }

    if (empty($calls)) {
        echo '<div class="alert alert-info text-center"><i class="fa fa-info-circle"></i> No PingoLine call logs found for this lead yet.</div>';
    } else {
        echo '<div class="table-responsive">';
        echo '<table class="table table-bordered table-condensed">';
        echo '<thead><tr style="background:#f1f5f9;"><th>Date</th><th>Staff / Ext</th><th>Direction</th><th>Status</th><th>Duration</th><th>Recording</th></tr></thead>';
        echo '<tbody>';
        foreach ($calls as $c) {
            $disp_cls = $c['disposition'] === 'ANSWERED' ? 'success' : ($c['disposition'] === 'NO ANSWER' ? 'warning' : 'default');
            $staff_lbl = trim(($c['staff_name'] ?? '') . ($c['extension'] ? ' (Ext ' . $c['extension'] . ')' : '')) ?: '-';
            echo '<tr>';
            echo '<td><small>' . e($c['started_at'] ?: $c['created_at']) . '</small></td>';
            echo '<td>' . e($staff_lbl) . '</td>';
            echo '<td><span class="label label-default">' . strtoupper(e($c['direction'])) . '</span></td>';
            echo '<td><span class="label label-' . $disp_cls . '">' . e($c['disposition'] ?: 'UNKNOWN') . '</span></td>';
            echo '<td>' . (int) $c['billsec'] . 's</td>';
            echo '<td>';
            if (!empty($c['has_recording']) || !empty($c['recording_url'])) {
                echo '<audio controls preload="none" style="height:28px; width:190px;" src="' . admin_url('pingoline/recording/' . urlencode($c['call_uid'])) . '"></audio>';
            } else {
                echo '<span class="text-muted">-</span>';
            }
            echo '</td>';
            echo '</tr>';
            if (!empty($c['note'])) {
                echo '<tr><td colspan="6" style="background:#f8fafc;"><small><strong>Note:</strong> ' . e($c['note']) . '</small></td></tr>';
            }
        }
        echo '</tbody>';
        echo '</table>';
        echo '</div>';
    }

    echo '</div>';
}

function pingoline_admin_footer_widget(): void
{
    if (get_option('pingoline_enabled') != '1' || empty(get_option('pingoline_api_token'))) {
        return;
    }

    $CI = &get_instance();
    if (!$CI->pingoline_model->is_active()) {
        return;
    }
    $can_call = staff_can('call', PINGOLINE_MODULE_NAME);
    if (!$can_call && !staff_can('view', PINGOLINE_MODULE_NAME)) {
        return;
    }
    $live_popup = get_option('pingoline_live_popup_enabled') == '1';
    $sip_cfg = $CI->pingoline_model->get_staff_sip_config((int) get_staff_user_id());
    ?>
    <?php if ($sip_cfg): ?>
        <script src="<?= base_url('modules/pingoline/assets/js/jssip-3.10.0.min.js') ?>"></script>
    <?php endif; ?>
    <style>
        .pingoline-call-inline-btn {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            margin-left: 5px;
            padding: 1px 6px;
            font-size: 11px;
            font-weight: 600;
            color: #fff !important;
            background: #16a34a;
            border-radius: 3px;
            border: none;
            cursor: pointer;
            text-decoration: none !important;
        }
        .pingoline-call-inline-btn:hover { background: #15803d; }
        #pingoline-live-widget {
            position: fixed;
            bottom: 20px;
            right: 20px;
            width: 330px;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            box-shadow: 0 18px 38px rgba(15, 23, 42, 0.25);
            z-index: 1060;
            display: none;
            overflow: hidden;
            font-size: 13px;
        }
        #pl-drag-handle {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #ffffff;
            padding: 10px 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            cursor: move;
            user-select: none;
        }
        .pl-widget-body {
            padding: 12px 14px 14px 14px;
        }
        .pl-ctrl-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 6px;
            margin-bottom: 8px;
        }
        .pl-ctrl-grid .btn {
            padding: 6px 4px;
            font-size: 11px;
            border-radius: 6px;
            font-weight: 600;
        }
        #pl-btn-hangup {
            width: 100%;
            padding: 7px 10px;
            border-radius: 6px;
            font-weight: 700;
            font-size: 12px;
        }
    </style>

    <audio id="pl-remote-audio" autoplay playsinline style="display:none;"></audio>

    <div id="pingoline-live-widget">
        <div id="pl-drag-handle" title="Drag to move">
            <div id="pl-call-header" style="display:flex; align-items:center; gap:6px; font-weight:700; font-size:12px; color:#4ade80;">
                <i id="pl-call-icon" class="fa fa-phone fa-spin"></i>
                <span id="pl-call-state">Active Call</span>
            </div>
            <div style="display:flex; align-items:center; gap:8px;">
                <span id="pl-call-timer" class="badge" style="background:#334155; color:#fff; font-size:11px; display:none;">00:00</span>
                <button type="button" id="pl-widget-close" style="background:none; border:none; color:#94a3b8; font-size:16px; line-height:1; cursor:pointer; padding:0;">&times;</button>
            </div>
        </div>
        <div class="pl-widget-body">
            <div style="margin-bottom:8px;">
                <div id="pl-caller-name" style="font-size:15px; font-weight:700; color:#0f172a; line-height:1.25;"></div>
                <div id="pl-caller-phone" style="font-size:13px; font-weight:600; color:#64748b;"></div>
            </div>
            <div id="pl-caller-context" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:8px 10px; margin-bottom:10px; font-size:12px;"></div>

            <!-- WebRTC Call Controls -->
            <div id="pl-webrtc-controls" style="display:none; margin-bottom:10px;">
                <button type="button" id="pl-btn-answer" class="btn btn-success btn-sm btn-block mbot8" style="display:none; font-weight:700;"><i class="fa fa-phone"></i> Answer Call</button>
                <div class="pl-ctrl-grid">
                    <button type="button" id="pl-btn-mute" class="btn btn-default"><i class="fa fa-microphone-slash"></i><br>Mute</button>
                    <button type="button" id="pl-btn-loud" class="btn btn-default"><i class="fa fa-volume-up"></i><br>Loud</button>
                    <button type="button" id="pl-btn-hold" class="btn btn-default"><i class="fa fa-pause"></i><br>Hold</button>
                    <button type="button" id="pl-btn-transfer" class="btn btn-info"><i class="fa fa-share"></i><br>Transfer</button>
                </div>
                <button type="button" id="pl-btn-hangup" class="btn btn-danger"><i class="fa fa-phone"></i> Cut Call</button>
            </div>

            <div id="pl-call-actions" style="display:flex; flex-wrap:wrap; gap:5px; margin-bottom:8px;"></div>
            <div id="pl-call-status-btns" style="display:none; gap:5px; margin-bottom:8px;">
                <button type="button" class="btn btn-success btn-xs pl-quick-status" data-action="confirm" style="<?= get_option('pingoline_status_confirm') ? '' : 'display:none;' ?>flex:1; font-weight:600;"><i class="fa fa-check"></i> Confirm</button>
                <button type="button" class="btn btn-warning btn-xs pl-quick-status" data-action="hold" style="<?= get_option('pingoline_status_hold') ? '' : 'display:none;' ?>flex:1; font-weight:600;"><i class="fa fa-pause"></i> Hold</button>
                <button type="button" class="btn btn-danger btn-xs pl-quick-status" data-action="cancel" style="flex:1; font-weight:600;"><i class="fa fa-times"></i> Cancel</button>
            </div>
            <div id="pl-note-wrap">
                <textarea id="pl-call-note" class="form-control input-sm" rows="2" placeholder="Call summary / conversation note..." style="border-radius:6px;"></textarea>
                <button type="button" id="pl-save-note-btn" class="btn btn-primary btn-xs mtop5 btn-block" style="border-radius:6px; padding:5px;">Save Call Note</button>
            </div>
        </div>
    </div>

    <script>
    (function($) {
        var canCall = <?= $can_call ? 'true' : 'false' ?>;
        var livePopupEnabled = <?= $live_popup ? 'true' : 'false' ?>;
        var sipCfg = <?= $sip_cfg ? json_encode($sip_cfg, JSON_HEX_TAG | JSON_HEX_AMP) : 'null' ?>;
        var activeCallUid = null;
        var watchPhone = '';
        var watchSince = '';
        var callEnded = false;
        var closedCallUid = null;

        function escAttr(v) {
            return $('<div/>').text(v == null ? '' : String(v)).html().replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }

        // Orders and courier history, only where the CRM has them.
        function contextHtml(ctx) {
            var html = '';
            if (ctx.has_orders) {
                html += '<div><strong>Previous Orders:</strong> ' + (ctx.orders_count || 0) + ' (' + (ctx.orders_total || 0) + ' BDT)</div>';
            }
            if (ctx.courier_rate !== null && ctx.courier_rate !== undefined) {
                var cls = ctx.courier_rate >= 80 ? 'label-success' : (ctx.courier_rate >= 50 ? 'label-warning' : 'label-danger');
                html += '<div class="mtop5"><strong>Courier Success:</strong> <span class="label ' + cls + '">' + ctx.courier_rate + '%</span> <small>(' + (ctx.courier_delivered || 0) + '/' + (ctx.courier_total || 0) + ' Delivered)</small></div>';
            } else if (ctx.has_courier) {
                html += '<div class="mtop5 text-muted"><small>Courier Ratio: No parcel history</small></div>';
            }
            if (ctx.last_order_summary) {
                html += '<div class="mtop5 text-muted"><small>Last: ' + escAttr(ctx.last_order_summary) + '</small></div>';
            }
            return html;
        }

        function showContext(ctx, phone) {
            $('#pl-caller-name').text(ctx.customer_name || phone || 'Unknown Caller');
            var html = contextHtml(ctx);
            $('#pl-caller-context').html(html).toggle(html !== '');
            var leadId = parseInt(ctx.lead_id, 10) || 0;
            var clientId = parseInt(ctx.client_id, 10) || 0;
            $('#pingoline-live-widget').data('lead-id', leadId);
            $('#pl-call-actions').html(
                (leadId ? '<a href="' + admin_url + 'leads/index/' + leadId + '" onclick="init_lead(' + leadId + '); return false;" class="btn btn-info btn-xs"><i class="fa fa-user"></i> Open Lead #' + leadId + '</a>' : '')
                + (clientId ? '<a href="' + admin_url + 'clients/client/' + clientId + '" class="btn btn-default btn-xs"><i class="fa fa-user"></i> Open Customer</a>' : '')
            );
            $('#pl-call-status-btns').css('display', leadId ? 'flex' : 'none');
        }

        // WebRTC Softphone State
        var sipUA = null;
        var sipRegistered = false;
        var sipLastError = '';
        var sipSession = null;
        var isMuted = false;
        var isHeld = false;
        var isLoud = false;
        var timerInterval = null;
        var callSeconds = 0;
        var gainNode = null;
        var audioCtx = null;

        function startTimer() {
            stopTimer();
            callSeconds = 0;
            $('#pl-call-timer').text('00:00').show();
            timerInterval = setInterval(function() {
                callSeconds++;
                var m = String(Math.floor(callSeconds / 60)).padStart(2, '0');
                var s = String(callSeconds % 60).padStart(2, '0');
                $('#pl-call-timer').text(m + ':' + s);
            }, 1000);
        }

        function stopTimer() {
            if (timerInterval) {
                clearInterval(timerInterval);
                timerInterval = null;
            }
        }

        function attachRemoteStream(stream) {
            var audioEl = document.getElementById('pl-remote-audio');
            if (!audioEl || !stream) return;
            audioEl.srcObject = stream;
            audioEl.volume = 1.0;
            audioEl.play().catch(function(){});
            try {
                if (!audioCtx && (window.AudioContext || window.webkitAudioContext)) {
                    var AC = window.AudioContext || window.webkitAudioContext;
                    audioCtx = new AC();
                    var src = audioCtx.createMediaStreamSource(stream);
                    gainNode = audioCtx.createGain();
                    gainNode.gain.value = isLoud ? 2.2 : 1.0;
                    src.connect(gainNode);
                    gainNode.connect(audioCtx.destination);
                    audioEl.muted = true; // prevent double audio
                } else if (gainNode) {
                    gainNode.gain.value = isLoud ? 2.2 : 1.0;
                }
            } catch (e) {}
        }

        function bindSipSession(sess, phone, isIncoming) {
            sipSession = sess;
            isMuted = false;
            isHeld = false;
            $('#pl-btn-mute').removeClass('btn-warning').addClass('btn-default').html('<i class="fa fa-microphone-slash"></i> Mute');
            $('#pl-btn-hold').removeClass('btn-warning').addClass('btn-default').html('<i class="fa fa-pause"></i> Hold');
            $('#pl-webrtc-controls').css('display', 'flex');
            $('#pl-btn-answer').toggle(!!isIncoming);

            if (sess.connection) {
                sess.connection.addEventListener('track', function(ev) {
                    if (ev.streams && ev.streams[0]) attachRemoteStream(ev.streams[0]);
                });
            }
            sess.on('peerconnection', function(e) {
                e.peerconnection.addEventListener('track', function(ev) {
                    if (ev.streams && ev.streams[0]) attachRemoteStream(ev.streams[0]);
                });
            });
            sess.on('icecandidate', function(e) {
                if (e.candidate && e.candidate.type === 'srflx') {
                    e.ready();
                }
            });

            sess.on('progress', function() {
                $('#pl-call-state').text('Ringing...');
            });
            sess.on('accepted', function() {
                $('#pl-btn-answer').hide();
                $('#pl-call-state').text('Connected');
                startTimer();
            });
            sess.on('confirmed', function() {
                $('#pl-btn-answer').hide();
                $('#pl-call-state').text('Connected');
                if (!timerInterval) startTimer();
            });
            sess.on('ended', function() {
                stopTimer();
                sipSession = null;
                callEnded = true;
                $('#pl-btn-answer').hide();
                $('#pl-call-state').text('Call Ended (' + $('#pl-call-timer').text() + ')');
                $('#pl-call-header').css('color', '#38bdf8');
                $('#pl-call-icon').removeClass('fa-spin');
                setTimeout(function() {
                    $.post(admin_url + 'pingoline/sync_calls_ajax', {});
                }, 2500);
            });
            sess.on('failed', function(e) {
                stopTimer();
                sipSession = null;
                callEnded = true;
                var cause = (e && e.cause) ? e.cause : 'Disconnected';
                $('#pl-btn-answer').hide();
                $('#pl-call-state').text('Call Ended — ' + cause);
                $('#pl-call-header').css('color', '#dc2626');
                $('#pl-call-icon').removeClass('fa-spin');
                $('#pingoline-live-widget').css('border-top-color', '#dc2626');
            });
        }

        function initWebRtcPhone() {
            if (!sipCfg || typeof JsSIP === 'undefined' || sipUA) return;
            try {
                var socket = new JsSIP.WebSocketInterface(sipCfg.ws_url);
                sipUA = new JsSIP.UA({
                    sockets: [socket],
                    uri: 'sip:' + sipCfg.sip_username + '@' + sipCfg.sip_domain,
                    password: sipCfg.sip_password,
                    register: true,
                    session_timers: false,
                    user_agent: 'PingoLine Web Phone'
                });
                sipUA.on('registered', function() {
                    sipRegistered = true;
                    sipLastError = '';
                    $('#pl-webrtc-status-badge').removeClass('label-default label-danger').addClass('label-success').text('WebRTC Ready (' + sipCfg.extension + ')');
                });
                sipUA.on('registrationFailed', function(e) {
                    sipRegistered = false;
                    sipLastError = (e && e.cause) ? e.cause : 'SIP Registration Failed';
                    $('#pl-webrtc-status-badge').removeClass('label-default label-success').addClass('label-danger').text('WebRTC Failed: ' + sipLastError);
                    console.warn('PingoLine WebRTC registrationFailed:', e);
                });
                sipUA.on('disconnected', function(e) {
                    sipRegistered = false;
                    if (!sipLastError) sipLastError = 'WebSocket disconnected';
                });
                sipUA.on('newRTCSession', function(data) {
                    if (data.originator === 'remote') {
                        // Already talking: this second call is refused as busy.
                        if (sipSession) {
                            data.session.terminate({ status_code: 486 });
                            return;
                        }
                        var remoteNum = (data.session.remote_identity && data.session.remote_identity.uri) ? data.session.remote_identity.uri.user : 'Incoming';
                        $.post(admin_url + 'pingoline/caller_context_ajax', { phone: remoteNum }, function(r) {
                            showLiveWidget({
                                state: 'Incoming Call...',
                                phone: remoteNum,
                                context: (r && r.context) ? r.context : { customer_name: remoteNum }
                            });
                            bindSipSession(data.session, remoteNum, true);
                        }, 'json');
                    }
                });
                sipUA.start();
            } catch (e) {}
        }

        $('#pl-widget-close').on('click', function() {
            closedCallUid = activeCallUid;
            $('#pingoline-live-widget').hide();
        });
        $('#pl-btn-answer').on('click', function() {
            if (sipSession) {
                sipSession.answer({
                    mediaConstraints: { audio: true, video: false },
                    pcConfig: { iceServers: (sipCfg && sipCfg.ice_servers) ? sipCfg.ice_servers : [{ urls: 'stun:stun.l.google.com:19302' }] }
                });
                $(this).hide();
            }
        });
        $('#pl-btn-hangup').on('click', function() {
            if (sipSession) {
                sipSession.terminate();
            } else {
                $('#pingoline-live-widget').hide();
            }
        });
        $('#pl-btn-mute').on('click', function() {
            if (!sipSession) return;
            if (isMuted) {
                sipSession.unmute({ audio: true });
                isMuted = false;
                $(this).removeClass('btn-warning').addClass('btn-default').html('<i class="fa fa-microphone-slash"></i> Mute');
            } else {
                sipSession.mute({ audio: true });
                isMuted = true;
                $(this).removeClass('btn-default').addClass('btn-warning').html('<i class="fa fa-microphone"></i> Unmute');
            }
        });
        $('#pl-btn-loud').on('click', function() {
            isLoud = !isLoud;
            var audioEl = document.getElementById('pl-remote-audio');
            if (audioEl) audioEl.volume = 1.0;
            if (gainNode) gainNode.gain.value = isLoud ? 2.2 : 1.0;
            $(this).toggleClass('btn-warning', isLoud).toggleClass('btn-default', !isLoud);
        });
        $('#pl-btn-hold').on('click', function() {
            if (!sipSession) return;
            if (isHeld) {
                sipSession.unhold();
                isHeld = false;
                $(this).removeClass('btn-warning').addClass('btn-default').html('<i class="fa fa-pause"></i> Hold');
            } else {
                sipSession.hold();
                isHeld = true;
                $(this).removeClass('btn-default').addClass('btn-warning').html('<i class="fa fa-play"></i> Resume');
            }
        });
        $('#pl-btn-transfer').on('click', function() {
            if (!sipSession || !sipCfg) return;
            var target = prompt('Enter extension or number to transfer this call to (e.g. 102):');
            if (target && target.trim()) {
                sipSession.refer('sip:' + target.trim() + '@' + sipCfg.sip_domain);
                alert_float('info', 'Transferring call to ' + target.trim() + '...');
            }
        });

        function injectCallButtons() {
            if (!canCall) return;

            // 1. Inject on tel: links across Leads, Orders, Customers
            $('a[href^="tel:"]').each(function() {
                var $a = $(this);
                if ($a.next('.pingoline-call-inline-btn').length || $a.closest('#pingoline-live-widget').length) return;
                var phone = ($a.attr('href') || '').replace(/^tel:/i, '').trim();
                if (!phone) return;

                var ref = '';
                var $tr = $a.closest('tr');
                if ($tr.length) {
                    var rowId = $tr.find('input[name="ids[]"], .lead-checkbox, input[type="checkbox"]').first().val();
                    if (rowId && window.location.href.indexOf('leads') !== -1) {
                        ref = 'lead_' + rowId;
                    }
                }
                if (!ref && $a.closest('#lead-modal').length) {
                    var modalLeadId = $('#lead_form input[name="id"]').val() || $('#lead-modal').find('[data-lead-id]').first().data('lead-id') || '';
                    if (!modalLeadId) {
                        var titleTxt = $('#lead-modal .modal-title').text() || '';
                        var m = titleTxt.match(/#(\d+)/);
                        if (m) modalLeadId = m[1];
                    }
                    if (modalLeadId) ref = 'lead_' + modalLeadId;
                }

                $a.after('<button type="button" class="pingoline-call-inline-btn pingoline-call-btn" data-phone="' + escAttr(phone) + '" data-reference="' + escAttr(ref) + '" title="Call via PingoLine"><i class="fa fa-phone"></i> Call</button>');
            });

            // 2. Inject prominent Call button in Lead Modal top bar
            var $leadModal = $('#lead-modal');
            if ($leadModal.length && $leadModal.is(':visible')) {
                var $headerBtns = $leadModal.find('.modal-header');
                if ($headerBtns.length && !$headerBtns.find('.pingoline-modal-call-btn').length) {
                    var modalPhone = ($leadModal.find('a[href^="tel:"]').first().attr('href') || '').replace(/^tel:/i, '').trim()
                        || ($leadModal.find('input[name="phonenumber"]').val() || '').trim();
                    if (modalPhone) {
                        var titleTxt = $leadModal.find('.modal-title').text() || '';
                        var m = titleTxt.match(/#(\d+)/);
                        var mLeadId = m ? m[1] : ($('#lead_form input[name="id"]').val() || '');
                        var refAttr = mLeadId ? 'lead_' + mLeadId : '';
                        $headerBtns.find('.modal-title').append(
                            ' <button type="button" class="btn btn-success btn-xs mleft10 pingoline-call-btn pingoline-modal-call-btn" data-phone="' + escAttr(modalPhone) + '" data-reference="' + escAttr(refAttr) + '"><i class="fa fa-phone"></i> Call ' + $('<div/>').text(modalPhone).html() + '</button>'
                        );
                    }
                }
            }

            // 3. Inject inside Lead Edit form phone label
            var $leadPhone = $('#lead_form input[name="phonenumber"]');
            if ($leadPhone.length && $leadPhone.val() && !$leadPhone.closest('.form-group').find('.pingoline-call-btn').length) {
                var leadId = $('#lead_form input[name="id"]').val() || '';
                $leadPhone.closest('.form-group').find('label').append(
                    '<button type="button" class="pingoline-call-inline-btn pingoline-call-btn" data-phone="' + escAttr($leadPhone.val()) + '" data-reference="' + escAttr(leadId ? 'lead_' + leadId : '') + '"><i class="fa fa-phone"></i> Call</button>'
                );
            }
        }

        $(document).on('click', '.pingoline-call-btn', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var phone = $btn.data('phone');
            var ref = $btn.data('reference') || '';
            if (!phone) return;

            // If WebRTC browser phone is registered, call directly & synchronously from browser
            if (sipUA && sipRegistered && sipCfg) {
                var cleanPhone = String(phone).replace(/\D+/g, '');
                if (cleanPhone.length === 10 && cleanPhone[0] === '1') cleanPhone = '0' + cleanPhone;
                showLiveWidget({
                    state: 'Calling ' + cleanPhone + '...',
                    phone: cleanPhone,
                    context: { customer_name: cleanPhone }
                });
                try {
                    var sess = sipUA.call('sip:' + cleanPhone + '@' + sipCfg.sip_domain, {
                        mediaConstraints: { audio: true, video: false },
                        pcConfig: { iceServers: sipCfg.ice_servers || [{ urls: 'stun:stun.l.google.com:19302' }] },
                        rtcOfferConstraints: { offerToReceiveAudio: true, offerToReceiveVideo: false }
                    });
                    bindSipSession(sess, cleanPhone, false);
                } catch (err) {
                    alert_float('danger', 'WebRTC Call Error: ' + (err && err.message ? err.message : err));
                }
                // Load caller context (orders & courier ratio) in parallel
                $.post(admin_url + 'pingoline/caller_context_ajax', { phone: cleanPhone }, function(r) {
                    if (r && r.context) {
                        showContext(r.context, cleanPhone);
                    }
                }, 'json');
                return;
            }

            if (sipCfg && !sipRegistered) {
                alert_float('warning', 'WebRTC Phone not registered (' + (sipLastError || 'Check Tenant Domain / SIP Username / Password') + '). Trying API Click-to-Call...');
            }

            var orig = $btn.html();
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');

            $.post(admin_url + 'pingoline/originate_ajax', {
                phone: phone,
                reference: ref
            }, function(res) {
                $btn.prop('disabled', false).html(orig);
                if (res && res.success) {
                    alert_float('success', res.message || ('Calling ' + phone + '...'));
                    if (res.context) {
                        showLiveWidget({
                            call_uid: res.call_uid || '',
                            state: 'Ringing Extension ' + (res.extension || ''),
                            phone: phone,
                            context: res.context
                        });
                    }
                } else {
                    alert_float('danger', (res && res.error) ? res.error : 'Failed to place call.');
                }
            }, 'json').fail(function() {
                $btn.prop('disabled', false).html(orig);
                alert_float('danger', 'Server error while connecting to PingoLine.');
            });
        });

        function showLiveWidget(data) {
            // Allow typing in both Lead/Order modals and Call Widget simultaneously
            if ($.fn.modal && $.fn.modal.Constructor && $.fn.modal.Constructor.prototype) {
                $.fn.modal.Constructor.prototype.enforceFocus = function() {};
            }
            activeCallUid = data.call_uid || activeCallUid;
            if (!data.ended) {
                // The same call seen again keeps its start time.
                if (callEnded || watchPhone !== (data.phone || '') || !watchSince) {
                    watchPhone = data.phone || '';
                    watchSince = new Date().toISOString();
                }
                callEnded = false;
                $('#pl-call-header').css('color', '#4ade80');
                $('#pl-call-icon').removeClass('fa-phone-slash').addClass('fa-phone fa-spin');
                // Mute, hold and hang up only work on a call in this browser.
                $('#pl-webrtc-controls').toggle(!!sipSession);
            }
            $('#pl-call-state').text(data.state || 'Active Call');
            $('#pl-caller-phone').text(data.phone || '');
            showContext(data.context || {}, data.phone);
            $('#pingoline-live-widget').show();
        }

        $(document).on('click', '.pl-quick-status', function() {
            var $btn = $(this);
            var action = $btn.data('action');
            var leadId = $('#pingoline-live-widget').data('lead-id') || 0;
            var phone = $('#pl-caller-phone').text() || '';
            if (!leadId && !phone) return;

            var origHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
            $.post(admin_url + 'pingoline/quick_lead_status_ajax', {
                action: action,
                lead_id: leadId,
                phone: phone
            }, function(res) {
                $btn.prop('disabled', false).html(origHtml);
                if (res && res.success) {
                    alert_float('success', res.message || 'Status updated!');
                    if (typeof table_leads !== 'undefined' && table_leads.length && $.fn.DataTable.isDataTable(table_leads)) {
                        table_leads.DataTable().ajax.reload(null, false);
                    }
                } else {
                    alert_float('danger', (res && res.error) ? res.error : 'Failed to update status.');
                }
            }, 'json').fail(function() {
                $btn.prop('disabled', false).html(origHtml);
                alert_float('danger', 'Network error.');
            });
        });

        $('#pl-save-note-btn').on('click', function() {
            var note = ($('#pl-call-note').val() || '').trim();
            if (!note) return;
            var $btn = $(this);
            $btn.prop('disabled', true).text('Saving...');
            $.post(admin_url + 'pingoline/save_call_note_ajax', {
                call_uid: activeCallUid || '',
                phone: $('#pl-caller-phone').text(),
                note: note
            }, function(res) {
                $btn.prop('disabled', false).text('Save Call Note');
                if (res && res.success) {
                    alert_float('success', 'Call note saved.');
                    $('#pl-call-note').val('');
                } else {
                    alert_float('danger', (res && res.error) ? res.error : 'Could not save note.');
                }
            }, 'json').fail(function() {
                $btn.prop('disabled', false).text('Save Call Note');
            });
        });

        function pollLiveCalls() {
            // A call in this browser already shows itself; hidden tabs wait.
            if (!livePopupEnabled || sipSession || document.hidden) return;
            var params = {};
            if (watchPhone && !callEnded && $('#pingoline-live-widget').is(':visible')) {
                params.phone = watchPhone;
                params.since = watchSince;
            }
            $.get(admin_url + 'pingoline/live_poll_ajax', params, function(res) {
                if (res && res.success) {
                    if (res.active_call) {
                        if (res.active_call.call_uid && res.active_call.call_uid === closedCallUid) return;
                        showLiveWidget(res.active_call);
                    } else if (res.ended_call && !callEnded) {
                        callEnded = true;
                        var ec = res.ended_call;
                        if (ec.call_uid) activeCallUid = ec.call_uid;
                        var dispText = ec.disposition === 'ANSWERED'
                            ? 'Call Ended — ANSWERED (' + (ec.billsec || 0) + 's)'
                            : 'Call Ended — ' + (ec.disposition || 'Ringing Ended / Disconnected');
                        $('#pl-call-state').text(dispText);
                        $('#pl-call-header').css('color', ec.disposition === 'ANSWERED' ? '#0284c7' : '#dc2626');
                        $('#pl-call-icon').removeClass('fa-spin');
                        $('#pingoline-live-widget').css('border-top-color', ec.disposition === 'ANSWERED' ? '#0284c7' : '#dc2626');
                    }
                }
            }, 'json');
        }

        $(function() {
            // Make live call widget draggable by header
            (function makeWidgetDraggable() {
                var el = document.getElementById('pingoline-live-widget');
                var handle = document.getElementById('pl-drag-handle');
                if (!el || !handle) return;
                var isDragging = false, startX = 0, startY = 0, origLeft = 0, origTop = 0;

                handle.addEventListener('mousedown', function(e) {
                    if (e.target.tagName === 'BUTTON') return;
                    isDragging = true;
                    var rect = el.getBoundingClientRect();
                    el.style.left = rect.left + 'px';
                    el.style.top = rect.top + 'px';
                    el.style.right = 'auto';
                    el.style.bottom = 'auto';
                    startX = e.clientX;
                    startY = e.clientY;
                    origLeft = rect.left;
                    origTop = rect.top;
                    e.preventDefault();
                });

                document.addEventListener('mousemove', function(e) {
                    if (!isDragging) return;
                    var nx = Math.max(0, Math.min(window.innerWidth - el.offsetWidth, origLeft + (e.clientX - startX)));
                    var ny = Math.max(0, Math.min(window.innerHeight - el.offsetHeight, origTop + (e.clientY - startY)));
                    el.style.left = nx + 'px';
                    el.style.top = ny + 'px';
                });

                document.addEventListener('mouseup', function() {
                    isDragging = false;
                });
            })();

            initWebRtcPhone();
            injectCallButtons();
            $(document).on('shown.bs.modal', '#lead-modal', function() {
                setTimeout(injectCallButtons, 200);
            });
            $(document).on('draw.dt', function() {
                setTimeout(injectCallButtons, 150);
            });
            $(document).ajaxComplete(function() {
                setTimeout(injectCallButtons, 250);
            });
            if (livePopupEnabled) {
                setInterval(pollLiveCalls, 4000);
            }
        });
    })(jQuery);
    </script>
    <?php
}
