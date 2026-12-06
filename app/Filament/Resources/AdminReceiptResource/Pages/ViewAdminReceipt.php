<?php

namespace App\Filament\Resources\AdminReceiptResource\Pages;

use App\Filament\Resources\AdminReceiptResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewAdminReceipt extends ViewRecord
{
    protected static string $resource = AdminReceiptResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('back')
                ->label('Back to history')
                ->url(AdminReceiptResource::getUrl('index'))
                ->color('gray'),
        ];
    }
}
