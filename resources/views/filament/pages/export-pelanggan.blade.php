@php
    $preview = $this->getPreviewData();
@endphp

<x-filament-panels::page>
    <div style="display: flex; flex-direction: column; gap: 1.25rem;">
        {{ $this->form }}

        <x-filament::section>
            <div
                x-data="{
                    copied: false,
                    async copyWhatsapp() {
                        const text = this.$refs.waText ? this.$refs.waText.value : '';
                        if (!text) return;
                        try {
                            await navigator.clipboard.writeText(text);
                        } catch (e) {
                            this.$refs.waText.select();
                            document.execCommand('copy');
                        }
                        this.copied = true;
                        $wire.notifyCopied();
                        setTimeout(() => this.copied = false, 2200);
                    }
                }"
                style="display: flex; flex-direction: column; gap: 1rem;"
            >
                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;">
                    <div class="callysta-tabular" style="display: flex; align-items: center; gap: 0.65rem;">
                        <x-filament::badge :color="$preview['total'] > 0 ? 'success' : 'warning'" size="lg">
                            {{ number_format($preview['total']) }} pelanggan cocok
                        </x-filament::badge>
                        <span style="font-size: 0.8125rem; color: var(--callysta-text-muted);">
                            {{ count($preview['headers']) }} kolom dipilih
                        </span>
                    </div>

                    <div style="display: flex; flex-wrap: wrap; gap: 0.55rem;">
                        <x-filament::button
                            color="primary"
                            icon="callysta-export"
                            wire:click="downloadExcel"
                            :disabled="$preview['total'] === 0"
                        >
                            Download Excel (.xlsx)
                        </x-filament::button>

                        <button
                            type="button"
                            class="callysta-btn-secondary"
                            x-on:click="copyWhatsapp()"
                            @disabled($preview['total'] === 0)
                        >
                            <span x-show="!copied">Copy Teks WhatsApp</span>
                            <span x-show="copied" x-cloak>Tersalin ke Clipboard</span>
                        </button>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1rem;">
                    <div style="border: 1px solid var(--callysta-border); border-radius: 0.5rem; padding: 0.95rem; background-color: var(--callysta-surface-inset);">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.5rem;">
                            <label for="callysta-wa-preview" style="font-weight: 600; font-size: 0.875rem; color: var(--callysta-text-primary);">
                                Preview Teks WhatsApp
                            </label>
                            <span style="font-size: 0.75rem; color: var(--callysta-text-muted);">Siap paste ke grup / penarik iuran</span>
                        </div>
                        <textarea
                            id="callysta-wa-preview"
                            x-ref="waText"
                            readonly
                            rows="14"
                            class="callysta-input"
                            style="width: 100%; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 0.8rem; line-height: 1.5; padding: 0.75rem; border-radius: 0.375rem; border: 1px solid var(--callysta-border-strong); background-color: var(--callysta-surface-card); color: var(--callysta-text-primary); resize: vertical;"
                        >{{ $preview['whatsappText'] }}</textarea>
                    </div>

                    <div style="border: 1px solid var(--callysta-border); border-radius: 0.5rem; padding: 0.95rem; background-color: var(--callysta-surface-card); overflow-x: auto;">
                        <div class="callysta-tabular" style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.5rem;">
                            <span style="font-weight: 600; font-size: 0.875rem; color: var(--callysta-text-primary);">Preview Tabel Excel</span>
                            <span style="font-size: 0.75rem; color: var(--callysta-text-muted);">
                                Menampilkan {{ min(20, $preview['total']) }} dari {{ number_format($preview['total']) }} baris
                            </span>
                        </div>

                        @if ($preview['total'] === 0)
                            <div style="padding: 2rem 1rem; text-align: center; font-size: 0.85rem; color: var(--callysta-text-muted);">
                                Belum ada data yang cocok dengan filter saat ini. Sesuaikan Periode, POP, Kelurahan, atau RT/RW di atas.
                            </div>
                        @else
                            <table class="callysta-tabular" style="width: 100%; border-collapse: collapse; font-size: 0.8125rem;">
                                <thead>
                                    <tr style="border-bottom: 1px solid var(--callysta-border-strong); background-color: var(--callysta-surface-inset); text-align: left;">
                                        @if ($preview['includeNumber'])
                                            <th scope="col" style="padding: 0.5rem; font-weight: 600; color: var(--callysta-text-muted);">No</th>
                                        @endif
                                        @foreach ($preview['headers'] as $header)
                                            <th scope="col" style="padding: 0.5rem; font-weight: 600; color: var(--callysta-text-muted); white-space: nowrap;">{{ $header }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($preview['rows'] as $rowIndex => $row)
                                        <tr style="border-bottom: 1px solid var(--callysta-border);">
                                            @if ($preview['includeNumber'])
                                                <td style="padding: 0.45rem 0.5rem; color: var(--callysta-text-muted);">{{ $rowIndex + 1 }}</td>
                                            @endif
                                            @foreach ($row as $cell)
                                                <td style="padding: 0.45rem 0.5rem; color: var(--callysta-text-primary); white-space: nowrap;">{{ $cell }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
