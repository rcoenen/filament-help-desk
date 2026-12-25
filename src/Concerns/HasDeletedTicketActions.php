<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Concerns;

use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use JeffersonGoncalves\HelpDesk\Models\Ticket;
use JeffersonGoncalves\HelpDesk\Services\TicketEraser;

/**
 * Restoring and erasing a deleted ticket. Both build on Filament's own actions,
 * which only show on a soft-deleted record and ask the ticket policy, when
 * there is one, for "restore" and "forceDelete".
 */
trait HasDeletedTicketActions
{
    public static function getRestoreTicketAction(): RestoreAction
    {
        return RestoreAction::make()
            ->label(__('filament-help-desk::filament-help-desk.actions.restore'))
            ->successNotificationTitle(__('filament-help-desk::filament-help-desk.notifications.ticket_restored'));
    }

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
