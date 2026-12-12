<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PromoClaim;
use App\Models\PromoEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Admin management of promos & events. */
class PromoEventController extends Controller
{
    public function index(): JsonResponse
    {
        $customers = PromoClaim::query()
            ->selectRaw('promo_event_id, COUNT(DISTINCT customer_id) as total')
            ->groupBy('promo_event_id')
            ->pluck('total', 'promo_event_id');

        $events = PromoEvent::query()
            ->withCount(['claims', 'stamps', 'redemptions'])
            ->orderByDesc('starts_at')
            ->get()
            ->map(fn (PromoEvent $e) => $this->present($e) + ['customers_count' => (int) ($customers[$e->id] ?? 0)]);

        return response()->json(['data' => $events]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['name']);

        $event = PromoEvent::create($data);

        return response()->json(['data' => $this->present($event->loadCount(['claims', 'stamps', 'redemptions']))], 201);
    }

    public function update(Request $request, PromoEvent $promoEvent): JsonResponse
    {
        $promoEvent->update($this->validated($request));

        return response()->json(['data' => $this->present($promoEvent->loadCount(['claims', 'stamps', 'redemptions']))]);
    }

    public function destroy(PromoEvent $promoEvent): JsonResponse
    {
        // Keep the audit trail: an event that already has claims is only switched off.
        if ($promoEvent->claims()->exists()) {
            $promoEvent->update(['is_active' => false]);

            return response()->json(['message' => 'This event already has claims, so it was deactivated instead of deleted.']);
        }

        $promoEvent->delete();

        return response()->json(['message' => 'Event deleted.']);
    }

    public function claims(PromoEvent $promoEvent): JsonResponse
    {
        $claims = $promoEvent->claims()
            ->with('customer:id,name,email')
            ->latest('claimed_at')
            ->limit(200)
            ->get()
            ->map(fn ($c) => [
                'id'         => $c->id,
                'order_id'   => $c->order_id,
                'stamps'     => $c->stamps_count,
                'customer'   => $c->customer?->only(['id', 'name', 'email']),
                'claimed_at' => $c->claimed_at->setTimezone('Asia/Manila')->format('M d, Y h:i A'),
            ]);

        return response()->json(['data' => $claims]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'                    => ['required', 'string', 'max:150'],
            'type'                    => ['required', Rule::in(PromoEvent::TYPES)],
            'description'             => ['nullable', 'string', 'max:2000'],
            'terms'                   => ['nullable', 'string', 'max:4000'],
            'starts_at'               => ['required', 'date'],
            'ends_at'                 => ['required', 'date', 'after:starts_at'],
            'claim_grace_days'        => ['nullable', 'integer', 'min:0', 'max:365'],
            'stamps_required'         => ['nullable', 'required_if:type,stamp_card', 'integer', 'min:1', 'max:100'],
            'reward_description'      => ['nullable', 'string', 'max:255'],
            'eligible_category_ids'   => ['nullable', 'array'],
            'eligible_category_ids.*' => ['integer', 'exists:categories,id'],
            'max_stamps_per_order'    => ['nullable', 'integer', 'min:1', 'max:100'],
            'accent_color'            => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_active'               => ['boolean'],
        ]);

        $data['claim_grace_days']      = (int) ($data['claim_grace_days'] ?? 0);
        $data['eligible_category_ids'] = ! empty($data['eligible_category_ids']) ? array_values($data['eligible_category_ids']) : null;

        return $data;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'promo';
        $slug = $base;
        $n    = 2;
        while (PromoEvent::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    private function present(PromoEvent $e): array
    {
        return [
            'id'                    => $e->id,
            'name'                  => $e->name,
            'slug'                  => $e->slug,
            'type'                  => $e->type,
            'description'           => $e->description,
            'terms'                 => $e->terms,
            // Sent as Manila local time for <input type="datetime-local">
            'starts_at'             => $e->starts_at->setTimezone('Asia/Manila')->format('Y-m-d\TH:i'),
            'ends_at'               => $e->ends_at->setTimezone('Asia/Manila')->format('Y-m-d\TH:i'),
            'claim_grace_days'      => $e->claim_grace_days,
            'stamps_required'       => $e->stamps_required,
            'reward_description'    => $e->reward_description,
            'eligible_category_ids' => $e->eligible_category_ids ?? [],
            'max_stamps_per_order'  => $e->max_stamps_per_order,
            'accent_color'          => $e->accent_color,
            'is_active'             => $e->is_active,
            'status'                => $e->status(),
            'claims_count'          => $e->claims_count ?? 0,
            'stamps_count'          => $e->stamps_count ?? 0,
            'redemptions_count'     => $e->redemptions_count ?? 0,
        ];
    }
}
