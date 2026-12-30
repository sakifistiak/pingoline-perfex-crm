<?php

defined('BASEPATH') or exit('No direct script access allowed');

// PingoLine's server can't send a CSRF token; the webhook checks an HMAC signature instead.
return [
    'pingoline/webhook/.+',
];
