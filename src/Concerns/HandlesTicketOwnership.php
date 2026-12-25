<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Concerns;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use JeffersonGoncalves\HelpDesk\Models\Ticket;
use JeffersonGoncalves\HelpDesk\Services\TicketService;

/**
 * Shared ownership helpers and actions for Admin and Operator ticket screens
 * that let staff claim an unassigned ticket or take over one held by someone else.
 */
trait HandlesTicketOwnership
{
    public static function ticketOwnerName(Ticket $ticket): string
    {
        $owner = $ticket->resolvedAssignedTo();
        $name = $owner?->getAttribute('name');

        if (filled($name)) {
            return (string) $name;
        }

        if ($ticket->assigned_to_id !== null) {
            return '#'.$ticket->assigned_to_id;
        }

        return __('filament-help-desk::filament-help-desk.placeholders.unassigned');
    }

    public static function isOwnedBySomeoneElse(Ticket $ticket, ?Model $user): bool
    {
        if ($user === null || $ticket->assigned_to_id === null) {
            return false;
        }

        return $ticket->assigned_to_type !== $user->getMorphClass()
            || (string) $ticket->assigned_to_id !== (string) $user->getKey();
    }

    /**
     * Atomically claim an unassigned ticket for the signed-in user and send
     * a notification naming the current owner if another operator beat them.
     */
    protected static function attemptTakeTicket(Ticket $ticket): bool
    {
        $operator = Filament::auth()->user();

        if ($operator === null) {
            return false;
        }

        /** @var TicketService $ticketService */
        $ticketService = app(TicketService::class);

        if ($ticketService->take($ticket, $operator)) {
            Notification::make()
                ->title(__('filament-help-desk::filament-help-desk.notifications.ticket_taken'))
                ->success()
                ->send();

            return true;
        }

        $fresh = $ticket->fresh();

        Notification::make()
            ->title(__('filament-help-desk::filament-help-desk.notifications.ticket_already_taken', [
                'owner' => $fresh !== null
                    ? static::ticketOwnerName($fresh)
                    : __('filament-help-desk::filament-help-desk.placeholders.unassigned'),
            ]))
            ->warning()
            ->send();

        return false;
    }

    protected static function performTakeOverTicket(Ticket $ticket): void
    {
        $operator = Filament::auth()->user();

        if ($operator === null) {
            return;
        }

        /** @var TicketService $ticketService */
        $ticketService = app(TicketService::class);

        $ticketService->takeOver($ticket, $operator);

        Notification::make()
            ->title(__('filament-help-desk::filament-help-desk.notifications.ticket_taken_over'))
            ->success()
            ->send();
    }

    protected static function makeTakeOverAction(callable $canEdit, ?callable $after = null): Action
    {
        return Action::make('take_over')
            ->label(__('filament-help-desk::filament-help-desk.actions.take_over'))
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading(__('filament-help-desk::filament-help-desk.actions.take_over'))
            ->modalDescription(fn (Ticket $record): string => __('filament-help-desk::filament-help-desk.actions.take_over_confirmation', [
                'owner' => static::ticketOwnerName($record),
            ]))
            ->visible(fn (Ticket $record): bool => static::isOwnedBySomeoneElse($record, Filament::auth()->user()) && $canEdit($record))
            ->action(function (Ticket $record) use ($after): void {
                static::performTakeOverTicket($record);

                if ($after !== null) {
                    $after($record);
                }
            });
    }
}
