@extends('pdf.layout')

@section('content')
    <table class="doc-header">
        <tr>
            <td>
                <h1>{{ $creditNote->tenant?->name }}</h1>
                <div class="muted">{{ $creditNote->currency }}</div>
            </td>
            <td>
                <div class="doc-title">CREDIT NOTE</div>
                <div class="doc-number">{{ $creditNote->credit_note_number }}</div>
            </td>
        </tr>
    </table>

    <table class="parties">
        <tr>
            <td>
                <div class="label">Credit to</div>
                <div><strong>{{ $creditNote->client?->name }}</strong></div>
                @if ($creditNote->client?->address)
                    <div>{{ $creditNote->client->address }}</div>
                @endif
                @if ($creditNote->client?->email)
                    <div>{{ $creditNote->client->email }}</div>
                @endif
                @if ($creditNote->client?->phone)
                    <div>{{ $creditNote->client->phone }}</div>
                @endif
                @if ($creditNote->client?->tax_number)
                    <div>Tax No: {{ $creditNote->client->tax_number }}</div>
                @endif
            </td>
            <td class="text-end">
                <div><span class="label">Issue date</span></div>
                <div>{{ $creditNote->issue_date->format('Y-m-d') }}</div>
                <div style="margin-top: 8px;"><span class="label">Against invoice</span></div>
                <div>{{ $creditNote->invoice->invoice_number }}</div>
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
        <tr>
            <th>Description</th>
            <th class="text-end">Amount</th>
            @if ((float) $creditNote->tax_total > 0)
                <th class="text-end">Tax %</th>
            @endif
            <th class="text-end">Total</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($creditNote->lines as $line)
            <tr>
                <td>{{ $line->description }}</td>
                <td class="text-end">{{ number_format((float) $line->amount, 2) }}</td>
                @if ((float) $creditNote->tax_total > 0)
                    <td class="text-end">{{ number_format((float) $line->tax_rate, 2) }}%</td>
                @endif
                <td class="text-end">{{ number_format((float) $line->amount + (float) $line->tax_amount, 2) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td class="text-end" style="width: 80%;">Subtotal</td>
            <td class="text-end">{{ number_format((float) $creditNote->subtotal, 2) }} {{ $creditNote->currency }}</td>
        </tr>
        @if ((float) $creditNote->tax_total > 0)
            <tr>
                <td class="text-end">Tax</td>
                <td class="text-end">{{ number_format((float) $creditNote->tax_total, 2) }} {{ $creditNote->currency }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td class="text-end">Total credit</td>
            <td class="text-end">{{ number_format((float) $creditNote->total, 2) }} {{ $creditNote->currency }}</td>
        </tr>
    </table>

    @if ($creditNote->reason)
        <div style="margin-top: 16px;">Reason: {{ $creditNote->reason }}</div>
    @endif

    <div class="footer-note">Generated {{ now()->format('Y-m-d H:i') }}</div>
@endsection
