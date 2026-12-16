// A countdown to the end of a sale price.
export default function register(Alpine) {
    Alpine.data('countdown', (config = {}) => ({
        endDate: config.endDate || null,
        days: '00',
        hours: '00',
        minutes: '00',
        seconds: '00',
        expired: false,
        timer: null,
    
        init() {
            if (!this.endDate) {
                this.expired = true;
                return;
            }
            this.update();
            this.timer = setInterval(() => this.update(), 1000);
        },
    
        update() {
            const end = new Date(this.endDate).getTime();
            const now = Date.now();
            const diff = end - now;
    
            if (diff <= 0) {
                this.expired = true;
                if (this.timer) clearInterval(this.timer);
                return;
            }
    
            this.days = String(Math.floor(diff / 86400000)).padStart(2, '0');
            this.hours = String(Math.floor((diff % 86400000) / 3600000)).padStart(2, '0');
            this.minutes = String(Math.floor((diff % 3600000) / 60000)).padStart(2, '0');
            this.seconds = String(Math.floor((diff % 60000) / 1000)).padStart(2, '0');
        },
    
        destroy() {
            if (this.timer) clearInterval(this.timer);
        }
    }));
}
