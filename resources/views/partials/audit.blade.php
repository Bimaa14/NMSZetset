<section class="ws-page" aria-label="Audit aktivitas">
    <div class="page-heading ws-page-heading">
        <div>
            <div class="breadcrumb">
                <button type="button" class="power-crumb-link" @click="showPage('dashboard')">Workspace</button>
                <i data-lucide="chevron-right"></i>
                <span>Audit Aktivitas</span>
            </div>
            <h1>Log Audit Aktivitas</h1>
            <p class="muted">Riwayat aktivitas workspace, termasuk perubahan perangkat, reboot ONU, Tag, dan Staf. Waktu dalam WIB.</p>
        </div>
        <div class="power-page-actions">
            <span class="lan-badge" aria-live="polite" x-text="auditLoading?'Memuat aktivitas…':audit.total+' aktivitas ditemukan'"></span>
            <button type="button" class="btn secondary" @click="loadAudit(audit.current_page)" :disabled="auditLoading">
                <i data-lucide="refresh-cw" :class="{'spinning':auditLoading}"></i><span>Muat Ulang</span>
            </button>
        </div>
    </div>

    @include('partials.skeleton',['show'=>'auditLoading&&!audit.data.length'])

    <div class="panel ws-filter-card">
        <div class="audit-filters" style="margin:0">
            <label class="modal-search power-search">
                <i data-lucide="search"></i>
                <input x-model="auditQuery" @input.debounce.350ms="loadAudit()" placeholder="Cari aktor, aksi, atau target..." aria-label="Cari audit">
            </label>
            <label class="compact-field">Aksi
                <select x-model="auditAction" @change="loadAudit()" aria-label="Filter aksi audit">
                    <option value="">Semua aksi</option>
                    <template x-for="action in [['olt.create','Tambah OLT'],['olt.update','Edit OLT'],['olt.delete','Hapus OLT'],['olt.sync.real','Sinkron OLT (Fisik)'],['olt.sync.demo','Sinkron OLT (Simulasi)'],['olt.sync.failed','Sinkron OLT Gagal'],['olt.cli.real','Web CLI OLT (Fisik)'],['olt.cli.demo','Web CLI OLT (Simulasi)'],['olt.cli.failed','Web CLI OLT Gagal'],['olt.read.view','Lihat Detail OLT'],['olt.read.ports','Lihat Port OLT'],['olt.read.failed','Baca Data OLT Gagal'],['olt.connection.test','Uji Koneksi OLT'],['olt.connection.failed','Uji Koneksi OLT Gagal'],['onu.reboot.real','Reboot ONU (Fisik)'],['onu.reboot.reboot_uncertain','Reboot ONU (Status Belum Pasti)'],['onu.reboot.demo','Reboot ONU (Simulasi)'],['onu.tags.update','Ubah Tag ONU'],['tag.create','Buat Tag'],['tag.update','Edit Tag'],['tag.delete','Hapus Tag'],['staff.create','Tambah Staf'],['staff.update','Edit Staf'],['staff.delete','Hapus Staf'],['seed','Inisialisasi Data']]" :key="action[0]">
                        <option :value="action[0]" x-text="action[1]"></option>
                    </template>
                </select>
            </label>
            <label class="compact-field">Dari tanggal
                <input type="date" x-model="auditFrom" @change="loadAudit()" aria-label="Audit dari tanggal">
            </label>
            <label class="compact-field">Sampai tanggal
                <input type="date" x-model="auditTo" @change="loadAudit()" aria-label="Audit sampai tanggal">
            </label>
        </div>
    </div>

    <div class="table-scroll power-table-wrap is-fullpage" :aria-busy="auditLoading" x-show="audit.data.length">
        <table class="power-table">
            <thead>
                <tr>
                    <th>Waktu (WIB)</th>
                    <th>Aktor</th>
                    <th>Aksi</th>
                    <th>Target</th>
                    <th>Alamat IP</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="log in audit.data" :key="log.id">
                    <tr>
                        <td x-text="dateTime(log.created_at)"></td>
                        <td>
                            <strong x-text="log.actor_name || ('Akun #' + log.actor_id)"></strong>
                            <small x-text="log.actor_type === 'User' ? 'Pengguna' : (log.actor_type || 'Sistem')"></small>
                        </td>
                        <td><span class="tag" :title="log.action" x-text="({'olt.create':'Tambah OLT','olt.update':'Edit OLT','olt.delete':'Hapus OLT','olt.sync.real':'Sinkron OLT (Fisik)','olt.sync.demo':'Sinkron OLT (Simulasi)','olt.sync.failed':'Sinkron OLT Gagal','olt.cli.real':'Web CLI OLT (Fisik)','olt.cli.demo':'Web CLI OLT (Simulasi)','olt.cli.failed':'Web CLI OLT Gagal','olt.read.view':'Lihat Detail OLT','olt.read.ports':'Lihat Port OLT','olt.read.failed':'Baca Data OLT Gagal','olt.connection.test':'Uji Koneksi OLT','olt.connection.failed':'Uji Koneksi OLT Gagal','onu.reboot.real':'Reboot ONU (Fisik)','onu.reboot.reboot_uncertain':'Reboot ONU (Belum Pasti)','onu.reboot.demo':'Reboot ONU (Simulasi)','onu.tags.update':'Ubah Tag ONU','tag.create':'Buat Tag','tag.update':'Edit Tag','tag.delete':'Hapus Tag','staff.create':'Tambah Staf','staff.update':'Edit Staf','staff.delete':'Hapus Staf','seed':'Inisialisasi Data'})[log.action] || log.action"></span></td>
                        <td x-text="log.target"></td>
                        <td class="mono" x-text="log.ip_address"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <div class="empty-state panel" x-show="!auditLoading && !audit.data.length">
        <i data-lucide="scroll-text"></i>
        <strong>Tidak ada aktivitas sesuai filter</strong>
        <p class="muted">Ubah kata kunci pencarian, aksi, atau rentang tanggal di atas.</p>
    </div>

    <div class="pagination" style="border-top:0;margin-top:0" x-show="audit.last_page > 1">
        <button type="button" class="btn secondary" @click="loadAudit(audit.current_page-1)" :disabled="auditLoading || audit.current_page<=1">Sebelumnya</button>
        <span class="small muted" x-text="'Halaman '+audit.current_page+' / '+audit.last_page"></span>
        <button type="button" class="btn secondary" @click="loadAudit(audit.current_page+1)" :disabled="auditLoading || audit.current_page>=audit.last_page">Berikutnya</button>
    </div>
</section>
