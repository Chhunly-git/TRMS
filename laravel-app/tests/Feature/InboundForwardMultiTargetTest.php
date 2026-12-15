<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\DocumentWorkflowConfig;
use App\Models\InboundDocument;
use App\Models\InboundDocumentAssignment;
use App\Models\InboundDocumentMovement;
use App\Models\Office;
use App\Models\Position;
use App\Models\User;
use App\Services\StorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Inbound document forwarding to several target types at once
 * (Department + Office + Officer + Working Group in one forward).
 */
class InboundForwardMultiTargetTest extends TestCase
{
    use RefreshDatabase;

    private Department $deptA;
    private Department $deptB;
    private Office $officeA1;
    private User $dg;
    private User $deputyDg;     // Position level 2 (super sender)
    private User $deptAHead;    // Level 3 in Dept A
    private User $deptBHead;    // Level 3 in Dept B
    private User $officeA1Head; // Level 6 in Office A1
    private User $officerA;     // Level 9 in Office A1
    private User $officerB;     // Level 9 in Dept B

    protected function setUp(): void
    {
        parent::setUp();

        // Never call the real Telegram API from tests
        Http::fake();
        Storage::fake(StorageService::diskName());

        $this->deptA = Department::create(['code' => 'DA', 'name_kh' => 'នាយកដ្ឋាន ក', 'name_en' => 'Dept A']);
        $this->deptB = Department::create(['code' => 'DB', 'name_kh' => 'នាយកដ្ឋាន ខ', 'name_en' => 'Dept B']);
        $this->officeA1 = Office::create(['code' => 'OA1', 'department_id' => $this->deptA->id, 'name_kh' => 'ការិយាល័យ ក១', 'name_en' => 'Office A1']);

        $posDg = Position::create(['title_kh' => 'អគ្គនាយក', 'title_en' => 'DG', 'level' => 1]);
        $posDeputyDg = Position::create(['title_kh' => 'អគ្គនាយករង', 'title_en' => 'Deputy DG', 'level' => 2]);
        $posDeptHead = Position::create(['title_kh' => 'ប្រធាននាយកដ្ឋាន', 'title_en' => 'Director', 'level' => 3]);
        $posOfficeHead = Position::create(['title_kh' => 'ប្រធានការិយាល័យ', 'title_en' => 'Head of Office', 'level' => 6]);
        $posOfficer = Position::create(['title_kh' => 'មន្ត្រី', 'title_en' => 'Officer', 'level' => 9]);

        $this->dg = $this->makeUser($posDg);
        $this->deputyDg = $this->makeUser($posDeputyDg);
        $this->deptAHead = $this->makeUser($posDeptHead, $this->deptA);
        $this->deptBHead = $this->makeUser($posDeptHead, $this->deptB);
        $this->officeA1Head = $this->makeUser($posOfficeHead, $this->deptA, $this->officeA1);
        $this->officerA = $this->makeUser($posOfficer, $this->deptA, $this->officeA1);
        $this->officerB = $this->makeUser($posOfficer, $this->deptB);
    }

    private function makeUser(Position $position, ?Department $dept = null, ?Office $office = null): User
    {
        return User::factory()->create([
            'position_id' => $position->id,
            'department_id' => $dept?->id,
            'office_id' => $office?->id,
            'level' => 'USER',
            'status' => 'ACTIVE',
        ]);
    }

    /**
     * A document the DG has already dispatched to one top-level target.
     */
    private function dispatchedDocTo(string $targetType, array $target): array
    {
        $doc = InboundDocument::create([
            'title' => 'លិខិតសាកល្បង',
            'received_date' => now()->toDateString(),
            'received_time' => now()->toTimeString(),
            'deliverer_name' => 'អ្នកដឹក',
            'sender_organization' => 'ក្រសួង',
            'registered_by' => $this->dg->id,
            'is_response_required' => false,
            'status' => 'DISPATCHED',
            'dispatched_at' => now(),
            'dispatched_by' => $this->dg->id,
            'target_type' => $targetType === 'USER' ? 'OFFICER' : $targetType,
            'target_user_id' => $target['user_id'] ?? null,
            'target_department_id' => $target['department_id'] ?? null,
            'target_office_id' => $target['office_id'] ?? null,
        ]);

        $top = InboundDocumentAssignment::create(array_merge([
            'inbound_document_id' => $doc->id,
            'assigned_by' => $this->dg->id,
            'target_type' => $targetType,
            'status' => 'PENDING',
        ], $target));

        return [$doc, $top];
    }

    private function forward(User $as, InboundDocument $doc, array $payload)
    {
        Sanctum::actingAs($as);
        return $this->postJson("/api/inbound-documents/{$doc->id}/forward", $payload);
    }

    // ---------------------------------------------------------------------
    // Mixing target types
    // ---------------------------------------------------------------------

    public function test_level2_can_forward_to_department_office_and_officer_at_once(): void
    {
        [$doc, $top] = $this->dispatchedDocTo('USER', ['user_id' => $this->deputyDg->id]);

        $res = $this->forward($this->deputyDg, $doc, [
            'target_type' => 'MULTIPLE',
            'department_ids' => [$this->deptB->id],
            'office_ids' => [$this->officeA1->id],
            'user_ids' => [$this->officerB->id],
            'forwarding_notes' => 'សូមពិនិត្យ',
        ]);

        $res->assertStatus(200);

        $children = InboundDocumentAssignment::where('parent_assignment_id', $top->id)->get();
        $this->assertCount(3, $children);
        $this->assertEqualsCanonicalizing(['DEPARTMENT', 'OFFICE', 'USER'], $children->pluck('target_type')->all());
        $this->assertTrue($children->every(fn($a) => $a->status === 'PENDING' && (int) $a->assigned_by === $this->deputyDg->id));

        $this->assertSame('IN_PROGRESS', $top->fresh()->status);
        $this->assertSame('MULTIPLE', $doc->fresh()->target_type);

        $movement = InboundDocumentMovement::where('inbound_document_id', $doc->id)->where('action', 'FORWARDED')->firstOrFail();
        $this->assertCount(3, $movement->meta['assignment_ids']);
    }

    public function test_user_with_send_type_all_can_mix_targets(): void
    {
        [$doc, $top] = $this->dispatchedDocTo('DEPARTMENT', ['department_id' => $this->deptA->id]);
        DocumentWorkflowConfig::create(['user_id' => $this->deptAHead->id, 'view_type' => 'ALL', 'send_type' => 'ALL']);

        $res = $this->forward($this->deptAHead, $doc, [
            'target_type' => 'MULTIPLE',
            'office_ids' => [$this->officeA1->id],
            'user_ids' => [$this->officerB->id],
        ]);

        $res->assertStatus(200);
        $this->assertSame(2, InboundDocumentAssignment::where('parent_assignment_id', $top->id)->count());
    }

    public function test_department_scoped_user_can_mix_offices_and_officers_inside_own_department(): void
    {
        [$doc, $top] = $this->dispatchedDocTo('DEPARTMENT', ['department_id' => $this->deptA->id]);
        DocumentWorkflowConfig::create(['user_id' => $this->deptAHead->id, 'view_type' => 'DEPARTMENT', 'send_type' => 'DEPARTMENT']);

        $res = $this->forward($this->deptAHead, $doc, [
            'target_type' => 'MULTIPLE',
            'office_ids' => [$this->officeA1->id],
            'user_ids' => [$this->officerA->id],
        ]);

        $res->assertStatus(200);
        $this->assertSame(2, InboundDocumentAssignment::where('parent_assignment_id', $top->id)->count());
        $this->assertSame('IN_PROGRESS', $top->fresh()->status);
    }

    public function test_user_without_workflow_config_can_send_to_several_offices_of_own_department(): void
    {
        $officeA2 = Office::create(['code' => 'OA2', 'department_id' => $this->deptA->id, 'name_kh' => 'ការិយាល័យ ក២', 'name_en' => 'Office A2']);
        [$doc, $top] = $this->dispatchedDocTo('DEPARTMENT', ['department_id' => $this->deptA->id]);

        $res = $this->forward($this->deptAHead, $doc, [
            'target_type' => 'OFFICE',
            'office_ids' => [$this->officeA1->id, $officeA2->id],
        ]);

        $res->assertStatus(200);
        $this->assertSame(2, InboundDocumentAssignment::where('parent_assignment_id', $top->id)->count());
    }

    public function test_user_without_workflow_config_cannot_send_to_office_of_another_department(): void
    {
        $officeB1 = Office::create(['code' => 'OB1', 'department_id' => $this->deptB->id, 'name_kh' => 'ការិយាល័យ ខ១', 'name_en' => 'Office B1']);
        [$doc, $top] = $this->dispatchedDocTo('DEPARTMENT', ['department_id' => $this->deptA->id]);

        $res = $this->forward($this->deptAHead, $doc, [
            'target_type' => 'MULTIPLE',
            'office_ids' => [$this->officeA1->id, $officeB1->id],
        ]);

        $res->assertStatus(422);
        $this->assertSame(0, InboundDocumentAssignment::where('parent_assignment_id', $top->id)->count());
    }

    public function test_officer_targets_must_be_lower_rank_even_with_send_type_all(): void
    {
        [$doc, $top] = $this->dispatchedDocTo('DEPARTMENT', ['department_id' => $this->deptA->id]);
        DocumentWorkflowConfig::create(['user_id' => $this->deptAHead->id, 'view_type' => 'ALL', 'send_type' => 'ALL']);

        // Dept B head has the same rank (level 3) -> not allowed for inbound downward forwarding
        $res = $this->forward($this->deptAHead, $doc, [
            'target_type' => 'OFFICER',
            'user_ids' => [$this->deptBHead->id],
        ]);

        $res->assertStatus(422);
        $this->assertSame(0, InboundDocumentAssignment::where('parent_assignment_id', $top->id)->count());
    }

    public function test_custom_department_scope_covers_offices_and_officers_below_it(): void
    {
        [$doc, $top] = $this->dispatchedDocTo('USER', ['user_id' => $this->deputyDg->id]);
        // Deputy DG in charge of Dept A only (offices/officers below are NOT listed explicitly)
        DocumentWorkflowConfig::create([
            'user_id' => $this->deputyDg->id, 'view_type' => 'ALL', 'send_type' => 'CUSTOM',
            'send_dept_ids' => [$this->deptA->id], 'send_office_ids' => [], 'send_user_ids' => [],
        ]);

        $this->forward($this->deputyDg, $doc, [
            'target_type' => 'MULTIPLE',
            'department_ids' => [$this->deptA->id],
            'office_ids' => [$this->officeA1->id],
            'user_ids' => [$this->officerA->id],
        ])->assertStatus(200);

        $this->assertSame(3, InboundDocumentAssignment::where('parent_assignment_id', $top->id)->count());
    }

    public function test_custom_department_scope_does_not_reach_other_departments(): void
    {
        [$doc, $top] = $this->dispatchedDocTo('USER', ['user_id' => $this->deputyDg->id]);
        DocumentWorkflowConfig::create([
            'user_id' => $this->deputyDg->id, 'view_type' => 'ALL', 'send_type' => 'CUSTOM',
            'send_dept_ids' => [$this->deptA->id], 'send_office_ids' => [], 'send_user_ids' => [],
        ]);

        $this->forward($this->deputyDg, $doc, [
            'target_type' => 'OFFICER',
            'user_ids' => [$this->officerB->id], // Dept B
        ])->assertStatus(403);

        $this->forward($this->deputyDg, $doc, [
            'target_type' => 'DEPARTMENT',
            'department_ids' => [$this->deptB->id],
        ])->assertStatus(403);

        $this->assertSame(0, InboundDocumentAssignment::where('parent_assignment_id', $top->id)->count());
    }

    public function test_restricted_user_single_type_forward_still_works(): void
    {
        [$doc, $top] = $this->dispatchedDocTo('DEPARTMENT', ['department_id' => $this->deptA->id]);
        DocumentWorkflowConfig::create(['user_id' => $this->deptAHead->id, 'view_type' => 'DEPARTMENT', 'send_type' => 'DEPARTMENT']);

        // Legacy single-target payload (what the old screen sends)
        $res = $this->forward($this->deptAHead, $doc, [
            'target_type' => 'OFFICE',
            'target_office_id' => $this->officeA1->id,
        ]);

        $res->assertStatus(200);
        $child = InboundDocumentAssignment::where('parent_assignment_id', $top->id)->firstOrFail();
        $this->assertSame('OFFICE', $child->target_type);
        $this->assertSame($this->officeA1->id, (int) $child->office_id);

        $fresh = $doc->fresh();
        $this->assertSame('OFFICE', $fresh->target_type);
        $this->assertSame($this->officeA1->id, (int) $fresh->target_office_id);
    }

    public function test_restricted_user_still_cannot_send_outside_own_department(): void
    {
        [$doc] = $this->dispatchedDocTo('DEPARTMENT', ['department_id' => $this->deptA->id]);
        DocumentWorkflowConfig::create(['user_id' => $this->deptAHead->id, 'view_type' => 'DEPARTMENT', 'send_type' => 'DEPARTMENT']);

        $res = $this->forward($this->deptAHead, $doc, [
            'target_type' => 'OFFICER',
            'user_ids' => [$this->officerB->id], // Dept B officer
        ]);

        $res->assertStatus(422);
    }

    public function test_forward_requires_at_least_one_target(): void
    {
        [$doc] = $this->dispatchedDocTo('USER', ['user_id' => $this->deputyDg->id]);

        $this->forward($this->deputyDg, $doc, ['target_type' => 'MULTIPLE'])->assertStatus(422);
        $this->assertSame(0, InboundDocumentMovement::where('inbound_document_id', $doc->id)->count());
    }

    public function test_single_type_forward_by_level2_keeps_single_target_type(): void
    {
        [$doc] = $this->dispatchedDocTo('USER', ['user_id' => $this->deputyDg->id]);

        $this->forward($this->deputyDg, $doc, [
            'target_type' => 'DEPARTMENT',
            'target_department_id' => $this->deptB->id,
        ])->assertStatus(200);

        $fresh = $doc->fresh();
        $this->assertSame('DEPARTMENT', $fresh->target_type);
        $this->assertSame($this->deptB->id, (int) $fresh->target_department_id);
    }

    // ---------------------------------------------------------------------
    // Overlapping targets (department + an officer inside that department)
    // ---------------------------------------------------------------------

    public function test_department_head_can_still_forward_when_an_officer_of_the_department_was_also_targeted(): void
    {
        [$doc] = $this->dispatchedDocTo('USER', ['user_id' => $this->deputyDg->id]);

        $this->forward($this->deputyDg, $doc, [
            'target_type' => 'MULTIPLE',
            'department_ids' => [$this->deptA->id],
            'user_ids' => [$this->officerA->id], // officer inside Dept A
        ])->assertStatus(200);

        $deptAssignment = InboundDocumentAssignment::where('inbound_document_id', $doc->id)
            ->where('target_type', 'DEPARTMENT')->firstOrFail();

        $this->forward($this->deptAHead, $doc, [
            'target_type' => 'OFFICE',
            'target_office_id' => $this->officeA1->id,
        ])->assertStatus(200);

        $officeAssignment = InboundDocumentAssignment::where('inbound_document_id', $doc->id)
            ->where('target_type', 'OFFICE')->firstOrFail();
        $this->assertSame($deptAssignment->id, (int) $officeAssignment->parent_assignment_id);
        $this->assertSame('IN_PROGRESS', $deptAssignment->fresh()->status);

        // Multi-branch document keeps MULTIPLE (child forward must not overwrite it)
        $this->assertSame('MULTIPLE', $doc->fresh()->target_type);
    }

    // ---------------------------------------------------------------------
    // Recall (all-or-nothing per forward)
    // ---------------------------------------------------------------------

    public function test_recall_of_untouched_mixed_forward_recalls_everything_and_allows_forwarding_again(): void
    {
        [$doc, $top] = $this->dispatchedDocTo('USER', ['user_id' => $this->deputyDg->id]);

        $this->forward($this->deputyDg, $doc, [
            'target_type' => 'MULTIPLE',
            'department_ids' => [$this->deptB->id],
            'user_ids' => [$this->officerA->id],
        ])->assertStatus(200);

        Sanctum::actingAs($this->deputyDg);
        $this->postJson("/api/inbound-documents/{$doc->id}/recall")->assertStatus(200);

        $this->assertSame(0, InboundDocumentAssignment::where('parent_assignment_id', $top->id)->count());
        $this->assertSame('PENDING', $top->fresh()->status);

        // Can forward again after recall
        $this->forward($this->deputyDg, $doc, [
            'target_type' => 'OFFICER',
            'user_ids' => [$this->officerB->id],
        ])->assertStatus(200);
    }

    public function test_recall_is_blocked_when_any_target_of_the_same_forward_has_progressed(): void
    {
        [$doc, $top] = $this->dispatchedDocTo('USER', ['user_id' => $this->deputyDg->id]);

        $this->forward($this->deputyDg, $doc, [
            'target_type' => 'MULTIPLE',
            'department_ids' => [$this->deptB->id],
            'user_ids' => [$this->officerA->id],
        ])->assertStatus(200);

        // Officer A acknowledges their part
        Sanctum::actingAs($this->officerA);
        $this->postJson("/api/inbound-documents/{$doc->id}/acknowledge")->assertStatus(200);

        // Deputy DG tries to recall -> blocked, nothing changed
        Sanctum::actingAs($this->deputyDg);
        $this->postJson("/api/inbound-documents/{$doc->id}/recall")->assertStatus(400);

        $children = InboundDocumentAssignment::where('parent_assignment_id', $top->id)->get();
        $this->assertCount(2, $children);
        $this->assertSame('PENDING', $children->firstWhere('target_type', 'DEPARTMENT')->status);
        $this->assertSame('ACKNOWLEDGED', $children->firstWhere('target_type', 'USER')->status);
    }

    // ---------------------------------------------------------------------
    // Completion
    // ---------------------------------------------------------------------

    public function test_document_completes_only_after_all_mixed_targets_acknowledge(): void
    {
        [$doc, $top] = $this->dispatchedDocTo('USER', ['user_id' => $this->deputyDg->id]);

        $this->forward($this->deputyDg, $doc, [
            'target_type' => 'MULTIPLE',
            'department_ids' => [$this->deptB->id],
            'office_ids' => [$this->officeA1->id],
            'user_ids' => [$this->officerB->id],
        ])->assertStatus(200);

        Sanctum::actingAs($this->deptBHead);
        $this->postJson("/api/inbound-documents/{$doc->id}/acknowledge")->assertStatus(200);
        $this->assertNotSame('COMPLETED', $doc->fresh()->status);

        Sanctum::actingAs($this->officeA1Head);
        $this->postJson("/api/inbound-documents/{$doc->id}/acknowledge")->assertStatus(200);
        $this->assertNotSame('COMPLETED', $doc->fresh()->status);
        $this->assertSame('IN_PROGRESS', $top->fresh()->status);

        Sanctum::actingAs($this->officerB);
        $this->postJson("/api/inbound-documents/{$doc->id}/acknowledge")->assertStatus(200);

        $this->assertSame('COMPLETED', $top->fresh()->status);
        $this->assertSame('COMPLETED', $doc->fresh()->status);
    }
}
