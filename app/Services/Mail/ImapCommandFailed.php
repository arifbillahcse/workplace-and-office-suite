<?php

namespace App\Services\Mail;

use RuntimeException;

/**
 * The IMAP server answered a command with NO or BAD.
 */
class ImapCommandFailed extends RuntimeException {}
