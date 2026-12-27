<?php

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\HeldEmailResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\HeldEmailResource\Pages\ListHeldEmails;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\UserFactory;
use JeffersonGoncalves\HelpDesk\Events\InboundEmailReceived;
use JeffersonGoncalves\HelpDesk\Models\InboundEmail;
use JeffersonGoncalves\HelpDesk\Models\Ticket;

use function Pest\Livewire\livewire;

it('lists held emails and releases one, only for who may see the tickets', function () {
    filament()->setCurrentPanel(filament()->getPanel('admin'));
    $this->actingAs(UserFactory::new()->create());

    $email = fn (string $status): InboundEmail => InboundEmail::query()->create([
        'message_id' => "<{$status}@example.com>",
        'from_address' => 'sender@example.com',
        'to_addresses' => ['support@example.com'],
        'subject' => 'One too many',
        'status' => $status,
    ]);

    $held = $email('held');
    $processed = $email('processed');
    $failed = $email('failed');
    $failed->update(['gave_up_at' => now(), 'attempts' => 24]);

    expect(HeldEmailResource::getNavigationBadge())->toBe('2');

    Event::fake([InboundEmailReceived::class]);

    livewire(ListHeldEmails::class)
        ->assertCanSeeTableRecords([$held, $failed])
        ->assertCanNotSeeTableRecords([$processed])
        ->assertSee('support@example.com')
        ->assertActionHidden(TestAction::make('release')->table($failed))
        ->callAction(TestAction::make('retry')->table($failed))
        ->callAction(TestAction::make('release')->table($held));

    expect($failed->refresh())->status->toBe('pending')->gave_up_at->toBeNull()
        ->and($held->refresh()->released_at)->not->toBeNull()
        ->and(HeldEmailResource::getNavigationBadge())->toBeNull();
    Event::assertDispatchedTimes(InboundEmailReceived::class, 1);

    $policy = new class
    {
        public static bool $viewAny = true;

        public function viewAny(): bool
        {
            return self::$viewAny;
        }

        public function create(): bool
        {
            return false;
        }
    };
    Gate::policy(Ticket::class, $policy::class);

    $other = $email('held');

    livewire(ListHeldEmails::class)
        ->assertCanSeeTableRecords([$other])
        ->assertActionHidden(TestAction::make('release')->table($other));

    $policy::$viewAny = false;

    $this->get(HeldEmailResource::getUrl())->assertForbidden();
});
