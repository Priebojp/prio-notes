<?php

namespace App\Livewire\Settings;

use App\Runs\RunQueue;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Access tokens for the runner on the user's PC (and anything else that
 * talks to the API). A token is shown once, right after it is created.
 *
 * @property-read EloquentCollection<int, PersonalAccessToken> $tokens
 */
#[Title('Runner')]
class Runner extends Component
{
    public string $name = 'runner';

    public ?string $plainToken = null;

    /** @return EloquentCollection<int, PersonalAccessToken> */
    #[Computed]
    public function tokens(): EloquentCollection
    {
        return Auth::user()->tokens()->latest('id')->get();
    }

    /** @return array{name: string|null, at: CarbonImmutable}|null */
    #[Computed]
    public function runner(): ?array
    {
        return app(RunQueue::class)->lastSeen(Auth::user());
    }

    public function createToken(): void
    {
        $this->validate(['name' => ['required', 'string', 'max:100']], ['name.required' => 'Pomenuj token, napríklad podľa počítača.']);

        $this->plainToken = Auth::user()->createToken($this->name)->plainTextToken;
        unset($this->tokens);
    }

    public function revoke(int $id): void
    {
        Auth::user()->tokens()->whereKey($id)->delete();
        unset($this->tokens);

        Flux::toast(text: 'Token odobratý.');
    }
}
