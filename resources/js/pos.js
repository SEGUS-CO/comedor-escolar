// Point-of-sale screen (Alpine component). Texts come from lang/*/pos.php through `config.i18n`.
// Each charge attempt has its own UUID idempotency key; on a network failure the SAME key is resent,
// so a retry can never charge twice (fn_register_meal_consumption returns the original movement).

function uuid() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();
    const b = window.crypto.getRandomValues(new Uint8Array(16));   // works on plain-http LAN tills too
    b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

let audio;
function beep(kind) {
    try {
        audio ??= new (window.AudioContext || window.webkitAudioContext)();
        const tones = kind === 'ok' ? [[880, 0], [1320, 0.12]] : kind === 'low' ? [[880, 0], [660, 0.15]] : [[220, 0], [180, 0.18]];
        tones.forEach(([freq, at]) => {
            const o = audio.createOscillator(); const g = audio.createGain();
            o.type = kind === 'error' ? 'square' : 'sine'; o.frequency.value = freq;
            g.gain.setValueAtTime(0.18, audio.currentTime + at);
            g.gain.exponentialRampToValueAtTime(0.001, audio.currentTime + at + (kind === 'error' ? 0.35 : 0.18));
            o.connect(g).connect(audio.destination); o.start(audio.currentTime + at); o.stop(audio.currentTime + at + 0.4);
        });
    } catch (e) { /* sound is optional */ }
}

window.posScreen = function (config) {
    return {
        code: '',
        busy: false,
        retrying: false,
        result: null,
        history: [],
        servedToday: config.servedToday,
        lastMovement: null,
        searchOpen: false,
        searchTerm: '',
        searchResults: [],
        cameraOpen: false,
        reverseOpen: false,
        reverseReason: '',
        scanner: null,
        t: config.i18n,

        init() {
            this.focus();
            setInterval(() => this.refreshStats(), 30000);
            document.addEventListener('click', () => this.focus());
        },
        focus() {
            if (this.searchOpen || this.cameraOpen || this.reverseOpen) return;
            this.$nextTick(() => this.$refs.scan?.focus());
        },
        async post(url, body) {
            const response = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf },
                body: JSON.stringify(body),
            });
            if (response.status === 419 || response.status === 401) { window.location.reload(); throw new Error('session'); }
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            return response.json();
        },
        async send(url, body) {
            const key = uuid();
            this.busy = true; this.retrying = false;
            for (let attempt = 0; attempt < 4; attempt++) {
                try {
                    const data = await this.post(url, { ...body, key });   // same key on every retry
                    this.busy = false; this.retrying = false;
                    return data;
                } catch (e) {
                    if (e.message === 'session') return null;
                    this.retrying = true;
                    await new Promise((r) => setTimeout(r, 500 * 2 ** attempt));
                }
            }
            this.busy = false; this.retrying = false;
            this.show({ status: 'error', title: this.t.network_title, message: this.t.network_message });
            return null;
        },
        show(data) {
            this.result = data;
            if (data.served_today !== undefined) this.servedToday = data.served_today;
            beep(data.status === 'ok' || data.status === 'reversed' ? 'ok' : data.status);
            if (data.student) this.history.unshift({ ...data, at: new Date().toLocaleTimeString() });
            this.history = this.history.slice(0, 6);
        },
        async scan() {
            const token = this.code.trim();
            this.code = '';
            if (!token || this.busy) return;
            const data = await this.send(config.urls.scan, { token });
            if (data) { this.show(data); if (data.movement_id && data.status !== 'error') this.lastMovement = data; }
            this.focus();
        },
        async chooseStudent(student) {
            this.searchOpen = false; this.searchTerm = ''; this.searchResults = [];
            const data = await this.send(config.urls.scan, { student_id: student.id });
            if (data) { this.show(data); if (data.movement_id && data.status !== 'error') this.lastMovement = data; }
            this.focus();
        },
        async search() {
            if (this.searchTerm.trim().length < 2) { this.searchResults = []; return; }
            const r = await fetch(`${config.urls.search}?q=${encodeURIComponent(this.searchTerm)}`, { headers: { Accept: 'application/json' } });
            this.searchResults = r.ok ? await r.json() : [];
        },
        async refreshStats() {
            try { const r = await fetch(config.urls.stats, { headers: { Accept: 'application/json' } }); if (r.ok) this.servedToday = (await r.json()).served_today; } catch (e) { /* offline */ }
        },
        async reverse() {
            if (!this.lastMovement || this.reverseReason.trim().length < 5) return;
            const data = await this.send(config.urls.reverse, { movement_id: this.lastMovement.movement_id, reason: this.reverseReason.trim() });
            this.reverseOpen = false; this.reverseReason = '';
            if (data) { this.show(data); if (data.status === 'reversed') this.lastMovement = null; }
            this.focus();
        },
        async openCamera() {
            this.cameraOpen = true;
            await this.$nextTick();
            try {
                const { Html5Qrcode } = await import('html5-qrcode');
                this.scanner = new Html5Qrcode('pos-camera');
                await this.scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: 240 }, async (text) => {
                    await this.closeCamera();
                    this.code = text; await this.scan();
                });
            } catch (e) {
                await this.closeCamera();
                this.show({ status: 'error', title: this.t.camera_title, message: this.t.camera_message });
            }
        },
        async closeCamera() {
            try { if (this.scanner) { await this.scanner.stop(); this.scanner.clear(); } } catch (e) { /* already stopped */ }
            this.scanner = null; this.cameraOpen = false; this.focus();
        },
        get colorClass() {
            return { ok: 'bg-emerald-600', reversed: 'bg-sky-600', low: 'bg-amber-500', error: 'bg-red-600' }[this.result?.status] ?? 'bg-gray-700';
        },
    };
};
