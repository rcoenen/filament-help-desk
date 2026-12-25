<?php

use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource as AdminTicketResource;
use JeffersonGoncalves\FilamentHelpDesk\Operator\Resources\TicketResource as OperatorTicketResource;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\TicketFactory;
use JeffersonGoncalves\FilamentHelpDesk\Tests\Factories\UserFactory;
use JeffersonGoncalves\FilamentHelpDesk\User\Resources\TicketResource as UserTicketResource;

it('links requesters to the user panel and operators to the operator panel', function () {
    $requester = UserFactory::new()->create();
    $operator = UserFactory::new()->create();
    $ticket = TicketFactory::new()->withUser($requester)->create();

    expect($ticket->notificationUrl($requester))
        ->toBe(UserTicketResource::getUrl('view', ['record' => $ticket], panel: 'user'))
        ->toContain($ticket->uuid)
        ->and($ticket->notificationUrl($operator))
        ->toBe(OperatorTicketResource::getUrl('view', ['record' => $ticket], panel: 'operator'));
});

it('skips disabled ticket resources when resolving notification urls', function (mixed $disabled) {
    $requester = UserFactory::new()->create();
    $operator = UserFactory::new()->create();
    $ticket = TicketFactory::new()->withUser($requester)->create();

    config()->set('filament-help-desk.operator.resource', $disabled);
    config()->set('filament-help-desk.user.resource', $disabled);

    expect($ticket->notificationUrl($operator))
        ->toBe(AdminTicketResource::getUrl('view', ['record' => $ticket], panel: 'admin'))
        ->and($ticket->notificationUrl($requester))
        ->toBe(url('/'));
})->with([
    'null' => [null],
    'false' => [false],
]);
