<?php

namespace App\Livewire\Docs;

use App\Models\Document;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * @property-read Collection<int|string, Collection<int, Document>> $groups
 */
#[Title('Dokumentácia')]
class Index extends Component
{
    #[Url(as: 'q')]
    public string $search = '';

    /** @return Collection<int|string, Collection<int, Document>> heading => documents, general ones first */
    #[Computed]
    public function groups(): Collection
    {
        $term = trim($this->search);
        $like = '%'.addcslashes($term, '%_\\').'%';

        return Auth::user()->documents()
            ->with('project.company')
            ->when($term !== '', fn (Builder $q) => $q->where(
                fn (Builder $q) => $q->where('title', 'like', $like)->orWhere('body', 'like', $like),
            ))
            ->orderBy('title')
            ->get()
            ->toBase()
            ->groupBy(fn (Document $doc) => $doc->project ? $doc->project->company->name.' · '.$doc->project->name : '')
            ->sortKeys();
    }

    public function create(): void
    {
        $this->redirectRoute('docs.show', ['document' => Document::startFor(Auth::user()), 'edit' => 1], navigate: true);
    }

    public function render(): View
    {
        return view('livewire.docs.index');
    }
}
