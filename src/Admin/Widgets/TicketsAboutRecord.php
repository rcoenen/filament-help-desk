<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Admin\Widgets;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use JeffersonGoncalves\FilamentHelpDesk\Admin\Resources\TicketResource as AdminTicketResource;
use JeffersonGoncalves\HelpDesk\Enums\TicketStatus;
use JeffersonGoncalves\HelpDesk\Models\Ticket;
use Throwable;

class TicketsAboutRecord extends BaseWidget
{
    public ?Model $record = null;

    protected int|string|array $columnSpan = 'full';

    public function getTableHeading(): string
    {
        return __('filament-help-desk::filament-help-desk.widgets.tickets_about_record');
    }

    public function table(Table $table): Table
    {
        return $table
            ->pluralModelLabel(__('filament-help-desk::filament-help-desk.navigation.tickets'))
            ->query(function (): Builder {
                $query = Ticket::query()->with('department');

                if ($this->record === null) {
                    return $query->whereRaw('1 = 0');
                }

                return $query->about($this->record);
            })
            ->columns([
                TextColumn::make('reference_number')
                    ->label(__('filament-help-desk::filament-help-desk.fields.reference_number'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('title')
                    ->label(__('filament-help-desk::filament-help-desk.fields.title'))
                    ->searchable()
                    ->limit(50),

                TextColumn::make('status')
                    ->label(__('filament-help-desk::filament-help-desk.fields.status'))
                    ->badge()
                    ->color(fn (TicketStatus $state): string => match ($state) {
                        TicketStatus::Open => 'info',
                        TicketStatus::Pending => 'warning',
                        TicketStatus::InProgress => 'primary',
                        TicketStatus::OnHold => 'gray',
                        TicketStatus::Resolved => 'success',
                        TicketStatus::Closed => 'danger',
                    })
                    ->formatStateUsing(fn (TicketStatus $state): string => $state->label()),

                TextColumn::make('department.name')
                    ->label(__('filament-help-desk::filament-help-desk.fields.department'))
                    ->placeholder(__('filament-help-desk::filament-help-desk.placeholders.na')),

                TextColumn::make('last_activity')
                    ->label(__('filament-help-desk::filament-help-desk.fields.last_activity'))
                    ->state(fn (Ticket $record) => $record->last_replied_at ?? $record->updated_at)
                    ->dateTime(),
            ])
            ->recordActions([
                Action::make('view')
                    ->label(__('filament-help-desk::filament-help-desk.actions.view_ticket'))
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (Ticket $record): ?string => $this->getAdminTicketUrl($record))
                    ->visible(fn (Ticket $record): bool => $this->getAdminTicketUrl($record) !== null),
            ])
            ->defaultSort('updated_at', 'desc');
    }

    protected function getAdminTicketUrl(Ticket $ticket): ?string
    {
        $resource = config('filament-help-desk.admin.resources.ticket', AdminTicketResource::class);

        if (! is_string($resource)) {
            return null;
        }

        foreach (Filament::getPanels() as $panel) {
            if (! $panel->hasPlugin('filament-help-desk-admin')) {
                continue;
            }

            try {
                return $resource::getUrl('view', ['record' => $ticket], panel: $panel->getId());
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }
}
