// The address lists on a customer's address page (customerAddress). A country with an address
// provider fills Province from the provider, then City from the province, then District from the
// city (or Barangay straight from the city when it has no districts), then Barangay from the
// district. Another country fills State from its zones, when it has any. Changing a level clears
// the levels under it.
//
// The page starts with the saved values; once their lists have loaded the saved choices are put
// back, and the page's unsaved-changes check is told these values are the loaded ones (ui:rebase),
// so opening an address never reads as an edit.

const LEVELS = ['state', 'city', 'district', 'barangay'];

function emptyLists() {
    return { hasProvider: false, zones: [], provinces: [], cities: [], districts: [], barangays: [] };
}

async function getJson(url) {
    try {
        const res = await fetch(url, { headers: { Accept: 'application/json' } });
        if (!res.ok) return [];
        const data = await res.json();
        return Array.isArray(data) ? data : [];
    } catch (e) {
        return [];
    }
}

function withParam(endpoint, name, value) {
    const sep = endpoint.includes('?') ? '&' : '?';
    return `${endpoint}${sep}${encodeURIComponent(name)}=${encodeURIComponent(value)}`;
}

export function customerAddress(setup) {
    const start = setup.start || {};

    return {
        address: {
            country_id: String(start.country_id || ''),
            state: start.state || '',
            city: start.city || '',
            district: start.district || '',
            barangay: start.barangay || '',
            telephone: start.telephone || '',
        },
        lists: emptyLists(),
        providers: setup.providers || {},
        phoneCodes: setup.phoneCodes || {},
        zonesUrl: setup.zonesUrl || '',

        async init() {
            const saved = { ...this.address };
            await this.loadCountry(false);
            if (this.lists.hasProvider) {
                await this.loadProvince(false);
                await this.loadCity(false);
                await this.loadDistrict(false);
            }
            // The lists are in; put the saved choices back, then count them as loaded.
            await this.$nextTick();
            LEVELS.forEach((level) => { this.address[level] = ''; });
            await this.$nextTick();
            LEVELS.forEach((level) => { this.address[level] = saved[level]; });
            await this.$nextTick();
            const form = this.$root.closest('form');
            if (form) {
                LEVELS.forEach((name) => form.dispatchEvent(new CustomEvent('ui:rebase', { detail: { name } })));
            }
        },

        provider() {
            return this.providers[this.address.country_id] || null;
        },

        field(key) {
            const provider = this.provider();
            return provider ? (provider.fields || []).find((f) => f.key === key) || null : null;
        },

        clear(levels) {
            levels.forEach((level) => { this.address[level] = ''; });
        },

        dialCode() {
            const code = this.phoneCodes[this.address.country_id];
            return code ? `+${code}` : '';
        },

        digitsOnly(event) {
            const digits = event.target.value.replace(/[^0-9]/g, '');
            if (digits !== event.target.value) {
                event.target.value = digits;
                this.address.telephone = digits;
            }
        },

        async countryChanged() {
            this.clear(LEVELS);
            await this.loadCountry(true);
        },

        async provinceChanged() {
            this.clear(['city', 'district', 'barangay']);
            await this.loadProvince(true);
        },

        async cityChanged() {
            this.clear(['district', 'barangay']);
            await this.loadCity(true);
        },

        async districtChanged() {
            this.clear(['barangay']);
            await this.loadDistrict(true);
        },

        async loadCountry() {
            this.lists = emptyLists();
            const countryId = this.address.country_id;
            if (!countryId) return;

            const provider = this.provider();
            if (provider) {
                this.lists.hasProvider = true;
                const root = (provider.fields || []).find((f) => !f.paramFrom);
                if (root) this.lists.provinces = await getJson(root.endpoint);
                return;
            }
            if (this.zonesUrl) {
                this.lists.zones = await getJson(withParam(this.zonesUrl, 'country_id', countryId));
            }
        },

        async loadProvince() {
            this.lists.cities = [];
            this.lists.districts = [];
            this.lists.barangays = [];
            const province = this.lists.provinces.find((p) => p.name === this.address.state);
            const city = this.field('city');
            if (!province || !city) return;
            this.lists.cities = await getJson(withParam(city.endpoint, city.paramName, province.id));
        },

        async loadCity() {
            this.lists.districts = [];
            this.lists.barangays = [];
            const city = this.lists.cities.find((c) => c.name === this.address.city);
            if (!city) return;

            const district = this.field('district');
            if (district) {
                this.lists.districts = await getJson(withParam(district.endpoint, district.paramName, city.id));
                if (this.lists.districts.length > 0) return;
            }
            // No districts: the barangays hang straight off the city.
            const barangay = this.field('barangay');
            if (barangay) {
                this.lists.barangays = await getJson(withParam(barangay.endpoint, barangay.paramName, city.id));
            }
        },

        async loadDistrict() {
            const district = this.lists.districts.find((d) => d.name === this.address.district);
            if (!district) return;
            this.lists.barangays = [];
            const barangay = this.field('barangay');
            if (!barangay) return;
            this.lists.barangays = await getJson(withParam(barangay.endpoint, barangay.paramName, district.id));
        },
    };
}

export function registerCustomerAddress(Alpine) {
    Alpine.data('customerAddress', customerAddress);
}
