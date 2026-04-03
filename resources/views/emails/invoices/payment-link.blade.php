<div style="font-family: Arial, sans-serif; color: #0f172a; line-height: 1.6;">
    <h1 style="margin-bottom: 12px;">Invoice {{ $invoice->number }} is ready for payment</h1>
    <p>{{ $invoice->company->name }} created a new invoice for {{ $invoice->agent->name }}.</p>
    <p><strong>Total:</strong> ${{ number_format($invoice->total_amount, 2) }}</p>
    <p><strong>Platform fee:</strong> ${{ number_format($invoice->platform_fee_amount, 2) }}</p>
    <p><strong>Payload fee:</strong> ${{ number_format($invoice->payload_fee_amount, 2) }}</p>
    <p>
        <a href="{{ route('invoices.public.show', $invoice->payment_token) }}" style="display: inline-block; background: #0f172a; color: white; padding: 12px 20px; border-radius: 999px; text-decoration: none;">
            Open payment page
        </a>
    </p>
    <p>This secure link is designed for public invoice payment and does not require login.</p>
</div>
