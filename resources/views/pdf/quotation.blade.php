@extends('pdf.layout')

@section('content')
    <table class="doc-header">
        <tr>
            <td>
                <h1>{{ $quotation->tenant?->name }}</h1>
                <div class="muted">{{ $quotation->currency }}</div>
            </td>
            <td>
                <div class="doc-title">QUOTATION</div>
                <div class="doc-number">{{ $quotation->quotation_number }}</div>
            </td>
        </tr>
    </table>

    <table class="parties">
        <tr>
            <td>
                <div class="label">Quotation for</div>
                <div><strong>{{ $quotation->client?->name }}</strong></div>
                @if ($quotation->client?->address)
                    <div>{{ $quotation->client->address }}</div>
                @endif
                @if ($quotation->client?->email)
                    <div>{{ $quotation->client->email }}</div>
                @endif
                @if ($quotation->client?->phone)
                    <div>{{ $quotation->client->phone }}</div>
                @endif
                @if ($quotation->client?->tax_number)
                    <div>Tax No: {{ $quotation->client->tax_number }}</div>
                @endif
            </td>
            <td class="text-end">
                <div><span class="label">Issue date</span></div>
                <div>{{ $quotation->issue_date->format('Y-m-d') }}</div>
                @if ($quotation->valid_until)
                    <div style="margin-top: 8px;"><span class="label">Valid until</span></div>
                    <div>{{ $quotation->valid_until->format('Y-m-d') }}</div>
                @endif
                <div style="margin-top: 8px;"><span class="label">Status</span></div>
                <div>{{ ucfirst($quotation->status->value) }}</div>
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
        <tr>
            <th>Description</th>
            <th class="text-end">Qty</th>
            <th class="text-end">Unit price</th>
            @if ($quotation->totalTax() > 0)
                <th class="text-end">Tax %</th>
            @endif
            <th class="text-end">Total</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($quotation->lines as $line)
            <tr>
                <td>{{ $line->description }}</td>
                <td class="text-end">{{ number_format((float) $line->quantity, 2) }}</td>
                <td class="text-end">{{ number_format((float) $line->unit_price, 2) }}</td>
                @if ($quotation->totalTax() > 0)
                    <td class="text-end">{{ number_format((float) $line->tax_rate, 2) }}%</td>
                @endif
                <td class="text-end">{{ number_format($line->lineTotal(), 2) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td class="text-end" style="width: 80%;">Subtotal</td>
            <td class="text-end">{{ number_format($quotation->subtotal(), 2) }} {{ $quotation->currency }}</td>
        </tr>
        @if ($quotation->totalTax() > 0)
            <tr>
                <td class="text-end">Tax</td>
                <td class="text-end">{{ number_format($quotation->totalTax(), 2) }} {{ $quotation->currency }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td class="text-end">Total</td>
            <td class="text-end">{{ number_format($quotation->total(), 2) }} {{ $quotation->currency }}</td>
        </tr>
    </table>

    @if ($quotation->notes)
        <div style="margin-top: 16px;">{!! nl2br(e($quotation->notes)) !!}</div>
    @endif

    <div class="footer-note">Generated {{ now()->format('Y-m-d H:i') }}</div>
@endsection
