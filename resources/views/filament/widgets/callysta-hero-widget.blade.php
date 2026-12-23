@php
    $hero = $this->getHeroData();
@endphp

<x-filament-widgets::widget>
    <section class="callysta-command-bar" aria-label="Status operasional POP dan aksi cepat">
        <div class="callysta-command-bar-inner">
            <div>
                <div style="font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em; color: var(--callysta-accent);">
                    PT. Callysta Total Solusindo · Operasional POP
                </div>
                <h2 class="callysta-display" style="font-size: 1.25rem; font-weight: 700; margin: 0.25rem 0 0; color: var(--callysta-text-primary);">
                    Ringkasan Jaringan — {{ $hero['user_name'] }}
                </h2>
                <div class="callysta-meta-strip callysta-tabular">
                    <span>Sync terakhir: <strong style="color: var(--callysta-text-primary);">{{ $hero['last_sync_label'] }}</strong></span>
                    <span aria-hidden="true">·</span>
                    <span>Auto-Backup: <strong style="color: var(--callysta-text-primary);">{{ $hero['schedule_time'] }} WIB</strong></span>
                    <span aria-hidden="true">·</span>
                    @if ($hero['gdrive_connected'])
                        <span class="callysta-status-pill" style="background-color: var(--callysta-status-ok-bg); color: var(--callysta-status-ok-text);">
                            <span aria-hidden="true">●</span> Google Drive: Aktif
                        </span>
                    @else
                        <span class="callysta-status-pill" style="background-color: var(--callysta-status-warn-bg); color: var(--callysta-status-warn-text);">
                            <span aria-hidden="true">○</span> Backup Lokal (Drive belum diatur)
                        </span>
                    @endif
                </div>
            </div>

            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
                <button
                    type="button"
                    wire:click="syncAllActiveRouters"
                    wire:loading.attr="disabled"
                    class="callysta-btn-primary"
                >
                    <span wire:loading.remove wire:target="syncAllActiveRouters">Sync Semua POP</span>
                    <span wire:loading wire:target="syncAllActiveRouters">Menyinkronkan...</span>
                </button>

                <a href="{{ $hero['export_url'] }}" wire:navigate class="callysta-btn-secondary">
                    Export Excel / WA
                </a>

                <a href="{{ $hero['audit_url'] }}" wire:navigate class="callysta-btn-secondary callysta-tabular">
                    <span>Audit Penamaan</span>
                    @if ($hero['pending_audit'] > 0)
                        <span style="padding: 0.05rem 0.45rem; border-radius: 9999px; background-color: var(--callysta-status-warn-bg); color: var(--callysta-status-warn-text); font-size: 0.75rem; font-weight: 700;">
                            {{ number_format($hero['pending_audit']) }}
                        </span>
                    @endif
                </a>

                <a href="{{ $hero['backup_url'] }}" wire:navigate class="callysta-btn-secondary">
                    Log Backup (.rsc)
                </a>
            </div>
        </div>
    </section>
</x-filament-widgets::widget>
