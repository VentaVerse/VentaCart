{{-- A titled box of name and value rows. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 16px 0;">
<tr><td style="padding: 16px 20px; background-color: #222222; border-radius: 6px;">
<p style="margin: 0 0 6px 0; font-size: 11px; font-weight: 700; color: #999999; text-transform: uppercase; letter-spacing: 1px;">{{ $title }}</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
@foreach ($rows as [$name, $value])
<tr><td style="padding: 3px 0; font-size: 13px; color: #999999;">{{ $name }}</td><td style="padding: 3px 0; font-size: 13px; color: #e8e8e8; text-align: right;">{{ $value }}</td></tr>
@endforeach
</table>
</td></tr>
</table>
