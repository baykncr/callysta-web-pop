@php
    $info = $this->getSettingsInfo();
@endphp

<x-filament-panels::page>
    <div style="display: flex; flex-direction: column; gap: 1.25rem;">
        {{-- MODE 1: Google Drive for Desktop / Local Mirror Folder --}}
        <x-filament::section
            heading="Mode 1 (Rekomendasi Windows): Google Drive for Desktop / Folder Lokal"
            description="Langsung simpan salinan .rsc ke drive Google Drive Desktop (misal G:\My Drive\Backup-MikroTik) — tanpa setup OAuth & tanpa token expired."
            icon="callysta-backup-cloud"
            :icon-color="$info['mirror_enabled'] ? 'success' : 'primary'"
        >
            <div style="display: flex; flex-direction: column; gap: 1rem;">
                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;">
                    <x-filament::badge :color="$info['mirror_enabled'] ? 'success' : 'gray'" size="lg">
                        {{ $info['mirror_enabled'] ? 'Aktif: '.$info['mirror_path'] : 'Belum Diatur' }}
                    </x-filament::badge>
                    <span style="font-size: 0.78rem; color: var(--callysta-text-muted);">
                        Format otomatis: <code style="color: var(--callysta-text-primary);">{{ $info['mirror_sample_path'] }}</code>
                    </span>
                </div>

                @if ($info['quick_presets'] !== [])
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
                        <span style="font-size: 0.78rem; font-weight: 600; color: var(--callysta-text-muted);">Drive terdeteksi di PC ini:</span>
                        @foreach ($info['quick_presets'] as $presetPath)
                            <button
                                type="button"
                                wire:click="pickPreset(@js($presetPath))"
                                class="callysta-preset-btn"
                                style="font-family: ui-monospace, monospace; font-size: 0.75rem; padding: 0.35rem 0.65rem; border-radius: 0.375rem; border: 1px solid var(--callysta-accent-border); background-color: var(--callysta-accent-subtle); color: var(--callysta-accent); cursor: pointer; transition: background-color 150ms ease;"
                            >
                                {{ $presetPath }}
                            </button>
                        @endforeach
                    </div>
                @endif

                <div style="display: flex; flex-direction: column; gap: 0.45rem;">
                    <label for="callysta-mirror-path" style="font-size: 0.8125rem; font-weight: 600; color: var(--callysta-text-primary);">
                        Path Folder Tujuan Backup (.rsc)
                    </label>
                    <div style="display: flex; flex-wrap: wrap; gap: 0.6rem; align-items: center;">
                        <input
                            id="callysta-mirror-path"
                            type="text"
                            wire:model="mirrorPathInput"
                            placeholder="Contoh: G:\My Drive\Backup-MikroTik"
                            class="callysta-input"
                            style="flex: 1; min-width: 260px; padding: 0.55rem 0.85rem; border-radius: 0.375rem; border: 1px solid var(--callysta-border-strong); background-color: var(--callysta-surface-card); color: var(--callysta-text-primary); font-family: ui-monospace, monospace; font-size: 0.84rem;"
                        />

                        <x-filament::button
                            color="primary"
                            icon="callysta-backup-cloud"
                            wire:click="saveAndTestMirrorPath"
                        >
                            Simpan &amp; Test Folder
                        </x-filament::button>

                        @if ($info['mirror_enabled'])
                            <x-filament::button
                                color="danger"
                                wire:click="disableMirrorPath"
                                wire:confirm="Nonaktifkan sinkronisasi ke folder ini?"
                            >
                                Nonaktifkan
                            </x-filament::button>
                        @endif
                    </div>
                </div>
            </div>
        </x-filament::section>

        {{-- MODE 2: Google Drive OAuth 2.0 API --}}
        <x-filament::section
            heading="Mode 2 (Opsional Server / VPS Linux): Google Drive API OAuth 2.0"
            description="Upload langsung via Google Drive REST API jika web dijalankan di server tanpa Google Drive for Desktop."
            icon="callysta-rest-api"
            :icon-color="$info['is_connected'] ? 'success' : 'gray'"
            collapsible
            collapsed
        >
            <div style="display: flex; flex-direction: column; gap: 1rem;">
                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;">
                    <div style="display: flex; align-items: center; gap: 0.65rem;">
                        <x-filament::badge :color="$info['is_connected'] ? 'success' : 'warning'" size="lg">
                            {{ $info['is_connected'] ? 'Terhubung & Siap Upload' : 'Belum Terhubung' }}
                        </x-filament::badge>
                        @if ($info['token_source'] === 'oauth_storage')
                            <span style="font-size: 0.8rem; color: var(--callysta-text-muted);">
                                Token tersimpan terenkripsi (OAuth 2.0)
                            </span>
                        @elseif ($info['token_source'] === 'env')
                            <span style="font-size: 0.8rem; color: var(--callysta-text-muted);">
                                Menggunakan GOOGLE_DRIVE_REFRESH_TOKEN dari .env
                            </span>
                        @endif
                    </div>

                    <div style="display: flex; flex-wrap: wrap; gap: 0.6rem;">
                        @if ($info['has_oauth_credentials'])
                            <x-filament::button
                                tag="a"
                                :href="$info['connect_url']"
                                color="primary"
                                icon="callysta-backup-cloud"
                            >
                                {{ $info['is_connected'] ? 'Hubungkan Ulang Google Drive' : 'Hubungkan Google Drive (OAuth 2.0)' }}
                            </x-filament::button>
                        @endif

                        @if ($info['is_connected'])
                            <x-filament::button
                                color="success"
                                wire:click="testGoogleDrive"
                            >
                                Test Koneksi Google Drive
                            </x-filament::button>

                            @if ($info['token_source'] === 'oauth_storage')
                                <x-filament::button
                                    color="danger"
                                    wire:click="disconnectGoogleDrive"
                                    wire:confirm="Putuskan koneksi Google Drive OAuth lokal?"
                                >
                                    Putuskan Koneksi
                                </x-filament::button>
                            @endif
                        @endif
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 0.85rem; font-size: 0.85rem;">
                    <div style="border: 1px solid var(--callysta-border); background-color: var(--callysta-surface-inset); border-radius: 0.5rem; padding: 0.75rem;">
                        <div style="font-size: 0.75rem; color: var(--callysta-text-muted); margin-bottom: 0.25rem;">Struktur Folder OAuth</div>
                        <code style="font-size: 0.8rem; color: var(--callysta-text-primary);">{{ $info['sample_path'] }}</code>
                    </div>
                    <div style="border: 1px solid var(--callysta-border); background-color: var(--callysta-surface-inset); border-radius: 0.5rem; padding: 0.75rem;">
                        <div style="font-size: 0.75rem; color: var(--callysta-text-muted); margin-bottom: 0.25rem;">Authorized Redirect URI</div>
                        <code style="font-size: 0.8rem; color: var(--callysta-text-primary); word-break: break-all;">{{ $info['redirect_uri'] }}</code>
                    </div>
                </div>
            </div>
        </x-filament::section>

        {{-- SCHEDULER & TASK SCHEDULER --}}
        <x-filament::section
            heading="Jadwal Otomatis & Queue di Windows / Laragon"
            description="Auto-Sync 01:00 WIB & Auto-Backup {{ $info['schedule_time'] }} WIB (Asia/Jakarta)."
            icon="callysta-ssh-terminal"
            icon-color="info"
        >
            <div style="display: flex; flex-direction: column; gap: 0.75rem; font-size: 0.83rem; color: var(--callysta-text-body);">
                <div>
                    <strong style="color: var(--callysta-text-primary);">1. Backup Otomatis via Windows Task Scheduler (Paling Praktis, tanpa perlu queue worker 24 jam):</strong>
                    <pre style="margin-top: 0.35rem; padding: 0.65rem 0.8rem; border-radius: 0.375rem; border: 1px solid var(--callysta-border); background-color: var(--callysta-surface-inset); color: var(--callysta-text-primary); overflow-x: auto;"><code>C:\laragon\bin\php\php-8.3.38-Win32-vs16-x64\php.exe artisan pop:backup --now</code></pre>
                </div>
                <div>
                    <strong style="color: var(--callysta-text-primary);">2. Mode Queue Worker</strong> (untuk tombol <em>Backup .rsc (Antrekan di Queue)</em> dari web):
                    <pre style="margin-top: 0.35rem; padding: 0.65rem 0.8rem; border-radius: 0.375rem; border: 1px solid var(--callysta-border); background-color: var(--callysta-surface-inset); color: var(--callysta-text-primary); overflow-x: auto;"><code>C:\laragon\bin\php\php-8.3.38-Win32-vs16-x64\php.exe artisan queue:work --tries=2 --timeout=180</code></pre>
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
