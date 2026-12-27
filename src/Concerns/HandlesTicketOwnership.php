<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Concerns;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use JeffersonGoncalves\HelpDesk\Models\Department;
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
     * Whether only a deliberate take over may change who has this ticket: it
     * has an owner, in a department where only the owner replies.
     */
    public static function needsTakeOver(Ticket $ticket): bool
    {
        return $ticket->assigned_to_id !== null
            // A deleted department still has the rules its tickets were opened under.
            && (bool) Department::withTrashed()->find($ticket->department_id)?->only_owner_replies;
    }

    /**
     * Give a ticket to an operator, unless that needs a take over. Checked on a
     * locked row: someone may have taken the ticket since the page was loaded.
     */
    protected static function attemptAssignTicket(Ticket $ticket, Model $operator): bool
    {
        return $ticket->getConnection()->transaction(function () use ($ticket, $operator): bool {
            $current = $ticket->newQueryWithoutScopes()->lockForUpdate()->find($ticket->getKey());

            if (! $current instanceof Ticket) {
                return false;
            }

            $refused = static::needsTakeOver($current) && static::isOwnedBySomeoneElse($current, $operator);

            if (! $refused) {
                app(TicketService::class)->assign(
                    ticket: $current,
                    operator: $operator,
                    assignedBy: Filament::auth()->user(),
                );
            }

            $ticket->setRawAttributes($current->getAttributes(), sync: true);
            $ticket->unsetRelation('assignedTo');

            return ! $refused;
        });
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

    /**
     * Whether the comment form holds something the operator typed or attached.
     *
     * @param  array<string, mixed>|null  $data
     */
    protected static function isCommentDraft(?array $data): bool
    {
        $body = $data['body'] ?? null;

        if (! is_array($body)) {
            return filled(strip_tags((string) $body, '<img>')) || filled($data['attachments'] ?? null);
        }

        // The editor keeps a document; an empty one still has its paragraph.
        $typed = false;
        array_walk_recursive($body, function (mixed $value, int|string $key) use (&$typed): void {
            $typed = $typed || ($key === 'text' && filled($value)) || ($key === 'type' && $value === 'image');
        });

        return $typed || filled($data['attachments'] ?? null);
    }
}
