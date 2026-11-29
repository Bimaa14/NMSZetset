<template x-if="modal==='power-group-form' && powerGroupForm">
    <form class="form-stack" @submit.prevent="savePowerGroup()">
        <p class="muted small" style="margin-top:-6px">Buat atau ubah kategori di halaman Monitoring ONU (misal: Listrik, Backbone, POP Utama, VIP). Anda juga dapat mengatur tujuan WhatsApp / Telegram serta format pesan alert khusus kategori ini.</p>
        <div class="form-grid">
            <label>Nama Kategori Monitoring
                <input x-model="powerGroupForm.name" required maxlength="100" placeholder="Contoh: Listrik, Backbone, Site VIP">
                <small class="red-text" x-show="fieldError('name')" x-text="fieldError('name')"></small>
            </label>
            <label>Warna Label Kategori
                <input type="color" x-model="powerGroupForm.color_hex" style="height:41px;padding:4px">
            </label>
            <label class="full-width">Keterangan (opsional)
                <input x-model="powerGroupForm.description" maxlength="255" placeholder="Contoh: Pemantauan listrik PLN tiap POP atau jalur backbone utama">
                <small class="red-text" x-show="fieldError('description')" x-text="fieldError('description')"></small>
            </label>
            <label class="full-width">Grup / Nomor WhatsApp Khusus Kategori Ini (opsional)
                <input class="mono" x-model="powerGroupForm.whatsapp_recipients" maxlength="500" placeholder="Contoh: 120363xxxxxx@g.us, 62812xxxx (pisahkan koma)">
                <small class="muted">Semua target IP &amp; ONU di kategori ini akan mengirim alert WA ke tujuan ini (kecuali target memiliki tujuan WA khusus). Kosongkan untuk memakai tujuan default.</small>
                <small class="red-text" x-show="fieldError('whatsapp_recipients')" x-text="fieldError('whatsapp_recipients')"></small>
            </label>
            <label>Chat ID Telegram Khusus Kategori (opsional)
                <input class="mono" x-model="powerGroupForm.telegram_chat_id" maxlength="255" placeholder="Contoh: -1001234567890">
                <small class="red-text" x-show="fieldError('telegram_chat_id')" x-text="fieldError('telegram_chat_id')"></small>
            </label>
            <label>Thread / Topic ID Telegram (opsional)
                <input class="mono" x-model="powerGroupForm.telegram_thread_id" maxlength="64" placeholder="Kosongkan jika bukan grup topik">
                <small class="red-text" x-show="fieldError('telegram_thread_id')" x-text="fieldError('telegram_thread_id')"></small>
            </label>
        </div>

        <div class="power-redaksi-box">
            <div class="power-redaksi-head">
                <div>
                    <strong>Format Pesan Alert Kategori Ini (Opsional)</strong>
                    <p class="muted small">Kosongkan bila ingin memakai format pesan default. Klik kolom DOWN atau UP terlebih dahulu, lalu klik variabel di bawah untuk menyisipkannya.</p>
                </div>
                <div class="power-redaksi-actions">
                    <button type="button" class="btn secondary vlan-toggle-btn" @click="fillDefaultGroupTemplates()">Muat Template Standar</button>
                    <button type="button" class="btn secondary vlan-toggle-btn" x-show="powerGroupForm.down_message_template || powerGroupForm.up_message_template" @click="powerGroupForm.down_message_template='';powerGroupForm.up_message_template=''">Kosongkan (Pakai Bawaan)</button>
                </div>
            </div>

            <div class="power-token-bar">
                <span class="muted small">Variabel:</span>
                <template x-for="tk in powerTemplateTokens" :key="'gtk-'+tk">
                    <button type="button" class="power-token-chip mono" @click="insertPowerToken(powerGroupForm,'down_message_template','up_message_template',tk)" x-text="tk"></button>
                </template>
            </div>

            <div class="form-grid">
                <label>Format Saat Gangguan (DOWN)
                    <textarea class="mono power-redaksi-textarea" rows="7" maxlength="3000" x-model="powerGroupForm.down_message_template" @focus="powerActiveTemplateField='down'" :placeholder="defaultPowerTemplate('down', powerGroupForm.name || 'Listrik')"></textarea>
                    <small class="red-text" x-show="fieldError('down_message_template')" x-text="fieldError('down_message_template')"></small>
                </label>
                <label>Format Saat Pulih / Online Kembali (UP)
                    <textarea class="mono power-redaksi-textarea" rows="7" maxlength="3000" x-model="powerGroupForm.up_message_template" @focus="powerActiveTemplateField='up'" :placeholder="defaultPowerTemplate('up', powerGroupForm.name || 'Listrik')"></textarea>
                    <small class="red-text" x-show="fieldError('up_message_template')" x-text="fieldError('up_message_template')"></small>
                </label>
            </div>

            <details class="power-preview-details">
                <summary class="small">Lihat Contoh Hasil Pesan WhatsApp / Telegram</summary>
                <div class="form-grid power-preview-grid">
                    <div>
                        <span class="muted small">Contoh Gangguan (DOWN)</span>
                        <pre class="power-preview-bubble mono" x-text="previewPowerTemplate(powerGroupForm.down_message_template, 'down', powerGroupForm.name || 'Listrik')"></pre>
                    </div>
                    <div>
                        <span class="muted small">Contoh Pulih (UP)</span>
                        <pre class="power-preview-bubble mono" x-text="previewPowerTemplate(powerGroupForm.up_message_template, 'up', powerGroupForm.name || 'Listrik')"></pre>
                    </div>
                </div>
            </details>
        </div>

        <div class="modal-actions" style="margin-top:8px">
            <button type="button" class="btn secondary" @click="closeModal()" :disabled="busy">Batal</button>
            <button type="submit" class="btn primary" :disabled="busy" x-text="busy ? 'Menyimpan…' : 'Simpan Kategori'"></button>
        </div>
    </form>
</template>
