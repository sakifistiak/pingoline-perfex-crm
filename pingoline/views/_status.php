<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php if (get_option('pingoline_api_token') == ''): ?>
    <div class="alert alert-info">
        <strong>Connect your PingoLine account.</strong>
        In PingoLine open <a href="https://pingoline.com/app/developer" target="_blank" rel="noopener">Developer</a>, click "Add CRM key", then paste the API key and webhook secret in Settings here. No licence key is needed.
    </div>
<?php elseif (!$this->pingoline_model->is_active()): ?>
    <div class="alert alert-warning">
        <strong>The CRM integration is not active in your PingoLine package.</strong>
        Your saved call logs and notes stay here. To call from the CRM again, turn it on from
        <a href="https://pingoline.com/app/services" target="_blank" rel="noopener">PingoLine Services</a>. It unlocks by itself, nothing to reinstall.
    </div>
<?php elseif (get_option('pingoline_crm_expires') != ''): ?>
    <p class="text-muted"><i class="fa fa-check-circle text-success"></i> CRM integration active (<?= e(get_option('pingoline_crm_plan')) ?>), until <?= e(_d(date('Y-m-d', strtotime(get_option('pingoline_crm_expires'))))) ?></p>
<?php endif; ?>
