<?php

namespace App\Services\Remitova;

use App\Models\UserNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ProjectMilestoneReminderService
{
    public function sendDueReminders(): int
    {
        $today = today()->toDateString();
        $soonThrough = today()->addDays(3)->toDateString();
        $milestones = DB::table('remitova_project_milestones as milestones')
            ->join('remitova_project_briefs as briefs', 'briefs.id', '=', 'milestones.project_brief_id')
            ->whereColumn('briefs.tenant_id', 'milestones.tenant_id')
            ->whereIn('milestones.status', ['pending', 'in_progress', 'blocked'])
            ->whereNotNull('milestones.due_at')->where('milestones.due_at', '<=', $soonThrough)
            ->whereIn('briefs.status', ['accepted', 'completed'])
            ->where('briefs.delivery_status', '!=', 'cancelled')
            ->select([
                'milestones.id as milestone_id', 'milestones.tenant_id', 'milestones.project_brief_id',
                'milestones.title as milestone_title', 'milestones.due_at',
                'briefs.id as brief_id', 'briefs.title as project_title', 'briefs.project_type',
                'briefs.user_id as owner_id', 'briefs.assigned_to',
            ])->orderBy('milestones.due_at')->orderBy('milestones.id');

        $sent = 0;
        foreach ($milestones->cursor() as $milestone) {
            $dueDate = (string) $milestone->due_at;
            $reminderType = $dueDate < $today ? 'overdue' : 'due_soon';
            $recipientIds = array_values(array_unique(array_filter([
                $this->validRecipient($milestone->owner_id, $milestone->tenant_id, ['user', 'client']),
                $this->validRecipient($milestone->assigned_to, $milestone->tenant_id, ['admin', 'support']),
            ])));

            foreach ($recipientIds as $recipientId) {
                try {
                    DB::transaction(function () use ($milestone, $dueDate, $reminderType, $recipientId, &$sent) {
                        $now = now();
                        DB::table('remitova_project_milestone_reminders')->insert([
                            'tenant_id' => $milestone->tenant_id,
                            'project_brief_id' => $milestone->brief_id,
                            'milestone_id' => $milestone->milestone_id,
                            'user_id' => $recipientId,
                            'due_at' => $dueDate,
                            'reminder_type' => $reminderType,
                            'sent_at' => $now,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $isOwner = (int) $milestone->owner_id === (int) $recipientId;
                        $title = $reminderType === 'overdue' ? 'Project milestone overdue' : 'Project milestone due soon';
                        $body = 'Milestone “'.$milestone->milestone_title.'” for project PRJ-'.$milestone->brief_id
                            .($reminderType === 'overdue' ? ' is overdue.' : ' is due on '.date('d M Y', strtotime($dueDate)).'.');
                        UserNotification::sendTo(
                            (int) $recipientId,
                            'projects',
                            $title,
                            $body,
                            $isOwner ? url('/portal/projects') : route('admin.remitova.operations'),
                            '📅',
                            $reminderType === 'overdue' ? 'warning' : 'info'
                        );
                        $sent++;
                    });
                } catch (QueryException $exception) {
                    $alreadySent = DB::table('remitova_project_milestone_reminders')
                        ->where('milestone_id', $milestone->milestone_id)
                        ->where('user_id', $recipientId)
                        ->where('due_at', $dueDate)
                        ->where('reminder_type', $reminderType)
                        ->exists();
                    if (! $alreadySent) throw $exception;
                }
            }
        }

        return $sent;
    }

    private function validRecipient(mixed $userId, mixed $tenantId, array $roles): ?int
    {
        if (! $userId) return null;
        $query = DB::table('users')->where('id', (int) $userId)->whereIn('role', $roles);
        $tenantId === null ? $query->whereNull('tenant_id') : $query->where('tenant_id', (int) $tenantId);
        return $query->value('id') ? (int) $userId : null;
    }
}
