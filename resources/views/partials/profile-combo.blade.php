@php
    $inputId = 'prov-' . str_replace('_', '-', $field);
    $allowEmpty = $allowEmpty ?? false;
    $emptyLabel = $emptyLabel ?? 'Kosong (tanpa limit)';
    $requiredExpr = $requiredExpr ?? null;
    $maxlength = $maxlength ?? 80;
@endphp
<div class="prov-field" @if(!empty($showExpr)) x-show="{{ $showExpr }}" @endif>
    <label class="prov-field-label" for="{{ $inputId }}">{!! $label !!}</label>
    <div class="prov-combo" :class="{'is-open': openProfileMenu==='{{ $field }}'}" @click.outside="closeProfileCombo('{{ $field }}')">
        <div class="prov-combo-control">
            <input
                id="{{ $inputId }}"
                type="text"
                class="prov-combo-input"
                x-model="provisionForm.{{ $field }}"
                @if($requiredExpr) :required="{{ $requiredExpr }}" @endif
                maxlength="{{ $maxlength }}"
                autocomplete="off"
                placeholder="{{ $placeholder }}"
                role="combobox"
                aria-autocomplete="list"
                :aria-expanded="openProfileMenu==='{{ $field }}'"
                @focus="openProfileCombo('{{ $field }}')"
                @click="openProfileCombo('{{ $field }}')"
                @input="onProfileComboInput('{{ $field }}', $event.target.value)"
                @keydown.escape.prevent.stop="closeProfileCombo('{{ $field }}')"
            >
            <button
                type="button"
                class="prov-combo-clear"
                x-show="provisionForm.{{ $field }}"
                @mousedown.prevent
                @click.stop="clearProfileCombo('{{ $field }}', $el.closest('.prov-combo').querySelector('input'))"
                aria-label="Kosongkan pilihan"
                title="Kosongkan"
            >&times;</button>
            <button
                type="button"
                class="prov-combo-toggle"
                @mousedown.prevent
                @click.stop="toggleProfileCombo('{{ $field }}')"
                aria-label="Tampilkan daftar profil dari OLT"
                title="Pilih dari daftar profil OLT"
            >
                <svg viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4.25 6.25L8 10l3.75-3.75" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
        </div>

        <div class="prov-combo-menu" x-show="openProfileMenu==='{{ $field }}'" x-cloak role="listbox">
            <div class="prov-combo-meta">
                <span x-text="oltProfilesLoading ? 'Memuat dari OLT…' : (filteredOltProfiles('{{ $kind }}', '{{ $field }}').length + ' / ' + (oltProfiles.{{ $kind }} || []).length + ' profil OLT')"></span>
                <span class="muted" x-show="profileMenuQuery">filter aktif</span>
            </div>

            @if($allowEmpty)
                <button
                    type="button"
                    class="prov-combo-option is-empty-opt"
                    :class="{'is-selected': !provisionForm.{{ $field }}}"
                    @mousedown.prevent
                    @click="selectOltProfile('{{ $field }}', '')"
                >
                    <span class="prov-combo-name">{{ $emptyLabel }}</span>
                </button>
            @endif

            <template x-for="item in filteredOltProfiles('{{ $kind }}', '{{ $field }}')" :key="item.name">
                <button
                    type="button"
                    class="prov-combo-option"
                    :class="{'is-selected': String(provisionForm.{{ $field }} || '').toLowerCase() === String(item.name || '').toLowerCase()}"
                    @mousedown.prevent
                    @click="selectOltProfile('{{ $field }}', item.name, item)"
                    role="option"
                >
                    <span class="prov-combo-name mono" x-text="item.name"></span>
                    <span class="prov-combo-sub muted" x-show="item.vlan || item.description" x-text="item.vlan ? ('VLAN ' + item.vlan) : item.description"></span>
                </button>
            </template>

            <div class="prov-combo-empty" x-show="!oltProfilesLoading && filteredOltProfiles('{{ $kind }}', '{{ $field }}').length === 0">
                <span x-show="(oltProfiles.{{ $kind }} || []).length > 0">Tidak ada profil yang cocok — tetap bisa pakai nama yang diketik.</span>
                <span x-show="(oltProfiles.{{ $kind }} || []).length === 0">Belum ada profil terbaca dari OLT. Klik <strong>Muat Profil OLT</strong> atau ketik manual.</span>
            </div>
        </div>
    </div>
</div>
