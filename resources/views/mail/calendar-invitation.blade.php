@if ($method === 'REPLY')
{{ $senderName ?: $senderEmail }} has replied to "{{ $summary }}".
@elseif ($method === 'CANCEL')
{{ $senderName ?: $senderEmail }} has cancelled "{{ $summary }}".
@else
{{ $senderName ?: $senderEmail }} has invited you to "{{ $summary }}".

Open the attached invitation to add it to your calendar and reply.
@endif

Reply to this email to contact {{ $senderName ?: $senderEmail }} directly.
