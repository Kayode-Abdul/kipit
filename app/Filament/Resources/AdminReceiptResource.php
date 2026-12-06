<?php

namespace App\Filament\Resources;

use App\Filament\Pages\GenerateReceipt;
use App\Filament\Resources\AdminReceiptResource\Pages;
use App\Models\Admin;
use App\Models\AdminReceipt;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;

class AdminReceiptResource extends Resource
{
    protected static ?string $model = AdminReceipt::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Receipt History';

    protected static ?string $modelLabel = 'Receipt';

    protected static ?string $pluralModelLabel = 'Receipts';

    protected static ?string $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 6;

    public static function canViewAny(): bool
    {
        /** @var Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        return $admin?->isAdmin() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('receipt_number')->disabled(),
            Forms\Components\TextInput::make('company_name')->disabled(),
            Forms\Components\TextInput::make('recipient_name')->disabled(),
            Forms\Components\TextInput::make('recipient_phone')->disabled(),
            Forms\Components\Textarea::make('service_provided')->disabled()->columnSpanFull(),
            Forms\Components\Textarea::make('notes')->disabled()->columnSpanFull(),
            Forms\Components\TextInput::make('currency')->disabled(),
            Forms\Components\TextInput::make('amount')->disabled(),
            Forms\Components\TextInput::make('discount')->disabled(),
            Forms\Components\TextInput::make('net_amount')->disabled(),
            Forms\Components\TextInput::make('amount_paid')->disabled(),
            Forms\Components\TextInput::make('balance')->disabled(),
            Forms\Components\TextInput::make('status')->disabled(),
            Forms\Components\Textarea::make('void_reason')->disabled()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('receipt_number')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('recipient_name')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('currency')
                    ->badge(),
                Tables\Columns\TextColumn::make('net_amount')
                    ->label('Net')
                    ->formatStateUsing(fn ($state, AdminReceipt $record): string => GenerateReceipt::formatMoney($state, $record->currency))
                    ->sortable(),
                Tables\Columns\TextColumn::make('amount_paid')
                    ->label('Paid')
                    ->formatStateUsing(fn ($state, AdminReceipt $record): string => GenerateReceipt::formatMoney($state, $record->currency))
                    ->sortable(),
                Tables\Columns\TextColumn::make('balance')
                    ->formatStateUsing(fn ($state, AdminReceipt $record): string => GenerateReceipt::formatMoney($state, $record->currency))
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => $state === AdminReceipt::STATUS_VOIDED ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('issued_by')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Issued')
                    ->dateTime('d M Y, H:i')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        AdminReceipt::STATUS_ISSUED => 'Issued',
                        AdminReceipt::STATUS_VOIDED => 'Voided',
                    ]),
                Tables\Filters\SelectFilter::make('currency')
                    ->options([
                        'NGN' => 'Naira',
                        'USD' => 'Dollar',
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('download')
                    ->label('PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(function (AdminReceipt $record) {
                        $contents = $record->pdfContents();
                        if ($contents === null) {
                            Notification::make()->title('PDF not available')->danger()->send();

                            return null;
                        }

                        return response()->streamDownload(
                            function () use ($contents): void {
                                echo $contents;
                            },
                            'receipt-'.$record->receipt_number.'.pdf',
                            ['Content-Type' => 'application/pdf']
                        );
                    }),
                Tables\Actions\Action::make('whatsapp')
                    ->label('WhatsApp')
                    ->icon('heroicon-o-chat-bubble-oval-left-ellipsis')
                    ->color('success')
                    ->url(fn (AdminReceipt $record): string => static::whatsappUrl($record))
                    ->openUrlInNewTab()
                    ->visible(fn (AdminReceipt $record): bool => ! $record->isVoided()),
                Tables\Actions\Action::make('void')
                    ->label('Void')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->form([
                        Forms\Components\Textarea::make('reason')
                            ->label('Void reason')
                            ->required()
                            ->rows(3),
                    ])
                    ->visible(fn (AdminReceipt $record): bool => ! $record->isVoided())
                    ->action(function (AdminReceipt $record, array $data): void {
                        /** @var Admin|null $admin */
                        $admin = Auth::guard('admin')->user();
                        $record->void((string) $data['reason'], $admin);

                        Notification::make()
                            ->title('Receipt voided')
                            ->success()
                            ->send();
                    }),
            ])
            ->bulkActions([]);
    }

    public static function whatsappUrl(AdminReceipt $record): string
    {
        $currency = $record->currency;
        $downloadUrl = URL::temporarySignedRoute(
            'admin.receipts.download',
            now()->addDays(7),
            [
                'receipt' => $record->id,
                'token' => $record->downloadToken(),
            ]
        );

        $lines = [
            '*'.$record->company_name.' Receipt*',
            'Receipt No: '.$record->receipt_number,
            'Date: '.$record->created_at?->format('d M Y, h:i A'),
            'Recipient: '.$record->recipient_name,
            'Service: '.$record->service_provided,
            'Amount: '.GenerateReceipt::formatMoney($record->amount, $currency),
            'Discount: '.GenerateReceipt::formatMoney($record->discount, $currency),
            'Net: '.GenerateReceipt::formatMoney($record->net_amount, $currency),
            'Paid: '.GenerateReceipt::formatMoney($record->amount_paid, $currency),
            'Balance: '.GenerateReceipt::formatMoney($record->balance, $currency),
        ];

        if ($record->notes) {
            $lines[] = 'Notes: '.$record->notes;
        }

        $lines[] = '';
        $lines[] = 'Download PDF: '.$downloadUrl;
        $lines[] = '';
        $lines[] = 'Thank you for your business.';

        $phone = preg_replace('/\D+/', '', (string) $record->recipient_phone);
        $base = $phone
            ? 'https://api.whatsapp.com/send?phone='.$phone.'&text='
            : 'https://api.whatsapp.com/send?text=';

        return $base.rawurlencode(implode("\n", $lines));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdminReceipts::route('/'),
            'view' => Pages\ViewAdminReceipt::route('/{record}'),
        ];
    }
}
