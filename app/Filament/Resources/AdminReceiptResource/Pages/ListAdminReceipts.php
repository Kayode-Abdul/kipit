<?php

namespace App\Filament\Resources\AdminReceiptResource\Pages;

use App\Filament\Pages\GenerateReceipt;
use App\Filament\Resources\AdminReceiptResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListAdminReceipts extends ListRecords
{
    protected static string $resource = AdminReceiptResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('generate')
                ->label('Generate receipt')
                ->icon('heroicon-o-plus')
                ->url(GenerateReceipt::getUrl()),
        ];
    }
}
