{{-- How the order is paid, with the account to pay into for a bank transfer. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 0 0 16px 0;">
<tr><td style="padding: 16px 20px; background-color: #222222; border-radius: 6px;">
<p style="margin: 0 0 6px 0; font-size: 11px; font-weight: 700; color: #999999; text-transform: uppercase; letter-spacing: 1px;">Payment Method</p>
<p style="margin: 0; font-size: 14px; color: #e8e8e8;">{{ $order->payment_method_label }}</p>
@if ($bank)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top: 12px; border-top: 1px solid #333333;">
@foreach (['Bank' => $bank->bank_name, 'Account Name' => $bank->account_name, 'Account Number' => $bank->account_number] as $name => $value)
<tr><td style="padding: 5px 0; font-size: 13px; color: #999999;">{{ $name }}</td><td style="padding: 5px 0; font-size: 13px; color: #e8e8e8; text-align: right;">{{ $value }}</td></tr>
@endforeach
@if ($bank->instructions)
<tr><td colspan="2" style="padding: 8px 0 0 0; font-size: 13px; color: #e8e8e8; line-height: 1.5; border-top: 1px solid #333333;">{!! nl2br(e($bank->instructions)) !!}</td></tr>
@endif
</table>
@if ($bank->qr_image)
<div style="margin-top: 12px; text-align: center;"><img src="{{ url(storage_url($bank->qr_image)) }}" alt="QR Code" style="width: 100%; max-width: 240px; height: auto; border-radius: 6px; display: inline-block;"></div>
@endif
@endif
</td></tr>
</table>
