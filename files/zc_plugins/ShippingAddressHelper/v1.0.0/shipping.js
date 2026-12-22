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
    document.addEventListener('input', e => {
        const street = e.target;
        if (!['street_address', 'street_address[ship]'].includes(street.name)) return;
        close();
        const suffix = street.name.endsWith('[ship]') ? '[ship]' : '';
        const field = name => street.form?.elements.namedItem(name + suffix);
        const country = field('zone_country_id')?.value;
        const term = street.value.trim();
        if (!country || term.length < Number(settings.min)) return;
        const index = sequence;
        const current = () => index === sequence && street.isConnected && street.value.trim() === term &&
            field('zone_country_id')?.value === country;
        async function request(query, details) {
            const body = new URLSearchParams({sah_lookup:query, sah_country:country, securityToken:settings.token});
            if (details) body.set('sah_details','1');
            const response = await fetch(location.href, {method:'POST',body,cache:'no-store'});
            return response.json();
        }
        timer = setTimeout(async () => {
            try {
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
                            const a = await request(id, true);
                            if (!current() || !a.addressLines?.[0]) return;
                            close();
                            for (const [name,value] of Object.entries({
                                street_address:a.addressLines[0], suburb:a.addressLines[1],
                                city:a.locality, postcode:a.postalCode, zone_id:a.zone, state:a.administrativeArea
                            })) {
                                const el = field(name);
                                if (!el || !value || (name === 'state' && a.zone && field('zone_id'))) continue;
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
