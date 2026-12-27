<?php

use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\DepartmentResource\Pages\EditDepartment;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource\Pages\ListTickets as AdminListTickets;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource\Pages\ViewTicket as AdminViewTicket;
use JeffersonGoncalves\FilamentHelpDesk\Operator\Resources\TicketResource\Pages\EditTicket as OperatorEditTicket;
use JeffersonGoncalves\FilamentHelpDesk\Operator\Resources\TicketResource\Pages\ListTickets as OperatorListTickets;
use JeffersonGoncalves\FilamentHelpDesk\Operator\Resources\TicketResource\Pages\ViewTicket as OperatorViewTicket;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\DepartmentFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\TicketFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\UserFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Models\User;
use JeffersonGoncalves\HelpDesk\Enums\HistoryAction;
use JeffersonGoncalves\HelpDesk\Models\Ticket;
use JeffersonGoncalves\HelpDesk\Models\TicketComment;
use JeffersonGoncalves\HelpDesk\Models\TicketHistory;
use JeffersonGoncalves\HelpDesk\Services\TicketService;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->admin = UserFactory::new()->create(['name' => 'Current Operator']);
    $this->owner = UserFactory::new()->create(['name' => 'First Owner']);
    $this->requester = UserFactory::new()->create(['name' => 'Requester']);

    filament()->setCurrentPanel(filament()->getPanel('admin'));
    $this->actingAs($this->admin);
});

it('refuses a forged public reply from a non-owner in an only_owner_replies department on admin view, but allows an internal note', function () {
    $department = DepartmentFactory::new()->create(['only_owner_replies' => true]);

    $ticket = TicketFactory::new()->create([
        'department_id' => $department->id,
        'user_type' => User::class,
        'user_id' => $this->requester->id,
        'assigned_to_type' => User::class,
        'assigned_to_id' => $this->owner->id,
    ]);

    livewire(AdminViewTicket::class, ['record' => $ticket->uuid])
        ->assertSee(__('filament-help-desk::filament-help-desk.comments.only_owner_replies_owned_by', [
            'owner' => 'First Owner',
        ]))
        ->set('commentData.is_internal', 0)
        ->fillForm(['body' => 'Forged public reply'], 'commentForm')
        ->call('submitComment')
        ->assertNotified(__('filament-help-desk::filament-help-desk.notifications.only_owner_replies', [
            'owner' => 'First Owner',
        ]));

    expect(TicketComment::query()->where('ticket_id', $ticket->id)->count())->toBe(0);

    livewire(AdminViewTicket::class, ['record' => $ticket->uuid])
        ->fillForm(['body' => 'Internal handoff note'], 'commentForm')
        ->call('submitComment')
        ->assertNotified(__('filament-help-desk::filament-help-desk.notifications.comment_added'));

    $note = TicketComment::query()->where('ticket_id', $ticket->id)->first();

    expect($note)->not->toBeNull()
        ->and($note->is_internal)->toBeTrue();
});

it('refuses a forged public reply from a non-owner in an only_owner_replies department on operator view, but allows an internal note', function () {
    filament()->setCurrentPanel(filament()->getPanel('operator'));

    $department = DepartmentFactory::new()->create(['only_owner_replies' => true]);

    $ticket = TicketFactory::new()->create([
        'department_id' => $department->id,
        'user_type' => User::class,
        'user_id' => $this->requester->id,
        'assigned_to_type' => User::class,
        'assigned_to_id' => $this->owner->id,
    ]);

    livewire(OperatorViewTicket::class, ['record' => $ticket->uuid])
        ->assertActionHidden('use_canned_response')
        ->set('commentData.is_internal', 0)
        ->fillForm(['body' => 'Forged operator reply'], 'commentForm')
        ->call('submitComment')
        ->assertNotified(__('filament-help-desk::filament-help-desk.notifications.only_owner_replies', [
            'owner' => 'First Owner',
        ]));

    expect(TicketComment::query()->where('ticket_id', $ticket->id)->count())->toBe(0);

    livewire(OperatorViewTicket::class, ['record' => $ticket->uuid])
        ->fillForm(['body' => 'Operator internal note'], 'commentForm')
        ->call('submitComment')
        ->assertNotified(__('filament-help-desk::filament-help-desk.notifications.comment_added'));

    $note = TicketComment::query()->where('ticket_id', $ticket->id)->first();

    expect($note)->not->toBeNull()
        ->and($note->is_internal)->toBeTrue();
});

it('leaves the first owner when taking a ticket someone else just took on admin view', function () {
    $department = DepartmentFactory::new()->create();

    $ticket = TicketFactory::new()->create([
        'department_id' => $department->id,
        'user_type' => User::class,
        'user_id' => $this->requester->id,
        'assigned_to_type' => null,
        'assigned_to_id' => null,
    ]);

    $firstOwner = $this->owner;
    $realService = app(TicketService::class);

    // Simulate another operator winning the race right as take() executes.
    app()->instance(TicketService::class, new class($firstOwner, $realService) extends TicketService
    {
        public function __construct(
            private Model $winner,
            private TicketService $delegate,
        ) {}

        public function take(Ticket $ticket, Model $operator): bool
        {
            $this->delegate->take($ticket->fresh(), $this->winner);

            return $this->delegate->take($ticket, $operator);
        }
    });

    livewire(AdminViewTicket::class, ['record' => $ticket->uuid])
        ->assertActionVisible('take')
        ->callAction('take')
        ->assertNotified(__('filament-help-desk::filament-help-desk.notifications.ticket_already_taken', [
            'owner' => 'First Owner',
        ]));

    expect($ticket->refresh()->assigned_to_id)->toBe($this->owner->id);
});

it('leaves the first owner when claiming a ticket someone else just took on operator list', function () {
    filament()->setCurrentPanel(filament()->getPanel('operator'));

    $department = DepartmentFactory::new()->create();

    $ticket = TicketFactory::new()->create([
        'department_id' => $department->id,
        'user_type' => User::class,
        'user_id' => $this->requester->id,
        'assigned_to_type' => null,
        'assigned_to_id' => null,
    ]);

    $firstOwner = $this->owner;
    $realService = app(TicketService::class);

    app()->instance(TicketService::class, new class($firstOwner, $realService) extends TicketService
    {
        public function __construct(
            private Model $winner,
            private TicketService $delegate,
        ) {}

        public function take(Ticket $ticket, Model $operator): bool
        {
            $this->delegate->take($ticket->fresh(), $this->winner);

            return $this->delegate->take($ticket, $operator);
        }
    });

    livewire(OperatorListTickets::class)
        ->set('activeTab', 'all')
        ->assertTableActionVisible('claim', $ticket)
        ->callTableAction('claim', $ticket)
        ->assertNotified(__('filament-help-desk::filament-help-desk.notifications.ticket_already_taken', [
            'owner' => 'First Owner',
        ]));

    expect($ticket->refresh()->assigned_to_id)->toBe($this->owner->id);
});

it('lets staff take over a ticket owned by someone else and records the handoff', function () {
    $department = DepartmentFactory::new()->create();

    $ticket = TicketFactory::new()->create([
        'department_id' => $department->id,
        'user_type' => User::class,
        'user_id' => $this->requester->id,
        'assigned_to_type' => User::class,
        'assigned_to_id' => $this->owner->id,
    ]);

    livewire(AdminListTickets::class)
        ->assertTableActionHidden('take', $ticket)
        ->assertTableActionVisible('take_over', $ticket)
        ->callTableAction('take_over', $ticket)
        ->assertNotified(__('filament-help-desk::filament-help-desk.notifications.ticket_taken_over'));

    expect($ticket->refresh()->assigned_to_id)->toBe($this->admin->id);

    $history = TicketHistory::query()
        ->where('ticket_id', $ticket->id)
        ->where('action', HistoryAction::Assigned)
        ->latest('id')
        ->first();

    expect($history)->not->toBeNull()
        ->and($history->description)->toContain('First Owner');
});

it('shows exact date and time on admin ticket comments in the app timezone and panel format', function () {
    config()->set('app.timezone', 'Asia/Tokyo');

    Schema::configureUsing(function (Schema $schema): void {
        $schema->defaultDateTimeDisplayFormat('d/m/Y H:i');
    });

    try {
        $department = DepartmentFactory::new()->create();

        $ticket = TicketFactory::new()->create([
            'department_id' => $department->id,
            'user_type' => User::class,
            'user_id' => $this->requester->id,
        ]);

        $timestamp = Carbon::create(2026, 3, 15, 10, 30, 0, 'UTC');

        $comment = TicketComment::query()->create([
            'ticket_id' => $ticket->id,
            'author_type' => User::class,
            'author_id' => $this->admin->id,
            'body' => 'Exact timestamp check',
            'is_internal' => true,
        ]);
        $comment->forceFill([
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ])->save();

        livewire(AdminViewTicket::class, ['record' => $ticket->uuid])
            ->assertSee('15/03/2026 19:30');
    } finally {
        Schema::configureUsing(function (Schema $schema): void {
            $schema->defaultDateTimeDisplayFormat('M j, Y H:i:s');
        });
    }
});

it('saves only_owner_replies from the department form', function () {
    $department = DepartmentFactory::new()->create(['only_owner_replies' => false]);

    livewire(EditDepartment::class, ['record' => $department->getRouteKey()])
        ->fillForm(['only_owner_replies' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($department->refresh()->only_owner_replies)->toBeTrue();
});

it('leaves an owner to a take over where only the owner replies, but still assigns a free ticket', function () {
    $department = DepartmentFactory::new()->create(['only_owner_replies' => true]);
    $other = UserFactory::new()->create();

    $ticket = fn (?User $owner): Ticket => TicketFactory::new()->create([
        'department_id' => $department->id,
        'user_type' => User::class,
        'user_id' => $this->requester->id,
        'assigned_to_type' => $owner ? User::class : null,
        'assigned_to_id' => $owner?->id,
    ]);

    $owned = $ticket($this->owner);
    $free = $ticket(null);

    livewire(AdminListTickets::class)
        ->callTableBulkAction('assign', [$owned, $free], ['assigned_to_id' => $other->id])
        ->assertNotified(__('filament-help-desk::filament-help-desk.notifications.tickets_assigned_partial', [
            'assigned' => 1,
            'skipped' => 1,
        ]));

    expect($owned->refresh()->assigned_to_id)->toBe($this->owner->id)
        ->and($free->refresh()->assigned_to_id)->toBe($other->id);

    livewire(AdminViewTicket::class, ['record' => $owned->uuid])->assertActionHidden('assign');
    livewire(AdminViewTicket::class, ['record' => $ticket(null)->uuid])->assertActionVisible('assign');

    filament()->setCurrentPanel(filament()->getPanel('operator'));

    livewire(OperatorEditTicket::class, ['record' => $owned->uuid])
        ->fillForm(['assigned_to_id' => $other->id])
        ->call('save')
        ->assertHasFormErrors(['assigned_to_id']);

    expect($owned->refresh()->assigned_to_id)->toBe($this->owner->id);
});

it('keeps a typed note a note when its writer takes the ticket', function (string $panel, string $page, string $take) {
    filament()->setCurrentPanel(filament()->getPanel($panel));

    $ticket = TicketFactory::new()->create([
        'department_id' => DepartmentFactory::new()->create(['only_owner_replies' => true])->id,
        'user_type' => User::class,
        'user_id' => $this->requester->id,
    ]);

    livewire($page, ['record' => $ticket->uuid])
        ->fillForm(['body' => 'Not for the requester'], 'commentForm')
        ->callAction($take)
        ->call('submitComment');

    expect(TicketComment::query()->where('ticket_id', $ticket->id)->sole()->is_internal)->toBeTrue();

    $ticket->refresh()->update(['assigned_to_type' => null, 'assigned_to_id' => null]);

    $open = livewire($page, ['record' => $ticket->uuid])
        ->callAction($take)
        ->assertSet('commentData.is_internal', 0);

    // Someone else takes it while the page is open, and the first one takes it back.
    $colleague = User::create(['name' => 'Colleague', 'email' => 'colleague@example.com', 'password' => bcrypt('password')]);
    app(TicketService::class)->takeOver($ticket->refresh(), $colleague);

    $open->fillForm(['body' => 'Between us'], 'commentForm')
        ->callAction('take_over')
        ->call('submitComment');

    expect(TicketComment::query()->where('ticket_id', $ticket->id)->where('body', 'like', '%Between us%')->sole()->is_internal)->toBeTrue();
})->with([
    'admin' => ['admin', AdminViewTicket::class, 'take'],
    'operator' => ['operator', OperatorViewTicket::class, 'assign_to_me'],
]);
