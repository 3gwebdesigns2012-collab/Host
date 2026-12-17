<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AiAssistantService;
use App\Services\Remitova\ProjectFileMalwareScanner;
use App\Services\Remitova\ProjectMilestoneReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemitovaProjectMilestoneTest extends TestCase
{
    use RefreshDatabase;

    private function tenantId(): int
    {
        return (int) DB::table('tenants')->where('is_primary', true)->value('id');
    }

    private function makeUser(int $tenantId, string $role): User
    {
        return User::query()->create([
            'tenant_id' => $tenantId,
            'name' => ucfirst($role).' Milestone Test',
            'email' => $role.'-'.Str::uuid().'@example.test',
            'password' => bcrypt('StrongPass#2026'),
            'role' => $role,
            'status' => 'active',
            'is_verified' => true,
            'email_verified_at' => now(),
            'account_verified_at' => now(),
        ]);
    }

    private function makeBrief(int $tenantId, int $userId): int
    {
        return DB::table('remitova_project_briefs')->insertGetId([
            'tenant_id' => $tenantId, 'user_id' => $userId, 'project_type' => 'Website development',
            'title' => 'Customer portal', 'brief' => json_encode(['requirements' => 'Member area']),
            'status' => 'accepted', 'estimated_budget' => 125000, 'currency' => 'KES',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function useScannerResult(string $status): void
    {
        app()->instance(ProjectFileMalwareScanner::class, new class($status) extends ProjectFileMalwareScanner {
            public function __construct(private string $status) {}

            public function scan(string $storagePath): array
            {
                return ['status' => $this->status, 'message' => $this->status === 'clean'
                    ? 'Test scanner passed.' : 'Test scanner left the file quarantined.'];
            }
        });
    }

    public function test_tenant_admin_can_publish_and_update_customer_visible_milestones(): void
    {
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $briefId = $this->makeBrief($tenantId, $customer->id);
        $idempotencyKey = (string) Str::uuid();

        $this->actingAs($admin)->post(route('admin.remitova.operations.project-milestones.store', $briefId), [
            'title' => 'Discovery', 'description' => 'Confirm requirements and content.',
            'idempotency_key' => $idempotencyKey,
            'status' => 'pending', 'due_at' => '2027-01-15',
        ])->assertSessionHas('success');

        $this->post(route('admin.remitova.operations.project-milestones.store', $briefId), [
            'title' => 'Discovery', 'description' => 'Confirm requirements and content.',
            'status' => 'pending', 'due_at' => '2027-01-15', 'idempotency_key' => $idempotencyKey,
        ])->assertSessionHas('info');
        $this->assertSame(1, DB::table('remitova_project_milestones')->where('project_brief_id', $briefId)->count());
        $this->assertSame(1, DB::table('remitova_audit_logs')->where('action', 'project_milestone.created')->count());
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $customer->id)->where('title', 'Project milestone added')->count());

        $milestone = DB::table('remitova_project_milestones')->where('project_brief_id', $briefId)->first();
        $this->assertNotNull($milestone);
        $this->assertDatabaseHas('remitova_project_milestones', [
            'id' => $milestone->id, 'tenant_id' => $tenantId, 'project_brief_id' => $briefId,
            'title' => 'Discovery', 'status' => 'pending', 'due_at' => '2027-01-15',
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $customer->id, 'category' => 'projects', 'title' => 'Project milestone added',
        ]);
        $this->assertDatabaseHas('remitova_project_milestone_versions', [
            'tenant_id' => $tenantId, 'project_brief_id' => $briefId, 'milestone_id' => $milestone->id,
            'revision' => 1, 'title' => 'Discovery', 'status' => 'pending',
        ]);

        $this->actingAs($customer)->get('/portal/projects')
            ->assertOk()->assertSee('Delivery progress')->assertSee('0 of 1 milestones completed')
            ->assertSee('0% (planning indicator only)')->assertSee('Discovery')
            ->assertSee('Confirm requirements and content.')->assertSee('15 Jan 2027');
        $otherCustomer = $this->makeUser($tenantId, 'user');
        $this->actingAs($otherCustomer)->get('/portal/projects')->assertOk()->assertDontSee('Discovery');

        $this->actingAs($admin)->patch(route('admin.remitova.operations.project-milestones.update', $milestone->id), [
            'title' => 'Discovery and scope', 'description' => 'Requirements confirmed.',
            'status' => 'completed', 'due_at' => '2027-01-15',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('remitova_project_milestones', [
            'id' => $milestone->id, 'title' => 'Discovery and scope', 'status' => 'completed',
        ]);
        $this->assertDatabaseHas('remitova_audit_logs', [
            'action' => 'project_milestone.updated', 'subject_type' => 'project_milestone', 'subject_id' => $milestone->id,
        ]);
        $this->assertDatabaseHas('remitova_project_milestone_versions', [
            'milestone_id' => $milestone->id, 'revision' => 2, 'title' => 'Discovery and scope', 'status' => 'completed',
        ]);
        $this->actingAs($customer)->get('/portal/projects')->assertOk()
            ->assertSee('Update history (2 versions)')->assertSee('Version 1')->assertSee('Version 2');
        $this->actingAs($admin)->patch(route('admin.remitova.operations.project-milestones.update', $milestone->id), [
            'title' => 'Discovery and scope', 'description' => 'Requirements confirmed.',
            'status' => 'completed', 'due_at' => '2027-01-15',
        ])->assertSessionHas('success');
        $this->assertSame(2, DB::table('remitova_project_milestone_versions')->where('milestone_id', $milestone->id)->count());
        $this->assertSame(1, DB::table('remitova_audit_logs')->where('action', 'project_milestone.updated')->count());
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $customer->id)->where('title', 'Project milestone updated')->count());
    }

    public function test_ai_estimate_assistance_is_non_priced_idempotent_and_requires_human_review(): void
    {
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $briefId = DB::table('remitova_project_briefs')->insertGetId([
            'tenant_id' => $tenantId, 'user_id' => $customer->id, 'project_type' => 'Website development',
            'title' => 'Confidential client brand', 'brief' => json_encode([
                'requirements' => 'Build a member portal. Contact client@example.test at +254 710 222 333.',
                'features' => ['Member login', 'Private dashboard'], 'goals' => ['Self-service'],
            ]),
            'status' => 'accepted', 'estimated_budget' => 125000, 'currency' => 'KES',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $responseJson = json_encode([
            'scope_summary' => 'A secure member portal with a private dashboard.',
            'work_packages' => [['name' => 'Member access', 'deliverables' => 'Authentication and access controls', 'complexity' => 'medium']],
            'risks' => ['Confirm identity requirements.'], 'clarifying_questions' => ['Which roles are needed?'],
            'exclusions_to_confirm' => ['Third-party subscription fees.'],
        ]);
        $this->mock(AiAssistantService::class, function ($mock) use ($responseJson) {
            $mock->shouldReceive('complete')->once()->withArgs(function ($prompt, $systemPrompt, $tokens, $task) {
                $this->assertSame(900, $tokens);
                $this->assertSame('project_estimate_assistance', $task);
                $this->assertStringNotContainsString('client@example.test', $prompt);
                $this->assertStringNotContainsString('+254 710 222 333', $prompt);
                $this->assertStringNotContainsString('Confidential client brand', $prompt);
                $this->assertStringContainsString('Do not output prices', $systemPrompt);
                return true;
            })->andReturn(['ok' => true, 'text' => $responseJson]);
        });
        $key = (string) Str::uuid();
        $url = route('admin.remitova.operations.project-briefs.estimate-assistance', $briefId);

        $this->actingAs($admin)->post($url, ['idempotency_key' => $key])->assertSessionHas('success');
        $assistance = DB::table('remitova_project_estimate_assistances')->where('idempotency_key', $key)->first();
        $this->assertNotNull($assistance);
        $this->assertSame('draft', $assistance->status);
        $this->assertSame('Member access', json_decode($assistance->recommendation_json, true)['work_packages'][0]['name']);
        $this->assertDatabaseHas('remitova_project_briefs', [
            'id' => $briefId, 'status' => 'accepted', 'estimated_budget' => 125000, 'currency' => 'KES',
        ]);

        $this->post($url, ['idempotency_key' => $key])->assertSessionHas('info');
        $this->assertSame(1, DB::table('remitova_project_estimate_assistances')->where('project_brief_id', $briefId)->count());

        $otherTenant = DB::table('tenants')->insertGetId([
            'uuid' => (string) Str::uuid(), 'name' => 'Estimate tenant', 'slug' => 'estimate-'.Str::lower(Str::random(8)),
            'country_code' => 'GB', 'country_name' => 'United Kingdom', 'primary_domain' => 'estimate-'.Str::lower(Str::random(8)).'.example.test',
            'is_primary' => false, 'status' => 'active', 'subscription_plan' => 'default',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherAdmin = $this->makeUser($otherTenant, 'admin');
        $this->actingAs($otherAdmin)->patch(route('admin.remitova.operations.project-briefs.estimate-assistance.review', [$briefId, $assistance->id]), [
            'status' => 'reviewed', 'review_note' => 'Out of tenant.',
        ])->assertNotFound();
        $this->assertDatabaseHas('remitova_project_estimate_assistances', ['id' => $assistance->id, 'status' => 'draft']);

        $this->actingAs($admin)->patch(route('admin.remitova.operations.project-briefs.estimate-assistance.review', [$briefId, $assistance->id]), [
            'status' => 'reviewed', 'review_note' => 'Scope reviewed; prepare a manual quote.',
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('remitova_project_estimate_assistances', [
            'id' => $assistance->id, 'status' => 'reviewed', 'reviewed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('remitova_audit_logs', [
            'action' => 'project_brief.estimate_assistance_reviewed', 'subject_type' => 'project_brief', 'subject_id' => $briefId,
        ]);
    }

    public function test_failed_ai_estimate_assistance_can_retry_with_the_same_request_key(): void
    {
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $briefId = $this->makeBrief($tenantId, $customer->id);
        $this->mock(AiAssistantService::class, function ($mock) {
            $mock->shouldReceive('complete')->twice()->andReturn(
                ['ok' => true, 'text' => '{"scope_summary":"Estimated at KES 10,000","work_packages":[]}'],
                ['ok' => true, 'text' => json_encode([
                    'scope_summary' => 'A small website scope.',
                    'work_packages' => [['name' => 'Pages', 'deliverables' => 'Responsive public pages', 'complexity' => 'low']],
                    'risks' => [], 'clarifying_questions' => [], 'exclusions_to_confirm' => [],
                ])]
            );
        });
        $key = (string) Str::uuid();
        $url = route('admin.remitova.operations.project-briefs.estimate-assistance', $briefId);

        $this->actingAs($admin)->post($url, ['idempotency_key' => $key])->assertSessionHas('error');
        $failed = DB::table('remitova_project_estimate_assistances')->where('idempotency_key', $key)->first();
        $this->assertSame('failed', $failed->status);
        $this->assertNull($failed->recommendation_json);

        $this->post($url, ['idempotency_key' => $key])->assertSessionHas('success');
        $retried = DB::table('remitova_project_estimate_assistances')->where('idempotency_key', $key)->first();
        $this->assertSame($failed->id, $retried->id);
        $this->assertSame('draft', $retried->status);
        $this->assertSame(1, DB::table('remitova_project_estimate_assistances')->where('project_brief_id', $briefId)->count());
    }

    public function test_first_edit_of_a_legacy_milestone_preserves_its_original_snapshot(): void
    {
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $briefId = $this->makeBrief($tenantId, $customer->id);
        $milestoneId = DB::table('remitova_project_milestones')->insertGetId([
            'tenant_id' => $tenantId, 'project_brief_id' => $briefId, 'title' => 'Legacy discovery',
            'description' => 'Original scope.', 'status' => 'pending', 'due_at' => '2027-02-01',
            'created_by' => $admin->id, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
        ]);

        $this->actingAs($admin)->patch(route('admin.remitova.operations.project-milestones.update', $milestoneId), [
            'title' => 'Discovery', 'description' => 'Scope confirmed.',
            'status' => 'in_progress', 'due_at' => '2027-02-05',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('remitova_project_milestone_versions', [
            'milestone_id' => $milestoneId, 'revision' => 1, 'title' => 'Legacy discovery',
            'description' => 'Original scope.', 'status' => 'pending', 'due_at' => '2027-02-01',
        ]);
        $this->assertDatabaseHas('remitova_project_milestone_versions', [
            'milestone_id' => $milestoneId, 'revision' => 2, 'title' => 'Discovery',
            'description' => 'Scope confirmed.', 'status' => 'in_progress', 'due_at' => '2027-02-05',
        ]);
    }

    public function test_tenant_admin_can_share_private_milestone_files_with_only_the_project_owner(): void
    {
        $this->useScannerResult('clean');
        Storage::fake('local');
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $otherCustomer = $this->makeUser($tenantId, 'user');
        $briefId = $this->makeBrief($tenantId, $customer->id);
        $milestoneId = DB::table('remitova_project_milestones')->insertGetId([
            'tenant_id' => $tenantId, 'project_brief_id' => $briefId, 'title' => 'Design handoff',
            'status' => 'in_progress', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('admin.remitova.operations.project-milestones.files.store', $milestoneId), [
            'files' => [UploadedFile::fake()->create('design-notes.pdf', 24, 'application/pdf')],
        ])->assertSessionHas('success');

        $file = DB::table('remitova_project_milestone_files')->where('milestone_id', $milestoneId)->first();
        $this->assertNotNull($file);
        $this->assertSame($tenantId, (int) $file->tenant_id);
        $this->assertSame($briefId, (int) $file->project_brief_id);
        $this->assertSame($admin->id, (int) $file->uploaded_by);
        Storage::disk('local')->assertExists($file->storage_path);
        $this->assertDatabaseHas('remitova_audit_logs', [
            'action' => 'project_milestone.files_uploaded', 'subject_type' => 'project_milestone', 'subject_id' => $milestoneId,
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $customer->id, 'title' => 'Project files scanned and shared', 'category' => 'projects',
        ]);

        $this->actingAs($customer)->get('/portal/projects')->assertOk()->assertSee('Download design-notes.pdf');
        $this->get(route('remitova.project-milestones.files.download', [$milestoneId, $file->id]))
            ->assertOk()->assertDownload('design-notes.pdf');
        $this->actingAs($otherCustomer)->get(route('remitova.project-milestones.files.download', [$milestoneId, $file->id]))
            ->assertNotFound();

        $this->actingAs($admin)->delete(route('admin.remitova.operations.project-milestones.files.destroy', [$milestoneId, $file->id]))
            ->assertSessionHas('success');
        $this->assertDatabaseHas('remitova_project_milestone_files', [
            'id' => $file->id, 'deleted_by' => $admin->id,
        ]);
        $deletedFile = DB::table('remitova_project_milestone_files')->where('id', $file->id)->first();
        $this->assertNotNull($deletedFile->deleted_at);
        $this->assertNotNull($deletedFile->storage_deleted_at);
        $this->assertDatabaseHas('remitova_audit_logs', [
            'action' => 'project_milestone.file_deleted', 'subject_type' => 'project_milestone', 'subject_id' => $milestoneId,
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $customer->id, 'title' => 'Project file removed', 'category' => 'projects',
        ]);
        Storage::disk('local')->assertMissing($file->storage_path);
        $this->actingAs($customer)->get('/portal/projects')->assertOk()->assertDontSee('Download design-notes.pdf');
        $this->get(route('remitova.project-milestones.files.download', [$milestoneId, $file->id]))->assertNotFound();
        $this->actingAs($admin)->delete(route('admin.remitova.operations.project-milestones.files.destroy', [$milestoneId, $file->id]))
            ->assertSessionHas('success');
        $this->assertSame(1, DB::table('remitova_audit_logs')->where('action', 'project_milestone.file_deleted')->count());
    }

    public function test_milestone_file_upload_rejects_disallowed_types_and_cross_tenant_admins(): void
    {
        Storage::fake('local');
        $tenantId = $this->tenantId();
        $otherTenant = DB::table('tenants')->insertGetId([
            'uuid' => (string) Str::uuid(), 'name' => 'File tenant', 'slug' => 'file-'.Str::lower(Str::random(8)),
            'country_code' => 'GB', 'country_name' => 'United Kingdom', 'primary_domain' => 'file-'.Str::lower(Str::random(8)).'.example.test',
            'is_primary' => false, 'status' => 'active', 'subscription_plan' => 'default',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $customer = $this->makeUser($otherTenant, 'user');
        $briefId = $this->makeBrief($otherTenant, $customer->id);
        $milestoneId = DB::table('remitova_project_milestones')->insertGetId([
            'tenant_id' => $otherTenant, 'project_brief_id' => $briefId, 'title' => 'Private milestone',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $admin = $this->makeUser($tenantId, 'admin');
        $privatePath = 'remitova/project-milestones/'.$milestoneId.'/private.pdf';
        Storage::disk('local')->put($privatePath, 'private test artifact');
        $fileId = DB::table('remitova_project_milestone_files')->insertGetId([
            'tenant_id' => $otherTenant, 'project_brief_id' => $briefId, 'milestone_id' => $milestoneId,
            'uploaded_by' => null, 'original_name' => 'private.pdf', 'mime_type' => 'application/pdf',
            'size_bytes' => 21, 'storage_path' => $privatePath, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('remitova.project-milestones.files.download', [$milestoneId, $fileId]))
            ->assertNotFound();
        $this->delete(route('admin.remitova.operations.project-milestones.files.destroy', [$milestoneId, $fileId]))
            ->assertNotFound();
        $this->post(route('admin.remitova.operations.project-milestones.files.restore', [$milestoneId, $fileId]))
            ->assertNotFound();
        $this->post(route('admin.remitova.operations.project-milestones.files.replace', [$milestoneId, $fileId]), [
            'file' => UploadedFile::fake()->create('replacement.pdf', 10, 'application/pdf'),
        ])->assertNotFound();
        $this->assertDatabaseHas('remitova_project_milestone_files', ['id' => $fileId, 'deleted_at' => null]);
        $this->actingAs($admin)->post(route('admin.remitova.operations.project-milestones.files.store', $milestoneId), [
            'files' => [UploadedFile::fake()->create('safe.pdf', 10, 'application/pdf')],
        ])->assertNotFound();
        $this->assertDatabaseCount('remitova_project_milestone_files', 1);
        $this->assertSame([$privatePath], Storage::disk('local')->allFiles());

        $ownCustomer = $this->makeUser($tenantId, 'user');
        $ownBriefId = $this->makeBrief($tenantId, $ownCustomer->id);
        $ownMilestoneId = DB::table('remitova_project_milestones')->insertGetId([
            'tenant_id' => $tenantId, 'project_brief_id' => $ownBriefId, 'title' => 'Own milestone',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->from('/admin/remitova/operations')->post(
            route('admin.remitova.operations.project-milestones.files.store', $ownMilestoneId), [
                'files' => [UploadedFile::fake()->create('unsafe.exe', 10, 'application/octet-stream')],
            ])->assertSessionHasErrors('files.0');
        $this->assertDatabaseCount('remitova_project_milestone_files', 1);
        $this->assertSame([$privatePath], Storage::disk('local')->allFiles());
    }

    public function test_admin_project_operations_can_search_filter_sort_and_summarize_tenant_projects(): void
    {
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $matchingId = $this->makeBrief($tenantId, $customer->id);
        DB::table('remitova_project_briefs')->where('id', $matchingId)->update([
            'title' => 'Needle Website Refresh', 'status' => 'reviewing', 'delivery_status' => 'in_progress',
        ]);
        $otherId = $this->makeBrief($tenantId, $customer->id);
        DB::table('remitova_project_briefs')->where('id', $otherId)->update([
            'title' => 'Separate Mobile Build', 'status' => 'submitted', 'delivery_status' => 'not_started',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.remitova.operations', [
            'project_q' => 'Needle', 'project_status' => 'reviewing',
            'delivery_status' => 'in_progress', 'project_type' => 'Website development',
            'assigned_to' => 'unassigned', 'project_sort' => 'title',
        ]));
        $response->assertOk()->assertSee('Needle Website Refresh')->assertDontSee('Separate Mobile Build')
            ->assertSee('Active delivery')->assertSee('Change requests')->assertSee('Awaiting malware scan')
            ->assertSee('Clear filters')->assertSee('Filter projects');

        $this->get(route('admin.remitova.operations', ['attention' => 'unassigned']))
            ->assertOk()->assertSee('Needle Website Refresh')->assertSee('Separate Mobile Build');
        $this->get(route('admin.remitova.operations', ['project_status' => 'not-a-valid-status']))
            ->assertRedirect();

        $otherTenant = DB::table('tenants')->insertGetId([
            'uuid' => (string) Str::uuid(), 'name' => 'Project staff isolation', 'slug' => 'project-staff-'.Str::lower(Str::random(8)),
            'country_code' => 'GB', 'country_name' => 'United Kingdom', 'primary_domain' => 'project-staff-'.Str::lower(Str::random(8)).'.example.test',
            'is_primary' => false, 'status' => 'active', 'subscription_plan' => 'default',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherStaff = $this->makeUser($otherTenant, 'admin');
        $this->patch(route('admin.remitova.operations.project-briefs.update', $matchingId), [
            'status' => 'reviewing', 'estimated_budget' => 125000, 'currency' => 'KES',
            'admin_notes' => '', 'assigned_to' => $otherStaff->id,
        ])->assertSessionHasErrors('assigned_to');
        $support = $this->makeUser($tenantId, 'support');
        $staleReview = [
            'status' => 'reviewing', 'expected_status' => 'submitted', 'estimated_budget' => 125000,
            'currency' => 'KES', 'admin_notes' => 'Internal estimate review only.', 'assigned_to' => $support->id,
        ];
        $this->patch(route('admin.remitova.operations.project-briefs.update', $matchingId), $staleReview)
            ->assertStatus(409);
        $this->assertDatabaseHas('remitova_project_briefs', ['id' => $matchingId, 'assigned_to' => null]);
        $this->patch(route('admin.remitova.operations.project-briefs.update', $matchingId), [
            ...$staleReview, 'expected_status' => 'reviewing',
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('remitova_project_brief_note_history', [
            'project_brief_id' => $matchingId, 'event_type' => 'note_set', 'note' => 'Internal estimate review only.',
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $support->id, 'title' => 'Project assigned to you', 'category' => 'projects',
        ]);
        $this->patch(route('admin.remitova.operations.project-briefs.update', $matchingId), [
            'status' => 'reviewing', 'expected_status' => 'reviewing', 'estimated_budget' => 125000,
            'currency' => 'KES', 'admin_notes' => '', 'assigned_to' => $support->id,
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('remitova_project_brief_note_history', [
            'project_brief_id' => $matchingId, 'event_type' => 'note_cleared', 'note' => null,
        ]);
        $this->assertSame(2, DB::table('remitova_project_brief_note_history')->where('project_brief_id', $matchingId)->count());
        $this->actingAs($admin)->get(route('admin.remitova.operations', ['project_q' => 'PRJ-'.$matchingId]))
            ->assertOk()->assertSee('Internal note history')->assertSee('Internal estimate review only.');
        $this->actingAs($customer)->get('/portal/projects')->assertOk()->assertDontSee('Internal estimate review only.');
        $this->actingAs($admin);

        $bulkBriefId = $this->makeBrief($tenantId, $customer->id);
        $bulkPayload = ['operation' => 'assign', 'project_ids' => [$otherId, $bulkBriefId], 'assigned_to' => $support->id];
        $this->post(route('admin.remitova.operations.project-briefs.bulk-assign'), $bulkPayload)
            ->assertSessionHas('success');
        $this->post(route('admin.remitova.operations.project-briefs.bulk-assign'), $bulkPayload)
            ->assertSessionHas('info');
        $this->assertSame(2, DB::table('remitova_audit_logs')->where('action', 'project_brief.assigned')
            ->whereIn('subject_id', [$otherId, $bulkBriefId])->count());
        $foreignCustomer = $this->makeUser($otherTenant, 'user');
        $foreignBriefId = $this->makeBrief($otherTenant, $foreignCustomer->id);
        $this->post(route('admin.remitova.operations.project-briefs.bulk-assign'), [
            'operation' => 'assign', 'project_ids' => [$otherId, $foreignBriefId], 'assigned_to' => $admin->id,
        ])->assertNotFound();
        $this->assertDatabaseHas('remitova_project_briefs', ['id' => $otherId, 'assigned_to' => $support->id]);
        $reviewPayload = ['operation' => 'mark_reviewing', 'project_ids' => [$otherId, $bulkBriefId]];
        $this->post(route('admin.remitova.operations.project-briefs.bulk-assign'), $reviewPayload)
            ->assertSessionHas('success');
        $this->post(route('admin.remitova.operations.project-briefs.bulk-assign'), $reviewPayload)
            ->assertSessionHas('info');
        $this->assertDatabaseHas('remitova_project_briefs', ['id' => $otherId, 'status' => 'reviewing']);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $customer->id, 'title' => 'Project brief under review', 'category' => 'projects',
        ]);

        $this->get(route('admin.remitova.operations', ['project_q' => 'PRJ-'.$matchingId]))
            ->assertOk()->assertSee('Needle Website Refresh')->assertDontSee('Separate Mobile Build');

        $formulaBriefId = $this->makeBrief($tenantId, $customer->id);
        DB::table('remitova_project_briefs')->where('id', $formulaBriefId)->update([
            'title' => '=1+1', 'status' => 'reviewing',
        ]);
        $heldBriefId = $this->makeBrief($tenantId, $customer->id);
        DB::table('remitova_project_briefs')->where('id', $heldBriefId)->update([
            'title' => 'Held Filter Exclusion', 'status' => 'accepted',
        ]);
        $export = $this->get(route('admin.remitova.operations.projects.export', [
            'project_status' => 'reviewing', 'project_sort' => 'title',
        ]));
        $export->assertDownload('remitova-projects-'.today()->format('Ymd').'.csv')
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csvContent = $export->streamedContent();
        $this->assertStringContainsString("'=1+1", $csvContent);
        $this->assertStringContainsString('Needle Website Refresh', $csvContent);
        $this->assertStringNotContainsString('Held Filter Exclusion', $csvContent);
        $this->assertDatabaseHas('remitova_audit_logs', [
            'user_id' => $admin->id, 'tenant_id' => $tenantId, 'action' => 'project_briefs.csv_export_requested',
        ]);
        $this->actingAs($customer)->get(route('admin.remitova.operations.projects.export'))->assertForbidden();
    }

    public function test_customer_project_progress_marks_overdue_open_milestones(): void
    {
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $briefId = $this->makeBrief($tenantId, $customer->id);
        foreach ([['Past due', 'pending'], ['Complete', 'completed']] as $index => [$title, $status]) {
            DB::table('remitova_project_milestones')->insert([
                'tenant_id' => $tenantId, 'project_brief_id' => $briefId, 'title' => $title,
                'status' => $status, 'due_at' => today()->subDay()->toDateString(),
                'sort_order' => $index, 'created_by' => $admin->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->actingAs($customer)->get('/portal/projects')->assertOk()
            ->assertSee('1 of 2 milestones completed')->assertSee('50% (planning indicator only)')
            ->assertSee('Past due')->assertSee('Overdue');
    }

    public function test_due_milestone_reminders_are_once_per_recipient_and_skip_cancelled_work(): void
    {
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $briefId = $this->makeBrief($tenantId, $customer->id);
        DB::table('remitova_project_briefs')->where('id', $briefId)->update(['assigned_to' => $admin->id]);
        foreach ([
            ['Upcoming', today()->addDays(2)->toDateString(), 'pending'],
            ['Late', today()->subDay()->toDateString(), 'in_progress'],
            ['Already complete', today()->subDay()->toDateString(), 'completed'],
        ] as $index => [$title, $dueAt, $status]) {
            DB::table('remitova_project_milestones')->insert([
                'tenant_id' => $tenantId, 'project_brief_id' => $briefId, 'title' => $title,
                'status' => $status, 'due_at' => $dueAt, 'sort_order' => $index,
                'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $cancelledBriefId = $this->makeBrief($tenantId, $customer->id);
        DB::table('remitova_project_briefs')->where('id', $cancelledBriefId)->update(['delivery_status' => 'cancelled']);
        DB::table('remitova_project_milestones')->insert([
            'tenant_id' => $tenantId, 'project_brief_id' => $cancelledBriefId, 'title' => 'Cancelled milestone',
            'status' => 'pending', 'due_at' => today()->subDay()->toDateString(),
            'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $reminders = app(ProjectMilestoneReminderService::class);
        $this->assertSame(4, $reminders->sendDueReminders());
        $this->assertSame(0, $reminders->sendDueReminders());
        $this->assertSame(4, DB::table('remitova_project_milestone_reminders')->count());
        $this->assertSame(2, DB::table('user_notifications')->where('user_id', $customer->id)
            ->whereIn('title', ['Project milestone due soon', 'Project milestone overdue'])->count());
        $this->assertSame(2, DB::table('user_notifications')->where('user_id', $admin->id)
            ->whereIn('title', ['Project milestone due soon', 'Project milestone overdue'])->count());
        $this->assertDatabaseMissing('remitova_project_milestone_reminders', ['project_brief_id' => $cancelledBriefId]);
    }

    public function test_admin_can_reorder_milestones_with_tenant_scoping_and_audit(): void
    {
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $briefId = $this->makeBrief($tenantId, $customer->id);
        $firstId = DB::table('remitova_project_milestones')->insertGetId([
            'tenant_id' => $tenantId, 'project_brief_id' => $briefId, 'title' => 'Discovery',
            'status' => 'pending', 'sort_order' => 0, 'created_by' => $admin->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $secondId = DB::table('remitova_project_milestones')->insertGetId([
            'tenant_id' => $tenantId, 'project_brief_id' => $briefId, 'title' => 'Build',
            'status' => 'pending', 'sort_order' => 1, 'created_by' => $admin->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('admin.remitova.operations.project-milestones.move', $secondId), [
            'direction' => 'up',
        ])->assertSessionHas('success');
        $this->assertSame([$secondId, $firstId], DB::table('remitova_project_milestones')
            ->where('project_brief_id', $briefId)->orderBy('sort_order')->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseHas('remitova_audit_logs', [
            'user_id' => $admin->id, 'action' => 'project_milestone.reordered', 'subject_id' => $secondId,
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $customer->id, 'title' => 'Project milestone order updated', 'category' => 'projects',
        ]);
        $this->post(route('admin.remitova.operations.project-milestones.move', $secondId), ['direction' => 'up'])
            ->assertSessionHas('info');
        $this->assertSame(1, DB::table('remitova_audit_logs')->where('action', 'project_milestone.reordered')->count());
        $this->post(route('admin.remitova.operations.project-milestones.move', $secondId), ['direction' => 'sideways'])
            ->assertSessionHasErrors('direction');
    }

    public function test_customer_milestone_feedback_is_scoped_idempotent_and_version_specific(): void
    {
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $otherCustomer = $this->makeUser($tenantId, 'user');
        $briefId = $this->makeBrief($tenantId, $customer->id);
        $milestoneId = DB::table('remitova_project_milestones')->insertGetId([
            'tenant_id' => $tenantId, 'project_brief_id' => $briefId, 'title' => 'Search rollout',
            'description' => 'First version delivered.', 'status' => 'completed',
            'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $firstKey = (string) Str::uuid();
        $payload = [
            'decision' => 'changes_requested', 'revision' => 1,
            'note' => 'Please include the agreed search filters.', 'idempotency_key' => $firstKey,
        ];

        $this->actingAs($otherCustomer)->post(route('remitova.project-milestones.feedback', $milestoneId), $payload)
            ->assertNotFound();
        $this->actingAs($customer)->post(route('remitova.project-milestones.feedback', $milestoneId), [
            ...$payload, 'note' => '', 'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('note');
        $this->post(route('remitova.project-milestones.feedback', $milestoneId), $payload)
            ->assertSessionHas('success');
        $this->post(route('remitova.project-milestones.feedback', $milestoneId), $payload)->assertSessionHas('info');
        $this->post(route('remitova.project-milestones.feedback', $milestoneId), [
            ...$payload, 'note' => 'Different content with the same key.',
        ])->assertSessionHasErrors('idempotency_key');
        $this->post(route('remitova.project-milestones.feedback', $milestoneId), [
            'decision' => 'approved', 'revision' => 2, 'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('revision');
        $this->assertSame(1, DB::table('remitova_project_milestone_feedback')->where('milestone_id', $milestoneId)->count());
        $this->assertSame(1, DB::table('remitova_project_milestone_versions')->where('milestone_id', $milestoneId)->count());
        $this->assertDatabaseHas('remitova_project_milestone_feedback', [
            'milestone_id' => $milestoneId, 'user_id' => $customer->id,
            'milestone_revision' => 1, 'decision' => 'changes_requested',
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $admin->id, 'title' => 'Milestone feedback received', 'category' => 'projects',
        ]);

        $this->actingAs($admin)->patch(route('admin.remitova.operations.project-milestones.update', $milestoneId), [
            'title' => 'Search rollout', 'description' => 'Search filters have been added.',
            'status' => 'completed',
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $customer->id, 'title' => 'Revised milestone ready for review', 'category' => 'projects',
        ]);

        $this->actingAs($customer)->get('/portal/projects')->assertOk()
            ->assertSee('Please include the agreed search filters.')
            ->assertSee('Approve this milestone version')->assertSee('version 1');
        $this->post(route('remitova.project-milestones.feedback', $milestoneId), [
            'decision' => 'approved', 'revision' => 2, 'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('remitova_project_milestone_feedback', [
            'milestone_id' => $milestoneId, 'milestone_revision' => 2, 'decision' => 'approved',
        ]);
        $this->actingAs($customer)->get('/portal/projects')->assertOk()->assertSee('Approved');

        DB::table('remitova_project_briefs')->where('id', $briefId)->update([
            'status' => 'completed', 'delivery_status' => 'completed',
        ]);
        $finalMilestoneId = DB::table('remitova_project_milestones')->insertGetId([
            'tenant_id' => $tenantId, 'project_brief_id' => $briefId, 'title' => 'Launch handover',
            'description' => 'Handover notes delivered.', 'status' => 'completed',
            'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->post(route('remitova.project-milestones.feedback', $finalMilestoneId), [
            'decision' => 'approved', 'revision' => 1, 'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('remitova_project_milestone_feedback', [
            'milestone_id' => $finalMilestoneId, 'decision' => 'approved', 'milestone_revision' => 1,
        ]);
        $this->assertDatabaseMissing('remitova_invoices', ['user_id' => $customer->id]);
        $this->assertDatabaseMissing('remitova_orders', ['user_id' => $customer->id]);
    }

    public function test_project_delivery_lifecycle_has_audited_idempotent_transitions_after_quote_acceptance(): void
    {
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $briefId = $this->makeBrief($tenantId, $customer->id);
        $unacceptedBriefId = $this->makeBrief($tenantId, $customer->id);
        DB::table('remitova_project_briefs')->where('id', $unacceptedBriefId)->update(['status' => 'submitted']);
        $this->actingAs($admin)->post(route('admin.remitova.operations.project-briefs.delivery-status', $unacceptedBriefId), [
            'to_status' => 'in_progress', 'expected_status' => 'not_started', 'note' => '',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('to_status');
        $this->assertDatabaseCount('remitova_project_lifecycle_events', 0);
        $key = (string) Str::uuid();

        $this->post(route('admin.remitova.operations.project-briefs.delivery-status', $briefId), [
            'to_status' => 'in_progress', 'expected_status' => 'not_started', 'note' => 'Kickoff is scheduled.',
            'idempotency_key' => $key,
        ])->assertSessionHas('success');
        $this->post(route('admin.remitova.operations.project-briefs.delivery-status', $briefId), [
            'to_status' => 'in_progress', 'expected_status' => 'not_started', 'note' => 'Kickoff is scheduled.',
            'idempotency_key' => $key,
        ])->assertSessionHas('info');
        $this->assertSame(1, DB::table('remitova_project_lifecycle_events')->where('project_brief_id', $briefId)->count());
        $this->assertSame(1, DB::table('remitova_audit_logs')->where('action', 'project_delivery.status_changed')->count());
        $this->assertSame(1, DB::table('user_notifications')->where('user_id', $customer->id)->where('title', 'Project delivery status updated')->count());

        $this->post(route('admin.remitova.operations.project-briefs.delivery-status', $briefId), [
            'to_status' => 'on_hold', 'expected_status' => 'in_progress', 'note' => 'Waiting for content approval.',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHas('success');
        $this->post(route('admin.remitova.operations.project-briefs.delivery-status', $briefId), [
            'to_status' => 'completed', 'expected_status' => 'on_hold', 'note' => '',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('to_status');
        $this->post(route('admin.remitova.operations.project-briefs.delivery-status', $briefId), [
            'to_status' => 'in_progress', 'expected_status' => 'on_hold', 'note' => 'Approval received.',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHas('success');
        $this->post(route('admin.remitova.operations.project-briefs.delivery-status', $briefId), [
            'to_status' => 'completed', 'expected_status' => 'in_progress', 'note' => 'All agreed work is handed over.',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('remitova_project_briefs', ['id' => $briefId, 'status' => 'accepted', 'delivery_status' => 'completed']);
        $this->assertSame(4, DB::table('remitova_project_lifecycle_events')->where('project_brief_id', $briefId)->count());
        $this->post(route('admin.remitova.operations.project-briefs.delivery-status', $briefId), [
            'to_status' => 'cancelled', 'expected_status' => 'completed', 'note' => 'Late change',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('to_status');
        $this->actingAs($customer)->get('/portal/projects')->assertOk()
            ->assertSee('Delivery lifecycle')->assertSee('Completed')
            ->assertSee('Kickoff is scheduled.')->assertSee('All agreed work is handed over.');
        $this->assertDatabaseMissing('remitova_invoices', ['user_id' => $customer->id]);
        $this->assertDatabaseMissing('remitova_orders', ['user_id' => $customer->id]);
    }

    public function test_unscanned_and_infected_milestone_files_stay_quarantined_until_a_clean_scan(): void
    {
        Storage::fake('local');
        config(['remitova_files.scanning_enabled' => false]);
        app()->forgetInstance(ProjectFileMalwareScanner::class);
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $briefId = $this->makeBrief($tenantId, $customer->id);
        $milestoneId = DB::table('remitova_project_milestones')->insertGetId([
            'tenant_id' => $tenantId, 'project_brief_id' => $briefId, 'title' => 'Security handoff',
            'status' => 'in_progress', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('admin.remitova.operations.project-milestones.files.store', $milestoneId), [
            'files' => [UploadedFile::fake()->create('awaiting-scan.pdf', 10, 'application/pdf')],
        ])->assertSessionHas('warning');
        $pending = DB::table('remitova_project_milestone_files')->where('milestone_id', $milestoneId)->first();
        $this->assertSame('pending', $pending->scan_status);
        $this->actingAs($customer)->get('/portal/projects')->assertOk()->assertDontSee('Download awaiting-scan.pdf');
        $this->get(route('remitova.project-milestones.files.download', [$milestoneId, $pending->id]))->assertNotFound();

        $this->useScannerResult('clean');
        $this->actingAs($admin)->post(route('admin.remitova.operations.project-milestones.files.scan', [$milestoneId, $pending->id]))
            ->assertSessionHas('success');
        $this->assertDatabaseHas('remitova_project_milestone_files', ['id' => $pending->id, 'scan_status' => 'clean']);
        $this->actingAs($customer)->get('/portal/projects')->assertOk()->assertSee('Download awaiting-scan.pdf');
        $this->get(route('remitova.project-milestones.files.download', [$milestoneId, $pending->id]))
            ->assertOk()->assertDownload('awaiting-scan.pdf');

        $this->useScannerResult('infected');
        $this->actingAs($admin)->post(route('admin.remitova.operations.project-milestones.files.replace', [$milestoneId, $pending->id]), [
            'file' => UploadedFile::fake()->create('infected-replacement.pdf', 9, 'application/pdf'),
        ])->assertSessionHasErrors('file');
        $this->assertDatabaseHas('remitova_project_milestone_files', ['id' => $pending->id, 'deleted_at' => null, 'scan_status' => 'clean']);
        $this->assertSame(1, DB::table('remitova_project_milestone_files')->where('milestone_id', $milestoneId)->count());
        $this->actingAs($admin)->post(route('admin.remitova.operations.project-milestones.files.store', $milestoneId), [
            'files' => [UploadedFile::fake()->create('flagged.pdf', 12, 'application/pdf')],
        ])->assertSessionHas('warning');
        $infected = DB::table('remitova_project_milestone_files')->where('milestone_id', $milestoneId)
            ->where('original_name', 'flagged.pdf')->first();
        $this->assertSame('infected', $infected->scan_status);
        $this->actingAs($customer)->get('/portal/projects')->assertOk()->assertDontSee('Download flagged.pdf');
        $this->get(route('remitova.project-milestones.files.download', [$milestoneId, $infected->id]))->assertNotFound();
    }

    public function test_pending_milestone_file_can_be_restored_and_replaced_with_audited_versions(): void
    {
        $this->useScannerResult('clean');
        Storage::fake('local');
        $tenantId = $this->tenantId();
        $admin = $this->makeUser($tenantId, 'admin');
        $customer = $this->makeUser($tenantId, 'user');
        $briefId = $this->makeBrief($tenantId, $customer->id);
        $milestoneId = DB::table('remitova_project_milestones')->insertGetId([
            'tenant_id' => $tenantId, 'project_brief_id' => $briefId, 'title' => 'Design handoff',
            'status' => 'in_progress', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->post(route('admin.remitova.operations.project-milestones.files.store', $milestoneId), [
            'files' => [UploadedFile::fake()->create('design-v1.pdf', 20, 'application/pdf')],
        ])->assertSessionHas('success');
        $original = DB::table('remitova_project_milestone_files')->where('milestone_id', $milestoneId)->first();
        Storage::disk('local')->assertExists($original->storage_path);
        $this->assertSame(1, (int) $original->version);

        // Simulate a soft-deleted file whose physical cleanup failed, so restoration is still safe.
        DB::table('remitova_project_milestone_files')->where('id', $original->id)->update([
            'deleted_at' => now(), 'deleted_by' => $admin->id, 'cleanup_claimed_at' => null,
        ]);
        $this->post(route('admin.remitova.operations.project-milestones.files.restore', [$milestoneId, $original->id]))
            ->assertSessionHas('success');
        $restored = DB::table('remitova_project_milestone_files')->where('id', $original->id)->first();
        $this->assertNull($restored->deleted_at);
        $this->assertNull($restored->deleted_by);
        $this->assertDatabaseHas('remitova_audit_logs', [
            'action' => 'project_milestone.file_restored', 'subject_type' => 'project_milestone', 'subject_id' => $milestoneId,
        ]);

        $this->post(route('admin.remitova.operations.project-milestones.files.replace', [$milestoneId, $original->id]), [
            'file' => UploadedFile::fake()->create('design-v2.pdf', 30, 'application/pdf'),
        ])->assertSessionHas('success');
        $replacement = DB::table('remitova_project_milestone_files')->where('replaces_file_id', $original->id)->first();
        $this->assertNotNull($replacement);
        $this->assertSame(2, (int) $replacement->version);
        $this->assertSame($original->id, (int) $replacement->replaces_file_id);
        $this->assertNull($replacement->deleted_at);
        $archivedOriginal = DB::table('remitova_project_milestone_files')->where('id', $original->id)->first();
        $this->assertNotNull($archivedOriginal->deleted_at);
        $this->assertNotNull($archivedOriginal->storage_deleted_at);
        Storage::disk('local')->assertMissing($original->storage_path);
        Storage::disk('local')->assertExists($replacement->storage_path);
        $this->assertDatabaseHas('remitova_audit_logs', [
            'action' => 'project_milestone.file_replaced', 'subject_type' => 'project_milestone', 'subject_id' => $milestoneId,
        ]);

        $this->actingAs($customer)->get('/portal/projects')->assertOk()
            ->assertSee('Download design-v2.pdf')->assertDontSee('Download design-v1.pdf');
        $this->get(route('remitova.project-milestones.files.download', [$milestoneId, $replacement->id]))
            ->assertOk()->assertDownload('design-v2.pdf');
        $this->actingAs($admin)->post(route('admin.remitova.operations.project-milestones.files.restore', [$milestoneId, $original->id]))
            ->assertSessionHasErrors('file');
        $this->assertSame(1, DB::table('remitova_project_milestone_files')->where('milestone_id', $milestoneId)->whereNull('deleted_at')->count());
    }

    public function test_operator_cannot_update_a_milestone_from_another_tenant(): void
    {
        $activeTenant = $this->tenantId();
        $otherTenant = DB::table('tenants')->insertGetId([
            'uuid' => (string) Str::uuid(), 'name' => 'Other tenant', 'slug' => 'other-'.Str::lower(Str::random(8)),
            'country_code' => 'GB', 'country_name' => 'United Kingdom', 'primary_domain' => 'other-'.Str::lower(Str::random(8)).'.example.test',
            'is_primary' => false, 'status' => 'active', 'subscription_plan' => 'default',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherCustomer = $this->makeUser($otherTenant, 'user');
        $briefId = $this->makeBrief($otherTenant, $otherCustomer->id);
        $milestoneId = DB::table('remitova_project_milestones')->insertGetId([
            'tenant_id' => $otherTenant, 'project_brief_id' => $briefId, 'title' => 'Private milestone',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $admin = $this->makeUser($activeTenant, 'admin');

        $this->actingAs($admin)->patch(route('admin.remitova.operations.project-milestones.update', $milestoneId), [
            'title' => 'Tampered', 'status' => 'completed',
        ])->assertNotFound();

        $this->assertDatabaseHas('remitova_project_milestones', [
            'id' => $milestoneId, 'tenant_id' => $otherTenant, 'title' => 'Private milestone', 'status' => 'pending',
        ]);
    }
}
