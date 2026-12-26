<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource\Pages\ViewTicket as AdminViewTicket;
use JeffersonGoncalves\FilamentHelpDesk\Operator\Resources\TicketResource\Pages\ViewTicket as OperatorViewTicket;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\DepartmentFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\TicketFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\UserFactory;
use JeffersonGoncalves\HelpDesk\Events\AttachmentAdded;
use JeffersonGoncalves\HelpDesk\Models\TicketAttachment;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

use function Pest\Livewire\livewire;

it('leaves no file behind when a reply is refused or storing an upload fails', function (string $panel, string $page) {
    Storage::fake('local');
    filament()->setCurrentPanel(filament()->getPanel($panel));

    $owner = UserFactory::new()->create();
    $ticket = TicketFactory::new()->create([
        'department_id' => DepartmentFactory::new()->create(['only_owner_replies' => true])->id,
        'user_type' => $owner->getMorphClass(),
        'user_id' => UserFactory::new()->create()->id,
        'assigned_to_type' => $owner->getMorphClass(),
        'assigned_to_id' => $owner->id,
    ]);

    $submit = fn () => livewire($page, ['record' => $ticket->uuid])
        ->set('commentData.is_internal', 0)
        ->fillForm([
            'body' => 'With two files',
            'attachments' => [
                UploadedFile::fake()->create('one.pdf', 8),
                UploadedFile::fake()->create('two.pdf', 8),
            ],
        ], 'commentForm')
        ->call('submitComment');

    livewire($page, ['record' => $ticket->uuid])
        ->call('_uploadErrored', 'commentData.attachments.1', null, true)
        ->assertHasNoErrors()
        ->assertDispatched('upload:errored');

    $stored = fn (): array => Storage::disk('local')->allFiles('help-desk/attachments');

    $this->actingAs(UserFactory::new()->create());
    $submit();
    expect($ticket->comments()->count())->toBe(0)
        ->and($stored())->toBe([]);

    $this->actingAs($owner);
    $submit();
    expect(TicketAttachment::query()->count())->toBe(2)
        ->and(TicketAttachment::query()->pluck('file_name')->all())->toBe(['one.pdf', 'two.pdf'])
        ->and($stored())->toHaveCount(2);

    Event::listen(AttachmentAdded::class, fn () => throw new RuntimeException('Disk trouble'));
    $staged = fn (): int => count(FileUploadConfiguration::storage()->allFiles());
    $before = $staged();
    expect($submit)->toThrow(RuntimeException::class, 'Disk trouble')
        // Still there to send again.
        ->and($staged())->toBeGreaterThan($before)
        ->and($stored())->toHaveCount(2)
        ->and($ticket->comments()->count())->toBe(1);
})->with([
    'admin' => ['admin', AdminViewTicket::class],
    'operator' => ['operator', OperatorViewTicket::class],
]);

it('refuses files that do not fit in one mail together, for a reply that goes by mail', function (string $panel, string $page) {
    Storage::fake('local');
    filament()->setCurrentPanel(filament()->getPanel($panel));
    config(['help-desk.notifications.guest.max_reply_attachments_size' => 15]);
    $this->actingAs(UserFactory::new()->create());

    $ticket = TicketFactory::new()->create([
        'department_id' => DepartmentFactory::new()->create(['reply_text_in_mail' => true])->id,
        'user_type' => null,
        'user_id' => null,
        'requester_email' => 'jane@example.com',
    ]);

    $submit = fn (int $internal) => livewire($page, ['record' => $ticket->uuid])
        ->set('commentData.is_internal', $internal)
        ->fillForm([
            'body' => 'With two files',
            'attachments' => [
                UploadedFile::fake()->create('one.pdf', 8),
                UploadedFile::fake()->create('two.pdf', 8),
            ],
        ], 'commentForm')
        ->call('submitComment');

    $submit(0)->assertHasErrors('commentData.attachments');
    expect($ticket->comments()->count())->toBe(0);

    $submit(1)->assertHasNoErrors();
    expect(TicketAttachment::query()->count())->toBe(2);

    config(['help-desk.notifications.guest.max_reply_attachments_size' => 16]);
    $submit(0)->assertHasNoErrors();
    expect($ticket->comments()->count())->toBe(2);
})->with([
    'admin' => ['admin', AdminViewTicket::class],
    'operator' => ['operator', OperatorViewTicket::class],
]);
