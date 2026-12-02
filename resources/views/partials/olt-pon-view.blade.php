<section class="pon-page" x-show="activePage==='olt-pon' && selected" x-cloak aria-label="Detail PON OLT">
    <div class="pon-top-nav">
        <button type="button" class="pon-back-link" @click="showPage('dashboard')">
            <i data-lucide="arrow-left"></i>
            <span>Dashboard</span>
        </button>
    </div>

    <div class="pon-header">
        <div class="pon-header-identity">
            <span class="device-icon" :class="selected?.status==='Online' ? 'is-online' : ''">
                <i data-lucide="server"></i>
            </span>
            <div class="pon-header-copy">
                <div class="pon-header-title-row">
                    <h1 x-text="selected?.name || 'OLT'"></h1>
                    <span class="pon-chassis-pill mono" x-text="selected?.chassis_type"></span>
                    <span class="status-badge" :class="selected?.status==='Online'?'online':'offline'">
                        <span class="dot" :class="selected?.last_connection_error?'red':selected?.status==='Online'?'green':'gray'"></span>
                        <span x-text="selected?.status || '—'"></span>
                    </span>
                </div>
                <p class="muted small pon-header-sub">
                    <span x-text="activePonPort ? ponOptionLabel(activePonPort) : ('Semua PON · ' + (selected?.ports_count ?? 0) + ' port')"></span>
                    <span>&middot;</span>
                    <span x-text="selected?.last_sync_at ? ('Sinkron terakhir ' + time(selected.last_sync_at)) : 'Belum pernah sinkronisasi'"></span>
                </p>
            </div>
        </div>

        <div class="pon-header-actions">
            <button type="button" class="btn secondary" x-show="db.permissions.operate" :disabled="selected && syncing.includes(selected.id)" @click="selected && sync(selected)">
                <i data-lucide="refresh-cw" :class="{'spinning': selected && syncing.includes(selected.id)}"></i>
                <span x-text="selected && syncing.includes(selected.id) ? 'Sinkron…' : 'Sinkron'"></span>
            </button>
            <button type="button" class="btn secondary" :disabled="directoryBusy" @click="loadDirectory()">
                <i data-lucide="rotate-cw" :class="{'spinning': directoryBusy}"></i>
                <span>Muat ulang</span>
            </button>
            <button type="button" class="btn primary" x-show="db.permissions.operate && selected && supportsFeature(selected,'provision')" @click.stop="open('provision', selected)">
                <i data-lucide="plus"></i>
                <span>Pasang ONU</span>
            </button>
            <div class="olt-menu-anchor">
                <button type="button" class="btn secondary icon-only-btn" @click.stop="ponOltMenuOpen = !ponOltMenuOpen" aria-label="Menu lainnya untuk OLT">
                    <i data-lucide="more-horizontal"></i>
                </button>
                <div class="olt-dropdown-menu" x-show="ponOltMenuOpen" x-cloak @click.stop>
                    <button type="button" @click="ponOltMenuOpen=false; open('view', selected)"><i data-lucide="eye"></i><span>Detail Sistem OLT</span></button>
                    <button type="button" @click="ponOltMenuOpen=false; open('ports', selected)"><i data-lucide="git-fork"></i><span>Daftar Port PON</span></button>
                    <button type="button" x-show="db.permissions.cli && selected && supportsFeature(selected,'cli')" @click="ponOltMenuOpen=false; openCli(selected)"><i data-lucide="terminal"></i><span>Web CLI</span></button>
                    <button type="button" x-show="db.permissions.manage" @click="ponOltMenuOpen=false; editOlt(selected)"><i data-lucide="pencil"></i><span>Edit OLT</span></button>
                    <button type="button" x-show="db.permissions.manage && db.permissions.cli && selected?.connection_mode==='real' && supportsFeature(selected,'backup')" @click="ponOltMenuOpen=false; open('backups', selected)"><i data-lucide="layers-2"></i><span>Backup Konfigurasi</span></button>
                </div>
            </div>
        </div>
    </div>

    <div class="panel pon-controls-card">
        <div class="pon-controls-row">
            <div class="pon-selector-group">
                <select class="power-select pon-port-select" x-model="onuPort" @change="highlightedOnuId = null" aria-label="Pilih Port PON">
                    <option value="all" x-text="'Semua PON (' + (selected?.onus_count ?? 0) + ' ONU)'"></option>
                    <template x-for="port in selected?.ports || []" :key="port.id">
                        <option :value="String(port.id)" x-text="ponOptionLabel(port)"></option>
                    </template>
                </select>
                <span class="status-badge" x-show="activePonPort" :class="(activePonPort?.online_onu ?? 0) > 0 ? 'online' : 'offline'">
                    <span class="dot" :class="(activePonPort?.online_onu ?? 0) > 0 ? 'green' : 'gray'"></span>
                    <span x-text="(activePonPort?.online_onu ?? 0) > 0 ? 'Link naik' : 'Tidak ada aktif'"></span>
                </span>
            </div>

            <label class="modal-search power-search pon-inline-search">
                <i data-lucide="search"></i>
                <input x-model.debounce.250ms="modalQuery" placeholder="Cari nama, SN, deskripsi, atau tag di PON ini..." aria-label="Cari ONU pada PON aktif">
            </label>
        </div>

        <div class="pon-filters-row">
            <div class="onu-quick-filters" role="group" aria-label="Filter status ONU pada PON">
                <button type="button" class="pon-uncfg-pill" :class="{'has-items': oltUncfgCount(selected) > 0, 'is-open': ponUncfgOpen}" x-show="db.permissions.operate && selected && supportsFeature(selected,'provision')" @click="ponUncfgOpen = !ponUncfgOpen; if (ponUncfgOpen && !oltUncfgCount(selected) && selected.connection_mode === 'real') scanOltUnconfigured(selected)" :aria-expanded="ponUncfgOpen">
                    <i data-lucide="radio-tower"></i>
                    <span>Belum terkonfigurasi</span>
                    <span class="power-filter-count mono" x-text="oltUncfgCount(selected)"></span>
                </button>
                <button type="button" @click="onuStatus='all'" :aria-pressed="onuStatus==='all'">
                    <span>Semua</span>
                    <span class="power-filter-count" x-text="onuScopeSummary.total ?? 0"></span>
                </button>
                <button type="button" @click="onuStatus='working'" :aria-pressed="onuStatus==='working'">
                    <span class="dot green"></span>
                    <span>Online</span>
                    <span class="power-filter-count" x-text="(onuScopeSummary.online ?? 0) + (onuScopeSummary.total ? ' (' + onuScopeSummary.percent + '%)' : '')"></span>
                </button>
                <button type="button" @click="onuStatus='nonworking'" :aria-pressed="onuStatus==='nonworking'">
                    <span class="dot amber"></span>
                    <span>Offline</span>
                    <span class="power-filter-count" x-text="onuScopeSummary.other ?? 0"></span>
                </button>
                <button type="button" x-show="!isYotc(selected)" @click="onuStatus='los'" :aria-pressed="onuStatus==='los'">
                    <span class="dot red"></span>
                    <span>LOS</span>
                    <span class="power-filter-count" x-text="onuScopeSummary.los ?? 0"></span>
                </button>
                <button type="button" @click="onuStatus='weak'" :aria-pressed="onuStatus==='weak'">
                    <span class="dot amber"></span>
                    <span>Sinyal lemah</span>
                    <span class="power-filter-count" x-text="onuScopeSummary.weak ?? 0"></span>
                </button>
            </div>

            <div class="pon-tools-right">
                <button type="button" class="btn secondary" @click="columnsOpen=!columnsOpen" :aria-expanded="columnsOpen">
                    <i data-lucide="columns-3"></i>
                    <span>Kolom</span>
                </button>
                <button type="button" class="btn secondary" @click="exportOnus()">
                    <i data-lucide="download"></i>
                    <span>CSV</span>
                </button>
                <label class="onu-page-size-field">Baris
                    <select x-model.number="onuPageSize">
                        <option :value="50">50</option>
                        <option :value="100">100</option>
                        <option :value="200">200</option>
                    </select>
                </label>
            </div>
        </div>

        <div class="pon-uncfg-drawer" x-show="ponUncfgOpen && selected && supportsFeature(selected,'provision')" x-cloak>
            <div class="pon-uncfg-head">
                <div>
                    <strong>ONU Belum Terkonfigurasi <span class="mono muted small">(show gpon onu uncfg)</span></strong>
                    <span class="muted small" x-text="selected?.unconfigured_scanned_at ? ('· Dipindai ' + time(selected.unconfigured_scanned_at)) : '· Klik Pindai untuk cek live di OLT'"></span>
                </div>
                <div class="pon-uncfg-actions">
                    <button type="button" class="btn secondary" :disabled="selected && scanningOltIds.includes(selected.id)" @click="scanOltUnconfigured(selected)">
                        <i data-lucide="refresh-cw" :class="{'spinning': selected && scanningOltIds.includes(selected.id)}"></i>
                        <span x-text="selected && scanningOltIds.includes(selected.id) ? 'Memindai…' : 'Pindai Uncfg'"></span>
                    </button>
                    <button type="button" class="icon-button" @click="ponUncfgOpen = false" aria-label="Tutup daftar unconfigured"><i data-lucide="x"></i></button>
                </div>
            </div>
            <div class="table-scroll uncfg-table-wrap" x-show="oltUncfgCount(selected) > 0">
                <table class="uncfg-table">
                    <thead>
                        <tr>
                            <th>Posisi PON</th>
                            <th>Serial Number</th>
                            <th>Vendor</th>
                            <th class="uncfg-col-state">State</th>
                            <th style="text-align:right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(item, idx) in (selected?.unconfigured_onus || [])" :key="item.sn + '-' + idx">
                            <tr>
                                <td class="mono" x-text="item.frame + '/' + item.slot + '/' + item.port"></td>
                                <td class="mono"><strong x-text="item.sn"></strong></td>
                                <td><span class="tag" x-text="item.vendor || detectOnuVendor(item.sn)"></span></td>
                                <td class="muted small uncfg-col-state" x-text="item.state || 'unknown'"></td>
                                <td style="text-align:right">
                                    <button type="button" class="btn primary uncfg-regist-btn" @click.stop="openProvisionForOnu(selected, item)">
                                        <i data-lucide="plus"></i><span>Regist ONU</span>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <p class="muted small" style="margin:8px 0 0" x-show="!oltUncfgCount(selected) && !(selected && scanningOltIds.includes(selected.id))">
                Tidak ada ONU unconfigured yang terdeteksi saat ini. Pastikan kabel optik ONU baru sudah terpasang lalu klik <strong>Pindai Uncfg</strong>.
            </p>
        </div>

        <div class="pon-ratio-bar">
            <div class="pon-ratio-track" :title="(onuScopeSummary.online ?? 0) + ' online dari ' + (onuScopeSummary.total ?? 0) + ' ONU'">
                <span class="pon-ratio-online" :style="'width:' + (onuScopeSummary.percent ?? 0) + '%'"></span>
                <span class="pon-ratio-offline" :style="'width:' + Math.max(0, 100 - (onuScopeSummary.percent ?? 0)) + '%'"></span>
            </div>
            <span class="small muted mono" x-text="(onuScopeSummary.percent ?? 0) + '% online'"></span>
        </div>

        <div class="inline-editor tag-checkboxes" style="margin:0" x-show="columnsOpen" x-cloak>
            <template x-for="column in [{key:'status',name:'Status'},{key:'rx',name:'Redaman RX (dBm)'},{key:'last_online',name:'Terakhir online'},{key:'serial',name:'Serial Number (SN)'},{key:'traffic',name:'Traffic'},{key:'description',name:'Deskripsi'},{key:'pppoe',name:'PPPoE'},{key:'vlan',name:'VLAN'},{key:'tags',name:'Tag'}]" :key="column.key">
                <label x-show="column.key!=='traffic'||onuTrafficAvailable()">
                    <input type="checkbox" :checked="columnVisible(column.key)" @change="toggleColumn(column.key)">
                    <span x-text="column.name"></span>
                </label>
            </template>
        </div>

        <template x-if="tagOnu && activePage==='olt-pon'">
            <form id="onu-tag-editor" tabindex="-1" class="inline-editor" style="margin:0" @submit.prevent="saveOnuTags()">
                <strong>Tag · <span x-text="onuDisplayName(tagOnu)"></span></strong>
                <div class="tag-checkboxes">
                    <template x-for="tag in db.tags" :key="tag.id">
                        <label>
                            <input type="checkbox" :value="String(tag.id)" x-model="onuTagIds">
                            <span class="dot" :style="'background:'+tag.color_hex"></span>
                            <span x-text="tag.tag_name"></span>
                        </label>
                    </template>
                </div>
                <p class="muted small" x-show="!db.tags.length">Belum ada tag. Tambahkan melalui menu Tag.</p>
                <div class="modal-actions">
                    <button type="button" class="btn secondary" @click="tagOnu=null" :disabled="busy">Batal</button>
                    <button class="btn primary" :disabled="busy">Simpan Tag ONU</button>
                </div>
            </form>
        </template>
    </div>

    @include('partials.skeleton',['show'=>'directoryBusy&&!directory.data.length'])

    <div class="table-scroll power-table-wrap is-fullpage pon-table-wrap" x-show="(pagedOnus || []).length" tabindex="0" role="region" aria-label="Daftar ONU pada PON terpilih">
        <table class="power-table pon-onu-table">
            <thead>
                <tr>
                    <th scope="col" :aria-sort="onuSortState('name')"><button class="table-sort" @click="sortOnus('name')">Nama <span aria-hidden="true" x-text="onuSortIcon('name')"></span></button></th>
                    <th scope="col" x-show="columnVisible('status')" :aria-sort="onuSortState('status')"><button class="table-sort" @click="sortOnus('status')">Status <span aria-hidden="true" x-text="onuSortIcon('status')"></span></button></th>
                    <th scope="col" :aria-sort="onuSortState('position')"><button class="table-sort" @click="sortOnus('position')">Posisi <span aria-hidden="true" x-text="onuSortIcon('position')"></span></button></th>
                    <th scope="col" x-show="columnVisible('rx')" :aria-sort="onuSortState('rx_power')"><button class="table-sort" @click="sortOnus('rx_power')">Redaman ONT <span aria-hidden="true" x-text="onuSortIcon('rx_power')"></span></button></th>
                    <th scope="col" x-show="columnVisible('last_online')" :aria-sort="onuSortState('last_online_at')"><button class="table-sort" @click="sortOnus('last_online_at')">Terakhir online <span aria-hidden="true" x-text="onuSortIcon('last_online_at')"></span></button></th>
                    <th scope="col" x-show="columnVisible('serial')" :aria-sort="onuSortState('sn')"><button class="table-sort" @click="sortOnus('sn')">Serial <span aria-hidden="true" x-text="onuSortIcon('sn')"></span></button></th>
                    <th scope="col" x-show="columnVisible('traffic')">Traffic &darr; / &uarr;</th>
                    <th scope="col" x-show="columnVisible('description')">Deskripsi</th>
                    <th scope="col" x-show="columnVisible('pppoe')">PPPoE</th>
                    <th scope="col" x-show="columnVisible('vlan')">VLAN</th>
                    <th scope="col" x-show="columnVisible('tags')">Tag</th>
                    <th scope="col" style="text-align:right">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="onu in pagedOnus" :key="onu.id">
                    <tr :id="'pon-onu-row-' + onu.id" :class="{'is-highlighted-onu': highlightedOnuId === onu.id}">
                        <td class="pon-name-cell">
                            <button type="button" class="text-button onu-name-link" @click="inspectOnu(onu)" x-text="onuDisplayName(onu)"></button>
                            <div class="row-tags" x-show="(onu.customer_groups || []).length" style="margin-top:4px;margin-bottom:0">
                                <template x-for="cg in onu.customer_groups || []" :key="cg.id">
                                    <span class="tag"><span class="dot" :style="'background:'+cg.color_hex"></span><span x-text="cg.name"></span></span>
                                </template>
                            </div>
                        </td>
                        <td x-show="columnVisible('status')">
                            <span class="onu-state-inline" :class="phaseClass(onu.phase_state)">
                                <span class="dot" :class="onu.phase_state==='working'?'green':onu.phase_state==='los'?'red':'amber'"></span>
                                <span x-text="onuState(onu.phase_state)"></span>
                                <i data-lucide="lock" x-show="onu.admin_state==='disable'" title="Port ONU dinonaktifkan"></i>
                            </span>
                        </td>
                        <td class="mono" x-text="onuPosition(onu)"></td>
                        <td x-show="columnVisible('rx')" class="mono" :class="signalClass(onu)" :title="signalLabel(onu)" x-text="rx(onu.rx_power)"></td>
                        <td x-show="columnVisible('last_online')" class="muted" x-text="onu.last_online_at ? dateTime(onu.last_online_at) : 'belum terlihat'"></td>
                        <td x-show="columnVisible('serial')" class="mono" x-text="onu.sn"></td>
                        <td x-show="columnVisible('traffic')" class="mono muted" x-text="onuSupports(onu,'onu_traffic') ? traffic(onu) : '—'"></td>
                        <td x-show="columnVisible('description')" class="muted" x-text="onu.description || '—'"></td>
                        <td x-show="columnVisible('pppoe')" class="mono" x-text="onu.pppoe_user || '—'"></td>
                        <td x-show="columnVisible('vlan')" class="mono" x-text="onu.vlan_id ?? '—'"></td>
                        <td x-show="columnVisible('tags')" x-text="(onu.tags || []).map(t=>t.tag_name).join(', ') || '—'"></td>
                        <td>
                            <div class="row-actions power-row-actions">
                                <button type="button" class="icon-button" @click="inspectOnu(onu)" :aria-label="'Detail ONU ' + onuDisplayName(onu)" title="Detail &amp; Konfigurasi ONU">
                                    <i data-lucide="eye"></i>
                                </button>
                                <button type="button" class="icon-button" x-show="db.permissions.tags" @click="editOnuTags(onu)" :aria-label="'Tag ONU ' + onuDisplayName(onu)" title="Kelola Tag">
                                    <i data-lucide="tags"></i>
                                </button>
                                <button type="button" class="icon-button" x-show="db.permissions.operate && onuSupports(onu,'reboot')" @click="confirmAction('reboot', onu)" :disabled="busy || onu.phase_state==='rebooting'" :aria-label="'Reboot ONU ' + onuDisplayName(onu)" title="Reboot ONU">
                                    <i data-lucide="rotate-cw" :class="{'spinning': onu.phase_state==='rebooting'}"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <div class="empty-state panel" x-show="!directoryBusy && !(pagedOnus || []).length">
        <i data-lucide="search-x"></i>
        <strong>Tidak ada ONU pada filter ini</strong>
        <p class="muted">Coba pilih PON lain atau ubah filter status dan kata kunci pencarian.</p>
        <button type="button" class="btn secondary" @click="modalQuery=''; onuStatus='all'; onuGroup='all'">Reset filter</button>
    </div>

    <div class="pagination" style="border-top:0;margin-top:0" x-show="onuPageCount > 1">
        <button type="button" class="btn secondary" @click="onuPage--" :disabled="directoryBusy || onuPage<=1">Sebelumnya</button>
        <span class="small muted" x-text="'Halaman ' + onuPage + ' / ' + onuPageCount + ' · ' + (directory.total ?? 0) + ' ONU'"></span>
        <button type="button" class="btn secondary" @click="onuPage++" :disabled="directoryBusy || onuPage>=onuPageCount">Berikutnya</button>
    </div>
</section>
