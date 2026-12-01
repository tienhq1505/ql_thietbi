<?php

namespace App\Livewire\Concerns;

trait AuthorizesLivewireAccess
{
    public function bootAuthorizesLivewireAccess(): void
    {
        $this->authorizeAccess();
    }

    public function hydrateAuthorizesLivewireAccess(): void
    {
        $this->authorizeAccess();
    }

    public function mountAuthorizesLivewireAccess(): void
    {
        $this->authorizeAccess();
    }

    abstract protected function authorizeAccess(): void;
}
