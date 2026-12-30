<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>

<?php
$pl_enabled = get_option('pingoline_enabled') == '1';
$pl_popup   = get_option('pingoline_live_popup_enabled') == '1';
$pl_base    = get_option('pingoline_base_url') ?: 'https://pingoline.com/api/v1';
$pl_token   = get_option('pingoline_api_token');
$pl_secret  = get_option('pingoline_webhook_secret');
$pl_ws      = get_option('pingoline_ws_url') ?: 'wss://sip.pingoline.com/ws';
$pl_domain  = get_option('pingoline_sip_domain') ?: 'sip.pingoline.com';
?>

<div id="wrapper">
    <div class="content">
        <?php $this->load->view('pingoline/_status'); ?>
        <div class="row">
            <div class="col-md-6">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4 class="no-margin bold text-primary">
                            <i class="fa fa-cogs"></i> PingoLine PBX Connection
                            <span id="pl-webrtc-status-badge" class="label label-default pull-right" style="font-size:11px; margin-top:2px;">WebRTC Idle</span>
                        </h4>
                        <p class="text-muted mtop5">Connect PingoLine API for Click-to-Call, Call Logs, Recordings, and Live Caller Popup.</p>
                        <hr class="hr-panel-separator" />

                        <?= form_open(admin_url('pingoline/settings')) ?>
                        <input type="hidden" name="pingoline_settings" value="1">

                        <div class="checkbox checkbox-primary mbot10">
                            <input type="checkbox" name="pingoline_enabled" id="pingoline_enabled" value="1" <?= $pl_enabled ? 'checked' : '' ?>>
                            <label for="pingoline_enabled"><strong>Enable PingoLine Click-to-Call &amp; Call Sync</strong></label>
                        </div>

                        <div class="checkbox checkbox-primary mbot15">
                            <input type="checkbox" name="pingoline_live_popup_enabled" id="pingoline_live_popup_enabled" value="1" <?= $pl_popup ? 'checked' : '' ?>>
                            <label for="pingoline_live_popup_enabled"><strong>Show Live Call Popup inside CRM </strong></label>
                        </div>

                        <div class="form-group">
                            <label for="pingoline_base_url" class="control-label">PingoLine API Base URL</label>
                            <input type="text" name="pingoline_base_url" id="pingoline_base_url" class="form-control" value="<?= e($pl_base) ?>" placeholder="https://pingoline.com/api/v1">
                        </div>

                        <div class="form-group">
                            <label for="pingoline_api_token" class="control-label">API Token (Bearer)</label>
                            <input type="password" name="pingoline_api_token" id="pingoline_api_token" class="form-control" value="<?= e($pl_token) ?>" placeholder="xpbx_...">
                        </div>

                        <div class="form-group">
                            <label class="control-label">CRM Webhook URL (PingoLine fills this in when you add a CRM key)</label>
                            <div class="input-group">
                                <input type="text" id="pl_webhook_url" class="form-control" value="<?= site_url('pingoline/webhook/events') ?>" readonly>
                                <span class="input-group-btn">
                                    <button type="button" class="btn btn-default" onclick="navigator.clipboard.writeText(document.getElementById('pl_webhook_url').value); alert_float('success', 'Copied!');">
                                        <i class="fa fa-copy"></i> Copy
                                    </button>
                                </span>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="pingoline_webhook_secret" class="control-label">Webhook Secret</label>
                            <input type="text" name="pingoline_webhook_secret" id="pingoline_webhook_secret" class="form-control" value="<?= e($pl_secret) ?>" placeholder="whsec_...">
                            <small class="text-muted">Copy it from the same CRM key in PingoLine. Without it, live call events are refused.</small>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="pingoline_sip_domain" class="control-label">Tenant / SIP Domain</label>
                                    <input type="text" name="pingoline_sip_domain" id="pingoline_sip_domain" class="form-control" value="<?= e($pl_domain) ?>" placeholder="yourcompany.pingoline.com">
                                    <small class="text-muted">Your PingoLine tenant domain (e.g. <code>yourcompany.pingoline.com</code>).</small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="pingoline_ws_url" class="control-label">WebRTC WebSocket URL</label>
                                    <input type="text" name="pingoline_ws_url" id="pingoline_ws_url" class="form-control" value="<?= e($pl_ws) ?>" placeholder="wss://yourcompany.pingoline.com/ws">
                                    <small class="text-muted">Leave blank to auto-use <code>wss://&lt;tenant-domain&gt;/ws</code>.</small>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <?php foreach (['confirm' => 'Lead status for the "Confirm" button', 'hold' => 'Lead status for the "Hold" button'] as $key => $label): ?>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="pingoline_status_<?= $key ?>" class="control-label"><?= e($label) ?></label>
                                        <select name="pingoline_status_<?= $key ?>" id="pingoline_status_<?= $key ?>" class="form-control">
                                            <option value="0">-- Hide this button --</option>
                                            <?php foreach ($lead_statuses as $status): ?>
                                                <option value="<?= (int) $status['id'] ?>" <?= (int) get_option('pingoline_status_' . $key) === (int) $status['id'] ? 'selected' : '' ?>><?= e($status['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Save Settings</button>
                        <button type="button" id="btn-test-pingoline" class="btn btn-default mleft5"><i class="fa fa-check-circle"></i> Test Connection</button>
                        <?= form_close() ?>

                        <div id="pl-test-result" class="mtop15" style="display:none;"></div>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4 class="no-margin bold text-primary"><i class="fa fa-users"></i> Staff Extension Mapping</h4>
                        <p class="text-muted mtop5">Assign each CRM staff member their PingoLine extension so Click-to-Call rings their phone and tracks their calls accurately.</p>
                        <hr class="hr-panel-separator" />

                        <?= form_open(admin_url('pingoline/settings')) ?>
                        <input type="hidden" name="save_extensions" value="1">
                        <div class="table-responsive">
                            <table class="table table-bordered table-condensed">
                                <thead>
                                    <tr>
                                        <th>Staff Member</th>
                                        <th style="width: 100px;">Extension</th>
                                        <th style="width: 125px;">SIP Username</th>
                                        <th style="width: 125px;">SIP Password</th>
                                        <th style="width: 90px;">Check</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($staff_members as $st):
                                        $sid     = (int) $st['staffid'];
                                        $row_ext = $staff_extensions[$sid] ?? [];
                                        $cur     = is_array($row_ext) ? ($row_ext['extension_number'] ?? '') : (string) $row_ext;
                                        $cur_usr = is_array($row_ext) ? ($row_ext['sip_username'] ?? '') : '';
                                        $has_pwd = is_array($row_ext) && !empty($row_ext['has_password']);
                                    ?>
                                        <tr data-staff-id="<?= $sid ?>">
                                            <td>
                                                <strong><?= e($st['firstname'] . ' ' . $st['lastname']) ?></strong><br>
                                                <small class="text-muted"><?= e($st['email']) ?></small>
                                                <div class="ext-check-result mtop5" style="font-size:11px;"></div>
                                            </td>
                                            <td>
                                                <?php if (!empty($pbx_extensions)): ?>
                                                    <select name="staff_ext[<?= $sid ?>]" class="form-control input-sm">
                                                        <option value="">-- None --</option>
                                                        <?php foreach ($pbx_extensions as $px):
                                                            $ext_num = (string) ($px['extension'] ?? '');
                                                            $ext_lbl = $ext_num . (!empty($px['name']) ? ' (' . $px['name'] . ')' : '');
                                                        ?>
                                                            <option value="<?= e($ext_num) ?>" <?= $cur === $ext_num ? 'selected' : '' ?>><?= e($ext_lbl) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                <?php else: ?>
                                                    <input type="text" name="staff_ext[<?= $sid ?>]" class="form-control input-sm" value="<?= e($cur) ?>" placeholder="e.g. 989">
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <input type="text" name="staff_sip_user[<?= $sid ?>]" class="form-control input-sm sip-user-input" value="<?= e($cur_usr) ?>" placeholder="SIP username">
                                            </td>
                                            <td>
                                                <input type="password" name="staff_sip_pass[<?= $sid ?>]" class="form-control input-sm sip-pass-input" value="" placeholder="<?= $has_pwd ? '•••••• (saved)' : 'SIP password' ?>">
                                            </td>
                                            <td>
                                                <button type="button" class="btn btn-default btn-xs btn-check-ext" data-staff-id="<?= $sid ?>">
                                                    <i class="fa fa-plug"></i> Check
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <button type="submit" class="btn btn-success"><i class="fa fa-save"></i> Save Extension Mapping</button>
                        <?= form_close() ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php init_tail(); ?>
<script>
function plEsc(v) { return $('<div/>').text(v == null ? '' : String(v)).html(); }
$('#btn-test-pingoline').on('click', function() {
    var $btn = $(this);
    $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Testing...');
    $.post(admin_url + 'pingoline/test_status_ajax', {
        api_token: $('#pingoline_api_token').val(),
        base_url: $('#pingoline_base_url').val()
    }, function(res) {
        $btn.prop('disabled', false).html('<i class="fa fa-check-circle"></i> Test Connection');
        if (res && res.success) {
            var info = res.data && res.data.data ? res.data.data : res.data;
            var msg = 'Connected!';
            if (info && info.account) {
                msg += ' Account: ' + info.account;
                if (info.addon) {
                    msg += ' | CRM integration: ' + (info.addon.active ? 'Active' : 'Not active');
                }
            }
            $('#pl-test-result').html('<div class="alert alert-success">' + plEsc(msg) + '</div>').show();
        } else {
            $('#pl-test-result').html('<div class="alert alert-danger">Connection failed: ' + plEsc((res && res.error) ? res.error : 'Unknown error') + '</div>').show();
        }
    }, 'json').fail(function() {
        $btn.prop('disabled', false).html('<i class="fa fa-check-circle"></i> Test Connection');
        alert_float('danger', 'Server error while testing PingoLine.');
    });
});

$('.btn-check-ext').on('click', function() {
    var $btn = $(this);
    var $tr = $btn.closest('tr');
    var sid = $btn.data('staff-id');
    var $resBox = $tr.find('.ext-check-result');

    $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
    $resBox.html('');

    $.post(admin_url + 'pingoline/test_extension_ajax', {
        staff_id: sid,
        sip_username: $tr.find('.sip-user-input').val(),
        sip_password: $tr.find('.sip-pass-input').val()
    }, function(res) {
        $btn.prop('disabled', false).html('<i class="fa fa-plug"></i> Check');
        if (res && res.success) {
            $resBox.html('<span class="label label-success">OK (Ext ' + plEsc(res.extension) + ')</span> <small class="text-muted">' + plEsc(res.domain || '') + '</small>');
        } else {
            $resBox.html('<span class="label label-danger">' + plEsc((res && res.error) ? res.error : 'Failed') + '</span>');
        }
    }, 'json').fail(function() {
        $btn.prop('disabled', false).html('<i class="fa fa-plug"></i> Check');
        $resBox.html('<span class="label label-danger">Server error</span>');
    });
});
</script>
</body>
</html>
