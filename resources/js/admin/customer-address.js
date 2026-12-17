// The address lists on a customer's address page (customerAddress). A country with an address
// provider fills Province from the provider, then City from the province, then District from the
// city (or Barangay straight from the city when it has no districts), then Barangay from the
// district. Another country fills State from its zones, when it has any. Changing a level clears
// the levels under it.
//
// The page starts with the saved values; once their lists have loaded the saved choices are put
// back, and the page's unsaved-changes check is told these values are the loaded ones (ui:rebase),
// so opening an address never reads as an edit. A saved place its list does not have stays a choice.

import { withSaved } from './saved-place.js';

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
            await this.loadCountry(saved);
            if (this.lists.hasProvider) {
                await this.loadProvince(saved);
                await this.loadCity(saved);
                await this.loadDistrict(saved);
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
            await this.loadCountry();
        },

        async provinceChanged() {
            this.clear(['city', 'district', 'barangay']);
            await this.loadProvince();
        },

        async cityChanged() {
            this.clear(['district', 'barangay']);
            await this.loadCity();
        },

        async districtChanged() {
            this.clear(['barangay']);
            await this.loadDistrict();
        },

        // Each list, with the saved address while the page opens: its own place is kept in the list.
        async loadCountry(saved = {}) {
            this.lists = emptyLists();
            const countryId = this.address.country_id;
            if (!countryId) return;

            const provider = this.provider();
            if (provider) {
                this.lists.hasProvider = true;
                const root = (provider.fields || []).find((f) => !f.paramFrom);
                if (root) this.lists.provinces = withSaved(await getJson(root.endpoint), saved.state);
                return;
            }
            if (this.zonesUrl) {
                // A country without zones takes its state as text, so only a real list is added to.
                const zones = await getJson(withParam(this.zonesUrl, 'country_id', countryId));
                this.lists.zones = zones.length > 0 ? withSaved(zones, saved.state) : zones;
            }
        },

        // The places of one level under the parent chosen above it. A parent that is not chosen,
        // or is a saved one its list does not have, has none.
        async placesUnder(key, parents, parentName) {
            const parent = parents.find((place) => place.name === parentName);
            const field = this.field(key);
            if (!parent?.id || !field) return [];
            return getJson(withParam(field.endpoint, field.paramName, parent.id));
        },

        async loadProvince(saved = {}) {
            this.lists.cities = [];
            this.lists.districts = [];
            this.lists.barangays = [];
            this.lists.cities = withSaved(await this.placesUnder('city', this.lists.provinces, this.address.state), saved.city);
        },

        async loadCity(saved = {}) {
            this.lists.districts = [];
            this.lists.barangays = [];
            this.lists.districts = withSaved(await this.placesUnder('district', this.lists.cities, this.address.city), saved.district);
            if (this.lists.districts.length > 0) return;
            // No districts: the barangays hang straight off the city.
            this.lists.barangays = withSaved(await this.placesUnder('barangay', this.lists.cities, this.address.city), saved.barangay);
        },

        async loadDistrict(saved = {}) {
            if (this.lists.districts.length === 0) return;
            this.lists.barangays = [];
            this.lists.barangays = withSaved(await this.placesUnder('barangay', this.lists.districts, this.address.district), saved.barangay);
        },
    };
}

export function registerCustomerAddress(Alpine) {
    Alpine.data('customerAddress', customerAddress);
}
