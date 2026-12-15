// Address fields, with the country's own lookups where core has them.
export default function register(Alpine) {
    Alpine.data('addressForm', (config = {}) => ({
        countryCode: config.countryCode || '',
        state: config.state || '',
        city: config.city || '',
        district: config.district || '',
        barangay: config.barangay || '',
        phoneCodes: config.phoneCodes || window.__phoneCodes || {},
        countryIso2Map: window.__countryIso2Map || {},
    
        // Provider system
        providers: window.__addressProviders || {},
        providerFields: [],
        providerData: {},
        providerLoading: {},
        zones: [],
        loadingZones: false,
    
        // Backward compat getters for templates that still use these
        get provinces() { return this.providerData.state || []; },
        get cities() { return this.providerData.city || []; },
        get districts() { return this.providerData.district || []; },
        get barangays() { return this.providerData.barangay || []; },
        get loadingProvinces() { return this.providerLoading.state || false; },
        get loadingCities() { return this.providerLoading.city || false; },
        get loadingDistricts() { return this.providerLoading.district || false; },
        get loadingBarangays() { return this.providerLoading.barangay || false; },
    
        get countryIso2() {
            return this.countryIso2Map[this.countryCode] || '';
        },
    
        get hasProvider() {
            return !!this.providers[this.countryCode];
        },
    
        init() {
            if (this.countryCode) {
                this.onCountryChange(false);
            }
        },
    
        async syncSelect(prop) {
            const saved = this[prop];
            if (!saved) return;
            this[prop] = '';
            await this.$nextTick();
            this[prop] = saved;
        },
    
        /**
         * The free text half of an address, wiped when the country changes.
         *
         * The cascading half (province, city, district, barangay) has always
         * cleared here, but only because it had to: those are country-specific
         * lists and a PH barangay is not a thing that exists in Singapore. The
         * typed fields were left behind because nothing forced the issue, which
         * left a street, a postcode and a mobile number sitting under a country
         * they were never written for. The mobile is the worst of them: the
         * dialling code shown beside it is read off the address country, so the
         * same digits silently became a different number.
         *
         * The name stays. It is the one part of an address that does not change
         * when the country does.
         *
         * Cleared through the DOM because the three address forms hold these in
         * three different places (newAddr.*, billing.*, and plain named inputs on
         * the account page) while sharing this one handler.
         */
        clearTypedAddress() {
            const fields = ['address_1', 'address_2', 'postcode', 'phone'];
    
            this.$root?.querySelectorAll('input, textarea').forEach((el) => {
                const model = el.getAttribute('x-model') || '';
                const name = el.getAttribute('name') || '';
                const hit = fields.some((f) => name === f || model.endsWith('.' + f));
    
                if (!hit || el.value === '') {
                    return;
                }
    
                el.value = '';
                // Keeps x-model in step where there is one; harmless where not.
                el.dispatchEvent(new Event('input', { bubbles: true }));
            });
        },
    
        async onCountryChange(clear = true) {
            if (clear) {
                this.state = '';
                this.city = '';
                this.district = '';
                this.barangay = '';
                this.clearTypedAddress();
            }
            this.providerFields = [];
            this.providerData = {};
            this.providerLoading = {};
            this.zones = [];
    
            if (!this.countryCode) return;
    
            const provider = this.providers[this.countryCode];
            if (provider) {
                this.providerFields = provider.fields;
                const root = provider.fields.find(f => !f.paramFrom);
                if (root) {
                    await this._loadField(root, !clear);
                }
            } else {
                this.loadingZones = true;
                try {
                    const resp = await fetch(`/address-lookup/zones?country_id=${this.countryCode}`);
                    this.zones = await resp.json();
                    if (!clear && this.state) {
                        await this.$nextTick();
                        await this.syncSelect('state');
                    }
                } finally {
                    this.loadingZones = false;
                }
            }
        },
    
        // Generic field change handler: works for any provider
        async onFieldChange(fieldKey, clear = true) {
            const provider = this.providers[this.countryCode];
            if (!provider) return;
    
            // Clear downstream fields
            const idx = provider.fields.findIndex(f => f.key === fieldKey);
            if (clear) {
                for (let i = idx + 1; i < provider.fields.length; i++) {
                    const f = provider.fields[i];
                    this[f.key] = '';
                    this.providerData[f.key] = [];
                }
            }
    
            if (!this[fieldKey]) return;
    
            // Load dependent fields
            for (const f of provider.fields) {
                if (!f.paramFrom) continue;
                const sources = f.paramFrom.split('|');
                if (!sources.includes(fieldKey)) continue;
                await this._loadField(f, !clear);
            }
        },
    
        async _loadField(field, restore = false) {
            if (!field.paramFrom) {
                // Root field: no dependency
                this.providerLoading[field.key] = true;
                try {
                    const resp = await fetch(field.endpoint);
                    this.providerData[field.key] = await resp.json();
                    if (restore && this[field.key]) {
                        await this.$nextTick();
                        await this.syncSelect(field.key);
                        await this.onFieldChange(field.key, false);
                    }
                } finally {
                    this.providerLoading[field.key] = false;
                }
                return;
            }
    
            // Dependent field: resolve parent ID
            const sources = field.paramFrom.split('|');
            let parentId = null;
            for (const src of [...sources].reverse()) {
                const val = this[src];
                if (!val) continue;
                const items = this.providerData[src] || [];
                const match = items.find(item => item.name === val);
                if (match) { parentId = match.id; break; }
            }
            if (!parentId) return;
    
            this.providerLoading[field.key] = true;
            try {
                const resp = await fetch(`${field.endpoint}?${field.paramName}=${parentId}`);
                this.providerData[field.key] = await resp.json();
                if (restore && this[field.key]) {
                    await this.$nextTick();
                    await this.syncSelect(field.key);
                    await this.onFieldChange(field.key, false);
                }
            } finally {
                this.providerLoading[field.key] = false;
            }
        },
    
        // Backward compat methods: delegate to generic handler
        async onProvinceChange(clear = true) { await this.onFieldChange('state', clear); },
        async onCityChange(clear = true) { await this.onFieldChange('city', clear); },
        async onDistrictChange(clear = true) { await this.onFieldChange('district', clear); },
    }));
}
