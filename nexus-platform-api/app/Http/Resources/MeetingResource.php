<?php

namespace App\Http\Resources;

use App\Enums\MeetingInvitationStatus;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * @mixin Meeting
 */
class MeetingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User|null $viewer */
        $viewer = $request->user();
        $participants = $this->relationLoaded('participants')
            ? $this->participants
            : $this->participants()->with('user')->get();
        $viewerParticipant = $viewer === null
            ? null
            : $participants->firstWhere('user_id', $viewer->id);
        $permissions = $this->permissionsFor($viewer, $viewerParticipant);

        return [
            'id' => $this->public_id,
            'title' => $this->title,
            'description' => $this->description,
            'agenda' => $this->agenda,
            'startsAt' => $this->starts_at?->toIso8601String(),
            'endsAt' => $this->ends_at?->toIso8601String(),
            'timezone' => $this->timezone,
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'isScheduled' => $this->isScheduled(),
            'isTerminal' => $this->status->isTerminal(),
            'meetingType' => $this->meeting_type->value,
            'meetingTypeLabel' => $this->meeting_type->label(),
            'location' => $this->location,
            'cancelledAt' => $this->cancelled_at?->toIso8601String(),
            'cancellationReason' => $this->cancellation_reason,
            'completedAt' => $this->completed_at?->toIso8601String(),
            'organizer' => $this->organizer === null ? null : new UserResource($this->organizer),
            'participants' => MeetingParticipantResource::collection($participants),
            'participantCount' => $participants->count(),
            'deal' => $this->deal === null ? null : [
                'id' => $this->deal->public_id,
                'title' => $this->deal->title,
                'status' => $this->deal->status->value,
                'statusLabel' => $this->deal->status->label(),
            ],
            'viewerRole' => $viewer === null
                ? null
                : ($this->isOrganizer($viewer) ? 'organizer' : 'participant'),
            'isOrganizer' => $viewer !== null && $this->isOrganizer($viewer),
            'viewerInvitation' => $viewerParticipant === null ? null : [
                'status' => $viewerParticipant->invitation_status->value,
                'statusLabel' => $viewerParticipant->invitation_status->label(),
                'respondedAt' => $viewerParticipant->responded_at?->toIso8601String(),
                'canRespond' => $permissions['respond'],
            ],
            'permissions' => $permissions,
            'room' => $this->relationLoaded('room') && $this->room !== null
                ? [
                    'id' => $this->room->public_id,
                    'status' => $this->room->status->value,
                    'statusLabel' => $this->room->status->label(),
                    'startedAt' => $this->room->started_at?->toIso8601String(),
                    'endedAt' => $this->room->ended_at?->toIso8601String(),
                ]
                : null,
            'allowedStatusTransitions' => $permissions['update']
                ? array_map(
                    fn ($status): array => [
                        'value' => $status->value,
                        'label' => $status->label(),
                    ],
                    $this->status->allowedTransitions(),
                )
                : [],
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function permissionsFor(?User $viewer, ?MeetingParticipant $viewerParticipant): array
    {
        if ($viewer === null) {
            return [
                'view' => false,
                'update' => false,
                'cancel' => false,
                'complete' => false,
                'respond' => false,
                'viewActivity' => false,
                'viewParticipants' => false,
                'addParticipant' => false,
                'removeParticipant' => false,
                'startRoom' => false,
                'joinRoom' => false,
                'endRoom' => false,
            ];
        }

        $gate = Gate::forUser($viewer);

        return [
            'view' => $gate->allows('view', $this->resource),
            'update' => $gate->allows('update', $this->resource),
            'cancel' => $gate->allows('cancel', $this->resource),
            'complete' => $gate->allows('complete', $this->resource),
            'respond' => $viewerParticipant !== null
                && $this->isScheduled()
                && $viewerParticipant->invitation_status === MeetingInvitationStatus::Pending,
            'viewActivity' => $gate->allows('viewActivity', $this->resource),
            'viewParticipants' => $gate->allows('viewParticipants', $this->resource),
            'addParticipant' => $gate->allows('addParticipant', $this->resource),
            'removeParticipant' => $gate->allows('removeParticipant', $this->resource),
            'startRoom' => $gate->allows('startRoom', $this->resource),
            'joinRoom' => $gate->allows('joinRoom', $this->resource),
            'endRoom' => $gate->allows('endRoom', $this->resource),
        ];
    }
}
