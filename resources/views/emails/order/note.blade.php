{{-- The note left with the order and the message for the courier, each only when one was written. --}}
@foreach (array_filter([$title => $note, 'Courier Note' => $courierNote]) as $heading => $text)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 12px 0; background-color: #222222; border-radius: 6px;">
<tr><td style="padding: 16px 20px;">
<p style="margin: 0 0 6px 0; font-size: 11px; font-weight: 700; color: #999999; text-transform: uppercase; letter-spacing: 1px;">{{ $heading }}</p>
<p style="margin: 0; font-size: 13px; color: #e8e8e8; line-height: 1.5;">{!! nl2br(e($text)) !!}</p>
</td></tr>
</table>
@endforeach
