<?php

namespace App\Enums;

enum JournalSourceType: string
{
    case Invoice = 'invoice';
    case Expense = 'expense';
    case Payroll = 'payroll';
    case Manual = 'manual';
    case Depreciation = 'depreciation';
    case Revaluation = 'revaluation';
    case OpeningBalance = 'opening_balance';
    case Booking = 'booking';
    case ReceivedPayment = 'received_payment';
    case Donation = 'donation';
    case Treasury = 'treasury';
    case Reversal = 'reversal';
    case Recurring = 'recurring';
    case CreditNote = 'credit_note';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Invoice',
            self::Expense => 'Expense',
            self::Payroll => 'Payroll',
            self::Manual => 'Manual',
            self::Depreciation => 'Depreciation',
            self::Revaluation => 'Currency Revaluation',
            self::OpeningBalance => 'Opening Balance',
            self::Booking => 'Booking',
            self::ReceivedPayment => 'Received Payment',
            self::Donation => 'Donation',
            self::Treasury => 'Treasury',
            self::Reversal => 'Reversal',
            self::Recurring => 'Recurring',
            self::CreditNote => 'Credit Note',
        };
    }
}
