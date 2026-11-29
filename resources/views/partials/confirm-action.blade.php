<template x-if="pendingAction">
    <section class="confirmation-panel" aria-label="Konfirmasi tindakan">
        <div><i data-lucide="alert-triangle"></i><strong x-text="confirmationTitle"></strong></div>
        <p><span x-text="pendingAction.name"></span></p>
        <p class="muted small" x-text="pendingAction.kind==='reboot'?(selected?.connection_mode==='real'?'Perintah reboot akan dikirim ke perangkat OLT dan memutus koneksi pelanggan sementara hingga ONU aktif kembali.':'Simulasi reboot ONU akan dijalankan pada lingkungan lokal (tidak memengaruhi perangkat fisik).'):pendingAction.kind==='onu-delete'?'Pendaftaran ONU pada OLT akan dihapus dan layanan pelanggan akan dihentikan. Riwayat aktivitas tetap tersimpan.':pendingAction.kind==='tag'?'Tag akan dihapus permanen dan dilepas dari seluruh ONU terkait. Data ONU tetap tersimpan.':'Akun ini akan kehilangan akses ke workspace. Riwayat audit tetap tersimpan.'"></p>
        <p class="notice" role="status" x-show="rebootState?.waiting">Menunggu sesi OLT tersedia. Reboot belum dikirim (maksimal 90 detik).</p>
        <div class="modal-actions"><button class="btn secondary" @click="cancelRebootWait();pendingAction=null" :disabled="busy&&!rebootState?.waiting">Batalkan</button><button id="confirm-action" class="btn danger-solid" @click="executeAction()" :disabled="busy" x-text="busy?'Memproses…':({reboot:'Ya, Reboot ONU','onu-delete':'Ya, Hapus ONU',tag:'Ya, Hapus Tag',staff:'Ya, Hapus Staf'}[pendingAction.kind]||'Ya, Lanjutkan')"></button></div>
    </section>
</template>
