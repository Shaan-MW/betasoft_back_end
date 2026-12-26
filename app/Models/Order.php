<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Order extends Model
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

    public function purchases(): HasMany
    {
        return $this->hasMany(CoursePurchase::class);
    }

    public function paymentSlipUrl(): ?string
    {
        $purchase = $this->purchases->first(fn (CoursePurchase $purchase) => (bool) $purchase->payment_slip_path);

        return $purchase?->paymentSlipUrl();
    }

    public static function generateVoucherNumber(): string
    {
        do {
            $number = 'BLMS-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (
            self::query()->where('voucher_number', $number)->exists()
            || CoursePurchase::query()->where('voucher_number', $number)->exists()
        );

        return $number;
    }
}
