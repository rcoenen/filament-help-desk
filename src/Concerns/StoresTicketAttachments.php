<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use JeffersonGoncalves\HelpDesk\Facades\HelpDesk;
use JeffersonGoncalves\HelpDesk\Models\Ticket;
use JeffersonGoncalves\HelpDesk\Models\TicketComment;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;

/**
 * Hands the files of a Filament upload to the attachment repository, which is
 * what knows whether they go to a disk here or to the central application.
 *
 * The upload fields use storeFiles(false): a file stays a temporary upload, which
 * Livewire cleans up by itself, until the ticket or the reply it belongs to
 * exists. Stored any earlier, a refused reply would leave it behind in the
 * attachment folder, where nothing refers to it. Anything else in the state, such
 * as a path, was put there by the browser and is left alone.
 */
trait StoresTicketAttachments
{
    /**
     * An upload that fails is shown in its own row, with a button to try again.
     * Livewire also puts an error on the field, which says the same a second
     * time and stays when the file is taken away.
     *
     * @param  string  $name
     * @param  string|null  $errorsInJson
     * @param  bool  $isMultiple
     */
    public function _uploadErrored($name, $errorsInJson, $isMultiple): void
    {
        $this->dispatch('upload:errored', name: $name)->self();
    }

    /**
     * @param  array<array-key, mixed>  $files
     */
    protected function storeTicketAttachments(Ticket $ticket, array $files, Model $uploadedBy, ?TicketComment $comment = null): void
    {
        $files = array_filter($files, fn (mixed $file): bool => $file instanceof TemporaryUploadedFile);

        foreach ($files as $file) {
            $this->storeTicketAttachment(
                $ticket,
                $file->get(),
                $file->getClientOriginalName(),
                $file->getClientOriginalExtension(),
                $file->getMimeType(),
                $uploadedBy,
                $comment,
            );
        }

        // Only now: when one fails they all stay in the form, to send again.
        // What is never sent, Livewire cleans up.
        foreach ($files as $file) {
            $file->delete();
        }
    }

    private function storeTicketAttachment(Ticket $ticket, string $contents, string $fileName, string $extension, string $mimeType, Model $uploadedBy, ?TicketComment $comment): void
    {
        // storeFromPath() reads a real filesystem path — it has to, since
        // the API driver base64-encodes the bytes into the signed body and
        // the database driver writes them to its own disk. The upload sits
        // on a Laravel disk instead, which may not be local at all, so the
        // bytes are staged through a temporary file rather than assuming
        // Storage::path() means anything.
        //
        // The staged name keeps the extension because the database driver
        // derives the stored path from it; a tempnam() handle would file
        // every attachment away as a .tmp. The rest of the name is generated:
        // the original one comes from the browser and has no place in a path.
        $extension = preg_replace('/[^A-Za-z0-9]/', '', $extension);
        $temporaryPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.Str::ulid().($extension === '' ? '' : '.'.$extension);

        try {
            // A full temporary filesystem writes what fits and reports it
            // rather than failing, so a short write has to be caught here.
            // Storing the truncated file would hand the requester a
            // corrupted attachment and nothing would ever say so.
            if (file_put_contents($temporaryPath, $contents) !== strlen($contents)) {
                throw new RuntimeException(
                    "The attachment [{$fileName}] could not be staged in full for upload."
                );
            }

            HelpDesk::attachments()->storeFromPath(
                ticket: $ticket,
                filePath: $temporaryPath,
                fileName: $fileName,
                mimeType: $mimeType ?: 'application/octet-stream',
                fileSize: strlen($contents),
                uploadedBy: $uploadedBy,
                comment: $comment,
            );
        } finally {
            @unlink($temporaryPath);
        }
    }
}
