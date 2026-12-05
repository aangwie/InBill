@extends('layouts.app')

@section('title', 'Mitra')
@section('heading', 'Mitra / Tenant')
@section('subheading', 'Daftar seluruh ISP & RT/RW Net pada platform')

@section('content')
    <div class="space-y-4">
        <div class="card overflow-hidden">
            <div class="card-header flex-col gap-4 sm:flex-row sm:items-center">
                <div>
                    <h3 class="card-title">Daftar Mitra</h3>
                    <p class="mt-1 text-xs text-ink-muted">{{ $tenants->total() }} mitra terdaftar</p>
                </div>

                <form method="GET" action="{{ route('admin.tenants.index') }}" class="flex w-full gap-2 sm:w-auto">
                    <input type="search" name="search" value="{{ $search }}"
                           class="field-input sm:w-64" placeholder="Cari nama / kode mitra">
                    <button type="submit" class="btn-accent">Cari</button>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Mitra</th>
                            <th>Tipe</th>
                            <th class="text-right">Admin</th>
                            <th class="text-right">Petugas</th>
                            <th class="text-right">Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($tenants as $tenant)
                            @php
                                $statusClass = match ($tenant->status()) {
                                    'active' => 'badge-success',
                                    'trial' => 'badge-warning',
                                    'expired' => 'badge-danger',
                                    default => 'badge-neutral',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-xs font-bold text-primary">
                                            {{ $tenant->initial() }}
                                        </span>
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-ink">{{ $tenant->name }}</p>
                                            <p class="truncate text-xs text-ink-muted">{{ $tenant->code }} &middot; {{ $tenant->slug }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-ink-muted">{{ $tenant->typeLabel() }}</td>
                                <td class="text-right">{{ $tenant->admins_count }}</td>
                                <td class="text-right">{{ $tenant->petugas_count }}</td>
                                <td class="text-right font-semibold">{{ $tenant->users_count }}</td>
                                <td><span class="{{ $statusClass }}">{{ $tenant->statusLabel() }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-10 text-center text-ink-muted">
                                    Tidak ada mitra yang cocok dengan pencarian.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{ $tenants->links() }}
    </div>
@endsection
