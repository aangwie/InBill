<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\MikroTikException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RouterRequest;
use App\Http\Resources\RouterResource;
use App\Models\Router;
use App\Services\MikroTik\CustomerImportService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class RouterController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $routers = Router::query()
            ->withCount('customers')
            ->orderBy('name')
            ->get();

        return RouterResource::collection($routers);
    }

    public function store(RouterRequest $request): JsonResponse
    {
        $tenantId = app(TenantContext::class)->id();

        $router = Router::query()->create([
            ...$request->validated(),
            'tenant_id' => $tenantId,
            'use_ssl' => $request->boolean('use_ssl'),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        return (new RouterResource($router->loadCount('customers')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Router $router): RouterResource
    {
        return new RouterResource($router->loadCount('customers'));
    }

    public function update(RouterRequest $request, Router $router): RouterResource
    {
        $data = $request->validated();

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $router->update([
            ...$data,
            'use_ssl' => $request->boolean('use_ssl'),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $router->is_active,
        ]);

        return new RouterResource($router->loadCount('customers'));
    }

    public function destroy(Router $router): JsonResponse
    {
        $router->delete();

        return response()->json(['message' => 'Router dihapus.']);
    }

    /**
     * Uji koneksi API ke perangkat (tombol "Tes Koneksi" pada aplikasi mobile).
     */
    public function testConnection(Router $router, CustomerImportService $importService): JsonResponse
    {
        try {
            $info = $importService->testConnection($router);
        } catch (MikroTikException $e) {
            return response()->json([
                'message' => $e->userMessage(),
                'code' => 'mikrotik_unreachable',
            ], Response::HTTP_BAD_GATEWAY);
        }

        return response()->json([
            'message' => 'Koneksi berhasil.',
            'data' => $info,
        ]);
    }
}
