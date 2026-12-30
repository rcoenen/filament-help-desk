<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Concerns;

use Filament\Actions\ForceDeleteAction;
use JeffersonGoncalves\HelpDesk\Models\Ticket;
use JeffersonGoncalves\HelpDesk\Services\TicketEraser;

/**
 * Erasing a deleted ticket. Builds on Filament's own action, which only shows
 * on a soft-deleted record and asks the ticket policy, when there is one, for
 * "forceDelete".
 */
trait HasDeletedTicketActions
{
    public static function getEraseTicketAction(): ForceDeleteAction
    {
        $label = __('filament-help-desk::filament-help-desk.actions.erase_permanently');

        return ForceDeleteAction::make()
            ->label($label)
            ->modalHeading(fn (Ticket $record): string => $label.': '.$record->reference_number)
            ->modalDescription(__('filament-help-desk::filament-help-desk.actions.erase_permanently_description'))
            ->modalSubmitActionLabel($label)
            ->successNotificationTitle(__('filament-help-desk::filament-help-desk.notifications.ticket_erased'))
            ->failureNotificationTitle(__('filament-help-desk::filament-help-desk.notifications.ticket_not_erased'))
            // A plain forceDelete() would leave the stored files and the
            // inbound emails behind. Someone may have restored the ticket
            // while this page was open: then it stays.
            ->using(fn (Ticket $record): bool => app(TicketEraser::class)->erase($record, onlyIfDeleted: true));
    }
}
