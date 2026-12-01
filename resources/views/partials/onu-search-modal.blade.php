<dialog x-ref="searchDialog" class="onu-search-dialog" aria-labelledby="onu-search-modal-title" @cancel.prevent="closeSearchModal()" @click="if($event.target===$refs.searchDialog)closeSearchModal()">
    <div class="onu-search-shell">
        <div class="onu-search-head">
            <div>
                <h2 id="onu-search-modal-title">Cari ONU</h2>
                <p class="muted small">Nama, SN, deskripsi, atau tag di semua OLT Anda.</p>
            </div>
            <button type="button" class="icon-button" @click="closeSearchModal()" aria-label="Tutup pencarian">
                <i data-lucide="x"></i>
            </button>
        </div>

        <div class="onu-search-input-wrap">
            <i data-lucide="search"></i>
            <label class="sr-only" for="global-onu-search-input">Cari ONU di semua OLT</label>
            <input
                id="global-onu-search-input"
                x-ref="searchInput"
                x-model.debounce.220ms="query"
                @keydown="searchKeydown($event)"
                type="text"
                inputmode="search"
                autocomplete="off"
                spellcheck="false"
                placeholder="Cari ONU di semua OLT: nama, SN, deskripsi, atau tag..."
            >
            <button type="button" class="icon-button onu-search-clear" x-show="query.trim()" @click="query=''; $refs.searchInput?.focus()" aria-label="Bersihkan pencarian">
                <i data-lucide="x"></i>
            </button>
        </div>

        <div class="onu-search-meta" x-show="query.trim()">
            <span class="small muted" aria-live="polite" x-text="searchLoading ? 'Mencari ONU di semua OLT…' : (searchTotal + ' ONU ditemukan')"></span>
            <span class="small muted onu-search-hint" x-show="!searchLoading && filteredOnus.length">Klik hasil untuk buka 1 PON &middot; &uarr;&darr; &amp; Enter</span>
        </div>

        <div class="onu-search-body" role="listbox" aria-label="Hasil pencarian ONU">
            <div class="onu-search-idle" x-show="!query.trim()">
                <i data-lucide="search"></i>
                <p class="muted small">Ketik nama pelanggan, serial number (SN), deskripsi, atau tag. Memilih hasil akan langsung membuka seluruh ONU pada 1 PON yang sama.</p>
            </div>

            <div class="onu-search-list" x-show="query.trim() && filteredOnus.length">
                <template x-for="(onu, idx) in filteredOnus" :key="onu.id">
                    <div
                        class="onu-search-item"
                        role="option"
                        tabindex="0"
                        :aria-selected="idx === searchActiveIndex"
                        :class="{'is-active': idx === searchActiveIndex}"
                        @mouseenter="searchActiveIndex = idx"
                        @click="jumpToOnuPon(onu)"
                        @keydown.enter.prevent="jumpToOnuPon(onu)"
                    >
                        <div class="onu-search-item-main">
                            <div class="onu-search-item-title">
                                <strong x-text="onuDisplayName(onu)"></strong>
                                <span class="status-badge" :class="phaseClass(onu.phase_state)">
                                    <span class="dot" :class="onu.phase_state==='working'?'green':onu.phase_state==='los'?'red':'amber'"></span>
                                    <span x-text="onuState(onu.phase_state)"></span>
                                </span>
                            </div>
                            <div class="onu-search-item-sub">
                                <span><i data-lucide="radio-tower"></i><span x-text="oltName(onu.olt_id)"></span></span>
                                <span class="mono" x-text="onuPosition(onu)"></span>
                                <span class="mono" x-text="'SN ' + onu.sn"></span>
                            </div>
                            <small class="muted onu-search-item-desc" x-show="onu.description && onu.description !== onu.name" x-text="onu.description"></small>
                        </div>
                        <div class="onu-search-item-right">
                            <div class="onu-search-signal">
                                <strong class="mono" :class="signalClass(onu)" x-text="onu.rx_power != null ? rx(onu.rx_power) : 'tak terbaca'"></strong>
                                <small class="muted" x-text="onu.rx_power != null ? (onu.last_online_at ? time(onu.last_online_at) : 'tersimpan') : 'tersimpan'"></small>
                            </div>
                            <button type="button" class="icon-button" @click.stop="closeSearchModal(); inspectOnu(onu)" title="Lihat detail ONU" :aria-label="'Detail ONU ' + onuDisplayName(onu)">
                                <i data-lucide="eye"></i>
                            </button>
                        </div>
                    </div>
                </template>
            </div>

            <div class="empty-state" x-show="query.trim() && !searchLoading && !filteredOnus.length">
                <i data-lucide="search-x"></i>
                <strong>ONU tidak ditemukan</strong>
                <p>Coba kata kunci nama pelanggan, serial number (SN), deskripsi, atau tag lainnya.</p>
            </div>
        </div>
    </div>
</dialog>
