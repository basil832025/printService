<?php

namespace Tests\Feature;

use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\PrintApiKey;
use App\Models\PrintTenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrintApiFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->seed(\Database\Seeders\PrintServiceBootstrapSeeder::class);
        $this->withToken('test-site');
        PrintApiKey::create([
            'tenant_id' => PrintTenant::firstOrFail()->id, 'key_type' => 'site',
            'key_prefix' => 'test-site', 'key_hash' => hash('sha256', 'test-site'),
            'scopes' => ['site:jobs:create'],
        ]);
    }

    public function test_site_key_routes_jobs_to_one_agent_and_preserves_pending_targets(): void
    {
        $first = PrintAgent::firstOrFail();
        $second = PrintAgent::create(['name' => 'Second', 'machine_uid' => 'second', 'tenant_id' => $first->tenant_id]);
        $user = User::factory()->create(['tenant_id' => $first->tenant_id]);
        $this->actingAs($user)->withoutVite();
        $this->post(route('api-keys.store-site'), ['target_agent_id' => $second->id])->assertSessionHas('new_site_api_key');
        $this->withToken(session('new_site_api_key'));
        $key = PrintApiKey::where('target_agent_id', $second->id)->firstOrFail();
        $this->get(route('api-keys.index'))->assertOk()->assertSee('Second');
        $payload = [
            'printer_selector' => 'Order', 'job_type' => 'raw', 'content_type' => 'text/plain',
            'payload' => 'test', 'idempotency_key' => 'same', 'target_agent_id' => $first->id,
        ];
        $job = $this->postJson('/api/print/v1/jobs', $payload)->assertOk()->json('job_id');
        $this->patch(route('api-keys.target', $key), ['target_agent_id' => $first->id])->assertRedirect();
        $path = '/api/print/v1/agents/next';
        $this->withHeaders($this->signedHeaders('GET', $path, ''))->get($path)->assertOk()->assertJsonPath('job', null);
        PrintJob::findOrFail($job)->update(['status' => 'retry_wait', 'next_retry_at' => now()->subMinute()]);
        $this->get($path)->assertOk()->assertJsonPath('job', null);
        $new = $this->postJson('/api/print/v1/jobs', $payload)->assertOk()->json('job_id');
        $this->assertNotSame($job, $new);
        $this->get($path)->assertOk()->assertJsonPath('job.job_id', $new);
        $this->assertDatabaseHas('print_jobs', ['id' => $job, 'target_agent_id' => $second->id, 'status' => 'retry_wait']);
        $this->get(route('jobs.index'))->assertOk()->assertSee('Second');
        PrintApiKey::create([
            'tenant_id' => $second->tenant_id, 'key_type' => 'agent', 'agent_id' => $second->id,
            'key_prefix' => 'agent-two', 'key_hash' => hash('sha256', 'agent-two'),
            'scopes' => ['agent:poll', 'agent:ack', 'agent:fail', 'agent:heartbeat'],
        ]);
        $this->withHeaders($this->signedHeaders('GET', $path, '', 'agent-two'))
            ->get($path)->assertOk()->assertJsonPath('job.job_id', $job);
    }

    public function test_cannot_route_to_another_tenant(): void
    {
        $tenant = PrintTenant::create(['name' => 'Other', 'code' => 'other']);
        $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id]));
        $this->post(route('api-keys.store-site'), ['target_agent_id' => PrintAgent::firstOrFail()->id])
            ->assertSessionHasErrors('target_agent_id');
        $this->patch(route('api-keys.target', PrintApiKey::where('key_type', 'site')->firstOrFail()), ['target_agent_id' => null])
            ->assertForbidden();
    }

    public function test_key_usage_label_and_revocation_visibility(): void
    {
        $key = PrintApiKey::where('key_type', 'site')->firstOrFail();
        $this->assertStringContainsString('Не використовувався', $key->usageStatus());
        $key->forceFill(['tracked_since_creation' => false])->save();
        $this->assertStringContainsString('Немає даних', $key->usageStatus());
        $this->withToken('invalid')->postJson('/api/print/v1/jobs', [])->assertUnauthorized();
        $this->assertNull($key->fresh()->last_used_at);
        $this->withToken('test-site')->postJson('/api/print/v1/jobs', [
            'printer_selector' => 'Order', 'content_type' => 'text/plain', 'job_type' => 'raw', 'payload' => 'test',
        ])->assertOk();
        $this->assertStringContainsString('5 хв', $key->refresh()->usageStatus());
        $path = '/api/print/v1/agents/next';
        $this->withHeaders($this->signedHeaders('GET', $path, ''))->get($path)->assertOk();
        $this->assertNotNull(PrintApiKey::where('key_type', 'agent')->firstOrFail()->last_used_at);
        $this->flushHeaders();
        $this->travel(8)->days();
        $this->assertStringContainsString('7 днів тому', $key->usageStatus());
        $this->actingAs(User::factory()->create(['tenant_id' => $key->tenant_id]))->withoutVite();
        $this->patch(route('api-keys.label', $key), ['label' => 'Office A'])->assertRedirect();
        $this->get(route('api-keys.index'))->assertOk()->assertSee('Office A');
        $this->delete(route('api-keys.destroy', $key))->assertRedirect();
        $this->get(route('api-keys.index'))->assertDontSee('Office A');
        $this->get(route('api-keys.index', ['revoked' => 1]))->assertSee('Office A')->assertSee('Відкликано');
    }

    public function test_empty_poll_identifies_only_the_signing_legacy_key_and_refreshes_agent_contact(): void
    {
        $key = PrintApiKey::where('key_type', 'agent')->firstOrFail();
        $key->forceFill(['tracked_since_creation' => false])->save();
        $other = $key->replicate();
        $other->key_hash = hash('sha256', 'unused');
        $other->save();
        $agent = $key->agent;
        $agent->update(['status' => 'online', 'last_seen_at' => now()->subHours(4)]);
        $this->assertSame('offline', $agent->connectionStatus());
        $path = '/api/print/v1/agents/next';
        $this->withHeaders($this->signedHeaders('GET', $path, ''))->get($path)->assertOk()->assertJsonPath('job', null);
        $this->assertNotNull($key->fresh()->last_used_at);
        $this->assertNull($other->fresh()->last_used_at);
        $this->assertSame('online', $agent->refresh()->connectionStatus());
        $this->travel(6)->minutes();
        $this->assertSame('offline', $agent->connectionStatus());
    }

    public function test_it_creates_print_job(): void
    {
        $response = $this->postJson('/api/print/v1/jobs', [
            'tenant_code' => 'default',
            'printer_selector' => 'cashdesk_1',
            'job_type' => 'raw',
            'content_type' => 'text/plain',
            'payload' => "Hello printer\n",
            'copies' => 1,
            'priority' => 50,
            'idempotency_key' => 'test-order-1001',
        ]);

        $response->assertOk()->assertJsonStructure([
            'job_id',
            'status',
        ]);

        $this->assertDatabaseCount('print_jobs', 1);
        $this->assertDatabaseHas('print_jobs', [
            'status' => 'queued',
            'printer_selector' => 'cashdesk_1',
        ]);
    }

    public function test_agent_can_poll_and_ack_job(): void
    {
        $create = $this->postJson('/api/print/v1/jobs', [
            'tenant_code' => 'default',
            'printer_selector' => 'cashdesk_1',
            'job_type' => 'raw',
            'content_type' => 'text/plain',
            'payload' => "Receipt #2002\n",
        ])->assertOk();

        $jobId = (string) $create->json('job_id');
        $agent = PrintAgent::query()->firstOrFail();

        $pollPath = '/api/print/v1/agents/next';
        $pollHeaders = $this->signedHeaders('GET', $pollPath, '');

        $poll = $this->withHeaders($pollHeaders)->get($pollPath);

        $poll->assertOk()->assertJsonPath('job.job_id', $jobId);

        $ackPath = '/api/print/v1/agents/'.$agent->id.'/jobs/'.$jobId.'/ack';
        $ackBody = [
            'printed_at' => now()->toISOString(),
            'device_info' => 'test-agent',
        ];

        $ackHeaders = $this->signedHeaders('POST', $ackPath, json_encode($ackBody, JSON_THROW_ON_ERROR));

        $this->json('POST', $ackPath, $ackBody, $ackHeaders)
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertDatabaseHas('print_jobs', [
            'id' => $jobId,
            'status' => 'printed',
        ]);
        $job = PrintJob::findOrFail($jobId);
        $this->assertSame('test-site', $job->siteKey->key_prefix);
        $this->assertSame($agent->id, $job->agentKey->agent_id);
        $this->assertSame($job->agent_api_key_id, $job->attempts()->firstOrFail()->agent_api_key_id);
        $this->flushHeaders();
        $this->actingAs(User::factory()->create(['tenant_id' => $agent->tenant_id]))->withoutVite();
        $this->get(route('jobs.index'))->assertOk()->assertSee('test-site***')->assertSee($job->agentKey->key_prefix.'***');
        $this->get(route('api-keys.index'))->assertOk()->assertSee('Створено: 1')->assertSee('Надруковано: 1');
    }

    public function test_agent_can_fail_job_and_schedule_retry(): void
    {
        $create = $this->postJson('/api/print/v1/jobs', [
            'tenant_code' => 'default',
            'printer_selector' => 'cashdesk_1',
            'job_type' => 'raw',
            'content_type' => 'text/plain',
            'payload' => "Receipt #3003\n",
        ])->assertOk();

        $jobId = (string) $create->json('job_id');
        $agent = PrintAgent::query()->firstOrFail();

        $pollPath = '/api/print/v1/agents/next';
        $pollHeaders = $this->signedHeaders('GET', $pollPath, '');
        $this->withHeaders($pollHeaders)->get($pollPath)->assertOk();

        $failPath = '/api/print/v1/agents/'.$agent->id.'/jobs/'.$jobId.'/fail';
        $failBody = [
            'failed_at' => now()->toISOString(),
            'error_code' => 'PRINTER_OFFLINE',
            'error_message' => 'Printer is temporarily unavailable',
            'retryable' => true,
        ];

        $failHeaders = $this->signedHeaders('POST', $failPath, json_encode($failBody, JSON_THROW_ON_ERROR));

        $this->json('POST', $failPath, $failBody, $failHeaders)
            ->assertOk()
            ->assertJson(['ok' => true]);

        $job = PrintJob::query()->findOrFail($jobId);
        $this->assertSame('retry_wait', $job->status);
        $this->assertSame(1, $job->attempts_count);
        $this->assertNotNull($job->next_retry_at);
    }

    public function test_agent_can_fail_job_without_retry(): void
    {
        $create = $this->postJson('/api/print/v1/jobs', [
            'tenant_code' => 'default',
            'printer_selector' => 'cashdesk_1',
            'job_type' => 'raw',
            'content_type' => 'text/plain',
            'payload' => "Receipt #4004\n",
        ])->assertOk();

        $jobId = (string) $create->json('job_id');
        $agent = PrintAgent::query()->firstOrFail();

        $pollPath = '/api/print/v1/agents/next';
        $pollHeaders = $this->signedHeaders('GET', $pollPath, '');
        $this->withHeaders($pollHeaders)->get($pollPath)->assertOk();

        $failPath = '/api/print/v1/agents/'.$agent->id.'/jobs/'.$jobId.'/fail';
        $failBody = [
            'failed_at' => now()->toISOString(),
            'error_code' => 'INVALID_PAYLOAD',
            'error_message' => 'Payload can not be printed',
            'retryable' => false,
        ];

        $failHeaders = $this->signedHeaders('POST', $failPath, json_encode($failBody, JSON_THROW_ON_ERROR));

        $this->json('POST', $failPath, $failBody, $failHeaders)
            ->assertOk()
            ->assertJson(['ok' => true]);

        $job = PrintJob::query()->findOrFail($jobId);
        $this->assertSame('failed', $job->status);
        $this->assertSame(1, $job->attempts_count);
        $this->assertNull($job->next_retry_at);
    }

    public function test_retryable_failures_eventually_mark_job_as_failed(): void
    {
        $create = $this->postJson('/api/print/v1/jobs', [
            'tenant_code' => 'default',
            'printer_selector' => 'cashdesk_1',
            'job_type' => 'raw',
            'content_type' => 'text/plain',
            'payload' => "Receipt #5005\n",
        ])->assertOk();

        $jobId = (string) $create->json('job_id');
        $agent = PrintAgent::query()->firstOrFail();

        $pollPath = '/api/print/v1/agents/next';
        $failPath = '/api/print/v1/agents/'.$agent->id.'/jobs/'.$jobId.'/fail';

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $pollHeaders = $this->signedHeaders('GET', $pollPath, '');
            $this->withHeaders($pollHeaders)->get($pollPath)->assertOk();

            $failBody = [
                'failed_at' => now()->toISOString(),
                'error_code' => 'PRINTER_OFFLINE',
                'error_message' => 'Printer is temporarily unavailable',
                'retryable' => true,
            ];

            $failHeaders = $this->signedHeaders('POST', $failPath, json_encode($failBody, JSON_THROW_ON_ERROR));

            $this->json('POST', $failPath, $failBody, $failHeaders)
                ->assertOk()
                ->assertJson(['ok' => true]);

            $job = PrintJob::query()->findOrFail($jobId);

            if ($attempt < 5) {
                $this->assertSame('retry_wait', $job->status);
                $this->assertNotNull($job->next_retry_at);

                $job->update([
                    'next_retry_at' => now()->subSecond(),
                ]);

                continue;
            }

            $this->assertSame('failed', $job->status);
            $this->assertNull($job->next_retry_at);
        }

        $final = PrintJob::query()->findOrFail($jobId);
        $this->assertSame(5, $final->attempts_count);
        $this->assertSame(0, $final->agentKey->printedJobs()->count());
        $this->assertSame(1, $final->siteKey->createdJobs()->count());
        $this->assertSame(5, $final->attempts()->where('agent_api_key_id', $final->agent_api_key_id)->count());
        $this->assertSame('failed', $final->status);
    }

    /**
     * @return array<string, string>
     */
    private function signedHeaders(string $method, string $path, string $body, ?string $agentKey = null): array
    {
        $agentKey ??= (string) env('PRINT_AGENT_KEY', 'psk_local_dev_change_me');
        $timestamp = (string) now()->timestamp;
        $payloadHash = hash('sha256', $body);
        $nl = chr(10);
        $canonical = strtoupper($method).$nl.$path.$nl.$timestamp.$nl.$payloadHash;
        $signature = hash_hmac('sha256', $canonical, $agentKey);

        return [
            'X-Agent-Key' => $agentKey,
            'X-Timestamp' => $timestamp,
            'X-Signature' => $signature,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }
}
