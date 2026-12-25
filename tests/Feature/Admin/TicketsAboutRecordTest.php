<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource as AdminTicketResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Widgets\TicketsAboutRecord;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\DepartmentFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\TicketFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\UserFactory;
use JeffersonGoncalves\HelpDesk\Models\Ticket;

use function Pest\Livewire\livewire;

beforeEach(function () {
    if (! method_exists(Ticket::class, 'scopeAbout') && ! method_exists(Ticket::class, 'about')) {
        test()->markTestSkipped('Ticket::scopeAbout is provided by a separate core branch.');
    }

    if (! Schema::hasColumn('help_desk_tickets', 'about_type')) {
        Schema::table('help_desk_tickets', function (Blueprint $table): void {
            $table->string('about_type')->nullable();
            $table->string('about_id', 64)->nullable();
            $table->index(['about_type', 'about_id']);
        });
    }

    $this->admin = UserFactory::new()->create();

    filament()->setCurrentPanel(filament()->getPanel('admin'));

    $this->actingAs($this->admin);
});

it('lists only tickets about the given record with a link to the admin ticket page', function () {
    $department = DepartmentFactory::new()->create(['name' => 'Support']);
    $recordA = UserFactory::new()->create();
    $recordB = UserFactory::new()->create();

    $ticketA = TicketFactory::new()->create([
        'department_id' => $department->id,
        'title' => 'Ticket about A',
    ]);
    $ticketA->forceFill([
        'about_type' => $recordA->getMorphClass(),
        'about_id' => (string) $recordA->getKey(),
    ])->save();

    $ticketB = TicketFactory::new()->create([
        'department_id' => $department->id,
        'title' => 'Ticket about B',
    ]);
    $ticketB->forceFill([
        'about_type' => $recordB->getMorphClass(),
        'about_id' => (string) $recordB->getKey(),
    ])->save();

    $expectedUrl = AdminTicketResource::getUrl('view', ['record' => $ticketA], panel: 'admin');

    livewire(TicketsAboutRecord::class, ['record' => $recordA])
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$ticketA])
        ->assertCanNotSeeTableRecords([$ticketB])
        ->assertSee($ticketA->reference_number)
        ->assertSee('Ticket about A')
        ->assertSee('Support')
        ->assertSeeHtml($expectedUrl);
});
