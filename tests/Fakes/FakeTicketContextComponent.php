<?php

namespace JeffersonGoncalves\FilamentHelpDesk\Tests\Fakes;

use JeffersonGoncalves\HelpDesk\Models\Ticket;
use Livewire\Component;

class FakeTicketContextComponent extends Component
{
    public Ticket $ticket;

    public function render(): string
    {
        return '<div>Context for '.e($this->ticket->reference_number).'</div>';
    }
}
