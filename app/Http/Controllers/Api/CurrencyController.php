<?php

// app/Http/Controllers/Api/CurrencyController.php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Support\InstallationCacheKey;
use App\Http\Requests\Currency\CreateCurrencyRequest;
use App\Http\Requests\Currency\UpdateCurrencyRequest;
use App\Http\Resources\CurrencyResource;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;

class CurrencyController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:currencies.view')->only(['index', 'show']);
        $this->middleware('permission:currencies.create')->only(['store']);
        $this->middleware('permission:currencies.edit')->only(['update']);
        $this->middleware('permission:currencies.delete')->only(['destroy']);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $q = Currency::withInactive()->with('country');
        if ($request->has('is_active') && $request->input('is_active') !== '') {
            $q->where('is_active', $request->boolean('is_active'));
        }
        if ($request->filled('search')) {
            $q->where(function ($query) use ($request) {
                $query->whereLikeInsensitive('name', $request->search)
                    ->orWhereLikeInsensitive('code', $request->search);
            });
        }

        if (!$request->filled('search')) {
            $perPage  = (int) ($request->per_page ?? 15);
            $page     = (int) ($request->page ?? 1);
            $v        = (int) Cache::get(InstallationCacheKey::make('ref.currencies.v'), 0);
            $statusKey = $request->has('is_active') && $request->input('is_active') !== ''
                ? ($request->boolean('is_active') ? 'active' : 'inactive')
                : 'all';
            $cacheKey = InstallationCacheKey::make("ref.currencies.v{$v}.s{$statusKey}.p{$perPage}.pg{$page}");
            $results  = Cache::remember($cacheKey, 3600, fn () => $q->paginate($perPage));

            return CurrencyResource::collection($results);
        }

        return CurrencyResource::collection($q->paginate($request->per_page ?? 15));
    }

    public function store(CreateCurrencyRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['decimal_places'] ??= strtoupper((string) ($data['code'] ?? '')) === 'LKR' ? 0 : 2;
        $data['created_user_id'] = $request->user()->id;
        $currency = Currency::create($data);

        $this->clearCurrencyCaches();

        return response()->json([
            'status' => 'success',
            'message' => 'Currency created',
            'data' => ['currency' => new CurrencyResource($currency)]
        ], 201);
    }

    public function show(Currency $currency): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => ['currency' => new CurrencyResource($currency)]
        ]);
    }

    public function update(UpdateCurrencyRequest $request, Currency $currency): JsonResponse
    {
        $data = $request->validated();
        $data['updated_user_id'] = $request->user()->id;
        $currency->update($data);

        $this->clearCurrencyCaches();

        return response()->json([
            'status' => 'success',
            'message' => 'Currency updated',
            'data' => ['currency' => new CurrencyResource($currency)]
        ]);
    }

    public function destroy(Currency $currency): JsonResponse
    {
        $currency->delete();

        $this->clearCurrencyCaches();

        return response()->json([
            'status' => 'success',
            'message' => 'Currency deleted'
        ]);
    }

    private function clearCurrencyCaches(): void
    {
        app(\App\Services\CurrencyService::class)->clearRequestCurrencyLookup();

        $referenceVersionKey = InstallationCacheKey::make('ref.currencies.v');
        $exchangeRateVersionKey = InstallationCacheKey::make('currency.exchange_rates.v');
        Cache::put($referenceVersionKey, ((int) Cache::get($referenceVersionKey, 0)) + 1, 86400);
        Cache::put($exchangeRateVersionKey, ((int) Cache::get($exchangeRateVersionKey, 0)) + 1, 86400);
        Cache::forget(InstallationCacheKey::make('available_currencies'));
        Cache::forget(InstallationCacheKey::make('display_currencies'));
        Cache::forget(InstallationCacheKey::make('display_currencies_for_views'));
        Cache::forget('global_currency_data');
    }
}
