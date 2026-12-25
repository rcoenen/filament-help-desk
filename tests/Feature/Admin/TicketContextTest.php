<?php

use Illuminate\Support\HtmlString;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource\Pages\ViewTicket;
use JeffersonGoncalves\FilamentHelpDesk\Services\TicketContext;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\DepartmentFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\TicketFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\UserFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Fakes\FakeTicketContextComponent;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Models\User;
use JeffersonGoncalves\HelpDesk\Models\Ticket;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->admin = UserFactory::new()->create();

    filament()->setCurrentPanel(filament()->getPanel('admin'));

    $this->actingAs($this->admin);
});

it('renders no context sidebar when nothing is registered or callbacks return null', function () {
    $department = DepartmentFactory::new()->create(['slug' => 'support']);
    $requester = UserFactory::new()->create();

    $ticket = TicketFactory::new()->create([
        'department_id' => $department->id,
        'user_type' => User::class,
        'user_id' => $requester->id,
    ]);

    livewire(ViewTicket::class, ['record' => $ticket->uuid])
        ->assertSuccessful()
        ->assertDontSeeHtml('fi-hd-view-ticket-sidebar');

    TicketContext::register(fn (Ticket $ticket) => null);

    livewire(ViewTicket::class, ['record' => $ticket->uuid])
        ->assertSuccessful()
        ->assertDontSeeHtml('fi-hd-view-ticket-sidebar');
});

it('shows only global and matching department context content', function () {
    $billing = DepartmentFactory::new()->create(['slug' => 'billing']);
    $technical = DepartmentFactory::new()->create(['slug' => 'technical']);
    $requester = UserFactory::new()->create();

    $ticket = TicketFactory::new()->create([
        'department_id' => $billing->id,
        'user_type' => User::class,
        'user_id' => $requester->id,
    ]);

    TicketContext::register(fn (Ticket $t) => 'Global: '.$t->reference_number);
    TicketContext::register(fn () => 'Billing only context', 'billing');
    TicketContext::register(fn () => 'Technical only context', 'technical');

    livewire(ViewTicket::class, ['record' => $ticket->uuid])
        ->assertSuccessful()
        ->assertSeeHtml('fi-hd-view-ticket-sidebar')
        ->assertSee('Global: '.$ticket->reference_number)
        ->assertSee('Billing only context')
        ->assertDontSee('Technical only context');
});

it('escapes plain strings returned by callbacks and renders htmlables unescaped', function () {
    $department = DepartmentFactory::new()->create(['slug' => 'support']);
    $requester = UserFactory::new()->create();

    $ticket = TicketFactory::new()->create([
        'department_id' => $department->id,
        'user_type' => User::class,
        'user_id' => $requester->id,
    ]);

    TicketContext::register(fn () => '<script>alert("xss")</script>');
    TicketContext::register(fn () => new HtmlString('<strong>Trusted HTML</strong>'));

    livewire(ViewTicket::class, ['record' => $ticket->uuid])
        ->assertSuccessful()
        ->assertDontSeeHtml('<script>alert("xss")</script>')
        ->assertSee('<script>alert("xss")</script>')
        ->assertSeeHtml('<strong>Trusted HTML</strong>');
});

it('renders a registered livewire component with the ticket', function () {
    $department = DepartmentFactory::new()->create(['slug' => 'support']);
    $requester = UserFactory::new()->create();

    $ticket = TicketFactory::new()->create([
        'department_id' => $department->id,
        'user_type' => User::class,
        'user_id' => $requester->id,
    ]);

    TicketContext::register(FakeTicketContextComponent::class, 'support');

    livewire(ViewTicket::class, ['record' => $ticket->uuid])
        ->assertSuccessful()
        ->assertSeeHtml('fi-hd-view-ticket-sidebar')
        ->assertSee('Context for '.$ticket->reference_number);
});
