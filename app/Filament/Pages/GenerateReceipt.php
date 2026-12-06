<?php

namespace App\Filament\Pages;

use App\Filament\Resources\AdminReceiptResource;
use App\Models\Admin;
use App\Models\AdminReceipt;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GenerateReceipt extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static string $view = 'filament.pages.generate-receipt';

    protected static ?string $navigationLabel = 'Generate Receipt';

    protected static ?string $title = 'Generate Receipt';

    protected static ?string $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 5;

    /** @var array<string, array{label: string, symbol: string, pdf: string}> */
    public const CURRENCIES = [
        'NGN' => [
            'label' => 'Naira (NGN)',
            'symbol' => '#',
            'pdf' => '#',
        ],
        'USD' => [
            'label' => 'Dollar (USD)',
            'symbol' => '$',
            'pdf' => '$',
        ],
    ];

    public ?array $data = [];

    public ?int $generatedReceiptId = null;

    public ?array $generatedReceipt = null;

    public static function canAccess(): bool
    {
        /** @var Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        return $admin?->isAdmin() ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'company_name' => 'Kipit POS',
            'recipient_name' => '',
            'recipient_phone' => '',
            'service_provided' => '',
            'currency' => 'NGN',
            'amount' => null,
            'discount' => 0,
            'amount_paid' => null,
            'balance' => 0,
            'net_amount' => 0,
            'auto_detect_discount' => true,
            'notes' => '',
        ]);
    }

    public static function currencyMeta(?string $code): array
    {
        $code = strtoupper((string) $code);

        return self::CURRENCIES[$code] ?? self::CURRENCIES['NGN'];
    }

    public static function formatMoney(float|int|string|null $amount, ?string $currency = 'NGN', bool $forPdf = false): string
    {
        $meta = self::currencyMeta($currency);
        $prefix = $forPdf ? $meta['pdf'] : $meta['symbol'];

        return $prefix.number_format((float) $amount, 2);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Receipt details')
                    ->columns(2)
                    ->schema([
                        TextInput::make('company_name')
                            ->label('Company name')
                            ->default('Kipit POS')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('recipient_name')
                            ->label('Recipient name')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('recipient_phone')
                            ->label('WhatsApp number')
                            ->tel()
                            ->helperText('Include country code, e.g. 2348012345678. Optional — used for Send via WhatsApp.')
                            ->maxLength(32),
                        Select::make('currency')
                            ->label('Currency')
                            ->options(collect(self::CURRENCIES)->mapWithKeys(
                                fn (array $meta, string $code): array => [$code => $meta['label']]
                            )->all())
                            ->default('NGN')
                            ->required()
                            ->live(),
                        Textarea::make('service_provided')
                            ->label('Service provided')
                            ->required()
                            ->rows(3)
                            ->columnSpanFull(),
                        Textarea::make('notes')
                            ->label('Notes (optional)')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Section::make('Amounts')
                    ->columns(2)
                    ->description('Enter the total and amount paid. With auto-detect on, any shortfall becomes the discount and balance stays at 0. Turn it off to set discount yourself and track balance due.')
                    ->schema([
                        Toggle::make('auto_detect_discount')
                            ->label('Auto-detect discount from amount paid')
                            ->helperText('On: discount = amount − amount paid (balance = 0 when paid less). Off: enter discount manually; balance is calculated.')
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => $this->recalculate($get, $set))
                            ->columnSpanFull(),
                        TextInput::make('amount')
                            ->label('Amount (total)')
                            ->numeric()
                            ->prefix(fn (Get $get): string => self::currencyMeta($get('currency'))['symbol'])
                            ->required()
                            ->minValue(0)
                            ->maxValue(999999999999)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => $this->recalculate($get, $set)),
                        TextInput::make('amount_paid')
                            ->label('Amount paid')
                            ->numeric()
                            ->prefix(fn (Get $get): string => self::currencyMeta($get('currency'))['symbol'])
                            ->required()
                            ->minValue(0)
                            ->maxValue(999999999999)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => $this->recalculate($get, $set)),
                        TextInput::make('discount')
                            ->label('Discount')
                            ->numeric()
                            ->prefix(fn (Get $get): string => self::currencyMeta($get('currency'))['symbol'])
                            ->minValue(0)
                            ->maxValue(999999999999)
                            ->live(onBlur: true)
                            ->disabled(fn (Get $get): bool => (bool) $get('auto_detect_discount'))
                            ->dehydrated()
                            ->afterStateUpdated(fn (Get $get, Set $set) => $this->recalculate($get, $set)),
                        TextInput::make('net_amount')
                            ->label('Net amount (after discount)')
                            ->numeric()
                            ->prefix(fn (Get $get): string => self::currencyMeta($get('currency'))['symbol'])
                            ->disabled()
                            ->dehydrated(),
                        TextInput::make('balance')
                            ->label('Balance')
                            ->numeric()
                            ->prefix(fn (Get $get): string => self::currencyMeta($get('currency'))['symbol'])
                            ->disabled()
                            ->dehydrated()
                            ->helperText('Positive = still due. Negative = change/overpayment.'),
                        Placeholder::make('calc_hint')
                            ->label('Calculation check')
                            ->content(function (Get $get): string {
                                $currency = (string) ($get('currency') ?? 'NGN');
                                $amount = (float) ($get('amount') ?? 0);
                                $paid = (float) ($get('amount_paid') ?? 0);
                                $discount = (float) ($get('discount') ?? 0);
                                $shortfall = round($amount - $paid, 2);

                                if ($amount <= 0 && $paid <= 0) {
                                    return 'Enter amount and amount paid to calculate.';
                                }

                                if ((bool) $get('auto_detect_discount')) {
                                    if ($shortfall > 0) {
                                        return 'Detected discount: '.self::formatMoney($discount, $currency).' (difference between total and amount paid). Balance cleared.';
                                    }

                                    if ($shortfall < 0) {
                                        return 'Amount paid exceeds total. Balance shows overpayment/change.';
                                    }

                                    return 'Amount paid matches total. No discount.';
                                }

                                $check = round($amount - $discount - $paid, 2);

                                return 'Check: '.self::formatMoney($amount, $currency)
                                    .' − '.self::formatMoney($discount, $currency)
                                    .' − '.self::formatMoney($paid, $currency)
                                    .' = '.self::formatMoney($check, $currency);
                            })
                            ->columnSpanFull(),
                    ]),
            ])
            ->statePath('data');
    }

    protected function recalculate(Get $get, Set $set): void
    {
        $amount = round((float) ($get('amount') ?? 0), 2);
        $paid = round((float) ($get('amount_paid') ?? 0), 2);
        $auto = (bool) $get('auto_detect_discount');

        if ($auto) {
            $discount = $paid >= $amount ? 0.0 : max(0, round($amount - $paid, 2));
            $set('discount', $discount);
        } else {
            $discount = max(0, round((float) ($get('discount') ?? 0), 2));
            if ($discount > $amount) {
                $discount = $amount;
                $set('discount', $discount);
            }
        }

        $net = round($amount - $discount, 2);
        $balance = round($net - $paid, 2);

        $set('net_amount', $net);
        $set('balance', $balance);
    }

    /**
     * @return array{amount: float, discount: float, net_amount: float, amount_paid: float, balance: float}
     */
    protected function computeTotals(array $data): array
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);
        $paid = round((float) ($data['amount_paid'] ?? 0), 2);
        $auto = (bool) ($data['auto_detect_discount'] ?? true);

        $discount = $auto
            ? ($paid >= $amount ? 0.0 : max(0, round($amount - $paid, 2)))
            : max(0, min($amount, round((float) ($data['discount'] ?? 0), 2)));

        $net = round($amount - $discount, 2);
        $balance = round($net - $paid, 2);

        return [
            'amount' => $amount,
            'discount' => $discount,
            'net_amount' => $net,
            'amount_paid' => $paid,
            'balance' => $balance,
        ];
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('generate')
                ->label('Generate receipt PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('primary')
                ->submit('generate'),
        ];
    }

    public function generate(): void
    {
        $data = $this->form->getState();
        $totals = $this->computeTotals($data);

        if ($totals['amount'] <= 0) {
            Notification::make()->title('Amount must be greater than zero.')->danger()->send();

            return;
        }

        $currency = strtoupper((string) ($data['currency'] ?? 'NGN'));
        if (! isset(self::CURRENCIES[$currency])) {
            $currency = 'NGN';
        }

        /** @var Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        $record = DB::connection(config('tenancy.database.central_connection', config('database.default', 'mysql')))
            ->transaction(function () use ($data, $totals, $currency, $admin): AdminReceipt {
                $record = AdminReceipt::query()->create([
                    'receipt_number' => AdminReceipt::nextReceiptNumber(),
                    'admin_id' => $admin?->id,
                    'company_name' => (string) ($data['company_name'] ?? 'Kipit POS'),
                    'recipient_name' => (string) ($data['recipient_name'] ?? ''),
                    'recipient_phone' => filled($data['recipient_phone'] ?? null)
                        ? preg_replace('/\s+/', '', (string) $data['recipient_phone'])
                        : null,
                    'service_provided' => (string) ($data['service_provided'] ?? ''),
                    'notes' => filled($data['notes'] ?? null) ? (string) $data['notes'] : null,
                    'currency' => $currency,
                    'amount' => $totals['amount'],
                    'discount' => $totals['discount'],
                    'net_amount' => $totals['net_amount'],
                    'amount_paid' => $totals['amount_paid'],
                    'balance' => $totals['balance'],
                    'status' => AdminReceipt::STATUS_ISSUED,
                    'issued_by' => $admin?->name ?? 'Admin',
                ]);

                $record->storePdf();

                return $record->fresh();
            });

        $this->generatedReceiptId = $record->id;
        $this->generatedReceipt = $record->toPdfPayload();
        $this->data['discount'] = $totals['discount'];
        $this->data['net_amount'] = $totals['net_amount'];
        $this->data['balance'] = $totals['balance'];

        Notification::make()
            ->title('Receipt '.$record->receipt_number.' saved')
            ->body('PDF stored. Download or share via WhatsApp. Also listed under Receipt History.')
            ->success()
            ->send();
    }

    public function downloadPdf(): ?StreamedResponse
    {
        $record = $this->resolveRecord();
        if (! $record) {
            Notification::make()->title('Generate a receipt first.')->warning()->send();

            return null;
        }

        $contents = $record->pdfContents();
        if ($contents === null) {
            Notification::make()->title('PDF not available.')->danger()->send();

            return null;
        }

        return response()->streamDownload(
            function () use ($contents): void {
                echo $contents;
            },
            'receipt-'.$record->receipt_number.'.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    public function getWhatsappUrlProperty(): ?string
    {
        $record = $this->resolveRecord();
        if (! $record || $record->isVoided()) {
            return null;
        }

        return AdminReceiptResource::whatsappUrl($record);
    }

    protected function resolveRecord(): ?AdminReceipt
    {
        if ($this->generatedReceiptId) {
            return AdminReceipt::query()->find($this->generatedReceiptId);
        }

        return null;
    }
}
