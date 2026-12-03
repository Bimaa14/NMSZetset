const defaultLanPorts = () => [
    { port: 1, mode: 'tag', vlan: '', vlans: '', priority: 0 },
    { port: 2, mode: 'tag', vlan: '', vlans: '', priority: 0 },
    { port: 3, mode: 'tag', vlan: '', vlans: '', priority: 0 },
    { port: 4, mode: 'tag', vlan: '', vlans: '', priority: 0 },
];

const defaultProvisionForm = () => ({
    profile_id: '',
    mode: 'bridge_mgmt',
    onu_type: 'F609',
    frame: 1,
    slot: 1,
    port: 1,
    onu_index: 1,
    sn: '',
    name: '',
    description: '',
    upstream_profile: '',
    downstream_profile: '',
    vlan_id: '',
    svlan_id: '',
    wan_profile: '',
    enable_mgmt: true,
    mgmt_upstream_profile: '',
    mgmt_downstream_profile: '',
    mgmt_vlan_id: 88,
    mgmt_wan_profile: '',
    mgmt_user: '',
    mgmt_password: '',
    pppoe_user: '',
    pppoe_password: '',
    enable_remote_web: true,
    enable_veip_nat: false,
    enable_ping: true,
    lan_scope: 'all',
    lan_all_mode: 'tag',
    lan_all_vlans: '',
    lan_all_priority: 0,
    lan_ports: defaultLanPorts(),
    custom_commands_text: '',
    edit_cli_manual: false,
});

export function provisioningModule() {
    return {
        serviceProfiles: [],
        serviceProfileForm: null,
        discovery: { onus: [], ports: [], registered: [], scanned_at: null },
        discoveryLoading: false,
        oltProfiles: { onu_types: [], tcont: [], traffic: [], vlan: [], ip: [], warnings: [] },
        oltProfilesLoading: false,
        provisionPlan: null,
        provisionForm: defaultProvisionForm(),
        unconfiguredBannerOpen: false,
        ponUncfgOpen: false,
        scanningOltIds: [],
        clonePickerOpen: false,
        cloneQuery: '',
        cloneLoading: false,
        clonedFromLabel: '',
        _pendingUncfgRow: null,
        openProfileMenu: null,
        profileMenuQuery: '',

        openProfileCombo(field) {
            this.openProfileMenu = field;
            this.profileMenuQuery = '';
        },

        toggleProfileCombo(field) {
            if (this.openProfileMenu === field) {
                this.openProfileMenu = null;
                this.profileMenuQuery = '';
            } else {
                this.openProfileMenu = field;
                this.profileMenuQuery = '';
            }
        },

        closeProfileCombo(field = null) {
            if (!field || this.openProfileMenu === field) {
                this.openProfileMenu = null;
                this.profileMenuQuery = '';
            }
        },

        onProfileComboInput(field, value) {
            this.openProfileMenu = field;
            this.profileMenuQuery = String(value || '');
        },

        clearProfileCombo(field, inputEl = null) {
            this.provisionForm[field] = '';
            this.openProfileMenu = field;
            this.profileMenuQuery = '';
            this.provisionPlan = null;
            if (inputEl) inputEl.focus();
        },

        filteredOltProfiles(kind, field) {
            const list = Array.isArray(this.oltProfiles?.[kind]) ? this.oltProfiles[kind] : [];
            const q = this.openProfileMenu === field ? (this.profileMenuQuery || '').trim().toLowerCase() : '';
            if (!q) return list;
            return list.filter(item =>
                String(item?.name || '').toLowerCase().includes(q)
                || String(item?.description || '').toLowerCase().includes(q)
                || String(item?.vlan || '').toLowerCase().includes(q)
            );
        },

        selectOltProfile(field, value, item = null) {
            this.provisionForm[field] = value;
            if (field === 'wan_profile' && item?.vlan && !this.provisionForm.vlan_id) {
                this.provisionForm.vlan_id = Number(item.vlan);
            }
            if (field === 'mgmt_wan_profile' && item?.vlan) {
                this.provisionForm.mgmt_vlan_id = Number(item.vlan);
            }
            this.openProfileMenu = null;
            this.profileMenuQuery = '';
            this.provisionPlan = null;
        },

        unconfiguredItems() {
            const list = [];
            for (const olt of this.db?.olts || []) {
                if (!this.supportsFeature(olt, 'provision')) continue;
                for (const row of olt.unconfigured_onus || []) {
                    list.push({ ...row, olt_id: olt.id, olt_name: olt.name, olt });
                }
            }
            return list;
        },

        unconfiguredOltCount() {
            return (this.db?.olts || []).filter(o => this.supportsFeature(o, 'provision') && (o.unconfigured_onus || []).length > 0).length;
        },

        oltUncfgCount(olt) {
            return (olt?.unconfigured_onus || []).length;
        },

        detectOnuVendor(sn) {
            const prefix = String(sn || '').trim().toUpperCase().slice(0, 4);
            return ({ ZTEG: 'ZTE', ZICG: 'ZTE', HWTC: 'Huawei', HWTG: 'Huawei', FHTT: 'FiberHome', ALCL: 'Nokia', VSOL: 'V-SOL', CDTC: 'C-DATA', TPLG: 'TP-Link', GPON: 'GPON' })[prefix] || (prefix || 'ONU');
        },

        openProvisionForOnu(olt, row = null) {
            this._pendingUncfgRow = row ? { ...row } : null;
            this.open('provision', olt);
        },

        async initProvisionModal(preselectRow = null) {
            this.loadServiceProfiles();
            this.provisionPlan = null;
            this.clonePickerOpen = false;
            this.cloneQuery = '';
            this.clonedFromLabel = '';
            this.openProfileMenu = null;
            this.profileMenuQuery = '';
            this.provisionForm = defaultProvisionForm();
            this.oltProfiles = { onu_types: [], tcont: [], traffic: [], vlan: [], ip: [], warnings: [] };

            const cached = Array.isArray(this.selected?.unconfigured_onus) ? this.selected.unconfigured_onus : [];
            this.discovery = {
                onus: cached,
                ports: this.selected?.ports || [],
                registered: [],
                scanned_at: this.selected?.unconfigured_scanned_at || null,
            };

            if (preselectRow) {
                this.applyDetectedOnu(preselectRow);
            }

            if (this.selected?.connection_mode === 'real') {
                await this.discoverOnus(cached.length === 0, true);
                if (preselectRow) {
                    this.applyDetectedOnu(preselectRow);
                } else if (this.discovery.onus.length && !this.provisionForm.sn) {
                    this.applyDetectedOnu(this.discovery.onus[0]);
                }
            } else if (this.selected) {
                await this.discoverOnus(false, false);
                await this.loadOltProfiles(false);
            }
        },

        async loadServiceProfiles() {
            try {
                this.serviceProfiles = (await this.request('/service-profiles')).profiles;
            } catch (e) {
                this.showError(e);
            }
        },

        editServiceProfile(profile = null) {
            this.serviceProfileForm = profile
                ? {
                    ...profile,
                    commandsText: (profile.commands || []).join('\n'),
                    interfaceVerificationText: (profile.verification || []).filter(r => r.scope === 'interface').map(r => r.line).join('\n'),
                    managementVerificationText: (profile.verification || []).filter(r => r.scope === 'management').map(r => r.line).join('\n'),
                }
                : {
                    name: '',
                    onu_type: 'F609',
                    mode: 'registration',
                    upstream_profile: '',
                    downstream_profile: '',
                    vlan_id: null,
                    wan_profile: '',
                    commandsText: '',
                    interfaceVerificationText: '',
                    managementVerificationText: '',
                };
        },

        async saveServiceProfile() {
            const verification = ['interface', 'management'].flatMap(scope =>
                (this.serviceProfileForm[scope + 'VerificationText'] || '')
                    .split('\n')
                    .map(line => line.trim())
                    .filter(Boolean)
                    .map(line => ({
                        scope,
                        line,
                        absent: !!(this.serviceProfileForm.verification || []).find(r => r.scope === scope && r.line === line)?.absent,
                    }))
            );
            const p = {
                ...this.serviceProfileForm,
                verification: verification.length ? verification : null,
                commands: this.serviceProfileForm.commandsText.split('\n').map(line => line.trim()).filter(Boolean),
            };
            await this.mutate('/service-profiles' + (p.id ? '/' + p.id : ''), p.id ? 'PUT' : 'POST', p, () => {
                this.serviceProfileForm = null;
                this.loadServiceProfiles();
            });
        },

        async archiveServiceProfile(p) {
            const ok = await this.askConfirm({
                title: 'Arsipkan Profil Layanan?',
                message: 'Profil ini tidak akan tampil lagi pada pilihan pemasangan ONU baru.',
                detail: p.name,
                confirmText: 'Ya, Arsipkan',
                tone: 'warning',
            });
            if (!ok) return;
            await this.mutate('/service-profiles/' + p.id, 'DELETE', undefined, () => this.loadServiceProfiles());
        },

        syncOltUncfgCache(oltId, rows, scannedAt) {
            const target = (this.db?.olts || []).find(o => o.id === oltId);
            if (target) {
                target.unconfigured_onus = rows || [];
                if (scannedAt) target.unconfigured_scanned_at = scannedAt;
            }
            if (this.selected?.id === oltId) {
                this.selected.unconfigured_onus = rows || [];
                if (scannedAt) this.selected.unconfigured_scanned_at = scannedAt;
            }
        },

        applySmartProfileDefaults(profiles) {
            if (!profiles) return;
            const pick = (arr, prefs) => {
                const names = (arr || []).map(x => x.name);
                for (const p of prefs) {
                    const hit = names.find(n => n.toUpperCase() === p.toUpperCase());
                    if (hit) return hit;
                }
                return names[0] || '';
            };
            const f = this.provisionForm;
            if (!f.upstream_profile) f.upstream_profile = pick(profiles.tcont, ['UPTO-100M', 'STARBIZ-100', '1GB', 'UP-100M', 'default']);
            if (!f.mgmt_upstream_profile) f.mgmt_upstream_profile = pick(profiles.tcont, ['UP-1M', 'MGMT-TCONT', 'UPTO-1M', 'default']);
            if (!f.mgmt_downstream_profile) f.mgmt_downstream_profile = pick(profiles.traffic, ['DOWN-1M', 'UPTO-1M']);
            if (!f.mgmt_wan_profile) f.mgmt_wan_profile = pick(profiles.vlan, ['MGMT-ONU', 'MGMT']);
            if (!f.wan_profile) f.wan_profile = pick(profiles.vlan, ['SIMAYA', 'STARZONE', 'INTERNET', 'MGMT-ONU']);
        },

        async discoverOnus(forceLive = true, withProfiles = true) {
            if (!this.selected || this.discoveryLoading) return;
            this.discoveryLoading = true;
            this.error = '';
            try {
                const qs = new URLSearchParams();
                if (!forceLive) qs.set('cached', '1');
                if (withProfiles && forceLive) qs.set('with_profiles', '1');
                const data = await this.request('/olts/' + this.selected.id + '/unconfigured' + (qs.toString() ? '?' + qs.toString() : ''));
                this.discovery = data;
                this.syncOltUncfgCache(this.selected.id, data.onus, data.scanned_at);
                if (data.olt_profiles) {
                    this.oltProfiles = data.olt_profiles;
                    this.applySmartProfileDefaults(data.olt_profiles);
                } else if (withProfiles && !this.oltProfiles.tcont.length) {
                    this.loadOltProfiles(false);
                }
            } catch (e) {
                this.showError(e);
            } finally {
                this.discoveryLoading = false;
            }
        },

        async scanOltUnconfigured(olt) {
            if (!olt || this.scanningOltIds.includes(olt.id)) return;
            this.scanningOltIds = [...this.scanningOltIds, olt.id];
            try {
                const data = await this.request('/olts/' + olt.id + '/unconfigured');
                this.syncOltUncfgCache(olt.id, data.onus, data.scanned_at);
                if (this.selected?.id === olt.id) {
                    this.discovery = data;
                }
                const count = (data.onus || []).length;
                this.notify(count > 0 ? `${count} ONU belum terkonfigurasi ditemukan di ${olt.name}.` : `Tidak ada ONU unconfigured di ${olt.name}.`);
            } catch (e) {
                this.notify(e?.message || 'Gagal memindai ONU baru di OLT.', true);
            } finally {
                this.scanningOltIds = this.scanningOltIds.filter(id => id !== olt.id);
            }
        },

        async loadOltProfiles(refresh = false) {
            if (!this.selected || this.oltProfilesLoading) return;
            this.oltProfilesLoading = true;
            try {
                const data = await this.request('/olts/' + this.selected.id + '/provision/profiles' + (refresh ? '?refresh=1' : ''));
                this.oltProfiles = data.profiles || { onu_types: [], tcont: [], traffic: [], vlan: [], ip: [], warnings: [] };
                this.applySmartProfileDefaults(this.oltProfiles);
            } catch (e) {
                this.showError(e);
            } finally {
                this.oltProfilesLoading = false;
            }
        },

        applyDetectedOnu(onu) {
            if (!onu) return;
            Object.assign(this.provisionForm, {
                frame: Number(onu.frame) || 1,
                slot: Number(onu.slot) || 1,
                port: Number(onu.port) || 1,
                sn: String(onu.sn || '').toUpperCase(),
            });
            const ports = this.discovery?.ports?.length ? this.discovery.ports : (this.selected?.ports || []);
            const port = ports.find(p => Number(p.slot_no) === Number(onu.slot) && Number(p.port_no) === Number(onu.port));
            const reg = this.discovery?.registered || [];
            if (port && reg.length) {
                const used = new Set(reg.filter(o => o.olt_port_id === port.id).map(o => Number(o.onu_index)));
                let free = 1;
                while (used.has(free) && free < 256) free++;
                this.provisionForm.onu_index = free;
            }
            if (!this.provisionForm.mgmt_user) {
                this.provisionForm.mgmt_user = this.provisionForm.sn;
            }
            this.provisionPlan = null;
        },

        selectDetected(index) {
            const onu = this.discovery.onus[Number(index)];
            if (onu) this.applyDetectedOnu(onu);
        },

        setProvisionMode(mode) {
            this.provisionForm.mode = mode;
            this.provisionForm.edit_cli_manual = mode === 'custom';
            if (mode === 'bridge_mgmt') {
                this.provisionForm.enable_mgmt = true;
                this.provisionForm.lan_all_mode = 'tag';
            } else if (mode === 'bridge') {
                this.provisionForm.enable_mgmt = false;
                if (this.provisionForm.lan_all_mode === 'none') this.provisionForm.lan_all_mode = 'tag';
            } else if (mode === 'pppoe') {
                this.provisionForm.enable_mgmt = false;
                this.provisionForm.lan_all_mode = 'none';
                if (!this.provisionForm.vlan_id && this.oltProfiles?.vlan?.length) {
                    const hit = this.oltProfiles.vlan.find(v => v.name === this.provisionForm.wan_profile);
                    if (hit?.vlan) this.provisionForm.vlan_id = Number(hit.vlan);
                }
            }
            this.provisionPlan = null;
        },

        applySavedProfilePreset(profileId) {
            this.provisionForm.profile_id = profileId;
            this.provisionPlan = null;
            const p = this.serviceProfiles.find(item => String(item.id) === String(profileId));
            if (!p) return;
            this.provisionForm.mode = p.mode;
            this.provisionForm.onu_type = p.onu_type || this.provisionForm.onu_type;
            if (p.upstream_profile) this.provisionForm.upstream_profile = p.upstream_profile;
            if (p.downstream_profile) this.provisionForm.downstream_profile = p.downstream_profile;
            if (p.vlan_id) this.provisionForm.vlan_id = Number(p.vlan_id);
            if (p.wan_profile) this.provisionForm.wan_profile = p.wan_profile;
            if (p.mode === 'custom') {
                this.provisionForm.custom_commands_text = (p.commands || []).join('\n');
                this.provisionForm.edit_cli_manual = true;
            } else {
                this.provisionForm.edit_cli_manual = false;
            }
        },

        cloneCandidates() {
            const q = (this.cloneQuery || '').trim().toLowerCase();
            const list = (this.discovery?.registered || []).length
                ? this.discovery.registered
                : (this.directory?.data || []).filter(o => o.olt_id === this.selected?.id);
            const filtered = q
                ? list.filter(o => [o.name, o.sn, o.onu_type, String(o.vlan_id || '')].some(v => String(v || '').toLowerCase().includes(q)))
                : list;
            return filtered.slice(0, 30);
        },

        async cloneFromExistingOnu(onu) {
            if (!this.selected || !onu || this.cloneLoading) return;
            this.cloneLoading = true;
            this.error = '';
            try {
                const tpl = await this.request('/olts/' + this.selected.id + '/onus/' + onu.id + '/provision-template');
                this.provisionForm.mode = 'custom';
                this.provisionForm.edit_cli_manual = true;
                if (tpl.onu_type) this.provisionForm.onu_type = tpl.onu_type;
                if (tpl.vlan_id) this.provisionForm.vlan_id = tpl.vlan_id;
                this.provisionForm.custom_commands_text = (tpl.commands || []).join('\n');
                this.clonedFromLabel = `${tpl.source_name} (${tpl.source_interface || tpl.onu_type})`;
                this.clonePickerOpen = false;
                this.provisionPlan = null;
                this.notify(`Template CLI ditiru dari ${tpl.source_name}.`);
            } catch (e) {
                this.showError(e);
            } finally {
                this.cloneLoading = false;
            }
        },

        enableManualCliFromPreview() {
            if (!this.provisionPlan?.commands?.length) return;
            const bodyLines = [];
            let started = false;
            for (const line of this.provisionPlan.commands) {
                if (!started) {
                    if (line.startsWith('name ')) started = true;
                    continue;
                }
                if (line === 'end') break;
                if (line.startsWith('description ')) continue;
                bodyLines.push(line);
            }
            this.provisionForm.mode = 'custom';
            this.provisionForm.edit_cli_manual = true;
            this.provisionForm.custom_commands_text = bodyLines.join('\n');
            this.provisionPlan = null;
        },

        resolvedLanPortsPayload() {
            const f = this.provisionForm;
            if (!['bridge', 'bridge_mgmt', 'pppoe'].includes(f.mode)) return [];
            if (f.lan_scope === 'all') {
                if (f.lan_all_mode === 'none') return [];
                return [1, 2, 3, 4].map(port => ({
                    port,
                    mode: f.lan_all_mode,
                    vlan: f.vlan_id ? Number(f.vlan_id) : null,
                    vlans: f.lan_all_vlans ? String(f.lan_all_vlans).trim() : null,
                    priority: Number(f.lan_all_priority) || 0,
                }));
            }
            return (f.lan_ports || []).map(lp => ({
                port: Number(lp.port),
                mode: lp.mode || 'none',
                vlan: lp.vlan ? Number(lp.vlan) : (f.vlan_id ? Number(f.vlan_id) : null),
                vlans: lp.vlans ? String(lp.vlans).trim() : null,
                priority: Number(lp.priority) || 0,
            }));
        },

        needsPppoe() {
            if (this.provisionPlan) return !!this.provisionPlan.needs_pppoe;
            const f = this.provisionForm;
            if (f.mode === 'pppoe') return true;
            if (f.mode === 'custom' || f.edit_cli_manual) {
                return f.custom_commands_text.includes('{{pppoe_user}}') || f.custom_commands_text.includes('{{pppoe_password}}');
            }
            return false;
        },

        needsMgmtPassword() {
            if (this.provisionPlan) return !!this.provisionPlan.needs_mgmt_password;
            const f = this.provisionForm;
            if (f.mode === 'bridge_mgmt' && f.enable_mgmt && f.mgmt_wan_profile) return true;
            if (f.mode === 'custom' || f.edit_cli_manual) {
                return f.custom_commands_text.includes('{{mgmt_password}}');
            }
            return false;
        },

        async previewProvision() {
            if (this.busy || !this.selected) return;
            this.busy = true;
            this.error = '';
            try {
                const f = this.provisionForm;
                const payload = {
                    profile_id: f.profile_id ? Number(f.profile_id) : null,
                    mode: f.mode,
                    onu_type: (f.onu_type || 'F609').trim(),
                    frame: Number(f.frame),
                    slot: Number(f.slot),
                    port: Number(f.port),
                    onu_index: Number(f.onu_index),
                    sn: String(f.sn || '').trim().toUpperCase(),
                    name: String(f.name || '').trim(),
                    description: String(f.description || '').trim() || null,
                    upstream_profile: String(f.upstream_profile || '').trim() || null,
                    downstream_profile: String(f.downstream_profile || '').trim() || null,
                    vlan_id: f.vlan_id ? Number(f.vlan_id) : null,
                    svlan_id: f.svlan_id ? Number(f.svlan_id) : null,
                    wan_profile: String(f.wan_profile || '').trim() || null,
                    enable_mgmt: f.mode === 'bridge_mgmt' && !!f.enable_mgmt,
                    mgmt_upstream_profile: String(f.mgmt_upstream_profile || '').trim() || null,
                    mgmt_downstream_profile: String(f.mgmt_downstream_profile || '').trim() || null,
                    mgmt_vlan_id: f.mgmt_vlan_id ? Number(f.mgmt_vlan_id) : null,
                    mgmt_wan_profile: String(f.mgmt_wan_profile || '').trim() || null,
                    mgmt_user: String(f.mgmt_user || '').trim() || null,
                    enable_remote_web: !!f.enable_remote_web,
                    enable_veip_nat: f.mode === 'pppoe' && !!f.enable_veip_nat,
                    enable_ping: f.mode === 'pppoe' && !!f.enable_ping,
                    lan_ports: this.resolvedLanPortsPayload(),
                };
                if (f.mode === 'custom' || f.edit_cli_manual) {
                    payload.custom_commands = f.custom_commands_text.split('\n').map(l => l.trim()).filter(Boolean);
                }
                this.provisionPlan = await this.request('/olts/' + this.selected.id + '/provision/preview', 'POST', payload);
            } catch (e) {
                this.showError(e);
            } finally {
                this.busy = false;
            }
        },

        async applyProvision() {
            if (this.busy || !this.provisionPlan || !this.selected) return;
            this.busy = true;
            this.error = '';
            try {
                const data = await this.request('/olts/' + this.selected.id + '/provision/apply', 'POST', {
                    plan_id: this.provisionPlan.plan.id,
                    confirmation_token: this.provisionPlan.confirmation_token,
                    pppoe_user: this.provisionForm.pppoe_user || null,
                    pppoe_password: this.provisionForm.pppoe_password || null,
                    mgmt_password: this.provisionForm.mgmt_password || null,
                });
                const appliedSn = String(this.provisionPlan.plan.parameters?.sn || '').toUpperCase();
                this.discovery.onus = (this.discovery.onus || []).filter(o => String(o.sn || '').toUpperCase() !== appliedSn);
                this.syncOltUncfgCache(this.selected.id, this.discovery.onus, this.discovery.scanned_at);
                this.provisionPlan = null;
                this.provisionForm.pppoe_password = '';
                this.provisionForm.mgmt_password = '';
                await this.reload();
                this.notify(data.message);
                this.scheduleLiveRefresh(300);
            } catch (e) {
                if (e.status !== 409 || e.reason !== 'olt_busy') {
                    this.provisionPlan = null;
                    this.provisionForm.pppoe_password = '';
                    this.provisionForm.mgmt_password = '';
                }
                this.showError(e);
            } finally {
                this.busy = false;
            }
        },
    };
}
