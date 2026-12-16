{{-- An order's amounts, one a row, the total last and larger. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top: 12px; border-top: 1px solid #333333;">
@foreach ($lines as $line)
@if ($line['total'])
<tr><td style="padding: 10px 0 0 0; font-size: 16px; font-weight: 700; color: #F5A623; border-top: 1px solid #333333;">{{ $line['label'] }}</td><td style="padding: 10px 0 0 0; font-size: 16px; font-weight: 700; color: #F5A623; text-align: right; border-top: 1px solid #333333;">{{ $line['amount'] }}</td></tr>
@else
<tr><td style="padding: 5px 0; font-size: 13px; color: #999999;">{{ $line['label'] }}</td><td style="padding: 5px 0; font-size: 13px; color: #e8e8e8; text-align: right;">{{ $line['amount'] }}</td></tr>
@endif
@endforeach
</table>
