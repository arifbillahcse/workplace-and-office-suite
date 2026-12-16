<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Audit trail of DAV logins checked against IMAP (cache hits are not logged).
 */
#[Fillable(['email', 'ip', 'result', 'actor'])]
class AuthLog extends Model
{
    use MassPrunable;

    public const Success = 'success';

    public const Failed = 'failed';

    public const Disabled = 'disabled';

    public const Throttled = 'throttled';

    public const Unavailable = 'unavailable';

    /** An admin opened the portal as this account (the admin is in actor). */
    public const Impersonated = 'impersonated';

    /**
     * Keep the audit log for the configured number of days.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays((int) config('groupware.auth_log_days')));
    }
}
