<?php

use Filament\Contracts\Plugin;
use Filament\Pages\Page;
use Filament\Panel;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\CannedResponseResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\CategoryResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\DepartmentResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\EmailChannelResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\HeldEmailResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource as AdminTicketResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Widgets\TicketStatsOverviewWidget;
use JeffersonGoncalves\FilamentHelpDesk\FilamentHelpDeskAdminPlugin;
use JeffersonGoncalves\FilamentHelpDesk\FilamentHelpDeskOperatorPlugin;
use JeffersonGoncalves\FilamentHelpDesk\FilamentHelpDeskUserPlugin;
use JeffersonGoncalves\FilamentHelpDesk\Operator\Pages\TicketsKanbanBoard;
use JeffersonGoncalves\FilamentHelpDesk\Operator\Resources\TicketResource as OperatorTicketResource;
use JeffersonGoncalves\FilamentHelpDesk\Operator\Widgets\TicketsByStatusWidget;
use JeffersonGoncalves\FilamentHelpDesk\User\Resources\TicketResource as UserTicketResource;
use JeffersonGoncalves\FilamentHelpDesk\User\Widgets\UserTicketStatsWidget;

test('user plugin has correct ID', function () {
    $plugin = FilamentHelpDeskUserPlugin::make();

    expect($plugin->getId())->toBe('filament-help-desk-user');
});

test('operator plugin has correct ID', function () {
    $plugin = FilamentHelpDeskOperatorPlugin::make();

    expect($plugin->getId())->toBe('filament-help-desk-operator');
});

test('admin plugin has correct ID', function () {
    $plugin = FilamentHelpDeskAdminPlugin::make();

    expect($plugin->getId())->toBe('filament-help-desk-admin');
});

test('user plugin implements Plugin interface', function () {
    $plugin = FilamentHelpDeskUserPlugin::make();

    expect($plugin)->toBeInstanceOf(Plugin::class);
});

test('operator plugin implements Plugin interface', function () {
    $plugin = FilamentHelpDeskOperatorPlugin::make();

    expect($plugin)->toBeInstanceOf(Plugin::class);
});

test('admin plugin implements Plugin interface', function () {
    $plugin = FilamentHelpDeskAdminPlugin::make();

    expect($plugin)->toBeInstanceOf(Plugin::class);
});

test('user plugin make() returns an instance', function () {
    $plugin = FilamentHelpDeskUserPlugin::make();

    expect($plugin)->toBeInstanceOf(FilamentHelpDeskUserPlugin::class);
});

test('operator plugin make() returns an instance', function () {
    $plugin = FilamentHelpDeskOperatorPlugin::make();

    expect($plugin)->toBeInstanceOf(FilamentHelpDeskOperatorPlugin::class);
});

test('admin plugin make() returns an instance', function () {
    $plugin = FilamentHelpDeskAdminPlugin::make();

    expect($plugin)->toBeInstanceOf(FilamentHelpDeskAdminPlugin::class);
});

it('omits resources, pages and widgets disabled with null or false', function (mixed $disabled) {
    config()->set('filament-help-desk.user.resource', $disabled);
    config()->set('filament-help-desk.user.widgets', [$disabled, UserTicketStatsWidget::class]);

    $userPanel = Panel::make()->id('user-disabled');
    FilamentHelpDeskUserPlugin::make()->register($userPanel);

    expect($userPanel->getResources())->toBe([])
        ->and($userPanel->getWidgets())->toBe([UserTicketStatsWidget::class])
        ->and(UserTicketResource::shouldRegisterNavigation())->toBeFalse();

    config()->set('filament-help-desk.user.widgets', $disabled);
    $userNoWidgets = Panel::make()->id('user-no-widgets');
    FilamentHelpDeskUserPlugin::make()->register($userNoWidgets);
    expect($userNoWidgets->getWidgets())->toBe([]);

    config()->set('filament-help-desk.operator.resource', $disabled);
    config()->set('filament-help-desk.operator.widgets', ['status' => $disabled, 'keep' => TicketsByStatusWidget::class]);
    config()->set('filament-help-desk.operator.pages.kanban', $disabled);

    $operatorPanel = Panel::make()->id('operator-disabled');
    FilamentHelpDeskOperatorPlugin::make()->kanban()->register($operatorPanel);

    expect($operatorPanel->getResources())->toBe([])
        ->and($operatorPanel->getWidgets())->toBe([TicketsByStatusWidget::class])
        ->and($operatorPanel->getPages())->toBe([])
        ->and(OperatorTicketResource::shouldRegisterNavigation())->toBeFalse();

    config()->set('filament-help-desk.operator.pages', $disabled);
    $operatorNoPages = Panel::make()->id('operator-no-pages');
    FilamentHelpDeskOperatorPlugin::make()->kanban()->register($operatorNoPages);
    expect($operatorNoPages->getPages())->toBe([]);

    config()->set('filament-help-desk.admin.resources.email_channel', $disabled);
    config()->set('filament-help-desk.admin.widgets', [$disabled, TicketStatsOverviewWidget::class]);

    $adminPanel = Panel::make()->id('admin-disabled');
    FilamentHelpDeskAdminPlugin::make()->register($adminPanel);

    expect($adminPanel->getResources())->toBe([
        AdminTicketResource::class,
        DepartmentResource::class,
        CategoryResource::class,
        CannedResponseResource::class,
        HeldEmailResource::class,
    ])
        ->and($adminPanel->getWidgets())->toBe([TicketStatsOverviewWidget::class])
        ->and(EmailChannelResource::shouldRegisterNavigation())->toBeFalse();

    config()->set('filament-help-desk.admin.resources', $disabled);
    config()->set('filament-help-desk.admin.widgets', $disabled);

    $adminNone = Panel::make()->id('admin-none');
    FilamentHelpDeskAdminPlugin::make()->register($adminNone);

    expect($adminNone->getResources())->toBe([])
        ->and($adminNone->getWidgets())->toBe([])
        ->and(AdminTicketResource::shouldRegisterNavigation())->toBeFalse();
})->with([
    'null' => [null],
    'false' => [false],
]);

it('keeps defaults when configuration keys are absent', function () {
    $user = config('filament-help-desk.user');
    unset($user['resource'], $user['widgets']);
    config()->set('filament-help-desk.user', $user);

    $userPanel = Panel::make()->id('user-absent');
    FilamentHelpDeskUserPlugin::make()->register($userPanel);

    expect($userPanel->getResources())->toBe([UserTicketResource::class])
        ->and($userPanel->getWidgets())->toBe([])
        ->and(UserTicketResource::shouldRegisterNavigation())->toBeTrue();

    $operator = config('filament-help-desk.operator');
    unset($operator['resource'], $operator['widgets'], $operator['pages']);
    config()->set('filament-help-desk.operator', $operator);

    $operatorPanel = Panel::make()->id('operator-absent');
    FilamentHelpDeskOperatorPlugin::make()->kanban()->register($operatorPanel);

    expect($operatorPanel->getResources())->toBe([OperatorTicketResource::class])
        ->and($operatorPanel->getWidgets())->toBe([])
        ->and($operatorPanel->getPages())->toBe([TicketsKanbanBoard::class])
        ->and(OperatorTicketResource::shouldRegisterNavigation())->toBeTrue();

    $admin = config('filament-help-desk.admin');
    unset($admin['resources']['email_channel'], $admin['widgets']);
    config()->set('filament-help-desk.admin', $admin);

    $adminPartial = Panel::make()->id('admin-partial-absent');
    FilamentHelpDeskAdminPlugin::make()->register($adminPartial);

    expect($adminPartial->getResources())->toBe([
        AdminTicketResource::class,
        DepartmentResource::class,
        CategoryResource::class,
        CannedResponseResource::class,
        EmailChannelResource::class,
        HeldEmailResource::class,
    ])
        ->and($adminPartial->getWidgets())->toBe([])
        ->and(EmailChannelResource::shouldRegisterNavigation())->toBeTrue();

    unset($admin['resources']);
    config()->set('filament-help-desk.admin', $admin);

    $adminAllAbsent = Panel::make()->id('admin-all-absent');
    FilamentHelpDeskAdminPlugin::make()->register($adminAllAbsent);

    expect($adminAllAbsent->getResources())->toBe([
        AdminTicketResource::class,
        DepartmentResource::class,
        CategoryResource::class,
        CannedResponseResource::class,
        EmailChannelResource::class,
        HeldEmailResource::class,
    ])
        ->and(AdminTicketResource::shouldRegisterNavigation())->toBeTrue();
});

it('uses replacement classes when configured', function () {
    $customUserResource = OperatorTicketResource::class;
    $customUserWidget = TicketsByStatusWidget::class;
    config()->set('filament-help-desk.user.resource', $customUserResource);
    config()->set('filament-help-desk.user.widgets', [$customUserWidget]);

    $userPanel = Panel::make()->id('user-replaced');
    FilamentHelpDeskUserPlugin::make()->register($userPanel);

    expect($userPanel->getResources())->toBe([$customUserResource])
        ->and($userPanel->getWidgets())->toBe([$customUserWidget]);

    $customOperatorResource = AdminTicketResource::class;
    $customOperatorWidget = TicketStatsOverviewWidget::class;
    $customKanbanPage = (new class extends Page {})::class;
    config()->set('filament-help-desk.operator.resource', $customOperatorResource);
    config()->set('filament-help-desk.operator.widgets', [$customOperatorWidget]);
    config()->set('filament-help-desk.operator.pages.kanban', $customKanbanPage);

    $operatorPanel = Panel::make()->id('operator-replaced');
    FilamentHelpDeskOperatorPlugin::make()->kanban()->register($operatorPanel);

    expect($operatorPanel->getResources())->toBe([$customOperatorResource])
        ->and($operatorPanel->getWidgets())->toBe([$customOperatorWidget])
        ->and($operatorPanel->getPages())->toBe([$customKanbanPage]);

    $customAdminResource = UserTicketResource::class;
    $customAdminWidget = UserTicketStatsWidget::class;
    config()->set('filament-help-desk.admin.resources.ticket', $customAdminResource);
    config()->set('filament-help-desk.admin.widgets', [$customAdminWidget]);

    $adminPanel = Panel::make()->id('admin-replaced');
    FilamentHelpDeskAdminPlugin::make()->register($adminPanel);

    expect($adminPanel->getResources())->toBe([
        $customAdminResource,
        DepartmentResource::class,
        CategoryResource::class,
        CannedResponseResource::class,
        EmailChannelResource::class,
        HeldEmailResource::class,
    ])
        ->and($adminPanel->getWidgets())->toBe([$customAdminWidget]);
});
