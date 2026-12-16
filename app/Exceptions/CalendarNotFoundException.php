<?php

namespace App\Exceptions;

use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A calendar that doesn't exist or isn't owned by the given principal.
 */
class CalendarNotFoundException extends InvalidArgumentException
{
    public function render(Request $request): Response
    {
        abort(404, 'Calendar not found.');
    }
}
