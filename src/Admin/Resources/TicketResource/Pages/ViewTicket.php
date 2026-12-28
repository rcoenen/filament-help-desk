<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource\Pages;

use Filament\Actions;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\StateCasts\BooleanStateCast;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource;
use JeffersonGoncalves\FilamentHelpDesk\Concerns\DownloadsTicketAttachments;
use JeffersonGoncalves\FilamentHelpDesk\Concerns\HandlesTicketOwnership;
use JeffersonGoncalves\FilamentHelpDesk\Concerns\InteractsWithTicketComments;
use JeffersonGoncalves\FilamentHelpDesk\Services\TicketContext;
use JeffersonGoncalves\HelpDesk\Enums\TicketPriority;
use JeffersonGoncalves\HelpDesk\Enums\TicketStatus;
use JeffersonGoncalves\HelpDesk\Models\Ticket;
use JeffersonGoncalves\HelpDesk\Services\TicketService;
use Symfony\Component\Mime\MimeTypes;

/**
 * @property-read Ticket $record
 * @property Schema $commentForm
 */
class ViewTicket extends ViewRecord
{
    use DownloadsTicketAttachments;
    use HandlesTicketOwnership;
    use InteractsWithTicketComments;

    /**
     * The record is always a model on this panel: the Admin and Operator
     * panels refuse to register on the API driver, so there is nothing to
     * resolve back.
     */
    public function getTicket(): Ticket
    {
        return $this->record;
    }

    protected static string $resource = TicketResource::class;

    protected string $view = 'filament-help-desk::admin.pages.view-ticket';

    public ?array $commentData = [];

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->resetCommentForm();
    }

    protected function resetCommentForm(): void
    {
        $this->commentForm->fill([
            'is_internal' => ! $this->canReplyPublicly(),
        ]);
    }

    public function canReplyPublicly(): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && $this->record->canBeAnsweredBy($user);
    }

    public function canTakeTicket(): bool
    {
        return $this->record->assigned_to_id === null && static::getResource()::canEdit($this->record);
    }

    public function canTakeOverTicket(): bool
    {
        return static::isOwnedBySomeoneElse($this->record, Filament::auth()->user()) && static::getResource()::canEdit($this->record);
    }

    public function getTicketOwnerName(): string
    {
        return static::ticketOwnerName($this->record);
    }

    public function getTakeActionName(): string
    {
        return 'take';
    }

    protected function refreshAfterOwnershipChange(): void
    {
        $this->record->refresh();

        if ($this->canReplyPublicly()) {
            if (! static::isCommentDraft($this->commentData)) {
                $this->commentData['is_internal'] = 0;
            } elseif (static::needsTakeOver($this->record)) {
                // What was typed before could only be a note, so it stays one
                // until the operator chooses otherwise.
                $this->commentData['is_internal'] = 1;
            }
        }

        $this->dispatch('$refresh');
    }

    /**
     * A deleted ticket can be opened here, to look before restoring or erasing
     * it. The edit page keeps refusing it.
     */
    protected function resolveRecord(int|string $key): Model
    {
        return TicketResource::resolveRecordRouteBinding(
            $key,
            fn (Builder $query): Builder => $query
                ->withoutGlobalScope(SoftDeletingScope::class)
                ->useWritePdo(),
        ) ?? throw (new ModelNotFoundException)->setModel(Ticket::class, [$key]);
    }

    public function commentForm(Schema $schema): Schema
    {
        return $schema
            ->columns(null)
            ->schema([
                ToggleButtons::make('is_internal')
                    ->label(__('filament-help-desk::filament-help-desk.comments.reply_mode'))
                    ->hiddenLabel()
                    ->helperText(__('filament-help-desk::filament-help-desk.comments.internal_note_help'))
                    ->options([
                        0 => __('filament-help-desk::filament-help-desk.comments.mode_public'),
                        1 => __('filament-help-desk::filament-help-desk.comments.mode_internal'),
                    ])
                    ->icons([
                        0 => Heroicon::OutlinedChatBubbleLeftRight,
                        1 => Heroicon::OutlinedLockClosed,
                    ])
                    ->colors([
                        0 => 'primary',
                        1 => 'warning',
                    ])
                    ->stateCast(app(BooleanStateCast::class, ['isStoredAsInt' => true]))
                    ->default(fn (): bool => ! $this->canReplyPublicly())
                    ->visible(fn (): bool => $this->canReplyPublicly())
                    ->dehydratedWhenHidden()
                    ->inline()
                    ->live()
                    ->required(),

                Group::make([
                    RichEditor::make('body')
                        ->label(fn (): string => $this->isInternalNote()
                            ? __('filament-help-desk::filament-help-desk.comments.note')
                            : __('filament-help-desk::filament-help-desk.comments.reply'))
                        ->required()
                        ->toolbarButtons([
                            'bold',
                            'italic',
                            'underline',
                            'strike',
                            'link',
                            'orderedList',
                            'bulletList',
                            'blockquote',
                            'codeBlock',
                        ])
                        ->columnSpanFull(),

                    Text::make(__('filament-help-desk::filament-help-desk.comments.reply_without_files'))
                        ->hidden(fn (): bool => $this->takesFiles($this->isInternalNote())),

                    FileUpload::make('attachments')
                        ->label(__('filament-help-desk::filament-help-desk.fields.attachments'))
                        ->helperText(fn (): string => $this->filesHelperText($this->isInternalNote()))
                        ->visible(fn (): bool => $this->takesFiles($this->isInternalNote()))
                        ->multiple()
                        ->appendFiles()
                        ->previewable(false)
                        ->maxFiles(config('help-desk.ticket.max_attachments_per_comment', 5))
                        ->maxSize(config('help-desk.ticket.max_file_size', 10240))
                        ->acceptedFileTypes(
                            collect(config('help-desk.ticket.allowed_extensions', []))
                                ->flatMap(fn (string $ext): array => MimeTypes::getDefault()->getMimeTypes($ext))
                                ->unique()
                                ->values()
                                ->toArray()
                        )
                        ->disk(config('help-desk.ticket.attachment_disk', 'local'))
                        ->directory(config('help-desk.ticket.attachment_path', 'help-desk/attachments'))
                        ->storeFiles(false)
                        ->preventFilePathTampering()
                        ->columnSpanFull(),
                ])
                    ->extraAttributes(
                        fn (Get $get): array => ['class' => ($get('is_internal') || ! $this->canReplyPublicly()) ? 'fi-hd-comment-form-internal' : 'fi-hd-comment-form-public'],
                    ),
            ])
            ->statePath('commentData');
    }

    public function isInternalNote(): bool
    {
        if (! $this->canReplyPublicly()) {
            return true;
        }

        return (bool) ($this->commentData['is_internal'] ?? false);
    }

    public function getComments(): Collection
    {
        return $this->getCommentsForTimeline();
    }

    /**
     * @return array<int, array{type: 'livewire'|'content', content: Htmlable|string}>
     */
    public function getContextItems(): array
    {
        return app(TicketContext::class)->resolve($this->record);
    }

    protected function getHeaderActions(): array
    {
        $operatorModel = config('help-desk.models.operator');

        return [
            Actions\Action::make('take')
                ->label(__('filament-help-desk::filament-help-desk.actions.take_ticket'))
                ->icon(Heroicon::OutlinedUserPlus)
                ->color('primary')
                ->visible(fn (): bool => $this->canTakeTicket())
                ->action(function (): void {
                    static::attemptTakeTicket($this->record);
                    $this->refreshAfterOwnershipChange();
                }),

            static::makeTakeOverAction(
                canEdit: fn (Ticket $record): bool => static::getResource()::canEdit($record),
                after: function (): void {
                    $this->refreshAfterOwnershipChange();
                },
            ),

            Actions\Action::make('assign')
                ->label(__('filament-help-desk::filament-help-desk.actions.assign'))
                ->icon(Heroicon::OutlinedUserPlus)
                ->color('info')
                ->hidden(fn (): bool => $this->record->trashed() || static::needsTakeOver($this->record))
                ->schema([
                    Select::make('assigned_to_id')
                        ->label(__('filament-help-desk::filament-help-desk.fields.assigned_to'))
                        ->options(fn (): array => $operatorModel::query()
                            ->pluck('name', 'id')
                            ->toArray()
                        )
                        ->searchable()
                        ->preload()
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $operatorModel = config('help-desk.models.operator');
                    $operator = $operatorModel::find($data['assigned_to_id']);

                    if (static::attemptAssignTicket($this->record, $operator)) {
                        Notification::make()
                            ->title(__('filament-help-desk::filament-help-desk.notifications.ticket_assigned'))
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title(__('filament-help-desk::filament-help-desk.notifications.ticket_needs_take_over', [
                                'owner' => static::ticketOwnerName($this->record),
                            ]))
                            ->warning()
                            ->send();
                    }

                    $this->dispatch('$refresh');
                }),

            Actions\Action::make('change_status')
                ->label(__('filament-help-desk::filament-help-desk.actions.change_status'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('warning')
                ->hidden(fn (): bool => $this->record->trashed())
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
                        ->default(fn (): string => $this->record->status->value)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    /** @var TicketService $ticketService */
                    $ticketService = app(TicketService::class);

                    $ticketService->changeStatus(
                        ticket: $this->record,
                        newStatus: TicketStatus::from($data['status']),
                        performer: Filament::auth()->user(),
                    );

                    Notification::make()
                        ->title(__('filament-help-desk::filament-help-desk.notifications.status_changed'))
                        ->success()
                        ->send();

                    $this->record->refresh();
                    $this->dispatch('$refresh');
                }),

            Actions\Action::make('change_priority')
                ->label(__('filament-help-desk::filament-help-desk.actions.change_priority'))
                ->icon(Heroicon::OutlinedFlag)
                ->color('info')
                ->hidden(fn (): bool => $this->record->trashed())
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
                        ->default(fn (): string => $this->record->priority->value)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    /** @var TicketService $ticketService */
                    $ticketService = app(TicketService::class);

                    $ticketService->update(
                        ticket: $this->record,
                        data: ['priority' => $data['priority']],
                        performer: Filament::auth()->user(),
                    );

                    Notification::make()
                        ->title(__('filament-help-desk::filament-help-desk.notifications.priority_changed'))
                        ->success()
                        ->send();

                    $this->record->refresh();
                    $this->dispatch('$refresh');
                }),

            Actions\Action::make('close')
                ->label(__('filament-help-desk::filament-help-desk.actions.close_ticket'))
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->hidden(fn (): bool => $this->record->trashed())
                ->requiresConfirmation()
                ->visible(fn (): bool => ! in_array($this->record->status, [
                    TicketStatus::Closed,
                    TicketStatus::Resolved,
                ]))
                ->action(function (): void {
                    /** @var TicketService $ticketService */
                    $ticketService = app(TicketService::class);

                    $ticketService->close(
                        ticket: $this->record,
                        performer: Filament::auth()->user(),
                    );

                    Notification::make()
                        ->title(__('filament-help-desk::filament-help-desk.notifications.ticket_closed'))
                        ->success()
                        ->send();

                    $this->record->refresh();
                    $this->dispatch('$refresh');
                }),

            Actions\Action::make('reopen')
                ->label(__('filament-help-desk::filament-help-desk.actions.reopen_ticket'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('warning')
                ->hidden(fn (): bool => $this->record->trashed())
                ->requiresConfirmation()
                ->visible(fn (): bool => in_array($this->record->status, [
                    TicketStatus::Closed,
                    TicketStatus::Resolved,
                ]))
                ->action(function (): void {
                    /** @var TicketService $ticketService */
                    $ticketService = app(TicketService::class);

                    $ticketService->reopen(
                        ticket: $this->record,
                        performer: Filament::auth()->user(),
                    );

                    Notification::make()
                        ->title(__('filament-help-desk::filament-help-desk.notifications.ticket_reopened'))
                        ->success()
                        ->send();

                    $this->record->refresh();
                    $this->dispatch('$refresh');
                }),

            Actions\DeleteAction::make()
                ->requiresConfirmation(),

            TicketResource::getRestoreTicketAction(),

            TicketResource::getEraseTicketAction(),
        ];
    }

    public function getTitle(): string
    {
        return __('filament-help-desk::filament-help-desk.actions.view_ticket').': '.$this->record->reference_number;
    }

    protected function getForms(): array
    {
        return [
            'form',
            'commentForm',
        ];
    }
}
