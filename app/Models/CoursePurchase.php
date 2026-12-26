<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CoursePurchase extends Model
{
    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_AWAITING_CONFIRMATION = 'awaiting_confirmation';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_REJECTED = 'rejected';

    public const METHOD_BANK = 'bank';

    public const METHOD_QR = 'qr';

    /** @var list<string> */
    public const METHODS = [self::METHOD_BANK, self::METHOD_QR];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'chapter_id',
        'order_id',
        'voucher_number',
        'amount',
        'payment_method',
        'bank_name',
        'bank_account_name',
        'bank_account_number',
        'bank_branch',
        'payment_slip_path',
        'slip_uploaded_at',
        'status',
        'purchased_at',
        'confirmed_at',
        'confirmed_by',
        'admin_note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'purchased_at' => 'datetime',
            'slip_uploaded_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function paymentSlipUrl(): ?string
    {
        if (! $this->payment_slip_path) {
            return null;
        }

        return route('payment-slips.show', [
            'purchase' => $this->id,
            'filename' => basename($this->payment_slip_path),
        ]);
    }

    public static function generateVoucherNumber(): string
    {
        do {
            $number = 'BLMS-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (self::query()->where('voucher_number', $number)->exists());

        return $number;
    }

    /**
     * @return array{account_name: string, accounts: list<array{bank: string, account_number: string}>}
     */
    public static function bankDetails(): array
    {
        $accounts = [];
        foreach (config('betasoft.bank.accounts', []) as $account) {
            $accounts[] = [
                'bank' => (string) ($account['bank'] ?? ''),
                'account_number' => (string) ($account['account_number'] ?? ''),
            ];
        }

        return [
            'account_name' => (string) config('betasoft.bank.account_name'),
            'accounts' => $accounts,
        ];
    }

    /**
     * Snapshot stored on the purchase so admin can still see which account was shown.
     *
     * @return array{bank_name: string, bank_account_name: string, bank_account_number: string, bank_branch: null}
     */
    public static function bankSnapshot(): array
    {
        $details = self::bankDetails();
        return [
            'bank_name' => implode(' / ', array_column($details['accounts'], 'bank')),
            'bank_account_name' => $details['account_name'],
            'bank_account_number' => implode(' / ', array_column($details['accounts'], 'account_number')),
            'bank_branch' => null,
        ];
    }
}
