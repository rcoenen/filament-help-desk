<?php

use Filament\Navigation\NavigationItem;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\TicketFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\UserFactory;
use JeffersonGoncalves\HelpDesk\Enums\TicketStatus;
use JeffersonGoncalves\HelpDesk\Models\Department;

it('lists the active departments below the tickets, each with its own list and open tickets', function () {
    $this->actingAs(UserFactory::new()->create());
    filament()->setCurrentPanel(filament()->getPanel('admin'));

    $sales = Department::factory()->create(['name' => 'Sales', 'sort_order' => 1]);
    $billing = Department::factory()->create(['name' => 'Billing', 'sort_order' => 2]);
    Department::factory()->create(['name' => 'Old', 'is_active' => false]);
    $kept = TicketFactory::new()->create(['department_id' => $sales->id, 'status' => TicketStatus::Open, 'title' => 'About a sale']);
    TicketFactory::new()->create(['department_id' => $sales->id, 'status' => TicketStatus::Closed]);
    $other = TicketFactory::new()->create(['department_id' => $billing->id, 'status' => TicketStatus::Closed, 'title' => 'About a bill']);

    expect(TicketResource::getNavigationItems())->toHaveCount(1);

    config()->set('filament-help-desk.admin.navigation_departments', true);
    $items = collect(TicketResource::getNavigationItems());

    expect($items->map(fn (NavigationItem $item): string => $item->getLabel())->slice(1)->values()->all())->toBe(['Sales', 'Billing'])
        ->and($items[1]->getBadge())->toBe('1')
        ->and($items[2]->getBadge())->toBeNull();

    $this->get($items[1]->getUrl())->assertOk()->assertSee($kept->title)->assertDontSee($other->title);
});
