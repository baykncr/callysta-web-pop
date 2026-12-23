@php
    $status = $this->getStatusInfo();
@endphp

<x-filament-panels::page>
    <div style="display: flex; flex-direction: column; gap: 1.25rem;">
        {{-- Status Summary Strip --}}
        <div class="callysta-command-bar">
            <div class="callysta-command-bar-inner">
                <div>
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.6rem;">
                        <span class="callysta-display" style="font-size: 1rem; font-weight: 700; color: var(--callysta-text-primary);">
                            Status Bot Telegram Operasional
                        </span>
                        <span class="callysta-status-pill" style="background-color: {{ $status['is_ready'] ? 'var(--callysta-status-ok-bg)' : 'var(--callysta-status-warn-bg)' }}; color: {{ $status['is_ready'] ? 'var(--callysta-status-ok-text)' : 'var(--callysta-status-warn-text)' }};">
                            {{ $status['is_ready'] ? 'Aktif & Siap Kirim' : 'Belum Aktif' }}
                        </span>
                    </div>
                    <div class="callysta-meta-strip">
                        <span>Token: <strong style="color: var(--callysta-text-primary);">{{ $status['has_token'] ? 'Tersimpan terenkripsi' : 'Belum diisi' }}</strong></span>
                        <span>·</span>
                        <span>Chat ID: <code style="color: var(--callysta-text-primary);">{{ $status['chat_id'] ?? 'Belum diisi' }}</code></span>
                    </div>
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: 0.55rem;">
                    <x-filament::button
                        color="primary"
                        icon="callysta-telegram"
                        wire:click="saveSettings"
                    >
                        Simpan Pengaturan
                    </x-filament::button>

                    <button
                        type="button"
                        class="callysta-btn-secondary"
                        wire:click="detectChatId"
                    >
                        Deteksi Chat ID
                    </button>

                    <button
                        type="button"
                        class="callysta-btn-secondary"
                        wire:click="sendTestMessage"
                    >
                        Kirim Pesan Test
                    </button>
                </div>
            </div>
        </div>

        {{-- Detected Chats Picker (appears after clicking Deteksi Chat ID) --}}
        @if ($this->detectedChats !== [])
            <x-filament::section
                heading="Chat ID Terdeteksi dari Bot Anda"
                description="Klik salah satu chat di bawah untuk mengisi kolom Chat ID secara otomatis, lalu klik Simpan Pengaturan."
            >
                <div style="display: flex; flex-wrap: wrap; gap: 0.55rem;">
                    @foreach ($this->detectedChats as $chat)
                        <button
                            type="button"
                            wire:click="pickChatId(@js($chat['chat_id']))"
                            class="callysta-preset-btn"
                            style="display: inline-flex; align-items: center; gap: 0.45rem; padding: 0.45rem 0.75rem; border-radius: 0.375rem; border: 1px solid var(--callysta-accent-border); background-color: var(--callysta-accent-subtle); color: var(--callysta-text-primary); font-size: 0.8125rem; cursor: pointer;"
                        >
                            <span style="font-weight: 600;">{{ $chat['title'] }}</span>
                            <code class="callysta-tabular" style="color: var(--callysta-accent);">{{ $chat['chat_id'] }}</code>
                            <span style="font-size: 0.72rem; color: var(--callysta-text-muted);">({{ $chat['type'] }})</span>
                        </button>
                    @endforeach
                </div>
            </x-filament::section>
        @endif

        {{-- Filament Form --}}
        <form wire:submit="saveSettings">
            {{ $this->form }}
        </form>

        {{-- Concise 4-step Setup Guide --}}
        <x-filament::section
            heading="Panduan Singkat Setup Bot Telegram (Gratis, 2 Menit)"
            icon="callysta-ssh-terminal"
            icon-color="gray"
            collapsible
            collapsed
        >
            <ol style="margin: 0; padding-left: 1.25rem; display: flex; flex-direction: column; gap: 0.45rem; font-size: 0.84rem; color: var(--callysta-text-body); line-height: 1.55;">
                <li>Buka Telegram, cari <strong style="color: var(--callysta-text-primary);">@BotFather</strong>, kirim perintah <code>/newbot</code>, beri nama (misal <em>Callysta POP Notifier</em>) dan username berakhiran <code>bot</code>.</li>
                <li>Salin <strong>HTTP API Token</strong> dari @BotFather, tempel ke kolom <strong>Bot Token</strong> di atas.</li>
                <li>Buka bot baru Anda lalu klik <strong>Start</strong> (atau masukkan bot ke grup NOC Callysta lalu kirim 1 pesan apa saja).</li>
                <li>Klik tombol <strong>Deteksi Chat ID</strong> di atas → pilih chat/grup Anda → aktifkan toggle → klik <strong>Simpan Pengaturan</strong> &amp; <strong>Kirim Pesan Test</strong>.</li>
            </ol>
        </x-filament::section>
    </div>
</x-filament-panels::page>
