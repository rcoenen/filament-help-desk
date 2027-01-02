<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource\Pages\ViewTicket as AdminViewTicket;
use JeffersonGoncalves\FilamentHelpDesk\Operator\Resources\TicketResource\Pages\ViewTicket as OperatorViewTicket;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\DepartmentFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\TicketFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\UserFactory;
use JeffersonGoncalves\HelpDesk\Events\AttachmentAdded;
use JeffersonGoncalves\HelpDesk\Events\CommentAdded;
use JeffersonGoncalves\HelpDesk\Listeners\SendCommentAddedNotification;
use JeffersonGoncalves\HelpDesk\Models\TicketAttachment;
use JeffersonGoncalves\HelpDesk\Notifications\NewCommentNotification;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

use function Pest\Livewire\livewire;

it('leaves no reply, file or mail behind when a reply is refused or its second file fails', function (string $panel, string $page) {
    Storage::fake('local');
    Notification::fake();
    Event::listen(CommentAdded::class, SendCommentAddedNotification::class);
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
    Notification::assertNothingSent();

    $this->actingAs($owner);
    $submit();
    expect(TicketAttachment::query()->count())->toBe(2)
        ->and(TicketAttachment::query()->pluck('file_name')->all())->toBe(['one.pdf', 'two.pdf'])
        ->and($stored())->toHaveCount(2);
    Notification::assertSentTimes(NewCommentNotification::class, 1);

    // The second file, because the first is then already saved.
    Event::listen(AttachmentAdded::class, fn (AttachmentAdded $event) => $event->attachment->file_name === 'two.pdf'
        ? throw new RuntimeException('Disk trouble')
        : null);
    $staged = fn (): int => count(FileUploadConfiguration::storage()->allFiles());
    $before = $staged();
    expect($submit)->toThrow(RuntimeException::class, 'Disk trouble')
        // Still there to send again.
        ->and($staged())->toBeGreaterThan($before)
        ->and($stored())->toHaveCount(2)
        ->and($ticket->comments()->count())->toBe(1);
    Notification::assertSentTimes(NewCommentNotification::class, 1);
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

it('takes no files with a mailed reply of a department that keeps them out, but does with a note', function (string $panel, string $page) {
    Storage::fake('local');
    filament()->setCurrentPanel(filament()->getPanel($panel));
    $this->actingAs(UserFactory::new()->create());

    $department = DepartmentFactory::new()->create(['reply_text_in_mail' => true]);
    config(['help-desk.notifications.guest.departments_without_reply_files' => [$department->slug]]);
    $ticket = TicketFactory::new()->create([
        'department_id' => $department->id,
        'user_type' => null,
        'user_id' => null,
        'requester_name' => 'Jane',
        'requester_email' => 'jane@example.com',
    ]);

    $send = fn (int $internal) => livewire($page, ['record' => $ticket->uuid])
        ->set('commentData.is_internal', 1)
        ->fillForm(['body' => 'With a file', 'attachments' => [UploadedFile::fake()->create('one.pdf', 8)]], 'commentForm')
        ->set('commentData.is_internal', $internal)
        ->{$internal ? 'assertDontSee' : 'assertSee'}('Files cannot be sent with a reply here.')
        ->call('submitComment')
        ->assertHasNoErrors();

    $send(0);
    expect($ticket->comments()->count())->toBe(1)
        ->and(TicketAttachment::query()->count())->toBe(0);

    $send(1);
    expect(TicketAttachment::query()->count())->toBe(1);
})->with([
    'admin' => ['admin', AdminViewTicket::class],
    'operator' => ['operator', OperatorViewTicket::class],
]);

it('refuses the path of a file that was never uploaded here', function (string $panel, string $page) {
    Storage::fake('local');
    Storage::disk('local')->put('someone-else/passport.pdf', 'private');
    filament()->setCurrentPanel(filament()->getPanel($panel));
    $this->actingAs(UserFactory::new()->create());
    $ticket = TicketFactory::new()->create();

    livewire($page, ['record' => $ticket->uuid])
        ->fillForm(['body' => 'With a path'], 'commentForm')
        ->set('commentData.attachments', ['one' => 'someone-else/passport.pdf'])
        ->call('submitComment')
        ->assertHasErrors();

    expect($ticket->comments()->count())->toBe(0);
})->with([
    'admin' => ['admin', AdminViewTicket::class],
    'operator' => ['operator', OperatorViewTicket::class],
]);
