@php
    $data = $this->getProgressData();
    $items = $data['items'];
@endphp

<x-filament-widgets::widget>
    <x-filament::section
        heading="Progress Standarisasi Penamaan per POP"
        description="Target format standar: [Nama][RT/RW][KodeKelurahan] (contoh: Bayu24KTG)"
        icon="callysta-audit"
        icon-color="primary"
    >
        @if ($items === [])
            <div style="display: flex; flex-direction: column; align-items: center; text-align: center; padding: 1.75rem 1rem; gap: 0.5rem;">
                <p style="font-size: 0.9rem; font-weight: 600; color: var(--callysta-text-primary); margin: 0;">
                    Belum ada Router POP aktif
                </p>
                <p style="font-size: 0.8125rem; color: var(--callysta-text-muted); margin: 0; max-width: 28rem;">
                    Tambahkan router MikroTik POP pertama untuk mulai menarik data PPPoE dan memantau kepatuhan penamaan.
                </p>
                <a href="{{ \App\Filament\Resources\Routers\RouterResource::getUrl('create') }}" wire:navigate class="callysta-btn-primary" style="margin-top: 0.5rem;">
                    Tambah Router POP
                </a>
            </div>
        @else
            <div class="callysta-tabular" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 1rem; padding-bottom: 0.8rem; border-bottom: 1px solid var(--callysta-border);">
                <div style="font-size: 0.85rem; color: var(--callysta-text-body);">
                    <strong style="color: var(--callysta-text-primary);">Kepatuhan Global:</strong>
                    {{ number_format($data['overallStandard']) }} / {{ number_format($data['overallTotal']) }} pelanggan sudah standar
                </div>
                <x-filament::badge :color="$data['overallRate'] >= 85 ? 'success' : ($data['overallRate'] >= 50 ? 'warning' : 'danger')">
                    {{ number_format($data['overallRate'], 1) }}% Standar
                </x-filament::badge>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 0.9rem;">
                @foreach ($items as $item)
                    @php
                        $barFill = match (true) {
                            $item['total'] === 0 => '#94a3b8',
                            $item['rate'] >= 85.0 => '#15803d',
                            $item['rate'] >= 50.0 => '#c2410c',
                            default => '#b91c1c',
                        };
                        $statusText = match (true) {
                            ! $item['has_synced'] => 'Belum sync',
                            $item['rate'] >= 85.0 => 'Baik',
                            $item['rate'] >= 50.0 => 'Perlu perapian',
                            default => 'Prioritas audit',
                        };
                    @endphp
                    <div class="callysta-tabular" style="background-color: var(--callysta-surface-inset); border: 1px solid var(--callysta-border); border-radius: 0.5rem; padding: 0.95rem 1rem;">
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; margin-bottom: 0.55rem;">
                            <div style="display: flex; align-items: center; gap: 0.5rem; min-width: 0;">
                                <x-filament::badge color="primary">
                                    {{ $item['area_code'] }}
                                </x-filament::badge>
                                <span style="font-weight: 600; font-size: 0.875rem; color: var(--callysta-text-primary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                    {{ $item['name'] }}
                                </span>
                            </div>
                            <span style="font-family: ui-monospace, monospace; font-weight: 700; font-size: 0.85rem; color: var(--callysta-text-primary); white-space: nowrap;">
                                {{ $item['has_synced'] ? number_format($item['rate'], 1).'%' : '-' }}
                            </span>
                        </div>

                        <div
                            role="progressbar"
                            aria-label="Kepatuhan penamaan {{ $item['name'] }}"
                            aria-valuenow="{{ (int) round($item['rate']) }}"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            style="width: 100%; height: 0.45rem; border-radius: 9999px; background-color: var(--callysta-border); overflow: hidden; margin-bottom: 0.65rem;"
                        >
                            <div style="height: 100%; width: {{ min(100, max(0, $item['rate'])) }}%; background-color: {{ $barFill }}; border-radius: 9999px; transition: width 200ms ease;"></div>
                        </div>

                        @if ($item['has_synced'])
                            <div style="display: flex; flex-wrap: wrap; gap: 0.65rem; font-size: 0.78rem; color: var(--callysta-text-body);">
                                <span>Status: <strong>{{ $statusText }}</strong></span>
                                <span>Standar: <strong>{{ $item['standard'] }}/{{ $item['total'] }}</strong></span>
                                <span>Audit: <strong>{{ $item['non_standard'] }}</strong></span>
                                <span>Override: <strong>{{ $item['overridden_non_standard'] }}</strong></span>
                                <span>Migrasi MAC: <strong>{{ $item['migrated_count'] }}</strong></span>
                            </div>
                            <div style="margin-top: 0.4rem; font-size: 0.75rem; color: var(--callysta-text-muted);">
                                Online {{ $item['active'] }} · Periode {{ $item['period_month'] }} · Sync {{ $item['last_synced_human'] }}
                            </div>
                        @else
                            <div style="font-size: 0.78rem; color: var(--callysta-text-muted);">
                                Belum pernah dilakukan sinkronisasi PPPoE.
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
