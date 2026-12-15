<?php

namespace Tests\Feature;

use App\Models\ActingAssignment;
use App\Models\Department;
use App\Models\InboundDocument;
use App\Models\InboundDocumentAssignment;
use App\Models\InboundDocumentMovement;
use App\Models\Position;
use App\Models\User;
use App\Services\StorageService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Acting / handover (ធ្វើការជំនួស) for Inbound documents.
 */
class ActingAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private Department $deptA;

    private User $admin;

    private User $registrar;

    private User $dg;

    private User $deputyDg1;

    private User $deputyDg2;

    private User $deptAHead;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Storage::fake(StorageService::diskName());

        $this->deptA = Department::create(['code' => 'DA', 'name_kh' => 'នាយកដ្ឋាន ក', 'name_en' => 'Dept A']);

        $posDg = Position::create(['title_kh' => 'អគ្គនាយក', 'title_en' => 'DG', 'level' => 1]);
        $posDeputyDg = Position::create(['title_kh' => 'អគ្គនាយករង', 'title_en' => 'Deputy DG', 'level' => 2]);
        $posDeptHead = Position::create(['title_kh' => 'ប្រធាននាយកដ្ឋាន', 'title_en' => 'Director', 'level' => 3]);
        $posOfficer = Position::create(['title_kh' => 'មន្ត្រី', 'title_en' => 'Officer', 'level' => 9]);

        $this->admin = User::factory()->create(['level' => 'ADMIN', 'status' => 'ACTIVE']);
        $this->registrar = $this->makeUser($posOfficer);
        $this->dg = $this->makeUser($posDg);
        $this->deputyDg1 = $this->makeUser($posDeputyDg);
        $this->deputyDg2 = $this->makeUser($posDeputyDg);
        $this->deptAHead = $this->makeUser($posDeptHead, $this->deptA);
        $this->officer = $this->makeUser($posOfficer, $this->deptA);
    }

    private function makeUser(Position $position, ?Department $dept = null): User
    {
        return User::factory()->create([
            'position_id' => $position->id,
            'department_id' => $dept?->id,
            'level' => 'USER',
            'status' => 'ACTIVE',
        ]);
    }

    private function act(User $actor, User $principal, array $extra = []): ActingAssignment
    {
        return ActingAssignment::create(array_merge([
            'acting_user_id' => $actor->id,
            'principal_user_id' => $principal->id,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(5),
            'created_by' => $this->admin->id,
        ], $extra));
    }

    /** A document dispatched to the DG as a direct officer target (DG still has to forward it). */
    private function docForDg(string $status = 'DISPATCHED'): InboundDocument
    {
        $doc = InboundDocument::create([
            'title' => 'លិខិតសាកល្បង',
            'received_date' => now()->toDateString(),
            'received_time' => now()->toTimeString(),
            'deliverer_name' => 'អ្នកដឹក',
            'sender_organization' => 'ក្រសួង',
            'registered_by' => $this->registrar->id,
            'is_response_required' => false,
            'status' => $status,
            'target_type' => 'OFFICER',
            'target_user_id' => $this->dg->id,
        ]);
        InboundDocumentAssignment::create([
            'inbound_document_id' => $doc->id,
            'assigned_by' => $this->registrar->id,
            'target_type' => 'USER',
            'user_id' => $this->dg->id,
            'status' => $status === 'COMPLETED' ? 'COMPLETED' : 'PENDING',
        ]);

        return $doc;
    }

    private function asActing(User $actor, User $principal): array
    {
        Sanctum::actingAs($actor);

        return ['X-Acting-For' => (string) $principal->id];
    }

    // ---------------------------------------------------------------------
    // Setup (Admin / workflow-setup permission only)
    // ---------------------------------------------------------------------

    public function test_admin_can_set_and_revoke_acting(): void
    {
        Sanctum::actingAs($this->admin);
        $res = $this->postJson('/api/manage/workflow-configs/acting', [
            'acting_user_id' => $this->deputyDg1->id,
            'principal_user_id' => $this->dg->id,
            'starts_at' => now()->toDateString(),
            'ends_at' => now()->addDays(3)->toDateString(),
        ]);
        $res->assertStatus(201);
        $id = $res->json('data.id');

        $this->getJson('/api/manage/workflow-configs/acting')->assertStatus(200)->assertJsonCount(1, 'data');

        $this->postJson("/api/manage/workflow-configs/acting/{$id}/revoke")->assertStatus(200);
        $this->assertNotNull(ActingAssignment::find($id)->revoked_at);
    }

    public function test_officer_without_workflow_setup_permission_cannot_set_acting(): void
    {
        Sanctum::actingAs($this->deptAHead);
        $this->postJson('/api/manage/workflow-configs/acting', [
            'acting_user_id' => $this->officer->id,
            'principal_user_id' => $this->deptAHead->id,
            'starts_at' => now()->toDateString(),
        ])->assertStatus(403);
    }

    public function test_officer_with_workflow_setup_permission_can_set_acting(): void
    {
        $this->deptAHead->update(['permissions' => ['inbound-documents', 'workflow-setup']]);
        Sanctum::actingAs($this->deptAHead);
        $this->postJson('/api/manage/workflow-configs/acting', [
            'acting_user_id' => $this->officer->id,
            'principal_user_id' => $this->deptAHead->id,
            'starts_at' => now()->toDateString(),
        ])->assertStatus(201);
    }

    public function test_admin_account_cannot_act_or_be_covered_and_no_self_or_loop(): void
    {
        Sanctum::actingAs($this->admin);
        $url = '/api/manage/workflow-configs/acting';
        $start = now()->toDateString();

        $this->postJson($url, ['acting_user_id' => $this->admin->id, 'principal_user_id' => $this->dg->id, 'starts_at' => $start])->assertStatus(422);
        $this->postJson($url, ['acting_user_id' => $this->dg->id, 'principal_user_id' => $this->dg->id, 'starts_at' => $start])->assertStatus(422);

        $this->act($this->deputyDg1, $this->dg);
        $this->postJson($url, ['acting_user_id' => $this->dg->id, 'principal_user_id' => $this->deputyDg1->id, 'starts_at' => $start])->assertStatus(422);
    }

    // ---------------------------------------------------------------------
    // Seeing documents while acting
    // ---------------------------------------------------------------------

    public function test_acting_user_sees_only_unfinished_documents_of_covered_person(): void
    {
        $open = $this->docForDg();
        $done = $this->docForDg('COMPLETED');
        $this->act($this->deputyDg1, $this->dg);

        $res = $this->withHeaders($this->asActing($this->deputyDg1, $this->dg))
            ->getJson('/api/inbound-documents?scope=all&per_page=50');
        $res->assertStatus(200);
        $ids = collect($res->json('data.data') ?? $res->json('data'))->pluck('id')->all();

        $this->assertContains($open->id, $ids);
        $this->assertNotContains($done->id, $ids);

        $this->withHeaders(['X-Acting-For' => (string) $this->dg->id])
            ->getJson("/api/inbound-documents/{$done->id}")->assertStatus(403);
    }

    public function test_mine_lists_direct_and_chained_principals(): void
    {
        $this->act($this->deputyDg1, $this->dg);
        $this->act($this->deputyDg2, $this->deputyDg1); // chain: deputyDg2 -> deputyDg1 -> DG

        Sanctum::actingAs($this->deputyDg2);
        $ids = collect($this->getJson('/api/acting/mine')->assertStatus(200)->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$this->deputyDg1->id, $this->dg->id], $ids);
    }

    // ---------------------------------------------------------------------
    // Acting on documents
    // ---------------------------------------------------------------------

    public function test_acting_user_forwards_with_covered_persons_rank_and_is_recorded(): void
    {
        $doc = $this->docForDg();
        $this->act($this->deputyDg1, $this->dg);

        // As DG (level 1) the deputy may forward to another deputy DG (same level as the deputy)
        $this->withHeaders($this->asActing($this->deputyDg1, $this->dg))
            ->postJson("/api/inbound-documents/{$doc->id}/forward", [
                'target_type' => 'OFFICER',
                'user_ids' => [$this->deputyDg2->id],
            ])->assertStatus(200);

        $child = InboundDocumentAssignment::where('inbound_document_id', $doc->id)
            ->where('user_id', $this->deputyDg2->id)->firstOrFail();
        $this->assertSame($this->dg->id, (int) $child->assigned_by);
        $this->assertSame($this->deputyDg1->id, (int) $child->acting_user_id);

        $movement = InboundDocumentMovement::where('inbound_document_id', $doc->id)->where('action', 'FORWARDED')->firstOrFail();
        $this->assertSame($this->dg->id, (int) $movement->user_id);
        $this->assertSame($this->deputyDg1->id, (int) $movement->acting_user_id);
    }

    public function test_same_forward_without_acting_is_blocked_by_rank_rule(): void
    {
        $doc = $this->docForDg();
        // deputyDg1 is directly assigned too, but forwarding as themselves to a same-rank user is not allowed
        InboundDocumentAssignment::create([
            'inbound_document_id' => $doc->id,
            'assigned_by' => $this->registrar->id,
            'target_type' => 'USER',
            'user_id' => $this->deputyDg1->id,
            'status' => 'PENDING',
        ]);

        Sanctum::actingAs($this->deputyDg1);
        $this->postJson("/api/inbound-documents/{$doc->id}/forward", [
            'target_type' => 'OFFICER',
            'user_ids' => [$this->deputyDg2->id],
        ])->assertStatus(422);
    }

    public function test_chained_acting_user_can_act_for_original_principal(): void
    {
        $doc = $this->docForDg();
        $this->act($this->deputyDg1, $this->dg);
        $this->act($this->deptAHead, $this->deputyDg1); // handover: deptAHead -> deputyDg1 -> DG

        $this->withHeaders($this->asActing($this->deptAHead, $this->dg))
            ->postJson("/api/inbound-documents/{$doc->id}/forward", [
                'target_type' => 'OFFICER',
                'user_ids' => [$this->officer->id],
            ])->assertStatus(200);
    }

    public function test_cannot_act_without_assignment_or_after_it_ended(): void
    {
        $doc = $this->docForDg();

        $this->withHeaders($this->asActing($this->deputyDg1, $this->dg))
            ->postJson("/api/inbound-documents/{$doc->id}/forward", ['user_ids' => [$this->officer->id]])
            ->assertStatus(403);

        $this->act($this->deputyDg1, $this->dg, ['starts_at' => now()->subDays(5), 'ends_at' => now()->subDay()]);
        $this->withHeaders($this->asActing($this->deputyDg1, $this->dg))
            ->postJson("/api/inbound-documents/{$doc->id}/forward", ['user_ids' => [$this->officer->id]])
            ->assertStatus(403);

        $this->assertSame(1, InboundDocumentAssignment::where('inbound_document_id', $doc->id)->count());
    }

    public function test_actions_outside_the_acting_list_are_refused(): void
    {
        $doc = $this->docForDg();
        $this->act($this->deputyDg1, $this->dg);

        $this->withHeaders($this->asActing($this->deputyDg1, $this->dg))
            ->deleteJson("/api/inbound-documents/{$doc->id}")
            ->assertStatus(403);
        $this->assertNotNull($doc->fresh());
    }

    // ---------------------------------------------------------------------
    // Telegram
    // ---------------------------------------------------------------------

    public function test_telegram_recipients_include_acting_users(): void
    {
        $this->dg->update(['telegram_chat_id' => '111']);
        $this->deputyDg1->update(['telegram_chat_id' => '222']);
        $this->act($this->deputyDg1, $this->dg);

        $ids = app(TelegramService::class)->withActingUsers([$this->dg])->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$this->dg->id, $this->deputyDg1->id], $ids);
    }
}
