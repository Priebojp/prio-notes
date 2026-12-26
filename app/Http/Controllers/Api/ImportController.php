<?php

namespace App\Http\Controllers\Api;

use App\Enums\Assignee;
use App\Enums\Priority;
use App\Http\Controllers\Controller;
use App\Import\BundleImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** One bundle of notes (with task suggestions) and documents prepared outside the app. */
class ImportController extends Controller
{
    public function __invoke(Request $request, BundleImporter $importer): JsonResponse
    {
        $bundle = $request->validate([
            'notes' => ['array', 'max:1000'],
            'notes.*.created_at' => ['required', 'date'],
            'notes.*.body' => ['required', 'string', 'max:200000'],
            'notes.*.is_private' => ['boolean'],
            'notes.*.suggestions' => ['array', 'max:100'],
            'notes.*.suggestions.*.title' => ['required', 'string', 'max:255'],
            'notes.*.suggestions.*.notes' => ['nullable', 'string', 'max:20000'],
            'notes.*.suggestions.*.project' => ['nullable', 'string', 'max:255'],
            'notes.*.suggestions.*.priority' => [Rule::enum(Priority::class)],
            'notes.*.suggestions.*.assignee' => [Rule::enum(Assignee::class)],
            'notes.*.suggestions.*.due_date' => ['nullable', 'date'],
            'documents' => ['array', 'max:200'],
            'documents.*.title' => ['required', 'string', 'max:255'],
            'documents.*.body' => ['required', 'string', 'max:200000'],
            'documents.*.project' => ['nullable', 'string', 'max:255'],
            'documents.*.for_ai' => ['boolean'],
        ]);

        return response()->json($importer->import($request->user(), $bundle));
    }
}
