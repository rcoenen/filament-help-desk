<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\HeldEmailResource\Pages;

use Filament\Resources\Pages\ListRecords;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\HeldEmailResource;

class ListHeldEmails extends ListRecords
{
    protected static string $resource = HeldEmailResource::class;
}
