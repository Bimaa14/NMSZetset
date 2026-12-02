@extends('layout')
@section('body')
<div x-data="dashboard" @click.window="oltMenuId=null;ponOltMenuOpen=false" @keydown.escape.window.prevent="if($refs.confirmDialog?.open)resolveConfirm(false);else if($refs.searchDialog?.open)closeSearchModal();else if($refs.onuToolDialog.open)closeOnuTool();else if($refs.trafficDialog.open)closeTraffic();else if($refs.onuDialog.open)closeOnuInspector();else if(oltMenuId||ponOltMenuOpen){oltMenuId=null;ponOltMenuOpen=false;}else closeModal()" @keydown.ctrl.k.window.prevent="openSearchModal()" @keydown.meta.k.window.prevent="openSearchModal()">
    <a class="skip-link" href="#main">Lewati ke konten</a>
    <header class="site-header">
        <div class="top-row">
            <a class="brand" href="/" aria-label="Dashboard LUMINA NMS"><span class="brand-mark">@include('partials.lumina-logo')</span><span>LUMINA <b>NMS</b><small>OPTICAL NETWORK SYSTEM</small></span></a>
            <div class="topbar-context"><span class="workspace-icon"><i data-lucide="layers-2"></i></span><span x-text="db.tenant.name"></span><i data-lucide="chevron-right"></i><strong x-text="pageLabel()"></strong></div>
            <div class="header-right">
                <span class="refresh-state" :class="{'is-refreshing':pollBusy}"><span class="dot" :class="runtimeHealthy?'green':'amber'"></span><span x-text="pollBusy?'Memperbarui…':runtimeHealthy?'Monitoring aktif':'Monitoring tertunda'"></span></span>
                <button type="button" class="header-search-btn" @click="openSearchModal()" aria-label="Cari ONU di semua OLT (Ctrl+K)">
                    <i data-lucide="search"></i>
                    <span>Cari ONU…</span>
                    <kbd>Ctrl K</kbd>
                </button>
                <div class="theme-switch" role="group" aria-label="Tema tampilan">
                    <button @click="setTheme('light')" :class="{active:theme==='light'}" :aria-pressed="theme==='light'" title="Tema Terang" aria-label="Tema Terang"><i data-lucide="sun"></i></button>
                    <button @click="setTheme('dark')" :class="{active:theme==='dark'}" :aria-pressed="theme==='dark'" title="Tema Gelap" aria-label="Tema Gelap"><i data-lucide="moon"></i></button>
                    <button @click="setTheme('system')" :class="{active:theme==='system'}" :aria-pressed="theme==='system'" title="Ikuti Sistem" aria-label="Tema Ikuti Sistem"><i data-lucide="monitor"></i></button>
                </div>
                <span class="header-divider"></span>
                <button class="profile-button" @click="open('profile')"><span class="avatar">BP</span><span class="profile-copy"><strong x-text="db.user.name"></strong><small x-text="roleLabel + (db.user.role === 'isp_owner' ? ' • ' + db.tenant.plan_type : '')"></small></span><i data-lucide="chevron-down"></i></button>
                <form action="/logout" method="post">@csrf<button class="btn logout" type="submit"><i data-lucide="log-out"></i><span>Keluar</span></button></form>
            </div>
        </div>
        <nav class="nav-row" aria-label="Navigasi utama">
            <span class="nav-caption">Workspace</span>
            <a class="nav-item" :class="{active: activePage==='dashboard'}" href="/" :aria-current="activePage==='dashboard' ? 'page' : null" @click.prevent="showPage('dashboard')"><i data-lucide="layout-dashboard"></i>Dashboard</a>
            <button type="button" class="nav-item" @click="open('onus')"><i data-lucide="router"></i>ONU</button>
            <button type="button" class="nav-item" :class="{active: activePage==='groups'}" :aria-current="activePage==='groups' ? 'page' : null" @click="showPage('groups')"><i data-lucide="users-round"></i>Grup Pelanggan</button>
            <button type="button" class="nav-item" :class="{active: activePage==='power'}" :aria-current="activePage==='power' ? 'page' : null" @click="showPage('power')"><i data-lucide="activity"></i>Monitoring ONU</button>
            <span class="nav-divider"></span>
            <button type="button" class="nav-item" :class="{active: activePage==='profile'}" :aria-current="activePage==='profile' ? 'page' : null" @click="showPage('profile')"><i data-lucide="circle-user-round"></i>Profil</button>
            <button type="button" class="nav-item" :class="{active: activePage==='whatsapp'}" :aria-current="activePage==='whatsapp' ? 'page' : null" @click="showPage('whatsapp')"><i data-lucide="message-circle"></i>WhatsApp</button>
            <button type="button" class="nav-item" :class="{active: activePage==='telegram'}" :aria-current="activePage==='telegram' ? 'page' : null" @click="showPage('telegram')"><i data-lucide="send"></i>Telegram</button>
            <button type="button" class="nav-item" :class="{active: activePage==='api'}" :aria-current="activePage==='api' ? 'page' : null" x-show="db.permissions.api" @click="showPage('api')"><i data-lucide="code-xml"></i>API</button>
            <button type="button" class="nav-item" :class="{active: activePage==='profiles'}" :aria-current="activePage==='profiles' ? 'page' : null" x-show="db.permissions.operate" @click="showPage('profiles')"><i data-lucide="layers-2"></i>Profil Layanan</button>
            <button type="button" class="nav-item" :class="{active: activePage==='tags'}" :aria-current="activePage==='tags' ? 'page' : null" x-show="db.permissions.tags" @click="showPage('tags')"><i data-lucide="tags"></i>Tag</button>
            <template x-if="db.subscription && db.permissions.subscription"><div class="nav-group">
                <span class="nav-divider"></span>
                <button class="nav-item" @click="open('vpn')"><i data-lucide="shield-check"></i>VPN</button>
                <button class="nav-item" @click="open('balance')"><i data-lucide="wallet"></i>Saldo</button>
                <button class="nav-item" @click="open('affiliate')"><i data-lucide="users-round"></i>Afiliasi</button>
            </div></template>
            <span class="nav-divider" x-show="db.permissions.staff"></span>
            <button type="button" class="nav-item" :class="{active: activePage==='staff'}" :aria-current="activePage==='staff' ? 'page' : null" x-show="db.permissions.staff" @click="showPage('staff')"><i data-lucide="contact-round"></i>Staf</button>
            <button type="button" class="nav-item" :class="{active: activePage==='audit'}" :aria-current="activePage==='audit' ? 'page' : null" x-show="db.permissions.audit" @click="showPage('audit')"><i data-lucide="scroll-text"></i>Log Audit</button>
        </nav>
    </header>

    <main id="main" class="main-container">
        <div x-show="activePage==='dashboard'">
        @include('partials.skeleton',['show'=>'!uiReady','boot'=>true])
        <div class="dashboard-content" x-show="uiReady" x-cloak>
        <section class="compact-summary-section" aria-label="Ringkasan jaringan">
            <div class="compact-summary-strip">
                <button type="button" class="panel summary-tile" :class="{'is-alert': (db.summary.degraded_onus ?? 0) > 0}" @click="open('degradation')">
                    <span class="summary-tile-icon red"><i data-lucide="activity"></i></span>
                    <span class="summary-tile-body">
                        <strong>Redaman memburuk</strong>
                        <span class="summary-tile-meta">
                            <span :class="(db.summary.degraded_onus ?? 0) > 0 ? 'red-text' : ''" x-text="(db.summary.degraded_onus ?? 0) + ' ONU'"></span>
                            <span class="muted">&middot; turun &ge; 3 dB</span>
                        </span>
                    </span>
                    <i data-lucide="chevron-right" class="summary-tile-chevron"></i>
                </button>

                <button type="button" class="panel summary-tile" :class="{'is-alert': (db.power_summary?.down ?? 0) > 0, 'is-warn': !(db.power_summary?.down ?? 0) && (db.power_summary?.warning ?? 0) > 0}" @click="showPage('power')">
                    <span class="summary-tile-icon" :class="(db.power_summary?.down ?? 0) > 0 ? 'red' : (db.power_summary?.warning ?? 0) > 0 ? 'amber' : 'green'"><i data-lucide="zap"></i></span>
                    <span class="summary-tile-body">
                        <strong>Monitoring ONU</strong>
                        <span class="summary-tile-meta">
                            <template x-if="(db.power_summary?.total ?? 0) === 0">
                                <span class="muted">Belum ada target</span>
                            </template>
                            <template x-if="(db.power_summary?.down ?? 0) > 0">
                                <span><span class="red-text" x-text="db.power_summary.down + ' gangguan'"></span><span class="muted" x-show="(db.power_summary.down_names || []).length" x-text="' · ' + (db.power_summary.down_names || [])[0]"></span></span>
                            </template>
                            <template x-if="(db.power_summary?.total ?? 0) > 0 && !(db.power_summary?.down ?? 0)">
                                <span><span class="green-text" x-text="(db.power_summary?.up ?? 0) + '/' + (db.power_summary?.total ?? 0) + ' normal'"></span><span class="amber-text" x-show="(db.power_summary?.warning ?? 0) > 0" x-text="' · ' + db.power_summary.warning + ' peringatan'"></span></span>
                            </template>
                        </span>
                    </span>
                    <i data-lucide="chevron-right" class="summary-tile-chevron"></i>
                </button>

                <button type="button" class="panel summary-tile" @click="equipmentOpen=!equipmentOpen" :aria-expanded="equipmentOpen" aria-controls="equipment-details">
                    <span class="summary-tile-icon cyan"><i data-lucide="server-cog"></i></span>
                    <span class="summary-tile-body">
                        <strong>Ringkasan perangkat</strong>
                        <span class="summary-tile-meta">
                            <span x-text="db.summary.total_onus + ' ONU'"></span>
                            <span class="amber-text" x-show="offlineOnusTotal > 0" x-text="'· ' + offlineOnusTotal + ' offline'"></span>
                            <span class="red-text" x-show="(db.summary.los_onus ?? 0) > 0" x-text="'· ' + db.summary.los_onus + ' LOS'"></span>
                        </span>
                    </span>
                    <i data-lucide="chevron-down" class="chevron summary-tile-chevron" :class="{'rotated':equipmentOpen}"></i>
                </button>

                <button type="button" class="panel summary-tile summary-tile-plan" x-show="db.subscription" @click="open('upgrade')">
                    <span class="summary-tile-icon amber"><i data-lucide="layers-2"></i></span>
                    <span class="summary-tile-body">
                        <strong x-text="db.olts.length + '/' + db.tenant.olt_quota + ' OLT'"></strong>
                        <span class="summary-tile-meta">
                            <span class="muted" x-text="'Paket ' + db.tenant.plan_type + ' · ' + expiry"></span>
                        </span>
                    </span>
                    <span class="summary-tile-link">Info &rsaquo;</span>
                </button>

                <button type="button" class="panel summary-tile" x-show="!db.subscription" @click="statusFilter = onlineOlts.length < db.olts.length ? 'Offline' : 'all'">
                    <span class="summary-tile-icon" :class="onlineOlts.length < db.olts.length ? 'amber' : 'green'"><i data-lucide="thermometer"></i></span>
                    <span class="summary-tile-body">
                        <strong>Status &amp; suhu OLT</strong>
                        <span class="summary-tile-meta">
                            <span :class="onlineOlts.length < db.olts.length ? 'amber-text' : 'green-text'" x-text="onlineOlts.length + '/' + db.olts.length + ' online'"></span>
                            <span class="muted" x-show="warmestOltTemp != null" x-text="'· maks ' + warmestOltTemp + ' °C'"></span>
                            <span class="muted" x-show="warmestOltTemp == null" x-text="'· ' + portCount + ' port PON'"></span>
                        </span>
                    </span>
                </button>
            </div>

            <div id="equipment-details" class="equipment-grid compact-kpi-drawer" x-show="equipmentOpen" x-cloak>
                <button type="button" class="equipment-stat stat-card-olt" @click="statusFilter='all'" aria-label="Lihat semua OLT"><span class="stat-symbol cyan"><i data-lucide="server"></i></span><div><span class="muted small">Total OLT</span><strong x-text="db.olts.length"></strong></div><span class="stat-note"><span class="dot green"></span><span x-text="onlineOlts.length+' online'"></span></span></button>
                <button type="button" class="equipment-stat stat-card-slot" @click="open('equipment')" aria-label="Lihat card dan slot semua OLT"><span class="stat-symbol purple"><i data-lucide="cpu"></i></span><div><span class="muted small">Card / Slot</span><strong x-text="slotCount"></strong></div><span class="stat-note"><span class="dot purple-dot"></span><span x-text="portCount+' port PON'"></span></span></button>
                <button type="button" class="equipment-stat stat-card-online" @click="open('onus');onuStatus='working'" aria-label="Lihat ONU online semua OLT"><span class="stat-symbol green"><i data-lucide="radio-tower"></i></span><div><span class="muted small">ONU Online</span><strong x-text="db.summary.online_onus"></strong></div><span class="stat-note"><span class="dot green"></span><span x-text="'dari '+db.summary.total_onus+' ONU'"></span></span></button>
                <button type="button" class="equipment-stat stat-card-offline" @click="open('onus');onuStatus='nonworking'" aria-label="Lihat semua ONU yang tidak online"><span class="stat-symbol amber"><i data-lucide="unplug"></i></span><div><span class="muted small">Tidak Online</span><strong class="amber-text" x-text="offlineOnusTotal"></strong></div><span class="stat-note"><span class="dot amber"></span><span>Perlu pemeriksaan</span></span></button>
                <button type="button" class="equipment-stat equipment-stat-loss stat-card-loss" :class="{'has-loss-alert': (db.summary.los_onus ?? 0) > 0}" @click="open('onus');onuStatus='los'" aria-label="Lihat ONU LOS dari semua OLT"><span class="stat-symbol red"><i data-lucide="alert-triangle"></i></span><div><span class="muted small">ONU LOS</span><strong class="red-text" x-text="db.summary.los_onus ?? 0"></strong></div><span class="stat-note">Lihat semua LOS <i data-lucide="arrow-right"></i></span></button>
            </div>
        </section>

        <section class="olts-section" aria-labelledby="olt-title">
            <div class="section-heading compact-section-heading">
                <div class="section-title">
                    <i data-lucide="server" class="muted"></i>
                    <h1 id="olt-title">Daftar OLT</h1>
                    <span class="count-pill" x-text="db.olts.length"></span>
                    <span class="live-inline-note muted small" x-show="db.demo"><span class="dot amber"></span> Demo</span>
                    <span class="live-inline-note amber-text small" x-show="liveError" x-text="liveError"></span>
                </div>
                <div class="section-actions">
                    <div class="olt-view-switch" role="group" aria-label="Tampilan daftar OLT">
                        <button type="button" :class="{selected: oltViewMode==='cards'}" @click="setOltView('cards')" :aria-pressed="oltViewMode==='cards'"><i data-lucide="layout-grid"></i><span>Kartu</span></button>
                        <button type="button" :class="{selected: oltViewMode==='list'}" @click="setOltView('list')" :aria-pressed="oltViewMode==='list'"><i data-lucide="list"></i><span>Daftar</span></button>
                    </div>
                    <button type="button" class="btn secondary" @click="open('maps')" x-show="db.permissions.maps"><i data-lucide="map"></i><span>Peta FTTH</span></button>
                    <button type="button" class="btn primary" @click="addOlt()" x-show="db.permissions.manage"><i data-lucide="plus"></i><span>Tambah OLT</span></button>
                </div>
            </div>

            <div class="uncfg-dashboard-banner" x-show="db.permissions.operate && unconfiguredItems().length > 0" x-cloak>
                <div class="uncfg-banner-bar">
                    <div class="uncfg-banner-copy">
                        <span class="uncfg-banner-badge">+</span>
                        <span>
                            <strong x-text="unconfiguredItems().length + ' ONU baru'"></strong>
                            <span class="muted">menunggu didaftarkan di</span>
                            <strong x-text="unconfiguredOltCount() + ' OLT'"></strong>
                        </span>
                    </div>
                    <button type="button" class="uncfg-banner-toggle" @click="unconfiguredBannerOpen = !unconfiguredBannerOpen" :aria-expanded="unconfiguredBannerOpen">
                        <span x-text="unconfiguredBannerOpen ? 'Tutup' : 'Lihat daftar'"></span>
                        <i data-lucide="chevron-down" class="chevron" :class="{'rotated': unconfiguredBannerOpen}"></i>
                    </button>
                </div>
                <div class="uncfg-banner-drawer" x-show="unconfiguredBannerOpen" x-cloak>
                    <div class="table-scroll uncfg-table-wrap">
                        <table class="uncfg-table">
                            <thead>
                                <tr>
                                    <th>OLT</th>
                                    <th>Posisi PON</th>
                                    <th>Serial Number</th>
                                    <th>Vendor</th>
                                    <th class="uncfg-col-state">State</th>
                                    <th style="text-align:right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(item, idx) in unconfiguredItems()" :key="item.olt_id + '-' + item.sn + '-' + idx">
                                    <tr>
                                        <td><strong x-text="item.olt_name"></strong></td>
                                        <td class="mono" x-text="item.frame + '/' + item.slot + '/' + item.port"></td>
                                        <td class="mono"><strong x-text="item.sn"></strong></td>
                                        <td><span class="tag" x-text="item.vendor || detectOnuVendor(item.sn)"></span></td>
                                        <td class="muted small uncfg-col-state" x-text="item.state || 'unknown'"></td>
                                        <td style="text-align:right">
                                            <button type="button" class="btn primary uncfg-regist-btn" @click.stop="openProvisionForOnu(item.olt, item)">
                                                <i data-lucide="plus"></i><span>Regist ONU</span>
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="olt-toolbar compact-olt-toolbar">
                <div class="filter-tabs" role="group" aria-label="Filter status OLT">
                    <button type="button" :class="{selected:statusFilter==='all'}" @click="statusFilter='all'" :aria-pressed="statusFilter==='all'">Semua OLT <span x-text="db.olts.length"></span></button>
                    <button type="button" :class="{selected:statusFilter==='Online'}" @click="statusFilter='Online'" :aria-pressed="statusFilter==='Online'"><span class="dot green"></span>Online <span x-text="onlineOlts.length"></span></button>
                    <button type="button" :class="{selected:statusFilter==='Offline'}" @click="statusFilter='Offline'" :aria-pressed="statusFilter==='Offline'"><span class="dot gray"></span>Offline <span x-text="db.olts.length-onlineOlts.length"></span></button>
                </div>
                <div class="olt-toolbar-right">
                    <span class="small muted live-sync-hint">Auto {{ (int) ceil(config('olt.state_interval') / 60) }}m &middot; optik {{ (int) ceil(config('olt.optical_interval') / 60) }}m</span>
                    <label class="sort-label">Urutkan:<select x-model="sort"><option value="default">Urutan bawaan</option><option value="name">Nama A–Z</option><option value="onu">ONU terbanyak</option></select></label>
                </div>
            </div>

            <div class="olt-grid compact-olt-grid" x-show="oltViewMode==='cards'">
                <template x-for="(olt,cardIndex) in visibleOlts" :key="olt.id">
                    <article class="olt-card compact-olt-card" :class="{'olt-card-online':olt.status==='Online','olt-card-offline':olt.status!=='Online','olt-card-error':!!olt.last_connection_error,'is-menu-open':oltMenuId===olt.id}" :aria-label="olt.name" :style="'--card-index:'+cardIndex" @click="if(!$event.target.closest('button,.olt-dropdown-menu'))openOltPon(olt)">
                        <div class="compact-card-top">
                            <span class="compact-device-icon" :class="olt.last_connection_error?'is-error':olt.status==='Online'?'is-online':'is-offline'"><i data-lucide="server"></i></span>
                            <div class="compact-card-identity">
                                <h3 x-text="olt.name" :title="olt.name"></h3>
                                <div class="compact-card-sub">
                                    <span class="status-badge compact-status" :class="olt.status==='Online'?'online':'offline'">
                                        <span class="dot" :class="olt.last_connection_error?'red':olt.status==='Online'?'green':'gray'"></span>
                                        <span x-text="olt.status + ' ' + olt.chassis_type"></span>
                                    </span>
                                    <span class="mono compact-ip" x-text="olt.ip_address + ':' + olt.telnet_port"></span>
                                </div>
                            </div>
                            <div class="olt-menu-anchor">
                                <button type="button" class="icon-button compact-more-btn" @click.stop="oltMenuId = oltMenuId === olt.id ? null : olt.id" :aria-expanded="oltMenuId===olt.id" :aria-label="'Menu aksi ' + olt.name" title="Aksi lainnya">
                                    <i data-lucide="more-vertical"></i>
                                </button>
                                <div class="olt-dropdown-menu" x-show="oltMenuId===olt.id" x-cloak @click.stop>
                                    <button type="button" @click="oltMenuId=null; open('view', olt)"><i data-lucide="eye"></i><span>Detail Sistem</span></button>
                                    <button type="button" x-show="db.permissions.manage" @click="oltMenuId=null; editOlt(olt)"><i data-lucide="pencil"></i><span>Edit OLT</span></button>
                                    <button type="button" x-show="db.permissions.cli && supportsFeature(olt,'cli')" @click="oltMenuId=null; openCli(olt)"><i data-lucide="terminal"></i><span>Web CLI</span></button>
                                    <button type="button" x-show="db.permissions.manage && db.permissions.cli && olt.connection_mode==='real' && supportsFeature(olt,'backup')" @click="oltMenuId=null; open('backups', olt)"><i data-lucide="layers-2"></i><span>Backup</span></button>
                                    <button type="button" class="is-danger" x-show="db.permissions.manage" @click="oltMenuId=null; open('delete', olt)"><i data-lucide="trash-2"></i><span>Hapus OLT</span></button>
                                </div>
                            </div>
                        </div>

                        <div class="compact-card-stats">
                            <div class="compact-stat-line">
                                <span><strong x-text="olt.onus_count"></strong> ONU</span>
                                <span class="amber-text" x-show="(olt.onus_count - olt.online_onu) > 0">&middot; <strong x-text="olt.onus_count - olt.online_onu"></strong> offline</span>
                                <span class="red-text" x-show="(olt.los_onu ?? 0) > 0">&middot; <strong x-text="olt.los_onu"></strong> LOS</span>
                            </div>
                            <div class="compact-stat-line secondary-line">
                                <span x-show="(olt.dying_gasp_onu ?? 0) > 0" class="muted"><strong x-text="olt.dying_gasp_onu"></strong> dying gasp</span>
                                <span x-show="!(olt.dying_gasp_onu ?? 0) && !olt.last_connection_error" class="muted" x-text="olt.online_onu + ' online · ' + olt.ports_count + ' port'"></span>
                                <span x-show="olt.last_connection_error" class="red-text">Koneksi gagal &middot; data terakhir</span>
                            </div>
                            <div class="onu-track compact-onu-track"><span :style="'width:'+(olt.onus_count?Math.round(olt.online_onu/olt.onus_count*100):0)+'%'"></span></div>
                        </div>

                        <template x-if="visibleOperation(olt)">
                            <div class="operation-progress compact-op-progress" :class="{'red-text':visibleOperation(olt).status==='failed'}">
                                <div><span x-text="visibleOperation(olt).current_step"></span><span x-show="isActive(visibleOperation(olt))" x-text="visibleOperation(olt).progress+'%'"></span></div>
                                <progress x-show="isActive(visibleOperation(olt))" max="100" :value="visibleOperation(olt).progress" :aria-label="'Progres '+olt.name"></progress>
                            </div>
                        </template>

                        <div class="compact-card-actions">
                            <button type="button" class="compact-btn-open" @click.stop="openOltPon(olt)">Buka</button>
                            <button type="button" class="compact-btn-ghost" @click.stop="open('ports', olt)" title="Daftar Port PON"><i data-lucide="git-fork"></i><span>Port</span></button>
                            <button type="button" class="compact-btn-ghost" x-show="db.permissions.operate" @click.stop="sync(olt)" :disabled="syncing.includes(olt.id)" title="Sinkronkan data OLT"><i data-lucide="refresh-cw" :class="{'spinning':syncing.includes(olt.id)}"></i><span x-text="syncing.includes(olt.id)?'Proses':'Sync'"></span></button>
                            <button type="button" class="compact-btn-ghost compact-btn-onu" x-show="db.permissions.operate && supportsFeature(olt,'provision')" @click.stop="open('provision', olt)" :title="oltUncfgCount(olt) ? (oltUncfgCount(olt) + ' ONU baru menunggu didaftarkan') : 'Pasang ONU baru'"><i data-lucide="plus"></i><span>ONU</span><span class="uncfg-count-badge" x-show="oltUncfgCount(olt) > 0" x-text="oltUncfgCount(olt)"></span></button>
                            <button type="button" class="compact-btn-ghost" x-show="!db.permissions.operate || !supportsFeature(olt,'provision')" @click.stop="open('view', olt)" title="Detail Sistem OLT"><i data-lucide="eye"></i><span>Detail</span></button>
                        </div>
                    </article>
                </template>
            </div>

            <div class="table-scroll power-table-wrap is-fullpage" x-show="oltViewMode==='list' && visibleOlts.length" x-cloak>
                <table class="power-table">
                    <thead>
                        <tr>
                            <th>Perangkat OLT</th>
                            <th>Status &amp; Model</th>
                            <th>Alamat IP</th>
                            <th>ONU Online / Total</th>
                            <th>Offline / LOS</th>
                            <th>Port</th>
                            <th style="text-align:right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="olt in visibleOlts" :key="'row-' + olt.id">
                            <tr>
                                <td>
                                    <button type="button" class="text-button onu-name-link" @click="openOltPon(olt)" x-text="olt.name"></button>
                                    <small class="muted" x-text="olt.location || (olt.last_sync_at ? 'Sinkron ' + time(olt.last_sync_at) : 'Belum sinkron')"></small>
                                </td>
                                <td>
                                    <span class="status-badge" :class="olt.status==='Online'?'online':'offline'">
                                        <span class="dot" :class="olt.last_connection_error?'red':olt.status==='Online'?'green':'gray'"></span>
                                        <span x-text="olt.status + ' (' + olt.chassis_type + ')'"></span>
                                    </span>
                                </td>
                                <td class="mono" x-text="olt.ip_address + ':' + olt.telnet_port"></td>
                                <td class="mono"><strong class="green-text" style="display:inline" x-text="olt.online_onu"></strong> <span class="muted" x-text="'/ ' + olt.onus_count"></span></td>
                                <td class="mono">
                                    <span class="amber-text" x-text="(olt.onus_count - olt.online_onu) + ' off'"></span>
                                    <span class="red-text" x-show="(olt.los_onu ?? 0) > 0" x-text="' · ' + olt.los_onu + ' LOS'"></span>
                                </td>
                                <td class="mono" x-text="olt.ports_count"></td>
                                <td>
                                    <div class="row-actions power-row-actions">
                                        <button type="button" class="btn secondary" style="min-height:30px;padding:4px 10px;font-size:11px" @click="openOltPon(olt)">Buka</button>
                                        <button type="button" class="icon-button" @click="open('ports', olt)" title="Port PON"><i data-lucide="git-fork"></i></button>
                                        <button type="button" class="icon-button" x-show="db.permissions.operate" @click="sync(olt)" :disabled="syncing.includes(olt.id)" title="Sinkron"><i data-lucide="refresh-cw" :class="{'spinning':syncing.includes(olt.id)}"></i></button>
                                        <button type="button" class="icon-button" @click="open('view', olt)" title="Detail Sistem"><i data-lucide="eye"></i></button>
                                        <button type="button" class="icon-button" x-show="db.permissions.manage" @click="editOlt(olt)" title="Edit OLT"><i data-lucide="pencil"></i></button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="empty-state panel" x-show="!visibleOlts.length"><i data-lucide="server-off"></i><strong>Tidak ada OLT <span x-text="statusFilter==='all'?'':statusFilter.toLowerCase()"></span></strong><p x-text="!db.olts.length ? 'Perangkat OLT akan muncul di sini setelah ditambahkan.' : 'Tidak ada OLT yang sesuai dengan filter status saat ini.'"></p><button class="btn secondary" x-show="db.olts.length > 0" @click="statusFilter='all'">Tampilkan semua OLT</button><button class="btn primary" x-show="!db.olts.length && db.permissions.manage" @click="addOlt()">Tambah OLT</button></div>
            <div class="grid-caption"><span>Menampilkan <strong x-text="visibleOlts.length"></strong> dari <span x-text="db.olts.length"></span> perangkat</span><span><i data-lucide="lock-keyhole"></i>Workspace terisolasi</span></div>
        </section>
        </div>
        </div>
        @include('partials.olt-pon-view')
        <div class="notice danger" x-show="!modal && error" x-cloak role="alert" x-text="error"></div>
        <div x-show="!modal" x-cloak>@include('partials.confirm-action')</div>
        <div x-show="activePage==='power'" x-cloak>
            @include('partials.power-monitors')
        </div>
        <div x-show="activePage==='groups'" x-cloak>
            @include('partials.customer-groups')
        </div>
        <div x-show="['whatsapp','telegram'].includes(activePage)" x-cloak>
            @include('partials.notifications')
        </div>
        <div x-show="activePage==='profile'" x-cloak>
            @include('partials.profile')
        </div>
        <div x-show="activePage==='api'" x-cloak>
            @include('partials.api-tokens')
        </div>
        <div x-show="activePage==='profiles'" x-cloak>
            @include('partials.service-profiles')
        </div>
        <div x-show="activePage==='tags'" x-cloak>
            @include('partials.tags')
        </div>
        <div x-show="activePage==='staff'" x-cloak>
            @include('partials.staff')
        </div>
        <div x-show="activePage==='audit'" x-cloak>
            @include('partials.audit')
        </div>
        <footer class="page-footer"><span><strong>LUMINA NMS</strong> <span class="muted">/</span> Optical Network Management System</span><span class="footer-version">v1.0</span></footer>
    </main>

    <dialog x-ref="dialog" @click="if($event.target===$refs.dialog)closeModal()" @cancel.prevent="closeModal()" :class="{'onu-dialog':['onus','degradation'].includes(modal),'power-form-dialog':['power-form','power-group-form'].includes(modal),'wide-dialog':['degradation','onus','ports','view','maps','provision'].includes(modal)}" aria-labelledby="modal-title">
        <div class="modal-header"><div><span class="eyebrow" x-text="selected?selected.name:'WORKSPACE · '+db.tenant.name"></span><h2 id="modal-title" x-text="modalTitle"></h2></div><button class="icon-button" @click="closeModal()" aria-label="Tutup dialog"><i data-lucide="x"></i></button></div>
        <div class="modal-body">
            <div class="notice danger" x-ref="errorSummary" tabindex="-1" x-show="error" role="alert" x-text="error"></div>
            <template x-if="modal==='equipment'"><section><div class="table-scroll"><table><thead><tr><th>OLT</th><th>Card / Slot</th><th>Port PON</th><th>Detail</th></tr></thead><tbody><template x-for="olt in db.olts" :key="olt.id"><tr><td x-text="olt.name"></td><td x-text="new Set(olt.ports.map(p=>p.slot_no)).size"></td><td x-text="olt.ports_count"></td><td><button type="button" class="btn secondary" @click="open('ports',olt)">Lihat Port PON</button></td></tr></template></tbody></table></div><p class="empty-state" x-show="!db.olts.length">Belum ada perangkat OLT.</p></section></template>
<div class="notice" x-show="detailLoading">Sedang menyinkronkan data terbaru dari OLT. Data tersimpan sementara tetap ditampilkan.</div>
            <div class="snapshot-meta" x-show="selected && ['view','info','ports','onus'].includes(modal)"><span x-text="selected?.connection_mode==='real'?'OLT Fisik (Real)':'Mode Simulasi'"></span><span x-text="selected?.state_observed_at?'Status: '+dateTime(selected.state_observed_at):'Status: —'"></span><span x-text="selected?.optical_observed_at?'Optik: '+dateTime(selected.optical_observed_at):'Optik: —'"></span><button class="text-button" x-show="db.permissions.manage && selected?.connection_mode==='real'" @click="toggleMonitoring()" x-text="selected?.monitoring_enabled?'Jeda monitoring otomatis':'Aktifkan monitoring otomatis'"></button></div>
            <div class="notice danger" x-show="selected?.connection_mode==='real' && selected?.last_connection_error"><span x-text="selected?.last_connection_error"></span></div>
            @include('partials.confirm-action')
            <template x-if="['info','view','ports'].includes(modal) && selected">
                <div class="olt-chassis-rack" aria-label="Visualisasi sasis perangkat">
                    <div class="rack-ear"><span class="rack-screw"></span><span class="rack-screw"></span></div>
                    <div class="rack-body">
                        <div class="rack-topbar">
                            <div class="rack-brand">
                                <span class="rack-vendor" x-text="isYotc(selected) ? 'YOTC' : 'ZTE ZXAN'"></span>
                                <strong x-text="selected.chassis_type"></strong>
                                <span class="rack-ip mono" x-text="selected.ip_address"></span>
                            </div>
                            <div class="rack-sys-leds">
                                <span class="sys-led"><span class="led-bulb green"></span>PWR</span>
                                <span class="sys-led"><span class="led-bulb" :class="selected.status==='Online'?'green pulse':'gray'"></span>RUN</span>
                                <span class="sys-led"><span class="led-bulb" :class="selected.last_connection_error?'red pulse':'gray'"></span>ALM</span>
                            </div>
                        </div>
                        <div class="rack-slots-grid" x-show="selected.ports && selected.ports.length">
                            <template x-for="(port, pIdx) in selected.ports" :key="port.id">
                                <button type="button" class="sfp-cage" :class="port.online_onu > 0 ? 'sfp-active' : (port.total_onu > 0 ? 'sfp-warn' : 'sfp-empty')" @click="openOltPon(selected, String(port.id))" :title="port.interface_name + ' — ' + port.online_onu + ' online / ' + port.total_onu + ' total ONU'">
                                    <span class="sfp-led"></span>
                                    <span class="sfp-num" x-text="pIdx + 1"></span>
                                    <small class="sfp-count" x-text="port.online_onu + '/' + port.total_onu"></small>
                                </button>
                            </template>
                        </div>
                    </div>
                    <div class="rack-ear"><span class="rack-screw"></span><span class="rack-screw"></span></div>
                </div>
            </template>
            <template x-if="['info','view'].includes(modal) && selected"><div><div class="detail-metrics"><div><i data-lucide="cpu"></i><span>CPU</span><strong x-text="selected.cpu == null ? '—' : selected.cpu+'%'"></strong></div><div><i data-lucide="thermometer"></i><span>Suhu</span><strong x-text="selected.temperature == null ? '—' : selected.temperature+' °C'"></strong></div><div><i data-lucide="clock-3"></i><span>Uptime</span><strong x-text="selected.uptime||'—'"></strong></div></div><dl class="detail-list"><div><dt>IP &amp; Port Koneksi</dt><dd class="mono" x-text="selected.ip_address+':'+selected.telnet_port"></dd></div><div><dt>Versi Firmware</dt><dd><span x-text="selected.firmware_version || '—'"></span><small class="muted" x-text="selected.capabilities?.firmware_verified?'Firmware terverifikasi':isYotc(selected)?'Profil EPON C1600 · Pemantauan aktif':'Profil GPON ZTE C3xx · Operasional aktif'"></small></dd></div><div><dt>Penggunaan Memori</dt><dd x-text="selected.memory_usage == null ? '—' : selected.memory_usage+'%'"></dd></div><div><dt>Board / Slot</dt><dd><template x-for="board in selected.boards?.items || []"><div x-text="board.shelf+'/'+board.slot+' - '+board.type+' - '+board.status"></div></template><span x-show="!selected.boards?.items?.length">—</span></dd></div><div><dt>Port SNMP</dt><dd x-text="selected.snmp_port"></dd></div><div><dt>Lokasi</dt><dd x-text="selected.location||'—'"></dd></div><div><dt>Sinkronisasi Terakhir</dt><dd x-text="selected.last_sync_at?dateTime(selected.last_sync_at):'Belum pernah sinkronisasi'"></dd></div><div><dt>ONU Terdaftar</dt><dd x-text="selected.onus_count+' ONU / '+selected.online_onu+' online'"></dd></div></dl><div class="modal-actions"><button type="button" class="btn secondary" x-show="db.permissions.manage && db.permissions.cli && selected.connection_mode==='real' && supportsFeature(selected,'backup')" @click="open('backups',selected)">Kelola Backup Konfigurasi</button><button type="button" class="btn secondary" x-show="db.permissions.cli && supportsFeature(selected,'cli')" @click.stop="openCli(selected)"><i data-lucide="terminal"></i>Buka Web CLI</button></div></div></template>
            <template x-if="modal==='ports' && selected"><div><div class="table-scroll"><table><thead><tr><th>Slot</th><th x-text="'Interface '+ponLabel()"></th><th>Deskripsi</th><th>ONU Online / Total</th><th>Traffic Download / Upload</th></tr></thead><tbody><template x-for="port in selected.ports" :key="port.id"><tr><td x-text="port.slot_no"></td><td class="mono"><button type="button" class="text-button" @click="openOltPon(selected, String(port.id))" x-text="port.interface_name"></button></td><td x-text="port.description"></td><td><span class="green-text" x-text="port.online_onu"></span> / <span x-text="port.total_onu"></span></td><td><button class="btn secondary" x-show="portTrafficSupported(port)" @click="openTraffic('ports',port)"><i data-lucide="activity"></i><span x-text="traffic(port) === '— / —' ? 'Lihat Traffic' : traffic(port)"></span></button><span class="muted" x-show="!portTrafficSupported(port)">—</span></td></tr></template></tbody></table></div><p class="empty-state" x-show="!selected.ports.length">Belum ada data port. Jalankan Sinkron pada kartu OLT untuk memuat daftar port.</p></div></template>
            @include('partials.onu-table')
            @include('partials.olt-form')
            @include('partials.provisioning')
            <template x-if="modal==='delete' && selected"><div><div class="delete-symbol"><i data-lucide="trash-2"></i></div><p>Hapus <strong x-text="selected.name"></strong> dari dashboard NMS?</p><p class="muted">Seluruh data port, ONU, tag relasi, dan log optik di dashboard akan dihapus (tidak mengubah konfigurasi fisik pada perangkat OLT). Riwayat log audit tetap disimpan.</p><div class="modal-actions"><button class="btn secondary" @click="closeModal()">Batal</button><button class="btn danger-solid" @click="deleteOlt()" :disabled="busy" x-text="busy?'Menghapus OLT…':'Ya, Hapus OLT'"></button></div></div></template>
            <template x-if="modal==='cli'"><div><div class="notice"><i data-lucide="info"></i><span x-text="selected?.connection_mode==='real'?'Terminal OLT Langsung (Real). Setiap perintah membuka sesi baru. Jangan kirim password melalui terminal; ubah kredensial melalui menu Edit OLT.':'Simulator Web CLI. Ketik help untuk melihat daftar perintah.'"></span></div><pre class="terminal-output" x-text="terminalOutput" aria-live="polite"></pre><form class="terminal-input" @submit.prevent="runCommand()"><span>ZXAN#</span><label class="sr-only" for="cli-command">Perintah CLI</label><input id="cli-command" x-model="command" @keydown.up.prevent="history(-1)" @keydown.down.prevent="history(1)" @keydown.ctrl.l.prevent="terminalOutput=''" maxlength="512" autocomplete="off" spellcheck="false" placeholder="show version-running" required :disabled="busy"><button class="icon-button" type="submit" :disabled="busy" aria-label="Jalankan perintah"><i data-lucide="corner-down-left"></i></button></form></div></template>
            @include('partials.ftth')
            @include('partials.backups')
            @include('partials.power-monitor-form')
            @include('partials.power-monitor-group-form')
            @include('partials.customer-group-form')
            <template x-if="modal==='upgrade'"><div><div class="plan-detail"><span class="quota-icon"><i data-lucide="zap"></i></span><h3>Paket <span x-text="db.tenant.plan_type"></span></h3><p class="muted">Terpakai <strong x-text="db.olts.length+'/'+db.tenant.olt_quota"></strong> OLT · aktif hingga <span x-text="expiry"></span></p></div><div class="notice">Untuk penambahan kuota perangkat OLT atau perubahan paket layanan, silakan hubungi Administrator Sistem.</div><div class="modal-actions"><button class="btn primary" @click="closeModal()">Tutup</button></div></div></template>
            <template x-if="modal==='balance'"><div><h3 class="balance-amount" x-text="money(db.tenant.balance)"></h3><div class="notice">Saldo operasional dikelola oleh Administrator Sistem. Riwayat transaksi akan tampil otomatis setelah tercatat di billing.</div></div></template>
            <template x-if="['vpn','affiliate'].includes(modal)"><div><div class="module-symbol"><i data-lucide="plug-zap"></i></div><h3 x-text="'Integrasi '+modalTitle"></h3><p class="muted" x-text="moduleDescription"></p><div class="notice">Hubungi Administrator Sistem untuk aktivasi dan konfigurasi modul ini pada workspace Anda.</div></div></template>
        </div>
    </dialog>
    @include('partials.onu-search-modal')
    @include('partials.onu-detail')
    @include('partials.traffic')
    @include('partials.onu-config-tool')
    <dialog x-ref="confirmDialog" class="lumina-confirm-dialog" aria-labelledby="confirm-dialog-title" @cancel.prevent="resolveConfirm(false)" @click="if($event.target===$refs.confirmDialog)resolveConfirm(false)">
        <div class="lumina-confirm-shell" x-show="confirmModal">
            <div class="lumina-confirm-head">
                <span class="lumina-confirm-icon" :class="confirmModal?.tone === 'danger' ? 'is-danger' : (confirmModal?.tone === 'primary' ? 'is-primary' : 'is-warning')">
                    <i data-lucide="alert-triangle" x-show="confirmModal?.tone !== 'primary'"></i>
                    <i data-lucide="refresh-cw" x-show="confirmModal?.tone === 'primary'"></i>
                </span>
                <div class="lumina-confirm-copy">
                    <h3 id="confirm-dialog-title" x-text="confirmModal?.title || 'Konfirmasi'"></h3>
                    <p class="muted small" x-text="confirmModal?.message || ''"></p>
                </div>
                <button type="button" class="icon-button" aria-label="Tutup konfirmasi" @click="resolveConfirm(false)"><i data-lucide="x"></i></button>
            </div>
            <div class="lumina-confirm-target mono" x-show="confirmModal?.detail" x-text="confirmModal?.detail"></div>
            <div class="lumina-confirm-actions">
                <button type="button" class="btn secondary" @click="resolveConfirm(false)" x-text="confirmModal?.cancelText || 'Batal'"></button>
                <button type="button" class="btn" :class="confirmModal?.tone === 'danger' ? 'danger-solid' : 'primary'" @click="resolveConfirm(true)" x-text="confirmModal?.confirmText || 'Lanjutkan'"></button>
            </div>
        </div>
    </dialog>
    <div class="toast" x-show="toast.message" x-cloak x-transition role="status" :class="{error:toast.error}"><i data-lucide="circle-check"></i><span x-text="toast.message"></span><button class="icon-button" @click="toast.message=''" aria-label="Tutup notifikasi"><i data-lucide="x"></i></button></div>
</div>
<script id="initial-data" type="application/json">{!! json_encode($initial, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
@endsection
