<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Concerns;

use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use JeffersonGoncalves\FilamentHelpDesk\Driver;
use JeffersonGoncalves\HelpDesk\Exceptions\UnauthorizedOperatorException;
use JeffersonGoncalves\HelpDesk\Facades\HelpDesk;
use JeffersonGoncalves\HelpDesk\Models\Ticket;
use JeffersonGoncalves\HelpDesk\Models\TicketComment;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\Mime\MimeTypes;

/**
 * Provides comment form schema, submission logic, and timeline retrieval for ticket views.
 *
 * This trait is intended for use on Filament page classes (e.g. ViewTicket)
 * that display a ticket record and allow adding comments/replies.
 */
trait InteractsWithTicketComments
{
    use StoresTicketAttachments;

    /**
     * The ticket this page is showing.
     *
     * A method rather than $this->record, because on a satellite the record is
     * not always a model: Livewire would restore one with a query against a
     * table the application does not have, so the User page hands it on as a
     * uuid between requests and resolves it back here.
     */
    abstract public function getTicket(): Ticket;

    /**
     * Get the form schema for the comment/reply form.
     *
     * @return array<int, Component>
     */
    public function getCommentFormSchema(): array
    {
        return [
            RichEditor::make('body')
                ->label(__('filament-help-desk::filament-help-desk.fields.reply'))
                ->required()
                ->fileAttachments(false)
                ->columnSpanFull(),

            Toggle::make('is_internal')
                ->label(__('filament-help-desk::filament-help-desk.fields.internal_note'))
                ->helperText(__('filament-help-desk::filament-help-desk.comments.internal_note_help'))
                // An internal note belongs to the operator side and the API
                // refuses it. A toggle that throws when switched on is worse
                // than no toggle.
                ->visible(fn (): bool => ! Driver::isApi())
                ->default(false),

            FileUpload::make('attachments')
                ->label(__('filament-help-desk::filament-help-desk.fields.attachments'))
                ->multiple()
                ->appendFiles()
                ->previewable(false)
                ->disk(config('help-desk.ticket.attachment_disk', 'local'))
                ->directory(config('help-desk.ticket.attachment_path', 'help-desk/attachments'))
                ->storeFiles(false)
                ->preventFilePathTampering()
                ->acceptedFileTypes(
                    collect(config('help-desk.ticket.allowed_extensions', []))
                        ->flatMap(fn (string $ext): array => MimeTypes::getDefault()->getMimeTypes($ext))
                        ->unique()
                        ->values()
                        ->toArray()
                )
                ->maxSize(Driver::maxAttachmentSize())
                ->maxFiles(config('help-desk.ticket.max_attachments_per_comment', 5))
                ->columnSpanFull(),
        ];
    }

    /**
     * Submit a new comment on the current ticket.
     *
     * Routed through the comment repository rather than the database service,
     * so the same page works on a satellite: what changes between transports
     * is which implementation the contract resolves to, not what this does.
     */
    public function submitComment(): void
    {
        $data = $this->commentForm->getState();

        if (blank($data['body'] ?? null)) {
            return;
        }

        /** @var Ticket $ticket */
        $ticket = $this->getTicket();

        $author = Filament::auth()->user();

        // The form is hidden on a deleted ticket, which stops nobody who had
        // the page open or calls this directly.
        if (! Driver::isApi() && ! Ticket::query()->whereKey($ticket->getKey())->exists()) {
            abort(404);
        }

        $files = $data['attachments'] ?? [];
        $isInternal = (bool) ($data['is_internal'] ?? false);

        if (! $isInternal) {
            $this->ensureFilesFitInMail($ticket, $files);
        }

        $save = function () use ($ticket, $author, $data, $files, $isInternal): void {
            $comment = $isInternal
                ? HelpDesk::comments()->addNote(ticket: $ticket, author: $author, body: $data['body'])
                : HelpDesk::comments()->addReply(ticket: $ticket, author: $author, body: $data['body']);

            $this->storeTicketAttachments($ticket, $files, $author, $comment);
        };

        try {
            // Together, because a reply is mailed as soon as it is committed:
            // saved on its own, the mail could leave before its files are here.
            Driver::isApi() ? $save() : $ticket->getConnection()->transaction($save);
        } catch (UnauthorizedOperatorException) {
            $this->onUnauthorizedReply($ticket);

            // The form shows a note from here on, so that is what it saves.
            $this->commentData['is_internal'] = 1;

            return;
        }

        if (Driver::isApi()) {
            // The timeline reads relations the show response carried, so the
            // reply just posted is not in them. A database driver re-queries
            // on render and needs nothing here.
            $this->record = HelpDesk::tickets()->findByUuid($ticket->uuid);
        }

        $this->resetCommentForm();

        Notification::make()
            ->title(__('filament-help-desk::filament-help-desk.notifications.comment_added'))
            ->success()
            ->send();

        $this->dispatch('$refresh');
    }

    /**
     * Which files may be added. The field itself only names their content types,
     * and only after one was refused.
     */
    protected function filesHelperText(bool $isInternal): string
    {
        $extensions = array_map(strtoupper(...), config('help-desk.ticket.allowed_extensions', []));

        return implode('. ', array_filter([
            implode(', ', $extensions),
            $isInternal ? null : $this->mailedFilesNotice(),
        ]));
    }

    /**
     * A private note always takes files; it goes to nobody outside the team.
     * The field is hidden otherwise, and a hidden field is not submitted.
     */
    protected function takesFiles(bool $isInternal): bool
    {
        return $isInternal || $this->getTicket()->repliesTakeFiles();
    }

    /**
     * What to know about the files of a public reply on this ticket, or null
     * when they do not go by mail.
     */
    protected function mailedFilesNotice(): ?string
    {
        if (Driver::isApi() || ! $this->getTicket()->mailsReplies()) {
            return null;
        }

        return __('filament-help-desk::filament-help-desk.comments.files_go_by_mail', [
            'size' => round($this->maxMailedFilesSize() / 1024, 1),
        ]);
    }

    /**
     * Each file has its own limit, but a mail carries them all.
     *
     * @param  array<array-key, mixed>  $files
     *
     * @throws ValidationException
     */
    protected function ensureFilesFitInMail(Ticket $ticket, array $files): void
    {
        if (Driver::isApi() || ! $ticket->mailsReplies()) {
            return;
        }

        $bytes = collect($files)
            ->filter(fn (mixed $file): bool => $file instanceof TemporaryUploadedFile)
            ->sum(fn (TemporaryUploadedFile $file): int => (int) $file->getSize());

        if ($bytes > $this->maxMailedFilesSize() * 1024) {
            throw ValidationException::withMessages([
                $this->commentForm->getStatePath().'.attachments' => __('filament-help-desk::filament-help-desk.comments.files_too_large_for_mail'),
            ]);
        }
    }

    protected function maxMailedFilesSize(): int
    {
        return (int) config('help-desk.notifications.guest.max_reply_attachments_size', 15360);
    }

    protected function resetCommentForm(): void
    {
        $this->commentForm->fill();
    }

    protected function onUnauthorizedReply(Ticket $ticket): void
    {
        $fresh = Driver::isApi() ? null : $ticket->fresh();
        $owner = $fresh?->resolvedAssignedTo();
        $name = $owner?->getAttribute('name');

        if (filled($name)) {
            $ownerLabel = (string) $name;
        } elseif ($fresh?->assigned_to_id !== null) {
            $ownerLabel = '#'.$fresh->assigned_to_id;
        } else {
            $ownerLabel = null;
        }

        $message = $ownerLabel !== null
            ? __('filament-help-desk::filament-help-desk.notifications.only_owner_replies', ['owner' => $ownerLabel])
            : __('filament-help-desk::filament-help-desk.notifications.only_owner_replies_unassigned');

        Notification::make()
            ->title($message)
            ->danger()
            ->send();

        if ($fresh !== null && $this->record instanceof Ticket) {
            $this->record->refresh();
        }

        $this->dispatch('$refresh');
    }

    /**
     * Get all comments for the ticket timeline, ordered by most recent first.
     *
     * @return Collection<int, TicketComment>
     */
    public function getCommentsForTimeline(): Collection
    {
        if (Driver::isApi()) {
            // The show response already carried them, along with the
            // attachments hung off each one. Re-reading the relation would
            // query a table the satellite does not have.
            return $this->getTicket()->getRelation('comments')
                ->sortByDesc('created_at')
                ->values();
        }

        return $this->getTicket()
            ->comments()
            // The author is left out on purpose: eager loading a morphTo
            // instantiates every stored type, which is fatal for a class
            // another application owns. TicketComment::$author_name loads
            // it only when it resolves here.
            ->with('attachments')
            ->latest()
            ->get();
    }
}
