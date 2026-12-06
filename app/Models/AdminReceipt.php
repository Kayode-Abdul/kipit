<?php

namespace App\Models;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AdminReceipt extends Model
{
    protected $guarded = ['id'];

    public const STATUS_ISSUED = 'issued';

    public const STATUS_VOIDED = 'voided';

    protected $casts = [
        'amount' => 'decimal:2',
        'discount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'balance' => 'decimal:2',
        'voided_at' => 'datetime',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->connection = config('tenancy.database.central_connection', config('database.default', 'mysql'));
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }

    public function toPdfPayload(): array
    {
        return [
            'receipt_number' => $this->receipt_number,
            'issued_at' => $this->created_at?->format('d M Y, h:i A') ?? now()->format('d M Y, h:i A'),
            'company_name' => $this->company_name,
            'recipient_name' => $this->recipient_name,
            'recipient_phone' => $this->recipient_phone,
            'service_provided' => $this->service_provided,
            'notes' => $this->notes,
            'amount' => (float) $this->amount,
            'discount' => (float) $this->discount,
            'net_amount' => (float) $this->net_amount,
            'amount_paid' => (float) $this->amount_paid,
            'balance' => (float) $this->balance,
            'currency' => $this->currency,
            'issued_by' => $this->issued_by,
            'status' => $this->status,
        ];
    }

    public static function nextReceiptNumber(): string
    {
        $prefix = 'KR-'.now()->format('Ymd').'-';

        $latest = static::query()
            ->where('receipt_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('receipt_number')
            ->value('receipt_number');

        $seq = 1;
        if (is_string($latest) && preg_match('/-(\d+)$/', $latest, $matches)) {
            $seq = ((int) $matches[1]) + 1;
        }

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function storePdf(): string
    {
        $payload = $this->toPdfPayload();
        $pdf = Pdf::loadView('pdf.admin-receipt', ['receipt' => $payload])->setPaper('a4');
        $relative = 'receipts/'.$this->receipt_number.'.pdf';

        Storage::disk('local')->put($relative, $pdf->output());

        $this->forceFill(['pdf_path' => $relative])->save();

        return $relative;
    }

    public function pdfContents(): ?string
    {
        if (! $this->pdf_path) {
            return null;
        }

        if (! Storage::disk('local')->exists($this->pdf_path)) {
            $this->storePdf();
        }

        return Storage::disk('local')->get($this->pdf_path);
    }

    public function downloadToken(): string
    {
        return hash_hmac('sha256', (string) $this->id.'|'.$this->receipt_number, (string) config('app.key'));
    }

    public function void(string $reason, ?Admin $admin = null): void
    {
        $this->forceFill([
            'status' => self::STATUS_VOIDED,
            'void_reason' => Str::limit(trim($reason), 500),
            'voided_at' => now(),
            'issued_by' => $this->issued_by ?: ($admin?->name),
        ])->save();
    }
}
