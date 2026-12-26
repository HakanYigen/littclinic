<?php

namespace App\Modules\Finance\Enums;

enum CashTransactionType: string
{
    case PatientPayment = 'patient_payment';
    case SupplierPayment = 'supplier_payment';
    case Expense = 'expense';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case CashIn = 'cash_in';
    case CashOut = 'cash_out';
    case Correction = 'correction';

    public function label(): string
    {
        return match ($this) {
            self::PatientPayment => 'Tahsilat',
            self::SupplierPayment => 'Tedarikçi Ödemesi',
            self::Expense => 'Gider',
            self::TransferIn => 'Şirketler Arası Transfer (Giriş)',
            self::TransferOut => 'Şirketler Arası Transfer (Çıkış)',
            self::CashIn => 'Kasa Girişi',
            self::CashOut => 'Kasa Çıkışı',
            self::Correction => 'Düzeltme',
        };
    }

    public function isExpense(): bool
    {
        return in_array($this, [self::SupplierPayment, self::Expense], true);
    }

    public function isTransfer(): bool
    {
        return in_array($this, [self::TransferIn, self::TransferOut], true);
    }
}
