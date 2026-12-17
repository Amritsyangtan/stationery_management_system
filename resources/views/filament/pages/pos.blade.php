<x-filament-panels::page>
    @php
        $t = $this->totals;
        $p = $this->payment;
        $money = fn ($v, $sym = true) => \App\Support\Money::format($v, false, $sym);
    @endphp

    <div class="sp-pos"
         x-data
         x-on:keydown.window.f2.prevent="$refs.search.focus()"
         x-on:keydown.window.f4.prevent="$refs.customer && $refs.customer.focus()"
         x-on:keydown.window.f8.prevent="$refs.cash.focus(); $refs.cash.select()"
         x-on:keydown.window.f9.prevent="$wire.checkout()"
         x-on:keydown.window.escape="$wire.set('search', ''); $refs.search.focus()"
         x-init="$nextTick(() => window.matchMedia('(pointer: fine)').matches && $refs.search.focus())">

        {{-- ═══════════ बायाँ: खोज र Cart ═══════════ --}}
        <section class="sp-card">
            <div class="sp-search-wrap">
                <span class="sp-search-icon" wire:loading.remove wire:target="search,scan">🔍</span>
                <span class="sp-search-icon" wire:loading wire:target="search,scan"><span class="sp-spinner"></span></span>
                <input x-ref="search" type="search" inputmode="search" autocomplete="off"
                       class="sp-input sp-search"
                       placeholder="सामानको नाम, Code वा Barcode scan…"
                       wire:model.live.debounce.250ms="search" wire:keydown.enter.prevent="scan">
            </div>

            @if (count($this->searchResults))
                <div class="sp-results">
                    @foreach ($this->searchResults as $r)
                        <div class="sp-result" tabindex="0" role="button"
                             wire:click="addUnit({{ $r['id'] }})" wire:keydown.enter="addUnit({{ $r['id'] }})" wire:key="sr-{{ $r['id'] }}">
                            <div style="min-width:0">
                                <div class="sp-result-name">{{ $r['name'] }}</div>
                                <div class="sp-muted {{ $r['out'] ? 'sp-out' : '' }}">
                                    <span class="sp-badge">{{ $r['unit'] }}</span> Stock: {{ $r['stock'] }}
                                </div>
                            </div>
                            <div class="sp-num">
                                <div style="font-weight:700">{{ $r['retail'] }}</div>
                                @if ($r['wholesale'])<div class="sp-muted">थोक {{ $r['wholesale'] }}</div>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @elseif (mb_strlen(trim($search)) >= 2)
                <div class="sp-muted" style="margin-top:.5rem">"{{ $search }}" भेटिएन</div>
            @endif

            <div class="sp-cart" wire:loading.class="sp-busy" wire:target="addUnit,inc,dec,removeRow,cart,billDiscount,tier,customerId,billTo,resume">
                @if (count($cart))
                    <div class="sp-cart-head">
                        <span>सामान</span><span>Unit</span><span>मात्रा</span>
                        <span class="sp-num">दर</span><span class="sp-num">छुट</span><span class="sp-num">रकम</span><span></span>
                    </div>
                @endif

                @forelse ($cart as $key => $row)
                    <div class="sp-cart-row" wire:key="row-{{ $key }}">
                        <div class="sp-c-name">
                            <div class="sp-cart-name">{{ $row['name'] }}</div>
                            <div class="sp-cart-meta">{{ $row['code'] }} · Stock: {{ $row['stock'] }}</div>
                            @if ($row['note'])<div class="sp-note">{{ $row['note'] }}</div>@endif
                        </div>
                        <div class="sp-c-unit">
                            <span class="sp-lbl">Unit</span>
                            <select class="sp-input sm" wire:model.live="cart.{{ $key }}.unit_id">
                                @foreach ($row['units'] as $uid => $label)
                                    <option value="{{ $uid }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sp-c-qty">
                            <span class="sp-lbl">मात्रा</span>
                            <div class="sp-qty">
                                <button type="button" class="sp-btn sp-btn-ghost sp-btn-icon" wire:click="dec('{{ $key }}')" aria-label="घटाउने">−</button>
                                <input type="number" inputmode="decimal" step="any" min="0" class="sp-input sm" wire:model.live.debounce.400ms="cart.{{ $key }}.qty">
                                <button type="button" class="sp-btn sp-btn-ghost sp-btn-icon" wire:click="inc('{{ $key }}')" aria-label="बढाउने">+</button>
                            </div>
                        </div>
                        <div class="sp-c-rate">
                            <span class="sp-lbl">दर</span>
                            @if ($this->canEditPrice())
                                <input type="number" inputmode="decimal" step="0.01" min="0" class="sp-input sm num" wire:model.live.debounce.500ms="cart.{{ $key }}.rate">
                            @else
                                <div class="sp-num">{{ $money($row['rate'], false) }}</div>
                            @endif
                            @if ($row['manual'])<div class="sp-note">सूची: {{ $row['list_rate'] }}</div>@endif
                        </div>
                        <div class="sp-c-disc">
                            <span class="sp-lbl">छुट (रु.)</span>
                            <input type="number" inputmode="decimal" step="0.01" min="0" class="sp-input sm num" wire:model.live.debounce.500ms="cart.{{ $key }}.discount">
                        </div>
                        <div class="sp-c-amt sp-num">
                            <span class="sp-lbl">रकम</span>
                            <strong>{{ $money($t['lines'][$key] ?? 0, false) }}</strong>
                        </div>
                        <div class="sp-c-del">
                            <button type="button" class="sp-btn sp-btn-danger sp-btn-icon" wire:click="removeRow('{{ $key }}')" title="हटाउने" aria-label="हटाउने">✕</button>
                        </div>
                    </div>
                @empty
                    <div class="sp-empty">
                        <span class="sp-empty-icon">🛒</span>
                        Cart खाली छ<br><span class="sp-muted">सामान खोज्नुहोस् वा Barcode scan गर्नुहोस्</span>
                    </div>
                @endforelse
            </div>

            <div class="sp-cart-foot">
                <div class="sp-keys">
                    <span><kbd class="sp-kbd">F2</kbd> खोज</span><span><kbd class="sp-kbd">F4</kbd> ग्राहक</span>
                    <span><kbd class="sp-kbd">F8</kbd> नगद</span><span><kbd class="sp-kbd">F9</kbd> बिक्री पूरा</span>
                    <span><kbd class="sp-kbd">Esc</kbd> खोज खाली</span>
                </div>
                <div style="display:flex;gap:.5rem">
                    <button type="button" class="sp-btn sp-btn-ghost" wire:click="hold" @disabled(empty($cart))>⏸ Hold</button>
                    <button type="button" class="sp-btn sp-btn-ghost" wire:click="resetBill" wire:confirm="बिल खाली गर्ने?">↺ नयाँ बिल</button>
                </div>
            </div>

            @if (count($this->heldBills))
                <div style="margin-top:.75rem">
                    <div class="sp-muted">Hold गरिएका बिल</div>
                    <div class="sp-held">
                        @foreach ($this->heldBills as $h)
                            <span class="sp-badge warn" wire:key="h-{{ $h['id'] }}">
                                <a href="#" wire:click.prevent="resume({{ $h['id'] }})">▶ {{ $h['label'] }} ({{ $h['items'] }}) · {{ $h['time'] }}</a>
                                <a href="#" wire:click.prevent="deleteHeld({{ $h['id'] }})" aria-label="हटाउने">✕</a>
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif
        </section>

        {{-- ═══════════ दायाँ: ग्राहक, हिसाब, भुक्तानी ═══════════ --}}
        <aside class="sp-pos-side">
            {{-- ग्राहक --}}
            <div class="sp-card">
                <div class="sp-card-title">
                    <span>👤 ग्राहक</span>
                    <a href="{{ \App\Filament\Resources\CustomerResource::getUrl('create') }}" target="_blank" class="sp-muted">+ नयाँ</a>
                </div>
                @if ($this->customer)
                    @php($c = $this->customer)
                    <div class="sp-row" style="align-items:flex-start">
                        <div style="min-width:0">
                            <div style="font-weight:700">{{ $c->name }} <span class="sp-badge">{{ $c->group?->name_np }}</span></div>
                            <div class="sp-muted">{{ $c->phone }} @if ($c->school) · {{ $c->school->name }} @endif</div>
                        </div>
                        <button type="button" class="sp-btn sp-btn-ghost sp-btn-icon" wire:click="clearCustomer" aria-label="ग्राहक हटाउने">✕</button>
                    </div>
                    <div class="sp-row">
                        <span class="sp-muted">बाँकी</span>
                        <strong>{{ $money($c->current_balance) }}</strong>
                    </div>
                    <div class="sp-row">
                        <span class="sp-muted">उधारो सीमा</span>
                        <span>{{ $c->effectiveCreditLimit() > 0 ? $money($c->effectiveCreditLimit()) : 'असीमित' }}</span>
                    </div>
                    @if ($c->school_id)
                        <div style="margin-top:.4rem">
                            <div class="sp-muted" style="margin-bottom:.25rem">कसको खातामा?</div>
                            <select class="sp-input sm" wire:model.live="billTo">
                                <option value="customer">{{ $c->name }} (आफ्नै)</option>
                                <option value="school">{{ $c->school?->name }} (विद्यालय)</option>
                            </select>
                        </div>
                    @endif
                @else
                    <input x-ref="customer" type="search" class="sp-input" placeholder="नाम वा फोन (F4) — नछाने Walk-in"
                           wire:model.live.debounce.300ms="customerSearch">
                    @if (count($this->customerResults))
                        <div class="sp-results">
                            @foreach ($this->customerResults as $cr)
                                <div class="sp-result" tabindex="0" role="button" wire:click="selectCustomer({{ $cr['id'] }})" wire:key="cr-{{ $cr['id'] }}">
                                    <span>{{ $cr['label'] }}</span><span class="sp-muted">{{ $cr['balance'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <input type="text" class="sp-input sm" style="margin-top:.5rem" placeholder="Walk-in नाम (वैकल्पिक)" wire:model="walkinName">
                @endif

                <div style="margin-top:.75rem">
                    <div class="sp-muted" style="margin-bottom:.25rem">मूल्य</div>
                    <div class="sp-seg">
                        <label><input type="radio" value="auto" wire:model.live="tier"><span>स्वतः</span></label>
                        <label><input type="radio" value="retail" wire:model.live="tier"><span>खुद्रा</span></label>
                        @if ($this->canWholesale())
                            <label><input type="radio" value="wholesale" wire:model.live="tier"><span>थोक</span></label>
                        @endif
                    </div>
                </div>
            </div>

            {{-- हिसाब --}}
            <div class="sp-card">
                @if (! $t['ok'])<div class="sp-alert danger">{{ $t['error'] }}</div>@endif
                <div class="sp-row"><span class="sp-muted">कुल</span><span class="sp-num">{{ $money($t['subtotal'] ?? 0) }}</span></div>
                <div class="sp-row"><span class="sp-muted">सामानमा छुट</span><span class="sp-num">− {{ $money($t['item_discount'] ?? 0) }}</span></div>
                <div class="sp-row">
                    <span class="sp-muted">Bill छुट</span>
                    <input type="number" inputmode="decimal" step="0.01" min="0" class="sp-input sm num" style="max-width:130px" wire:model.live.debounce.500ms="billDiscount">
                </div>
                @if (\App\Support\Money::cmp($t['vat_amount'] ?? 0, 0) > 0)
                    <div class="sp-row"><span class="sp-muted">VAT ({{ (float) ($t['vat_rate'] ?? 0) }}%)</span><span class="sp-num">{{ $money($t['vat_amount']) }}</span></div>
                @endif
                <div class="sp-divider"></div>
                <div class="sp-row" wire:loading.class="sp-busy" wire:target="cart,billDiscount,addUnit,inc,dec,removeRow,tier,customerId"><strong>जम्मा</strong><span class="sp-total-grand">{{ $money($t['grand_total']) }}</span></div>
            </div>

            {{-- भुक्तानी --}}
            <div class="sp-card">
                <div class="sp-card-title"><span>💵 भुक्तानी</span></div>

                <label class="sp-lbl" for="payMethod">भुक्तानी माध्यम</label>
                <select id="payMethod" class="sp-input" wire:model.live="payMethod">
                    <option value="cash">💵 नगद (Cash)</option>
                    <option value="bank">🏦 Bank / Card</option>
                    <option value="qr">📱 QR / Wallet (eSewa, Khalti…)</option>
                    <option value="split">🔀 मिश्रित (नगद + Bank + QR)</option>
                </select>

                @if ($payMethod !== 'split')
                    <div class="sp-pay-one">
                        <div>
                            <label class="sp-lbl">प्राप्त रकम <span class="sp-muted">(F8)</span></label>
                            <input x-ref="cash" type="number" inputmode="decimal" step="0.01" min="0" class="sp-input num sp-input-big" wire:model.live.debounce.400ms="received">
                        </div>
                        @if ($payMethod !== 'cash')
                            <div>
                                <label class="sp-lbl">Reference / Txn नं.</label>
                                <input type="text" class="sp-input" placeholder="वैकल्पिक" wire:model="payRef">
                            </div>
                        @endif
                    </div>
                @else
                    <div class="sp-pay-split">
                        <div>
                            <label class="sp-lbl">💵 नगद <span class="sp-muted">(F8)</span></label>
                            <input x-ref="cash" type="number" inputmode="decimal" step="0.01" min="0" class="sp-input num" wire:model.live.debounce.400ms="cash">
                        </div>
                        <div class="sp-pay-pair">
                            <div><label class="sp-lbl">🏦 Bank</label><input type="number" inputmode="decimal" step="0.01" min="0" class="sp-input num" wire:model.live.debounce.400ms="bank"></div>
                            <div><label class="sp-lbl">Ref</label><input type="text" class="sp-input" placeholder="वैकल्पिक" wire:model="bankRef"></div>
                        </div>
                        <div class="sp-pay-pair">
                            <div><label class="sp-lbl">📱 QR</label><input type="number" inputmode="decimal" step="0.01" min="0" class="sp-input num" wire:model.live.debounce.400ms="qr"></div>
                            <div><label class="sp-lbl">Ref</label><input type="text" class="sp-input" placeholder="वैकल्पिक" wire:model="qrRef"></div>
                        </div>
                    </div>
                @endif

                <div class="sp-quick">
                    <button type="button" class="sp-btn sp-btn-ghost" wire:click="fillCash">ठ्याक्कै</button>
                    @if (in_array($payMethod, ['cash', 'split'], true))
                        <button type="button" class="sp-btn sp-btn-ghost" wire:click="addCash(100)">+१००</button>
                        <button type="button" class="sp-btn sp-btn-ghost" wire:click="addCash(500)">+५००</button>
                        <button type="button" class="sp-btn sp-btn-ghost" wire:click="addCash(1000)">+१०००</button>
                    @endif
                    <button type="button" class="sp-btn sp-btn-ghost" wire:click="$set('{{ $payMethod === 'split' ? 'cash' : 'received' }}', 0)">०</button>
                </div>

                <div class="sp-divider"></div>
                <div class="sp-row"><span>फिर्ता दिने</span><strong class="sp-num" style="color:var(--sp-success)">{{ $money($p['change']) }}</strong></div>
                <div class="sp-row"><span>उधारो (बाँकी)</span>
                    <strong class="sp-num" style="color:{{ \App\Support\Money::cmp($p['due'], 0) > 0 ? 'var(--sp-danger)' : 'inherit' }}">{{ $money($p['due']) }}</strong></div>

                @if ($this->creditWarning)
                    <div class="sp-alert">{{ $this->creditWarning }}</div>
                    @if (str_contains($this->creditWarning, 'सीमा नाघ्छ') && \App\Filament\Support\UI::can('customer.credit_override'))
                        <input type="text" class="sp-input sm" placeholder="सीमा नाघ्ने कारण (अनिवार्य)" wire:model="overrideReason">
                    @endif
                @endif

                <input type="text" class="sp-input sm" style="margin-top:.5rem" placeholder="कैफियत (वैकल्पिक)" wire:model="notes">

                <div class="sp-row" style="margin-top:.5rem">
                    <span class="sp-muted">Print</span>
                    <div class="sp-seg" style="grid-template-columns:1fr 1fr;flex:1;max-width:200px">
                        <label><input type="radio" value="thermal" wire:model="printFormat"><span>80mm</span></label>
                        <label><input type="radio" value="a4" wire:model="printFormat"><span>A4</span></label>
                    </div>
                </div>

                <div class="sp-desktop-checkout" style="margin-top:.75rem">
                    <button type="button" class="sp-btn sp-btn-success sp-btn-lg" wire:click="checkout" wire:loading.attr="disabled" wire:target="checkout" @disabled(empty($cart) || ! $t['ok'])>
                        <span wire:loading.remove wire:target="checkout">✔ बिक्री पूरा <kbd class="sp-kbd" style="margin-left:.3rem">F9</kbd></span>
                        <span wire:loading wire:target="checkout" class="sp-btn-loading"><span class="sp-spinner light"></span> बिक्री हुँदैछ…</span>
                    </button>
                </div>

                @if ($lastSaleId)
                    <div class="sp-row" style="margin-top:.6rem">
                        <span class="sp-muted">अघिल्लो बिल</span>
                        <span style="display:flex;gap:.35rem">
                            <a class="sp-btn sp-btn-ghost" target="_blank" href="{{ route('print.sale', [$lastSaleId, 'thermal']) }}">🖨 80mm</a>
                            <a class="sp-btn sp-btn-ghost" target="_blank" href="{{ route('print.sale', [$lastSaleId, 'a4']) }}">🖨 A4</a>
                        </span>
                    </div>
                @endif
            </div>
        </aside>

        {{-- Mobile: तल टाँसिने जम्मा + बिक्री बटन --}}
        <div class="sp-mobile-bar">
            <div>
                <div class="sp-muted">{{ count($cart) }} सामान · जम्मा</div>
                <div class="sp-total-grand">{{ $money($t['grand_total']) }}</div>
            </div>
            <button type="button" class="sp-btn sp-btn-success" wire:click="checkout" wire:loading.attr="disabled" wire:target="checkout" @disabled(empty($cart) || ! $t['ok'])>
                <span wire:loading.remove wire:target="checkout">✔ बिक्री पूरा</span>
                <span wire:loading wire:target="checkout" class="sp-btn-loading"><span class="sp-spinner light"></span> पर्खनुहोस्…</span>
            </button>
        </div>
    </div>
</x-filament-panels::page>
