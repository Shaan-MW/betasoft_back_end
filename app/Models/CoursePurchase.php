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

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'chapter_id',
        'voucher_number',
        'amount',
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
     * @return array{name: string, account_name: string, account_number: string, branch: string}
     */
    public static function bankDetails(): array
    {
        return [
            'name' => (string) config('betasoft.bank.name'),
            'account_name' => (string) config('betasoft.bank.account_name'),
            'account_number' => (string) config('betasoft.bank.account_number'),
            'branch' => (string) config('betasoft.bank.branch'),
        ];
    }
}
