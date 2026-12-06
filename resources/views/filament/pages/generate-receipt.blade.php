<x-filament-panels::page>
    <form wire:submit="generate" class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-wrap items-center gap-3">
            <x-filament-panels::form.actions
                :actions="$this->getFormActions()"
            />
        </div>
    </form>

    @if ($generatedReceipt)
        @php
            $currency = $generatedReceipt['currency'] ?? 'NGN';
            $money = fn ($amount) => \App\Filament\Pages\GenerateReceipt::formatMoney($amount, $currency);
        @endphp
        <div class="mt-8 rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white">
                        Receipt {{ $generatedReceipt['receipt_number'] }}
                    </h3>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                        {{ $generatedReceipt['company_name'] }} · {{ $generatedReceipt['recipient_name'] }} ·
                        {{ $generatedReceipt['issued_at'] }} · {{ $currency }}
                    </p>
                    <dl class="mt-4 grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-3">
                        <div>
                            <dt class="text-gray-500">Amount</dt>
                            <dd class="font-medium">{{ $money($generatedReceipt['amount']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Discount</dt>
                            <dd class="font-medium">{{ $money($generatedReceipt['discount']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Net</dt>
                            <dd class="font-medium">{{ $money($generatedReceipt['net_amount']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Paid</dt>
                            <dd class="font-medium">{{ $money($generatedReceipt['amount_paid']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-500">Balance</dt>
                            <dd class="font-medium">{{ $money($generatedReceipt['balance']) }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="flex flex-wrap gap-3">
                    <x-filament::button wire:click="downloadPdf" icon="heroicon-o-arrow-down-tray" color="gray">
                        Download PDF
                    </x-filament::button>

                    @if ($this->whatsappUrl)
                        <x-filament::button
                            tag="a"
                            :href="$this->whatsappUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            icon="heroicon-o-chat-bubble-oval-left-ellipsis"
                            color="success"
                        >
                            Send via WhatsApp
                        </x-filament::button>
                    @endif

                    <x-filament::button
                        tag="a"
                        :href="\App\Filament\Resources\AdminReceiptResource::getUrl('index')"
                        color="gray"
                        outlined
                    >
                        Receipt history
                    </x-filament::button>
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>
