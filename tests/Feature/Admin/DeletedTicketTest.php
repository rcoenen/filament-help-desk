<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Storage;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource\Pages\EditTicket;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource\Pages\ListTickets;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource\Pages\ViewTicket;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\DepartmentFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\TicketFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\UserFactory;
use JeffersonGoncalves\HelpDesk\Models\Ticket;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake('local');

    $this->admin = UserFactory::new()->create();

    filament()->setCurrentPanel(filament()->getPanel('admin'));

    $this->actingAs($this->admin);

    $this->ticket = TicketFactory::new()->create([
        'department_id' => DepartmentFactory::new()->create()->id,
        'user_type' => $this->admin->getMorphClass(),
        'user_id' => $this->admin->id,
    ]);
});

it('offers neither restore nor erase on a ticket that is not deleted', function () {
    livewire(ListTickets::class)
        ->assertActionHidden(TestAction::make('restore')->table($this->ticket))
        ->assertActionHidden(TestAction::make('forceDelete')->table($this->ticket));

    livewire(ViewTicket::class, ['record' => $this->ticket->uuid])
        ->assertActionHidden('restore')
        ->assertActionHidden('forceDelete');
});

it('restores a deleted ticket from the list', function () {
    $this->ticket->delete();

    livewire(ListTickets::class)
        ->filterTable('trashed', false)
        ->callAction(TestAction::make('restore')->table($this->ticket));

    expect(Ticket::find($this->ticket->id))->not->toBeNull();
});

it('erases a deleted ticket together with its stored files', function (Closure $erase) {
    $file = 'help-desk/attachments/'.$this->ticket->uuid.'/report.pdf';
    Storage::disk('local')->put($file, 'contents');

    $this->ticket->delete();

    $erase($this->ticket);

    expect(Ticket::withTrashed()->find($this->ticket->id))->toBeNull();
    Storage::disk('local')->assertMissing($file);
})->with([
    'from the list' => [fn (Ticket $ticket) => livewire(ListTickets::class)
        ->filterTable('trashed', false)
        ->callAction(TestAction::make('forceDelete')->table($ticket))],
    'from the ticket' => [fn (Ticket $ticket) => livewire(ViewTicket::class, ['record' => $ticket->uuid])
        ->callAction('forceDelete')],
]);

it('opens a deleted ticket to look at, not to work on', function () {
    $this->ticket->delete();

    livewire(ViewTicket::class, ['record' => $this->ticket->uuid])
        ->assertSuccessful()
        ->assertActionHidden('assign')
        ->assertActionHidden('reopen')
        ->assertDontSeeHtml('wire:submit="submitComment"')
        ->set('commentData.body', 'Sent past the hidden form')
        ->call('submitComment')
        ->assertNotFound();

    expect($this->ticket->comments()->count())->toBe(0);

    $this->get(EditTicket::getUrl(['record' => $this->ticket->uuid]))->assertNotFound();
});
