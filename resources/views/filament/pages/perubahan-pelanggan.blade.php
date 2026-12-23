@php
    $payload = $this->getDiffData();
    $diff = $payload['diff'];
    $hasPeriods = filled($diff['from_period']) && filled($diff['to_period']);
    $net = (int) $diff['net_change'];
    $netLabel = $net > 0 ? "+{$net}" : (string) $net;

    $newCount = count($diff['new_customers']);
    $lostCount = count($diff['lost_customers']);
    $disabledCount = count($diff['disabled_customers']);
    $newlyDisabledCount = collect($diff['disabled_customers'])->where('newly_disabled', true)->count();
    $renamedCount = count($diff['renamed_customers']);
@endphp

<x-filament-panels::page>
    <div style="display: flex; flex-direction: column; gap: 1.25rem;">
        {{ $this->form }}

        @if (! $hasPeriods)
            <x-filament::section>
                <div style="padding: 2rem 1rem; text-align: center; color: var(--callysta-text-muted); font-size: 0.875rem;">
                    Belum ada data sync PPPoE yang berhasil. Jalankan <strong>Sync PPPoE Sekarang</strong> di menu Router POP terlebih dahulu.
                </div>
            </x-filament::section>
        @else
            @if ($diff['same_period'])
                <div style="border: 1px solid var(--callysta-accent-border); background-color: var(--callysta-accent-subtle); color: var(--callysta-text-primary); border-radius: 0.5rem; padding: 0.8rem 1rem; font-size: 0.825rem;">
                    <strong>Catatan:</strong> Saat ini baru tersedia 1 periode sync (<code>{{ $diff['to_period'] }}</code>), sehingga Pembanding dan Target menunjuk ke periode yang sama. Begitu bulan berikutnya di-sync, Pasang Baru dan Hilang/Berhenti akan otomatis terhitung; daftar <strong>Isolir / Disabled</strong> sudah dapat dipantau sekarang.
                </div>
            @endif

            {{-- Asymmetric 4-card KPI Strip: Primary Net Growth + 3 Change Buckets --}}
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 0.85rem;">
                <div class="callysta-kpi-card" style="background-color: var(--callysta-surface-card); border: 1px solid var(--callysta-border-strong); border-radius: 0.5rem; padding: 1rem 1.1rem;">
                    <div style="font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: var(--callysta-text-muted);">
                        Total &amp; Pertumbuhan Bersih
                    </div>
                    <div class="callysta-display callysta-tabular" style="display: flex; align-items: baseline; gap: 0.6rem; margin-top: 0.35rem;">
                        <span style="font-size: 1.65rem; font-weight: 700; color: var(--callysta-text-primary);">
                            {{ number_format($diff['total_to']) }}
                        </span>
                        <span style="font-size: 0.8125rem; font-weight: 600; padding: 0.12rem 0.5rem; border-radius: 9999px; background-color: {{ $net >= 0 ? 'var(--callysta-status-ok-bg)' : 'var(--callysta-status-err-bg)' }}; color: {{ $net >= 0 ? 'var(--callysta-status-ok-text)' : 'var(--callysta-status-err-text)' }};">
                            Net {{ $netLabel }}
                        </span>
                    </div>
                    <div class="callysta-tabular" style="margin-top: 0.35rem; font-size: 0.78rem; color: var(--callysta-text-muted);">
                        Dari {{ number_format($diff['total_from']) }} ({{ $diff['from_period'] }}) → {{ number_format($diff['total_to']) }} ({{ $diff['to_period'] }})
                    </div>
                </div>

                <div class="callysta-kpi-card" style="background-color: var(--callysta-surface-card); border: 1px solid var(--callysta-border); border-radius: 0.5rem; padding: 1rem 1.1rem;">
                    <div style="font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: var(--callysta-text-muted);">
                        Pasang Baru
                    </div>
                    <div class="callysta-display callysta-tabular" style="margin-top: 0.35rem; font-size: 1.65rem; font-weight: 700; color: var(--callysta-status-ok-text);">
                        +{{ number_format($newCount) }}
                    </div>
                    <div style="margin-top: 0.35rem; font-size: 0.78rem; color: var(--callysta-text-muted);">
                        Pelanggan baru (di luar rename MAC)
                    </div>
                </div>

                <div class="callysta-kpi-card" style="background-color: var(--callysta-surface-card); border: 1px solid var(--callysta-border); border-radius: 0.5rem; padding: 1rem 1.1rem;">
                    <div style="font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: var(--callysta-text-muted);">
                        Hilang / Berhenti
                    </div>
                    <div class="callysta-display callysta-tabular" style="margin-top: 0.35rem; font-size: 1.65rem; font-weight: 700; color: {{ $lostCount > 0 ? 'var(--callysta-status-err-text)' : 'var(--callysta-text-primary)' }};">
                        -{{ number_format($lostCount) }}
                    </div>
                    <div style="margin-top: 0.35rem; font-size: 0.78rem; color: var(--callysta-text-muted);">
                        Secret hilang di {{ $diff['to_period'] }}
                    </div>
                </div>

                <div class="callysta-kpi-card" style="background-color: var(--callysta-surface-card); border: 1px solid var(--callysta-border); border-radius: 0.5rem; padding: 1rem 1.1rem;">
                    <div style="font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: var(--callysta-text-muted);">
                        Isolir &amp; Rename MAC
                    </div>
                    <div class="callysta-display callysta-tabular" style="display: flex; align-items: baseline; gap: 0.65rem; margin-top: 0.35rem;">
                        <span style="font-size: 1.65rem; font-weight: 700; color: {{ $disabledCount > 0 ? 'var(--callysta-status-warn-text)' : 'var(--callysta-text-primary)' }};">
                            {{ number_format($disabledCount) }}
                        </span>
                        <span style="font-size: 0.78rem; color: var(--callysta-text-muted);">
                            isolir ({{ $newlyDisabledCount }} baru) · {{ $renamedCount }} rename
                        </span>
                    </div>
                    <div style="margin-top: 0.35rem; font-size: 0.78rem; color: var(--callysta-text-muted);">
                        Rename via MAC tidak dihitung churn
                    </div>
                </div>
            </div>

            {{-- Detail Bucket Tabs & Actions --}}
            <x-filament::section>
                <div
                    x-data="{
                        copied: false,
                        async copyWhatsapp() {
                            const text = this.$refs.waDiffText ? this.$refs.waDiffText.value : '';
                            if (!text) return;
                            try {
                                await navigator.clipboard.writeText(text);
                            } catch (e) {
                                this.$refs.waDiffText.select();
                                document.execCommand('copy');
                            }
                            this.copied = true;
                            $wire.notifyCopied();
                            setTimeout(() => this.copied = false, 2200);
                        }
                    }"
                    style="display: flex; flex-direction: column; gap: 1rem;"
                >
                    <textarea
                        x-ref="waDiffText"
                        aria-hidden="true"
                        tabindex="-1"
                        style="position: absolute; left: -9999px; width: 1px; height: 1px;"
                    >{{ $payload['whatsapp_text'] }}</textarea>

                    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; border-bottom: 1px solid var(--callysta-border); padding-bottom: 0.75rem;">
                        <div role="tablist" aria-label="Kategori perubahan pelanggan" style="display: flex; flex-wrap: wrap; gap: 0.45rem;">
                            @php
                                $tabs = [
                                    'new' => ['label' => 'Pasang Baru', 'count' => $newCount],
                                    'lost' => ['label' => 'Hilang / Berhenti', 'count' => $lostCount],
                                    'disabled' => ['label' => 'Isolir / Disabled', 'count' => $disabledCount],
                                    'renamed' => ['label' => 'Rename MAC', 'count' => $renamedCount],
                                ];
                            @endphp

                            @foreach ($tabs as $key => $tab)
                                @php $isActive = $this->activeBucket === $key; @endphp
                                <button
                                    type="button"
                                    role="tab"
                                    aria-selected="{{ $isActive ? 'true' : 'false' }}"
                                    wire:click="setBucket('{{ $key }}')"
                                    class="callysta-tab-btn {{ $isActive ? 'is-active' : '' }}"
                                >
                                    <span>{{ $tab['label'] }}</span>
                                    <span class="callysta-tabular callysta-tab-count">{{ number_format($tab['count']) }}</span>
                                </button>
                            @endforeach
                        </div>

                        <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
                            <button
                                type="button"
                                class="callysta-btn-secondary"
                                x-on:click="copyWhatsapp()"
                            >
                                <span x-show="!copied">Copy Laporan WhatsApp</span>
                                <span x-show="copied" x-cloak>Tersalin ke Clipboard</span>
                            </button>

                            @if ($payload['telegram_ready'])
                                <x-filament::button
                                    color="primary"
                                    icon="callysta-telegram"
                                    wire:click="sendToTelegram"
                                >
                                    Kirim ke Telegram
                                </x-filament::button>
                            @else
                                <a
                                    href="{{ $payload['telegram_settings_url'] }}"
                                    class="callysta-btn-secondary"
                                >
                                    Atur Bot Telegram
                                </a>
                            @endif
                        </div>
                    </div>

                    {{-- Bucket Tables --}}
                    <div style="overflow-x: auto;">
                        @if ($this->activeBucket === 'renamed')
                            @if ($diff['renamed_customers'] === [])
                                <div style="padding: 2rem 1rem; text-align: center; font-size: 0.85rem; color: var(--callysta-text-muted);">
                                    Tidak ada migrasi / rename username yang terdeteksi dari kesamaan MAC Address pada periode ini.
                                </div>
                            @else
                                <table class="callysta-tabular" style="width: 100%; border-collapse: collapse; font-size: 0.825rem;">
                                    <thead>
                                        <tr style="border-bottom: 1px solid var(--callysta-border-strong); background-color: var(--callysta-surface-inset); text-align: left;">
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">POP</th>
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">Username Lama</th>
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">Username Baru</th>
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">Nama Final</th>
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">Lokasi / RT-RW</th>
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">MAC (Caller ID)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($diff['renamed_customers'] as $row)
                                            <tr style="border-bottom: 1px solid var(--callysta-border);">
                                                <td style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-primary);">{{ $row['router_code'] }}</td>
                                                <td style="padding: 0.55rem 0.65rem; font-family: ui-monospace, monospace; color: var(--callysta-text-muted);">{{ $row['old_username'] }}</td>
                                                <td style="padding: 0.55rem 0.65rem; font-family: ui-monospace, monospace; font-weight: 600; color: var(--callysta-accent);">{{ $row['new_username'] }}</td>
                                                <td style="padding: 0.55rem 0.65rem; color: var(--callysta-text-primary);">{{ $row['final_name'] }}</td>
                                                <td style="padding: 0.55rem 0.65rem; color: var(--callysta-text-body);">{{ $row['kelurahan'] }} · {{ $row['rt_rw'] }}</td>
                                                <td style="padding: 0.55rem 0.65rem; font-family: ui-monospace, monospace; color: var(--callysta-text-muted);">{{ $row['caller_id'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        @else
                            @php
                                $rows = match ($this->activeBucket) {
                                    'lost' => $diff['lost_customers'],
                                    'disabled' => $diff['disabled_customers'],
                                    default => $diff['new_customers'],
                                };
                            @endphp

                            @if ($rows === [])
                                <div style="padding: 2rem 1rem; text-align: center; font-size: 0.85rem; color: var(--callysta-text-muted);">
                                    @if ($this->activeBucket === 'new')
                                        Tidak ada pelanggan pasang baru antara {{ $diff['from_period'] }} dan {{ $diff['to_period'] }}.
                                    @elseif ($this->activeBucket === 'lost')
                                        Tidak ada pelanggan hilang / berhenti antara {{ $diff['from_period'] }} dan {{ $diff['to_period'] }}.
                                    @else
                                        Tidak ada pelanggan dengan status isolir / disabled pada periode {{ $diff['to_period'] }}.
                                    @endif
                                </div>
                            @else
                                <table class="callysta-tabular" style="width: 100%; border-collapse: collapse; font-size: 0.825rem;">
                                    <thead>
                                        <tr style="border-bottom: 1px solid var(--callysta-border-strong); background-color: var(--callysta-surface-inset); text-align: left;">
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">No</th>
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">POP</th>
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">Nama Final</th>
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">Username PPPoE</th>
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">Lokasi / RT-RW</th>
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">Profile</th>
                                            <th scope="col" style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-muted);">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($rows as $idx => $row)
                                            <tr style="border-bottom: 1px solid var(--callysta-border);">
                                                <td style="padding: 0.55rem 0.65rem; color: var(--callysta-text-muted);">{{ $idx + 1 }}</td>
                                                <td style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-primary);">{{ $row['router_code'] }}</td>
                                                <td style="padding: 0.55rem 0.65rem; font-weight: 600; color: var(--callysta-text-primary);">{{ $row['final_name'] }}</td>
                                                <td style="padding: 0.55rem 0.65rem; font-family: ui-monospace, monospace; color: var(--callysta-text-body);">{{ $row['pppoe_username'] }}</td>
                                                <td style="padding: 0.55rem 0.65rem; color: var(--callysta-text-body);">{{ $row['kelurahan'] }} · {{ $row['rt_rw'] }}</td>
                                                <td style="padding: 0.55rem 0.65rem; color: var(--callysta-text-muted);">{{ $row['profile'] }}</td>
                                                <td style="padding: 0.55rem 0.65rem; white-space: nowrap;">
                                                    @if ($this->activeBucket === 'disabled')
                                                        <span class="callysta-status-pill" style="background-color: {{ ($row['newly_disabled'] ?? false) ? 'var(--callysta-status-err-bg)' : 'var(--callysta-status-warn-bg)' }}; color: {{ ($row['newly_disabled'] ?? false) ? 'var(--callysta-status-err-text)' : 'var(--callysta-status-warn-text)' }};">
                                                            {{ ($row['newly_disabled'] ?? false) ? 'Baru Di-isolir' : 'Disabled Lama' }}
                                                        </span>
                                                    @elseif ($row['is_online'])
                                                        <span class="callysta-status-pill" style="background-color: var(--callysta-status-ok-bg); color: var(--callysta-status-ok-text);">
                                                            Online
                                                        </span>
                                                    @else
                                                        <span class="callysta-status-pill" style="background-color: var(--callysta-surface-inset); color: var(--callysta-text-muted);">
                                                            Offline
                                                        </span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        @endif
                    </div>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
