<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\EmailChannelResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\EmailChannelResource;
use JeffersonGoncalves\HelpDesk\Models\EmailChannel;

class EditEmailChannel extends EditRecord
{
    protected static string $resource = EmailChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    /**
     * The field for the settings takes single values only. A list, such as the
     * aliases, stays off the form and is kept as it was.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['settings'] = array_diff_key($data['settings'] ?? [], $this->settingsWithLists());

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['settings'] = $this->settingsWithLists() + ($data['settings'] ?? []);

        return $data;
    }

    /** @return array<string, array<mixed>> */
    private function settingsWithLists(): array
    {
        /** @var EmailChannel $channel */
        $channel = $this->getRecord();

        return array_filter($channel->settings ?? [], is_array(...));
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
