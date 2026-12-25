<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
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
 * attachment folder, where nothing refers to it. A field that does store its
 * files can still pass their disk-relative paths.
 */
trait StoresTicketAttachments
{
    /**
     * @param  array<array-key, string|TemporaryUploadedFile>  $files
     */
    protected function storeTicketAttachments(Ticket $ticket, array $files, Model $uploadedBy, ?TicketComment $comment = null): void
    {
        $storage = Storage::disk(config('help-desk.ticket.attachment_disk', 'local'));

        try {
            foreach ($files as $file) {
                if ($file instanceof TemporaryUploadedFile) {
                    $extension = $file->getClientOriginalExtension();

                    $this->storeTicketAttachment(
                        $ticket,
                        $file->get(),
                        Str::ulid().($extension === '' ? '' : '.'.$extension),
                        $file->getMimeType(),
                        $uploadedBy,
                        $comment,
                    );

                    continue;
                }

                $contents = $storage->get($file);

                if ($contents === null) {
                    continue;
                }

                $this->storeTicketAttachment($ticket, $contents, basename($file), $storage->mimeType($file), $uploadedBy, $comment);
            }
        } finally {
            // Every file here is a staging copy. When one fails, the ones after
            // it have to go too: nothing would ever pick them up.
            foreach ($files as $file) {
                $file instanceof TemporaryUploadedFile ? $file->delete() : $storage->delete($file);
            }
        }
    }

    private function storeTicketAttachment(Ticket $ticket, string $contents, string $fileName, string|false|null $mimeType, Model $uploadedBy, ?TicketComment $comment): void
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
        // every attachment away as a .tmp.
        $temporaryPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.Str::random(8).'-'.$fileName;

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
