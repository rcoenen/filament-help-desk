<x-filament-panels::page>
    {{-- Ticket Infolist --}}
    <div class="fi-hd-page-content">
        {{ $this->infolist }}
    </div>

    {{-- Ticket Attachments (uploaded at creation) --}}
    @if ($this->record->attachments()->whereNull('comment_id')->exists())
        <x-filament::section
            :heading="__('filament-help-desk::filament-help-desk.sections.attachments')"
            icon="heroicon-o-paper-clip"
        >
            <div class="fi-hd-attachments-grid">
                @foreach ($this->record->attachments()->whereNull('comment_id')->get() as $attachment)
                    <a
                        href="{{ $attachment->getUrl() }}"
                        target="_blank"
                        class="fi-hd-attachment-link"
                    >
                        <x-filament::icon icon="heroicon-o-paper-clip" class="fi-hd-attachment-icon" />
                        {{ $attachment->file_name }}
                        <span class="fi-hd-attachment-size">({{ $attachment->getFileSizeForHumans() }})</span>
                    </a>
                @endforeach
            </div>
        </x-filament::section>
    @endif

    @php($contextItems = $this->getContextItems())

    @if ($contextItems !== [])
        <div class="fi-hd-view-ticket-grid">
            <div class="fi-hd-view-ticket-main">
    @endif

    {{-- Comments Timeline (admins can see internal notes) --}}
    <x-filament::section
        :heading="__('filament-help-desk::filament-help-desk.comments.conversation')"
        icon="heroicon-o-chat-bubble-left-right"
    >
        @include('filament-help-desk::ticket.timeline', [
            'comments' => $this->getComments(),
            'showInternal' => true,
            'dateTimeFormat' => $this->infolist->getDefaultDateTimeDisplayFormat(),
        ])
    </x-filament::section>

    {{-- Reply / Note Form --}}
    @if ($this->record->trashed())
        <x-filament::section>
            <div class="fi-hd-ticket-closed-message">
                {{ __('filament-help-desk::filament-help-desk.comments.ticket_deleted_message') }}
            </div>
        </x-filament::section>
    @elseif (in_array($this->record->status, [
        \JeffersonGoncalves\HelpDesk\Enums\TicketStatus::Open,
        \JeffersonGoncalves\HelpDesk\Enums\TicketStatus::Pending,
        \JeffersonGoncalves\HelpDesk\Enums\TicketStatus::InProgress,
        \JeffersonGoncalves\HelpDesk\Enums\TicketStatus::OnHold,
    ]))
        <x-filament::section
            :heading="__('filament-help-desk::filament-help-desk.actions.add_comment')"
            icon="heroicon-o-paper-airplane"
        >
            @if (! $this->canReplyPublicly())
                <div class="fi-hd-owner-only-notice">
                    <span>
                        @if ($this->record->assigned_to_id === null)
                            {{ __('filament-help-desk::filament-help-desk.comments.only_owner_replies_unassigned') }}
                        @else
                            {{ __('filament-help-desk::filament-help-desk.comments.only_owner_replies_owned_by', [
                                'owner' => $this->getTicketOwnerName(),
                            ]) }}
                        @endif
                    </span>

                    @if ($this->canTakeTicket())
                        <x-filament::button
                            size="sm"
                            color="primary"
                            icon="heroicon-o-user-plus"
                            wire:click="mountAction('{{ $this->getTakeActionName() }}')"
                        >
                            {{ __('filament-help-desk::filament-help-desk.actions.take_ticket') }}
                        </x-filament::button>
                    @elseif ($this->canTakeOverTicket())
                        <x-filament::button
                            size="sm"
                            color="warning"
                            icon="heroicon-o-arrows-right-left"
                            wire:click="mountAction('take_over')"
                        >
                            {{ __('filament-help-desk::filament-help-desk.actions.take_over') }}
                        </x-filament::button>
                    @endif
                </div>
            @endif

            <form wire:submit="submitComment">
                {{ $this->commentForm }}

                <div class="fi-hd-form-actions">
                    <x-filament::button
                        type="submit"
                        form="submitComment"
                        :color="$this->isInternalNote() ? 'warning' : 'primary'"
                    >
                        {{ __($this->isInternalNote()
                            ? 'filament-help-desk::filament-help-desk.actions.submit_note'
                            : 'filament-help-desk::filament-help-desk.actions.submit_reply') }}
                    </x-filament::button>
                </div>
            </form>
        </x-filament::section>
    @else
        <x-filament::section>
            <div class="fi-hd-ticket-closed-message">
                {{ __('filament-help-desk::filament-help-desk.comments.ticket_closed_message', [
                    'status' => $this->record->status->label(),
                ]) }}
            </div>
        </x-filament::section>
    @endif

    @if ($contextItems !== [])
            </div>

            <div class="fi-hd-view-ticket-sidebar">
                @foreach ($contextItems as $index => $item)
                    @if ($item['type'] === 'livewire')
                        @livewire($item['content'], ['ticket' => $this->record], key('ticket-context-'.$index.'-'.$this->record->getKey()))
                    @else
                        <x-filament::section>
                            {{ $item['content'] }}
                        </x-filament::section>
                    @endif
                @endforeach
            </div>
        </div>
    @endif
</x-filament-panels::page>
