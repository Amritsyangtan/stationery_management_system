<x-filament-panels::page>
    <div class="sp-no-print">
        {{ $this->form }}
    </div>

    @php($d = $this->data)
    <section class="sp-card sp-loading-host">
        <div class="sp-overlay" wire:loading.flex>
            <span class="sp-spinner lg"></span><span>Report तयार हुँदैछ…</span>
        </div>
        @if (isset($d['error']))
            <div class="sp-alert danger">{{ $d['error'] }}</div>
        @else
            <div class="sp-report-head">
                <div>
                    <div class="sp-report-title">{{ $d['title'] }}</div>
                    <div class="sp-muted">{{ $d['period'] }} · {{ count($d['rows']) }} row</div>
                </div>
                <div class="sp-report-actions sp-no-print">
                    <button type="button" class="sp-btn sp-btn-ghost" wire:click="exportPdf" wire:loading.attr="disabled" wire:target="exportPdf"><span wire:loading wire:target="exportPdf" class="sp-spinner"></span>⬇ PDF</button>
                    <button type="button" class="sp-btn sp-btn-ghost" wire:click="exportXlsx" wire:loading.attr="disabled" wire:target="exportXlsx"><span wire:loading wire:target="exportXlsx" class="sp-spinner"></span>⬇ Excel</button>
                    <button type="button" class="sp-btn sp-btn-ghost" wire:click="exportCsv" wire:loading.attr="disabled" wire:target="exportCsv"><span wire:loading wire:target="exportCsv" class="sp-spinner"></span>⬇ CSV</button>
                    <button type="button" class="sp-btn sp-btn-primary" onclick="window.print()">🖨 Print</button>
                </div>
            </div>

            <div class="sp-table-wrap">
                <table class="sp-table">
                    <thead>
                    <tr>@foreach ($d['columns'] as $label)<th>{{ $label }}</th>@endforeach</tr>
                    </thead>
                    <tbody>
                    @forelse ($d['rows'] as $row)
                        <tr>
                            @foreach ($d['columns'] as $k => $label)
                                @php($v = $row[$k] ?? '')
                                <td class="{{ is_numeric($v) ? 'sp-num' : '' }}">{{ is_numeric($v) && str_contains((string) $v, '.') ? \App\Support\Money::format($v, false, false) : $v }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($d['columns']) }}" style="text-align:center;padding:2.5rem" class="sp-muted">📭 यो अवधिमा कुनै record छैन</td></tr>
                    @endforelse
                    </tbody>
                    @if (! empty($d['totals']))
                        <tfoot>
                        <tr>
                            @foreach ($d['columns'] as $k => $label)
                                <td class="sp-num">{{ $loop->first && ! isset($d['totals'][$k]) ? 'जम्मा' : (isset($d['totals'][$k]) ? (str_contains((string) $d['totals'][$k], '.') ? \App\Support\Money::format($d['totals'][$k], false, false) : $d['totals'][$k]) : '') }}</td>
                            @endforeach
                        </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
            @if (! empty($d['note']))<div class="sp-note-box">💡 {{ $d['note'] }}</div>@endif
        @endif
    </section>
</x-filament-panels::page>
