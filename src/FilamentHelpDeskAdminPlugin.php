<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk;

use Filament\Contracts\Plugin;
use Filament\Panel;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\CannedResponseResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\CategoryResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\DepartmentResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\EmailChannelResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\HeldEmailResource;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource;
use JeffersonGoncalves\FilamentHelpDesk\Exceptions\UnsupportedDriverException;

class FilamentHelpDeskAdminPlugin implements Plugin
{
    public function getId(): string
    {
        return 'filament-help-desk-admin';
    }

    public function register(Panel $panel): void
    {
        if (Driver::isApi()) {
            throw UnsupportedDriverException::operatorPanel('Admin');
        }

        $panel->resources(ConfiguredComponents::group('filament-help-desk.admin.resources', [
            'ticket' => TicketResource::class,
            'department' => DepartmentResource::class,
            'category' => CategoryResource::class,
            'canned_response' => CannedResponseResource::class,
            'email_channel' => EmailChannelResource::class,
            'held_email' => HeldEmailResource::class,
        ]));

        $panel->widgets(ConfiguredComponents::list('filament-help-desk.admin.widgets'));
    }

    public function boot(Panel $panel): void
    {
        //
    }

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(app(static::class)->getId());

        return $plugin;
    }
}
