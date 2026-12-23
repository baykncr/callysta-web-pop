@php
    /** @var array{router_type: string, is_pop: bool, allowed_address_expr: string, steps: list<array{step: int, title: string, note: string, command: string}>} $script */
@endphp

<div style="display: flex; flex-direction: column; gap: 0.9rem;">
    @if ($script['is_pop'])
        <div style="border: 1px solid var(--callysta-accent-border); background-color: var(--callysta-accent-subtle); color: var(--callysta-text-primary); border-radius: 0.5rem; padding: 0.7rem 0.9rem; font-size: 0.8125rem; line-height: 1.5;">
            <strong>Urutan Penting (POP PPPoE — RouterOS v7):</strong> Copy-paste <strong>Tahap 1</strong> dulu di New Terminal WinBox, tunggu sampai muncul <code>progress: done</code>, baru lanjut copy-paste <strong>Tahap 2</strong>.
        </div>
    @else
        <div style="border: 1px solid var(--callysta-border-strong); background-color: var(--callysta-surface-inset); color: var(--callysta-text-primary); border-radius: 0.5rem; padding: 0.7rem 0.9rem; font-size: 0.8125rem; line-height: 1.5;">
            <strong>Mode Backup-Only (Korporat / Sekolah):</strong> Kompatibel untuk <strong>RouterOS v6 maupun v7</strong>. Cukup aktifkan SSH tanpa perlu sertifikat SSL atau REST API.
        </div>
    @endif

    @foreach ($script['steps'] as $item)
        <div
            x-data="{
                copied: false,
                async copyStep() {
                    const text = this.$refs.cmd ? this.$refs.cmd.textContent : '';
                    if (!text) return;
                    try {
                        await navigator.clipboard.writeText(text);
                    } catch (e) {
                        const ta = document.createElement('textarea');
                        ta.value = text;
                        document.body.appendChild(ta);
                        ta.select();
                        document.execCommand('copy');
                        document.body.removeChild(ta);
                    }
                    this.copied = true;
                    setTimeout(() => this.copied = false, 2000);
                }
            }"
            style="border: 1px solid var(--callysta-border); background-color: var(--callysta-surface-card); border-radius: 0.5rem; padding: 0.85rem 1rem;"
        >
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.6rem; margin-bottom: 0.45rem;">
                <div style="display: flex; align-items: center; gap: 0.5rem;">
                    <span class="callysta-tabular" style="display: inline-flex; align-items: center; justify-content: center; padding: 0.12rem 0.5rem; border-radius: 9999px; font-size: 0.72rem; font-weight: 700; background-color: var(--callysta-accent-subtle); color: var(--callysta-accent); border: 1px solid var(--callysta-accent-border);">
                        Tahap {{ $item['step'] }}
                    </span>
                    <span style="font-weight: 600; font-size: 0.85rem; color: var(--callysta-text-primary);">
                        {{ $item['title'] }}
                    </span>
                </div>

                <button
                    type="button"
                    class="callysta-btn-secondary"
                    x-on:click="copyStep()"
                    style="padding: 0.32rem 0.65rem; font-size: 0.76rem;"
                >
                    <span x-show="!copied">Copy Tahap {{ $item['step'] }}</span>
                    <span x-show="copied" x-cloak style="color: var(--callysta-status-ok-text); font-weight: 600;">Tersalin!</span>
                </button>
            </div>

            <p style="margin: 0 0 0.5rem 0; font-size: 0.78rem; color: var(--callysta-text-muted); line-height: 1.45;">
                {{ $item['note'] }}
            </p>

            <pre style="margin: 0; padding: 0.7rem 0.85rem; border-radius: 0.375rem; border: 1px solid var(--callysta-border-strong); background-color: var(--callysta-surface-inset); color: var(--callysta-text-primary); font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 0.78rem; line-height: 1.55; overflow-x: auto; white-space: pre;"><code x-ref="cmd">{{ $item['command'] }}</code></pre>
        </div>
    @endforeach
</div>
