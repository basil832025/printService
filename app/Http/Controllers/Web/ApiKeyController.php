<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\PrintApiKey;
use App\Models\PrintAgent;
use Illuminate\Validation\Rule;
use App\Models\PrintTenant;
use App\Services\ActivationCodeService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ApiKeyController extends Controller
{
    public function index(Request $request): View
    {
        $tenantId = Auth::user()?->tenant_id;

        return view('portal.api-keys', [
            'agents' => PrintAgent::where('tenant_id', $tenantId)->orderBy('name')->get(),
            'showRevoked' => $request->boolean('revoked'),
            'apiKeys' => PrintApiKey::with(['agent', 'targetAgent'])
                ->withCount(['createdJobs', 'printedJobs'])
                ->where('tenant_id', $tenantId)
                ->when(! $request->boolean('revoked'), fn ($query) => $query->whereNull('revoked_at'))
                ->latest('created_at')->latest('id')->get(),
            'apiBaseUrl' => url('/api/print/v1'),
        ]);
    }

    public function store(Request $request, ActivationCodeService $activationCodes): RedirectResponse
    {
        $tenantId = Auth::user()?->tenant_id;
        $tenant = PrintTenant::query()->whereKey($tenantId)->first();
        abort_unless($tenant, 422, 'Tenant is not found.');

        $agentId = null;

        $plainKey = 'psk_'.Str::lower(Str::random(48));

        $apiKey = PrintApiKey::query()->create([
            'tenant_id' => $tenantId,
            'agent_id' => $agentId,
            'key_type' => 'agent',
            'label' => $this->label($request),
            'key_prefix' => substr($plainKey, 0, 14),
            'key_hash' => hash('sha256', $plainKey),
            'scopes' => ['agent:poll', 'agent:ack', 'agent:fail', 'agent:heartbeat'],
            'expires_at' => null,
        ]);

        $activation = $activationCodes->generate(
            apiKey: $apiKey,
            plainAgentKey: $plainKey,
            apiBaseUrl: url('/api/print/v1'),
            tenantCode: $tenant->code,
            agentId: $agentId,
            ttlHours: (int) config('activation.default_ttl_hours', 24),
            oneTime: true,
        );

        return back()
            ->with('new_activation_code', $activation['code'])
            ->with('new_activation_code_exp', $activation['expires_at']?->format('Y-m-d H:i:s'))
            ->with('new_activation_code_kid', $activation['kid'])
            ->with('new_activation_code_one_time', $activation['one_time'] ? 'yes' : 'no');
    }

    public function storeSite(Request $request): RedirectResponse
    {
        $tenantId = Auth::user()?->tenant_id;
        $tenant = PrintTenant::query()->whereKey($tenantId)->first();
        abort_unless($tenant, 422, 'Tenant is not found.');

        $plainKey = 'pss_'.Str::lower(Str::random(48));

        PrintApiKey::query()->create([
            'tenant_id' => $tenantId,
            'agent_id' => null,
            'key_type' => 'site',
            'target_agent_id' => $this->target($request, $tenantId),
            'label' => $this->label($request),
            'key_prefix' => substr($plainKey, 0, 14),
            'key_hash' => hash('sha256', $plainKey),
            'scopes' => ['site:jobs:create'],
            'expires_at' => null,
        ]);

        return back()->with('new_site_api_key', $plainKey);
    }

    private function label(Request $request): ?string
    {
        return $request->validate(['label' => ['nullable', 'string', 'max:80']])['label'] ?? null;
    }

    public function updateLabel(Request $request, PrintApiKey $apiKey): RedirectResponse
    {
        abort_unless((int) $apiKey->tenant_id === (int) $request->user()->tenant_id, 403);
        $apiKey->update(['label' => $this->label($request)]);

        return back()->with('status', 'Назву ключа збережено.');
    }

    private function target(Request $request, int $tenantId): ?int
    {
        $data = $request->validate([
            'target_agent_id' => [
                'present', 'nullable', 'integer',
                Rule::exists('print_agents', 'id')->where('tenant_id', $tenantId),
            ],
        ]);

        return isset($data['target_agent_id']) ? (int) $data['target_agent_id'] : null;
    }

    public function updateTarget(Request $request, PrintApiKey $apiKey): RedirectResponse
    {
        $tenantId = $request->user()->tenant_id;
        abort_unless((int) $apiKey->tenant_id === (int) $tenantId && $apiKey->key_type === 'site', 403);
        abort_if($apiKey->revoked_at, 409);
        $apiKey->update(['target_agent_id' => $this->target($request, $tenantId)]);

        return back()->with('status', 'Маршрут оновлено. Зміни діють лише для нових завдань.');
    }

    public function destroy(PrintApiKey $apiKey): RedirectResponse
    {
        $tenantId = Auth::user()?->tenant_id;
        abort_unless((int) $apiKey->tenant_id === (int) $tenantId, 403);

        $apiKey->update(['revoked_at' => now()]);

        return back()->with('status', 'API key revoked.');
    }
}
