<article class="onu-detail-card onu-hw-card" :style="'--hw-accent:' + onuHardwareProfile().accent">
    <div class="onu-hw-header">
        <div class="onu-hw-title-group">
            <span class="onu-hw-brand-pill" :class="'is-' + onuHardwareProfile().shell" x-text="onuHardwareProfile().brand"></span>
            <div>
                <h3 x-text="onuHardwareProfile().model"></h3>
                <p class="muted small" x-show="!isYotc(oltForOnu(inspectedOnu))">
                    <span x-show="onuLanLoaded()" x-text="onuActiveLanCount() + ' dari ' + onuLanPorts().length + ' port LAN terpasang · Sorot port untuk detail kecepatan & VLAN'"></span>
                    <span x-show="!onuLanLoaded() && (detailPrefetching || detailBusy)">Membaca status port LAN &amp; konfigurasi VLAN dari OLT…</span>
                    <span x-show="!onuLanLoaded() && !detailPrefetching && !detailBusy">Status port LAN belum dimuat</span>
                </p>
                <p class="muted small" x-show="isYotc(oltForOnu(inspectedOnu))">Visualisasi perangkat berdasarkan tipe &amp; SN ONU (pembacaan port LAN OMCI tersedia di OLT ZTE GPON).</p>
            </div>
        </div>
        <div class="onu-hw-actions" x-show="!isYotc(oltForOnu(inspectedOnu))">
            <button type="button" class="btn secondary" style="min-height:30px;padding:4px 10px;font-size:11px" :disabled="detailBusy" @click="refreshOnuSection('ethernet')">
                <i data-lucide="refresh-cw" :class="{'spinning': detailBusy && detailTab==='ethernet'}"></i>
                <span>Cek LAN</span>
            </button>
            <button type="button" class="text-button" x-show="detailTab!=='ethernet'" @click="selectOnuTab('ethernet')">Detail Ethernet &rarr;</button>
        </div>
    </div>

    <div class="onu-hw-visual">
        <div class="onu-hw-device" :class="'shell-' + onuHardwareProfile().shell">
            <div class="onu-hw-antennas" x-show="onuHardwareProfile().antennas > 0" :class="{'is-quad': onuHardwareProfile().antennas >= 4}" aria-hidden="true">
                <span class="onu-antenna ant-l1"></span>
                <span class="onu-antenna ant-l2" x-show="onuHardwareProfile().antennas >= 4"></span>
                <span class="onu-antenna ant-r2" x-show="onuHardwareProfile().antennas >= 4"></span>
                <span class="onu-antenna ant-r1"></span>
            </div>

            <div class="onu-hw-casing">
                <div class="onu-hw-top-face">
                    <div class="onu-hw-branding">
                        <span class="onu-hw-logo-mark" :class="'mark-' + onuHardwareProfile().shell" x-text="onuHardwareProfile().brand"></span>
                        <span class="onu-hw-model-etch mono" x-text="onuHardwareProfile().model"></span>
                    </div>
                    <div class="onu-hw-vents" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                </div>

                <div class="onu-hw-led-strip" aria-label="Indikator LED perangkat ONU">
                    <span class="onu-led-item"><span class="onu-led-dot" :class="detailValue('phase_state')==='dying-gasp'||detailValue('phase_state')==='poweroff'?'is-off':'is-green'"></span><em>PWR</em></span>
                    <span class="onu-led-item"><span class="onu-led-dot" :class="detailValue('phase_state')==='working'?'is-green':(['sync-mib','logging','auth','rebooting'].includes(detailValue('phase_state'))?'is-amber':'is-off')"></span><em>PON</em></span>
                    <span class="onu-led-item"><span class="onu-led-dot" :class="detailValue('phase_state')==='los'?'is-red':'is-off'"></span><em>LOS</em></span>
                    <template x-for="port in onuLanPorts().slice(0, 4)" :key="'led-' + port.id">
                        <span class="onu-led-item"><span class="onu-led-dot" :class="port.up?'is-green':(port.disabled?'is-red':'is-off')"></span><em x-text="'L' + port.id"></em></span>
                    </template>
                </div>

                <div class="onu-hw-backplane" aria-label="Panel port belakang ONU">
                    <div class="onu-jack-pwr" title="Power DC 12V">
                        <span class="onu-pwr-ring"><span></span></span>
                        <small>PWR</small>
                    </div>

                    <div class="onu-jack-pon" :class="{'is-up': detailValue('phase_state')==='working', 'is-los': detailValue('phase_state')==='los'}" :title="'Fiber PON · ' + onuState(detailValue('phase_state'))">
                        <span class="onu-sc-apc">
                            <span class="onu-sc-core"></span>
                        </span>
                        <small>PON</small>
                    </div>

                    <div class="onu-rj45-bank">
                        <template x-for="port in onuLanPorts()" :key="'jack-' + port.id">
                            <div class="onu-rj45-wrap">
                                <button
                                    type="button"
                                    class="onu-rj45-port"
                                    :class="{'is-up': port.up, 'is-disabled': port.disabled, 'is-gigabit': port.speedTier==='gigabit'}"
                                    @click="detailTab==='ethernet' && port.raw && db.permissions.operate && onuSupports(inspectedOnu,'onu_configuration') ? editOnuService('ethernet', port.raw) : (!isYotc(oltForOnu(inspectedOnu)) && selectOnuTab('ethernet'))"
                                    :aria-label="port.label + ': ' + port.speedLabel + (port.vlansText !== '—' ? ', VLAN ' + port.vlansText : '')"
                                >
                                    <span class="onu-rj45-socket">
                                        <span class="onu-rj45-leds">
                                            <i class="rj-led-link"></i>
                                            <i class="rj-led-act"></i>
                                        </span>
                                        <span class="onu-rj45-cavity">
                                            <span class="onu-rj45-notch"></span>
                                            <span class="onu-rj45-pins" x-show="!port.up"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
                                            <span class="onu-rj45-plug" x-show="port.up">
                                                <span class="rj-plug-tab"></span>
                                                <span class="rj-plug-cable"></span>
                                            </span>
                                        </span>
                                    </span>
                                    <strong x-text="'LAN ' + port.id"></strong>
                                    <span class="onu-rj45-tags">
                                        <span class="onu-rj45-speed mono" x-text="port.up ? port.shortSpeed : (port.disabled ? 'OFF' : '—')"></span>
                                        <span class="onu-rj45-vlan mono" x-show="port.vlanShort" x-text="port.vlanShort"></span>
                                    </span>
                                </button>

                                <div class="onu-port-popover" role="tooltip">
                                    <div class="onu-popover-head">
                                        <strong x-text="port.label"></strong>
                                        <span class="onu-popover-status" :class="port.up ? 'is-up' : (port.disabled ? 'is-disabled' : 'is-down')">
                                            <span class="dot" :class="port.up ? 'green' : (port.disabled ? 'red' : 'gray')"></span>
                                            <span x-text="port.up ? 'Terpasang (Up)' : (port.disabled ? 'Nonaktif' : (port.loaded ? 'Kosong (Down)' : 'Memuat…'))"></span>
                                        </span>
                                    </div>
                                    <dl class="onu-popover-kv">
                                        <div>
                                            <dt>Kecepatan</dt>
                                            <dd class="mono" :class="'tier-' + port.speedTier" x-text="port.speedLabel + (port.duplex ? ' · ' + port.duplex : '')"></dd>
                                        </div>
                                        <div>
                                            <dt>Mode VLAN</dt>
                                            <dd x-text="port.vlanModeLabel"></dd>
                                        </div>
                                        <div>
                                            <dt>VLAN ID</dt>
                                            <dd class="mono" x-text="port.vlansText"></dd>
                                        </div>
                                        <div x-show="port.defaultVlan">
                                            <dt>Default VLAN</dt>
                                            <dd class="mono" x-text="port.defaultVlan"></dd>
                                        </div>
                                        <div x-show="port.priority != null">
                                            <dt>Prioritas</dt>
                                            <dd class="mono" x-text="'CoS ' + port.priority"></dd>
                                        </div>
                                        <div x-show="port.servicesText">
                                            <dt>Service</dt>
                                            <dd class="mono" x-text="port.servicesText"></dd>
                                        </div>
                                        <div x-show="port.loaded">
                                            <dt>Admin / Neg</dt>
                                            <dd class="mono" x-text="port.admin + ' · ' + port.autoNeg"></dd>
                                        </div>
                                    </dl>
                                    <p class="onu-popover-foot muted" x-show="!isYotc(oltForOnu(inspectedOnu))">Klik port untuk buka pengaturan Ethernet</p>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="onu-jack-tel" x-show="onuHardwareProfile().hasPots" title="Port Telepon (POTS / RJ11)">
                        <span class="onu-rj11-cavity"></span>
                        <small>TEL</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
</article>
