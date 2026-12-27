<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Admin\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\HeldEmailResource\Pages;
use JeffersonGoncalves\FilamentHelpDesk\ConfiguredComponents;
use JeffersonGoncalves\HelpDesk\Models\InboundEmail;
use JeffersonGoncalves\HelpDesk\Services\InboundEmailService;

/**
 * The emails someone may have to look at: held because their sender was over
 * the daily limit of a department, kept back by the provider, or not
 * processed. Nobody else sees them: most have no ticket.
 */
class HeldEmailResource extends Resource
{
    protected static ?string $model = InboundEmail::class;

    protected static ?string $slug = 'held-emails';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    public static function getNavigationGroup(): ?string
    {
        return __(config('filament-help-desk.admin.navigation_group', 'Help Desk'));
    }

    public static function getNavigationSort(): ?int
    {
        return config('filament-help-desk.admin.navigation_sort');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament-help-desk::filament-help-desk.resource.held_email.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('filament-help-desk::filament-help-desk.resource.held_email.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament-help-desk::filament-help-desk.resource.held_email.plural_model_label');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    /**
     * @return Builder<InboundEmail>
     */
    public static function getEloquentQuery(): Builder
    {
        return InboundEmail::query()->unfinished();
    }

    /**
     * Such an email is a ticket that is not there yet, so it is for whoever may
     * open the ticket list of this panel.
     */
    public static function canViewAny(): bool
    {
        return static::getTicketResource()::canAccess();
    }

    /**
     * Releasing an email opens a ticket, so it is for whoever may create one.
     */
    public static function canRelease(): bool
    {
        return static::canViewAny() && static::getTicketResource()::canCreate();
    }

    /** @return class-string<TicketResource> */
    protected static function getTicketResource(): string
    {
        /** @var class-string<TicketResource> */
        return ConfiguredComponents::entry('filament-help-desk.admin.resources', 'ticket', TicketResource::class)
            ?? TicketResource::class;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('emailChannel.department'))
            ->columns([
                // The number an alert of the application may name.
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),

                TextColumn::make('status')
                    ->label(__('filament-help-desk::filament-help-desk.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __("filament-help-desk::filament-help-desk.inbound_statuses.{$state}"))
                    ->color(fn (string $state): string => match ($state) {
                        'failed' => 'danger',
                        'pending' => 'gray',
                        default => 'warning',
                    })
                    ->tooltip(fn (InboundEmail $record): ?string => $record->error_message),

                TextColumn::make('from_address')
                    ->label(__('filament-help-desk::filament-help-desk.fields.from'))
                    ->description(fn (InboundEmail $record): ?string => $record->from_name)
                    ->searchable(['from_address', 'from_name']),

                TextColumn::make('subject')
                    ->label(__('filament-help-desk::filament-help-desk.fields.subject'))
                    ->placeholder(__('filament-help-desk::filament-help-desk.placeholders.none'))
                    ->wrap()
                    ->searchable(),

                TextColumn::make('department')
                    ->label(__('filament-help-desk::filament-help-desk.fields.department'))
                    ->state(fn (InboundEmail $record): string => $record->emailChannel?->department->name
                        ?? implode(', ', $record->arrivedAt())),

                TextColumn::make('received_at')
                    ->label(__('filament-help-desk::filament-help-desk.fields.received_at'))
                    ->state(fn (InboundEmail $record) => $record->received_at ?? $record->created_at)
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                Action::make('release')
                    ->label(__('filament-help-desk::filament-help-desk.actions.release_email'))
                    ->icon(Heroicon::OutlinedInboxArrowDown)
                    ->color('primary')
                    ->visible(fn (InboundEmail $record): bool => $record->isHeld())
                    ->authorize(fn (): bool => static::canRelease())
                    ->requiresConfirmation()
                    ->modalDescription(__('filament-help-desk::filament-help-desk.actions.release_email_description'))
                    ->action(function (InboundEmail $record): void {
                        // A colleague may have been first.
                        $released = app(InboundEmailService::class)->release($record);

                        Notification::make()
                            ->title(__('filament-help-desk::filament-help-desk.notifications.'.($released ? 'email_released' : 'email_not_held')))
                            ->status($released ? 'success' : 'warning')
                            ->send();
                    }),

                Action::make('retry')
                    ->label(__('filament-help-desk::filament-help-desk.actions.retry_email'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->visible(fn (InboundEmail $record): bool => $record->status === 'failed' || $record->isProcessed()
                        || ($record->isPending() && $record->next_attempt_at === null))
                    ->authorize(fn (): bool => static::canRelease())
                    ->action(function (InboundEmail $record): void {
                        $retried = app(InboundEmailService::class)->retry($record);

                        Notification::make()
                            ->title(__('filament-help-desk::filament-help-desk.notifications.'.($retried ? 'email_retried' : 'email_not_open')))
                            ->status($retried ? 'success' : 'warning')
                            ->send();
                    }),

                Action::make('dismiss')
                    ->label(__('filament-help-desk::filament-help-desk.actions.dismiss_email'))
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('gray')
                    ->hidden(fn (InboundEmail $record): bool => $record->isPending() && $record->next_attempt_at !== null)
                    ->authorize(fn (): bool => static::canRelease())
                    ->requiresConfirmation()
                    ->modalDescription(__('filament-help-desk::filament-help-desk.actions.dismiss_email_description'))
                    ->action(function (InboundEmail $record): void {
                        $dismissed = app(InboundEmailService::class)->dismiss($record);

                        Notification::make()
                            ->title(__('filament-help-desk::filament-help-desk.notifications.'.($dismissed ? 'email_dismissed' : 'email_not_open')))
                            ->status($dismissed ? 'success' : 'warning')
                            ->send();
                    }),
            ]);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return ConfiguredComponents::entry('filament-help-desk.admin.resources', 'held_email', static::class) !== null;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListHeldEmails::route('/'),
        ];
    }
}
