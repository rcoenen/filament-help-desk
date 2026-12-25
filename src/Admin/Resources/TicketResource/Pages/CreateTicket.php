<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource\Pages;

use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource;
use JeffersonGoncalves\FilamentHelpDesk\Concerns\StoresTicketAttachments;
use JeffersonGoncalves\HelpDesk\Models\Ticket;

class CreateTicket extends CreateRecord
{
    use StoresTicketAttachments;

    protected static string $resource = TicketResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = Filament::auth()->user();

        $data['user_type'] = $user->getMorphClass();
        $data['user_id'] = $user->getAuthIdentifier();
        $data['source'] = 'web';

        if (! empty($data['assigned_to_id'])) {
            $operatorModel = config('help-desk.models.operator');
            $data['assigned_to_type'] = (new $operatorModel)->getMorphClass();
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var Ticket $ticket */
        $ticket = $this->record;

        $this->storeTicketAttachments(
            $ticket,
            $this->data['attachments'] ?? [],
            Filament::auth()->user(),
        );
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }

    public function getTitle(): string
    {
        return __('filament-help-desk::filament-help-desk.actions.create_ticket');
    }
}
