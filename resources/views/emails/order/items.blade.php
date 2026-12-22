{{-- What was ordered: photo, name and variation, quantity and price each, line total. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse: collapse;">
@foreach ($items as $item)
<tr>
<td style="width: 58px; padding: 8px 8px 8px 0; border-bottom: 1px solid #2a2a2a; vertical-align: middle;">@if ($item->image)<img src="{{ url(\App\Support\Media\MediaUrl::for($item->image) ?? '') }}" alt="" width="50" height="50" style="width: 50px; height: 50px; object-fit: cover; border-radius: 4px; display: block;">@endif</td>
<td style="padding: 8px 0; border-bottom: 1px solid #2a2a2a; font-size: 13px; color: #e8e8e8; line-height: 1.5; vertical-align: middle;">{{ $item->name }}@if ($item->variant_label)<br><span style="font-size: 12px; color: #999999;">{{ $item->variant_label }}</span>@endif<br><span style="font-size: 12px; color: #999999;">{{ $item->quantity }} &times; {{ order_money($item->price, $order ?? null) }}</span></td>
<td style="padding: 8px 0 8px 12px; border-bottom: 1px solid #2a2a2a; font-size: 13px; color: #e8e8e8; text-align: right; white-space: nowrap; vertical-align: middle;">{{ order_money($item->total, $order ?? null) }}</td>
</tr>
@endforeach
</table>
