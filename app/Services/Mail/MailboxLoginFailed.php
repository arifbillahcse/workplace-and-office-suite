<?php

namespace App\Services\Mail;

use RuntimeException;

/**
 * The mail server refused the stored password (usually because it was changed since login).
 */
class MailboxLoginFailed extends RuntimeException {}
