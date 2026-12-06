<?php

use App\Models\AdminReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

function makeReceipt(array $overrides = []): AdminReceipt
{
    return AdminReceipt::query()->create(array_merge([
        'receipt_number' => AdminReceipt::nextReceiptNumber(),
        'company_name' => 'Kipit POS',
        'recipient_name' => 'Ada Customer',
        'recipient_phone' => '2348012345678',
        'service_provided' => 'Annual subscription',
        'notes' => null,
        'currency' => 'NGN',
        'amount' => 100000,
        'discount' => 10000,
        'net_amount' => 90000,
        'amount_paid' => 90000,
        'balance' => 0,
        'status' => AdminReceipt::STATUS_ISSUED,
        'issued_by' => 'Admin',
    ], $overrides));
}

it('generates sequential receipt numbers for the day', function () {
    $first = AdminReceipt::nextReceiptNumber();
    makeReceipt(['receipt_number' => $first]);

    $second = AdminReceipt::nextReceiptNumber();

    expect($first)->toStartWith('KR-'.now()->format('Ymd').'-')
        ->and($second)->toStartWith('KR-'.now()->format('Ymd').'-')
        ->and($second)->not->toBe($first);

    $firstSeq = (int) substr($first, -4);
    $secondSeq = (int) substr($second, -4);
    expect($secondSeq)->toBe($firstSeq + 1);
});

it('stores a pdf and can void a receipt', function () {
    $receipt = makeReceipt();
    $path = $receipt->storePdf();

    expect($path)->toBe('receipts/'.$receipt->receipt_number.'.pdf')
        ->and(Storage::disk('local')->exists($path))->toBeTrue();

    $contents = $receipt->fresh()->pdfContents();
    expect($contents)->not->toBeNull()
        ->and(substr((string) $contents, 0, 4))->toBe('%PDF');

    $receipt->void('Customer cancelled');
    $receipt->refresh();

    expect($receipt->status)->toBe(AdminReceipt::STATUS_VOIDED)
        ->and($receipt->void_reason)->toBe('Customer cancelled')
        ->and($receipt->voided_at)->not->toBeNull()
        ->and($receipt->isVoided())->toBeTrue();
});

it('requires a valid signed url and token to download a receipt pdf', function () {
    $receipt = makeReceipt();
    $receipt->storePdf();

    $this->get('/receipts/'.$receipt->id.'/download')->assertForbidden();

    $badSigned = URL::temporarySignedRoute(
        'admin.receipts.download',
        now()->addDay(),
        ['receipt' => $receipt->id, 'token' => 'wrong-token']
    );
    $this->get($badSigned)->assertForbidden();

    $goodSigned = URL::temporarySignedRoute(
        'admin.receipts.download',
        now()->addDay(),
        ['receipt' => $receipt->id, 'token' => $receipt->downloadToken()]
    );

    $this->get($goodSigned)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

it('formats money with hash for naira and dollar for usd', function () {
    expect(\App\Filament\Pages\GenerateReceipt::formatMoney(1500, 'NGN'))->toBe('#1,500.00')
        ->and(\App\Filament\Pages\GenerateReceipt::formatMoney(1500, 'USD'))->toBe('$1,500.00')
        ->and(\App\Filament\Pages\GenerateReceipt::formatMoney(1500, 'NGN', true))->toBe('#1,500.00');
});
