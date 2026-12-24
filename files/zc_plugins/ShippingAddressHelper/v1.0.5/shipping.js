(() => {
    'use strict';
    const settings = document.currentScript.dataset;
    let timer, sequence = 0, panel;
    function close() {
        clearTimeout(timer);
        sequence++;
        panel?.remove();
        panel = null;
    }
    document.addEventListener('click', e => {
        if (!panel?.contains(e.target)) close();
    });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') close();
    });
    // OPC can replace its address blocks after an AJAX refresh.
    function usedForShipping(name) {
        if (name === 'street_address') return true;
        const shared = document.getElementById('shipping_billing')?.checked === true;
        return name === (shared ? 'street_address[bill]' : 'street_address[ship]');
    }
    document.addEventListener('change', e => {
        if (e.target.id === 'shipping_billing') close();
    });
    document.addEventListener('input', e => {
        const street = e.target;
        if (!usedForShipping(street.name)) return;
        close();
        const suffix = street.name.slice('street_address'.length);
        const field = name => street.form?.elements.namedItem(name + suffix);
        const registration = settings.registration === '1';
        if (registration && !street.form?.elements.namedItem('street_address')) return;
        const endpoint = registration ? street.form.getAttribute('action') : location.href;
        if (new URL(endpoint, location.href).origin !== location.origin) return;
        const country = field('zone_country_id')?.value;
        const term = street.value.trim();
        if (!country || term.length < Number(settings.min)) return;
        const index = sequence;
        const current = () => index === sequence && street.isConnected && usedForShipping(street.name) && street.value.trim() === term &&
            field('zone_country_id')?.value === country;
        async function request(query, details) {
            const body = new URLSearchParams({sah_lookup:query, sah_country:country, securityToken:settings.token});
            if (details) body.set('sah_details','1');
            const response = await fetch(endpoint, {method:'POST',body,cache:'no-store'});
            return response.json();
        }
        timer = setTimeout(async () => {
            try {
                if (!current()) return;
                const rows = await request(term, false);
                if (!current() || !rows.length) return;
                panel = document.createElement('div');
                panel.style.cssText = 'clear:both;background:white;color:#222;padding:8px;border:1px solid #bbb';
                street.after(panel);
                for (const [label, id] of rows) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.style.cssText = 'display:block;width:100%;text-align:left;padding:10px;background:white;color:#12466b;border:0;border-bottom:1px solid #ddd';
                    button.textContent = label;
                    panel.append(button);
                    button.onclick = async () => {
                        try {
                            if (!current()) return;
                            const a = await request(id, true);
                            if (!current() || !a.addressLines?.[0]) return;
                            close();
                            const zone = field('zone_id');
                            const state = field('state');
                            const unit = field('suburb');
                            const first = a.addressLines[0];
                            const typed = term.match(/(?:^|[\s,])((?:apt\.?|apartment|suite|ste\.?|unit|flat|room|rm\.?|floor|fl\.?)(?:\s+|(?=\d|#))#?\s*(?:[a-z]|[a-z]*\d[a-z0-9-]*)|#\s*[a-z0-9-]+)\s*$/i);
                            const normalize = s => s.toLowerCase().replace(/\b(apartment|apt)\b/g,'apt').replace(/\b(suite|ste)\b/g,'ste').replace(/[\s.,#-]/g,'');
                            const entered = typed?.[1] || unit?.value.trim() || '';
                            const second = entered || a.addressLines[1] || '';
                            const inline = second && normalize(second) && first.split(/\s+/).some((_, i, parts) =>
                                normalize(parts.slice(i).join(' ')) === normalize(second));
                            const extra = inline ? '' : second;
                            const values = {
                                street_address: !unit && extra ? first + ' ' + extra : first,
                                suburb: extra, city:a.locality, postcode:a.postalCode
                            };
                            const dropdown = zone?.tagName === 'SELECT';
                            const mapped = dropdown && a.zone && Array.from(zone.options).some(o => o.value === String(a.zone));
                            if (dropdown) values.zone_id = mapped ? a.zone : '';
                            if (state && (!mapped || state.getClientRects().length)) values.state = a.administrativeArea || '';
                            for (const [name,value] of Object.entries(values)) {
                                const el = field(name);
                                if (!el || value == null || el.value === String(value)) continue;
                                el.value = value;
                                el.dispatchEvent(new Event('change', {bubbles:true}));
                            }
                            (field('suburb') || field('city'))?.focus();
                        } catch { close(); }
                    };
                }
                const attribution = document.createElement('div');
                attribution.style.cssText = 'color:#444;font:500 14px Arial;padding:8px';
                attribution.translate = false;
                attribution.textContent = 'Google Maps';
                panel.append(attribution);
            } catch { if (current()) close(); }
        }, 350);
    });
})();
