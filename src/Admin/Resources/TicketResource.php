<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Admin\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource\Pages;
use JeffersonGoncalves\FilamentHelpDesk\Concerns\HandlesTicketOwnership;
use JeffersonGoncalves\FilamentHelpDesk\Concerns\HasDeletedTicketActions;
use JeffersonGoncalves\FilamentHelpDesk\Concerns\HasTicketForm;
use JeffersonGoncalves\FilamentHelpDesk\Concerns\HasTicketInfolist;
use JeffersonGoncalves\FilamentHelpDesk\Concerns\HasTicketTable;
use JeffersonGoncalves\HelpDesk\Enums\TicketPriority;
use JeffersonGoncalves\HelpDesk\Enums\TicketStatus;
use JeffersonGoncalves\HelpDesk\Models\Department;
use JeffersonGoncalves\HelpDesk\Models\Ticket;
use JeffersonGoncalves\HelpDesk\Services\TicketService;

use function Filament\Support\original_request;

class TicketResource extends Resource
{
    use HandlesTicketOwnership;
    use HasDeletedTicketActions;
    use HasTicketForm;
    use HasTicketInfolist;
    use HasTicketTable;

    protected static ?string $model = Ticket::class;

    protected static ?string $recordRouteKeyName = 'uuid';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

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
        return __('filament-help-desk::filament-help-desk.navigation.tickets');
    }

    /**
     * With `admin.navigation_departments` on, each active department follows as an item of its
     * own: the list with only its tickets, and how many of them are open.
     *
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        if ($items === [] || ! config('filament-help-desk.admin.navigation_departments', false)) {
            return $items;
        }

        $chosen = fn (): ?string => static::getNavigationDepartment();
        $onTickets = static::getNavigationItemActiveRoutePattern();
        $items[0]->isActiveWhen(fn (): bool => $chosen() === null && original_request()->routeIs($onTickets));

        $open = Ticket::query()->open()->toBase()
            ->selectRaw('department_id, count(*) as aggregate')
            ->groupBy('department_id')
            ->pluck('aggregate', 'department_id');

        foreach (Department::query()->active()->ordered()->get() as $department) {
            $key = (string) $department->getKey();
            $count = (int) ($open[$department->getKey()] ?? 0);

            $items[] = NavigationItem::make($department->name)
                ->key(static::class.'.'.$key)
                ->group(static::getNavigationGroup())
                ->sort(static::getNavigationSort())
                ->badge($count > 0 ? (string) $count : null)
                ->isActiveWhen(fn (): bool => $chosen() === $key)
                ->url(static::getUrl('index', ['filters' => ['department_id' => ['value' => $key]]]));
        }

        return $items;
    }

    /** The department the list is limited to by its address, for the item to light up. */
    protected static function getNavigationDepartment(): ?string
    {
        if (! original_request()->routeIs(static::getRouteBaseName().'.index')) {
            return null;
        }

        $value = original_request()->query('filters')['department_id']['value'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function getModelLabel(): string
    {
        return __('filament-help-desk::filament-help-desk.navigation.tickets');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament-help-desk::filament-help-desk.navigation.tickets');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(null)->schema(static::getTicketFormSchema());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(static::getTicketTableColumns(showUser: true, showApplication: true, showCompany: true))
            ->filters(static::getTicketTableFilters(showApplication: true, showCompany: true))
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('take')
                    ->label(__('filament-help-desk::filament-help-desk.actions.take_ticket'))
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->color('primary')
                    ->visible(fn (Ticket $record): bool => $record->assigned_to_id === null && static::canEdit($record))
                    ->action(function (Ticket $record): void {
                        static::attemptTakeTicket($record);
                    }),
                static::makeTakeOverAction(
                    canEdit: fn (Ticket $record): bool => static::canEdit($record),
                ),
                ViewAction::make(),
                EditAction::make()
                    ->hidden(fn (Ticket $record): bool => $record->trashed()),
                DeleteAction::make()
                    ->requiresConfirmation(),
                RestoreAction::make(),
                static::getEraseTicketAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('change_status')
                        ->label(__('filament-help-desk::filament-help-desk.actions.change_status'))
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->schema([
                            Select::make('status')
                                ->label(__('filament-help-desk::filament-help-desk.fields.status'))
                                ->options(
                                    collect(TicketStatus::cases())
                                        ->mapWithKeys(fn (TicketStatus $status): array => [
                                            $status->value => $status->label(),
                                        ])
                                        ->toArray()
                                )
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            /** @var TicketService $ticketService */
                            $ticketService = app(TicketService::class);
                            $performer = Filament::auth()->user();

                            $records->each(function (Ticket $ticket) use ($data, $ticketService, $performer): void {
                                $ticketService->changeStatus(
                                    ticket: $ticket,
                                    newStatus: TicketStatus::from($data['status']),
                                    performer: $performer,
                                );
                            });
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('change_priority')
                        ->label(__('filament-help-desk::filament-help-desk.actions.change_priority'))
                        ->icon(Heroicon::OutlinedFlag)
                        ->schema([
                            Select::make('priority')
                                ->label(__('filament-help-desk::filament-help-desk.fields.priority'))
                                ->options(
                                    collect(TicketPriority::cases())
                                        ->mapWithKeys(fn (TicketPriority $priority): array => [
                                            $priority->value => $priority->label(),
                                        ])
                                        ->toArray()
                                )
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            /** @var TicketService $ticketService */
                            $ticketService = app(TicketService::class);
                            $performer = Filament::auth()->user();

                            $records->each(function (Ticket $ticket) use ($data, $ticketService, $performer): void {
                                $ticketService->update(
                                    ticket: $ticket,
                                    data: ['priority' => $data['priority']],
                                    performer: $performer,
                                );
                            });
                        })
                        ->deselectRecordsAfterCompletion(),

                    BulkAction::make('assign')
                        ->label(__('filament-help-desk::filament-help-desk.actions.assign'))
                        ->icon(Heroicon::OutlinedUser)
                        ->schema([
                            Select::make('assigned_to_id')
                                ->label(__('filament-help-desk::filament-help-desk.fields.assigned_to'))
                                ->options(function (): array {
                                    $operatorModel = config('help-desk.models.operator');

                                    return $operatorModel::query()
                                        ->pluck('name', 'id')
                                        ->toArray();
                                })
                                ->searchable()
                                ->preload()
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $operatorModel = config('help-desk.models.operator');
                            $operator = $operatorModel::find($data['assigned_to_id']);

                            $skipped = 0;

                            $records->each(function (Ticket $ticket) use ($operator, &$skipped): void {
                                if (! static::attemptAssignTicket($ticket, $operator)) {
                                    $skipped++;
                                }
                            });

                            if ($skipped > 0) {
                                Notification::make()
                                    ->title(__('filament-help-desk::filament-help-desk.notifications.tickets_assigned_partial', [
                                        'assigned' => $records->count() - $skipped,
                                        'skipped' => $skipped,
                                    ]))
                                    ->warning()
                                    ->send();
                            }
                        })
                        ->deselectRecordsAfterCompletion(),

                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(null)
            ->schema(static::getTicketInfolistSchema(showApplication: true, showCompany: true));
    }

    public static function shouldRegisterNavigation(): bool
    {
        return config('filament-help-desk.admin.resources.ticket') !== null;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTickets::route('/'),
            'create' => Pages\CreateTicket::route('/create'),
            'view' => Pages\ViewTicket::route('/{record}'),
            'edit' => Pages\EditTicket::route('/{record}/edit'),
        ];
    }
}
