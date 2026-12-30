<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>

<div id="wrapper">
    <div class="content">
        <?php $this->load->view('pingoline/_status'); ?>
        <div class="row">
            <div class="col-md-12">
                <div class="panel_s">
                    <div class="panel-body">
                        <div class="row mbot15">
                            <div class="col-md-6">
                                <h4 class="no-margin bold font-medium text-primary">
                                    <i class="fa fa-phone-square"></i> PingoLine Call Logs &amp; Recordings
                                </h4>
                                <span class="text-muted">Track who called whom, call outcomes, notes, and listen to recordings.</span>
                            </div>
                            <div class="col-md-6 text-right">
                                <button type="button" id="btn-sync-pingoline-calls" class="btn btn-info">
                                    <i class="fa fa-refresh"></i> Sync Call Logs
                                </button>
                                <?php if (staff_can('settings', 'pingoline')): ?>
                                    <a href="<?= admin_url('pingoline/settings') ?>" class="btn btn-default">
                                        <i class="fa fa-cogs"></i> Settings
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <hr class="hr-panel-separator" />

                        <?= form_open(admin_url('pingoline/calls'), ['method' => 'get']) ?>
                        <div class="row mbot15" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 12px 12px 2px 12px; margin: 0 0 18px 0;">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label class="control-label">Search</label>
                                    <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Phone, extension, lead name, note...">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="control-label">Direction</label>
                                    <select name="direction" class="form-control">
                                        <option value="">All Directions</option>
                                        <option value="outbound" <?= $direction === 'outbound' ? 'selected' : '' ?>>Outbound</option>
                                        <option value="inbound" <?= $direction === 'inbound' ? 'selected' : '' ?>>Inbound</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label class="control-label">Staff</label>
                                    <select name="staff_id" class="form-control">
                                        <option value="">All Staff</option>
                                        <?php foreach ($staff as $st): ?>
                                            <option value="<?= (int) $st['staffid'] ?>" <?= $staff_id === (int) $st['staffid'] ? 'selected' : '' ?>>
                                                <?= e($st['firstname'] . ' ' . $st['lastname']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2" style="margin-top: 25px;">
                                <button type="submit" class="btn btn-primary btn-block"><i class="fa fa-filter"></i> Filter</button>
                            </div>
                        </div>
                        <?= form_close() ?>

                        <div class="table-responsive">
                            <table class="table table-bordered table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>Date / Time</th>
                                        <th>Staff / Ext</th>
                                        <th>Customer / Lead</th>
                                        <th>Phone</th>
                                        <th>Direction</th>
                                        <th>Status</th>
                                        <th>Duration</th>
                                        <th>Recording</th>
                                        <th>Note</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($calls)): ?>
                                        <tr>
                                            <td colspan="9" class="text-center text-muted">No call logs found yet. Click "Sync Call Logs" or place a call from Leads.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($calls as $c): ?>
                                            <?php
                                                $disp = strtoupper((string) ($c['disposition'] ?? 'UNKNOWN'));
                                                $cls = $disp === 'ANSWERED' ? 'success' : ($disp === 'NO ANSWER' ? 'warning' : 'default');
                                            ?>
                                            <tr>
                                                <td><small><?= e($c['started_at'] ?: $c['created_at']) ?></small></td>
                                                <td>
                                                    <strong><?= e($c['staff_name'] ?: 'Unmapped') ?></strong>
                                                    <?php if (!empty($c['extension'])): ?>
                                                        <br><small class="text-muted">Ext <?= e($c['extension']) ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if (!empty($c['lead_id'])): ?>
                                                        <a href="<?= admin_url('leads/index/' . $c['lead_id']) ?>" onclick="init_lead(<?= (int) $c['lead_id'] ?>); return false;">
                                                            <strong><?= e($c['lead_name'] ?: ('Lead #' . $c['lead_id'])) ?></strong>
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <a href="tel:<?= e($c['phone']) ?>"><?= e($c['phone']) ?></a>
                                                </td>
                                                <td><span class="label label-default"><?= strtoupper(e($c['direction'])) ?></span></td>
                                                <td><span class="label label-<?= $cls ?>"><?= e($disp) ?></span></td>
                                                <td><?= (int) $c['billsec'] ?>s</td>
                                                <td>
                                                    <?php if (!empty($c['has_recording']) || !empty($c['recording_url'])): ?>
                                                        <audio controls preload="none" style="height:28px; width:190px;" src="<?= admin_url('pingoline/recording/' . urlencode($c['call_uid'])) ?>"></audio>
                                                    <?php else: ?>
                                                        <span class="text-muted">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><small><?= e($c['note'] ?: '-') ?></small></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php init_tail(); ?>
<script>
$('#btn-sync-pingoline-calls').on('click', function() {
    var $btn = $(this);
    $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Syncing...');
    $.post(admin_url + 'pingoline/sync_calls_ajax', {}, function(res) {
        $btn.prop('disabled', false).html('<i class="fa fa-refresh"></i> Sync Call Logs');
        if (res && res.success) {
            alert_float('success', 'Synced ' + (res.synced || 0) + ' calls from PingoLine.');
            setTimeout(function() { location.reload(); }, 900);
        } else {
            alert_float('danger', (res && res.error) ? res.error : 'Failed to sync calls.');
        }
    }, 'json').fail(function() {
        $btn.prop('disabled', false).html('<i class="fa fa-refresh"></i> Sync Call Logs');
        alert_float('danger', 'Server error while syncing calls.');
    });
});
</script>
</body>
</html>
