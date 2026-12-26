<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActionItemStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\MeetingResource;
use App\Models\Meeting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MeetingController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return MeetingResource::collection($request->user()->meetings()
            ->withCount(['actionItems as pending_items_count' => fn ($q) => $q->where('status', ActionItemStatus::Pending)])
            ->latest('held_at')
            ->limit(20)
            ->get());
    }

    public function show(Request $request, Meeting $meeting): MeetingResource
    {
        abort_unless($meeting->user_id === $request->user()->id, 404);

        return new MeetingResource($meeting);
    }
}
