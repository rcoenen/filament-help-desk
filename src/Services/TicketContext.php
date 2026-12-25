<?php

declare(strict_types=1);

namespace JeffersonGoncalves\FilamentHelpDesk\Services;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use JeffersonGoncalves\HelpDesk\Models\Department;
use JeffersonGoncalves\HelpDesk\Models\Ticket;
use Livewire\Component;

class TicketContext
{
    /** @var array<int, Closure|string> */
    protected array $global = [];

    /** @var array<string, array<int, Closure|string>> */
    protected array $byDepartment = [];

    public static function register(Closure|string $content, ?string $departmentSlug = null): void
    {
        app(self::class)->add($content, $departmentSlug);
    }

    public function add(Closure|string $content, ?string $departmentSlug = null): void
    {
        if ($departmentSlug === null) {
            $this->global[] = $content;

            return;
        }

        $this->byDepartment[$departmentSlug][] = $content;
    }

    public function clear(): void
    {
        $this->global = [];
        $this->byDepartment = [];
    }

    /**
     * @return array<int, array{type: 'livewire'|'content', content: Htmlable|string}>
     */
    public function resolve(Ticket $ticket): array
    {
        $entries = $this->global;
        $department = $ticket->getRelationValue('department');
        $departmentSlug = $department instanceof Department ? $department->slug : null;

        if ($departmentSlug !== null && isset($this->byDepartment[$departmentSlug])) {
            $entries = [...$entries, ...$this->byDepartment[$departmentSlug]];
        }

        $items = [];

        foreach ($entries as $entry) {
            $item = $this->resolveEntry($entry, $ticket);

            if ($item !== null) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @return array{type: 'livewire'|'content', content: Htmlable|string}|null
     */
    protected function resolveEntry(Closure|string $entry, Ticket $ticket): ?array
    {
        if ($entry instanceof Closure) {
            $result = $entry($ticket);

            if ($result instanceof Htmlable) {
                return ['type' => 'content', 'content' => $result];
            }

            if (is_string($result) && $result !== '') {
                return ['type' => 'content', 'content' => $result];
            }

            return null;
        }

        if (class_exists($entry) && is_subclass_of($entry, Component::class)) {
            return ['type' => 'livewire', 'content' => $entry];
        }

        if (view()->exists($entry)) {
            return ['type' => 'content', 'content' => view($entry, ['ticket' => $ticket])];
        }

        return null;
    }
}
