<section class="ws-page" aria-label="Profil Anda">
    <div class="page-heading ws-page-heading">
        <div>
            <h1>Profil &amp; Keamanan Akun</h1>
            <p class="muted">Perbarui nama tampilan, username login, dan password akses workspace Anda.</p>
        </div>
    </div>

    <div class="ws-profile-grid">
        <aside class="panel ws-card ws-profile-summary">
            <div class="profile-detail" style="margin-bottom:0">
                <span class="avatar large" x-text="(db.user.name||'US').split(/\s+/).slice(0,2).map(w=>w[0]||'').join('').toUpperCase()"></span>
                <div>
                    <h3 x-text="db.user.name" style="margin-bottom:4px"></h3>
                    <p class="muted small" x-text="roleLabel + ' · ' + db.tenant.name"></p>
                    <span class="tag" style="margin-top:8px" x-text="db.user.username"></span>
                </div>
            </div>
            <dl class="detail-list" style="margin-top:16px">
                <div><dt>Paket Workspace</dt><dd x-text="(db.tenant.plan_type || '—').replace(/^./, c => c.toUpperCase())"></dd></div>
            </dl>
        </aside>

        <form class="panel ws-card form-stack" @submit.prevent="saveProfile()">
            <div class="power-editor-head">
                <div class="power-editor-title">
                    <h3>Informasi &amp; Password</h3>
                    <p class="muted small">Username dipakai untuk masuk ke dashboard LUMINA NMS.</p>
                </div>
            </div>
            <div class="form-grid">
                <label>Nama Lengkap / Tampilan
                    <input x-model="profileForm.name" required maxlength="100">
                    <small class="field-error" x-show="fieldError('name')" x-text="fieldError('name')"></small>
                </label>
                <label>Username
                    <input type="text" x-model="profileForm.username" required minlength="2" maxlength="60" autocomplete="username" autocapitalize="none" spellcheck="false">
                    <small class="field-error" x-show="fieldError('username')" x-text="fieldError('username')"></small>
                </label>
                <label class="full-width">Password saat ini
                    <input type="password" x-model="profileForm.current_password" autocomplete="current-password" required placeholder="Wajib diisi untuk verifikasi perubahan">
                    <small class="field-error" x-show="fieldError('current_password')" x-text="fieldError('current_password')"></small>
                </label>
                <label>Password baru
                    <input type="password" x-model="profileForm.password" autocomplete="new-password" minlength="6" placeholder="Kosongkan jika tidak diubah">
                    <small class="muted">Minimal 6 karakter jika diisi.</small>
                    <small class="field-error" x-show="fieldError('password')" x-text="fieldError('password')"></small>
                </label>
                <label>Konfirmasi password baru
                    <input type="password" x-model="profileForm.password_confirmation" autocomplete="new-password" placeholder="Ulangi password baru">
                    <small class="field-error" x-show="fieldError('password_confirmation')" x-text="fieldError('password_confirmation')"></small>
                </label>
            </div>
            <div class="modal-actions" style="margin-top:6px">
                <button class="btn primary" :disabled="busy" x-text="busy?'Menyimpan…':'Simpan Perubahan'"></button>
            </div>
        </form>
    </div>
</section>
