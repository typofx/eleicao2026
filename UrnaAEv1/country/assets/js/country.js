// Cascading location selector (Brazil -> State -> City -> Zone -> Section | Abroad -> Country)

document.addEventListener('DOMContentLoaded', () => {
    const container = document.querySelector('[data-country-selector]');
    if (!container) return;

    const folder = container.dataset.folder || document.body.dataset.folder || 'country';
    const base = container.dataset.base || '';
    const apiUrl = `${base}${folder}.api.php`;
    const syncUrl = `${base}sync.github.zones.php`;

    const form = container.closest('form');
    const submitBtn = form ? form.querySelector('[data-submit-btn]') : null;
    const resultContainer = document.querySelector('[data-result-container]');
    const logContainer = document.querySelector('[data-log-container]');

    const els = {
        scope: container.querySelector('#location_scope'),
        stateGroup: container.querySelector('[data-group="state"]'),
        state: container.querySelector('#br_state'),
        cityGroup: container.querySelector('[data-group="city"]'),
        city: container.querySelector('#br_city'),
        zoneEmpty: container.querySelector('[data-zone-empty]'),
        zoneGroup: container.querySelector('[data-group="zone"]'),
        zone: container.querySelector('#br_zone'),
        sectionGroup: container.querySelector('[data-group="section"]'),
        section: container.querySelector('#br_section'),
        abroadGroup: container.querySelector('[data-group="abroad"]'),
        abroad: container.querySelector('#abroad_country'),
        error: container.querySelector('[data-error]')
    };

    const cache = { states: null, countries: null, cities: {}, zones: {}, sections: {} };
    const controllers = {};
    let isHydrating = false;

    function toCitySlug(name) {
        return name
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim()
            .replace(/\s+/g, '_');
    }

    function buildFilterUrl() {
        const base = window.location.pathname;
        const scope = els.scope.value;

        if (scope === 'abroad') {
            const country = els.abroad.value;
            return `${base}?${country ? `ZZ@${country}` : 'ZZ'}`;
        }

        if (scope === 'brazil') {
            let route = 'BR';
            if (els.state.value) {
                route += `@${els.state.value}`;
                if (els.city.value) {
                    route += `=${toCitySlug(els.city.value)}`;
                    if (els.zone.value) {
                        route += `+${els.zone.value}`;
                        if (els.section.value) {
                            route += `+${els.section.value}`;
                        }
                    }
                }
            }
            return `${base}?${route}`;
        }

        return base;
    }

    function syncBrowserUrl() {
        if (isHydrating || !window.history || !window.history.replaceState) return;
        const target = buildFilterUrl();
        const current = window.location.pathname + window.location.search;
        if (current !== target) {
            window.history.replaceState(null, '', target);
        }
    }

    function showError(msg) {
        els.error.textContent = msg;
        els.error.hidden = false;
    }

    function clearError() {
        els.error.textContent = '';
        els.error.hidden = true;
    }

    function abortRequest(key) {
        if (controllers[key]) {
            controllers[key].abort();
            delete controllers[key];
        }
    }

    function fillSelect(select, placeholder, items, selected = '') {
        select.textContent = '';

        const first = document.createElement('option');
        first.value = '';
        first.textContent = placeholder;
        select.appendChild(first);

        for (const item of items) {
            const opt = document.createElement('option');
            opt.value = item.value;
            opt.textContent = item.label;
            select.appendChild(opt);
        }

        if (selected) {
            select.value = selected;
            if (select.value !== selected) select.value = '';
        }
    }

    function setLoading(select, text) {
        fillSelect(select, text, []);
        select.disabled = true;
    }

    function hideField(group, select, placeholder, reqKey) {
        if (reqKey) abortRequest(reqKey);
        fillSelect(select, placeholder, []);
        select.required = false;
        select.disabled = true;
        group.hidden = true;
    }

    function resetFrom(level) {
        if (level === 'abroad') {
            hideField(els.abroadGroup, els.abroad, 'Selecione um país...');
            return;
        }
        if (level === 'state') {
            hideField(els.stateGroup, els.state, 'Selecione um estado...');
        }
        if (level === 'state' || level === 'city') {
            hideField(els.cityGroup, els.city, 'Selecione uma cidade...', 'city');
        }
        if (level === 'state' || level === 'city' || level === 'zone') {
            if (els.zoneEmpty) els.zoneEmpty.hidden = true;
            hideField(els.zoneGroup, els.zone, 'Selecione uma zona...', 'zone');
        }
        hideField(els.sectionGroup, els.section, 'Selecione uma seção...', 'section');
    }

    async function fetchApi(params, reqKey) {
        let signal;
        if (reqKey) {
            abortRequest(reqKey);
            controllers[reqKey] = new AbortController();
            signal = controllers[reqKey].signal;
        }

        const res = await fetch(`${apiUrl}?${params}`, { signal });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const json = await res.json();
        if (!json.ok) throw new Error(json.error || 'Request failed');
        return json.data;
    }

    async function loadStates(initState = '', initCity = '', initZone = '', initSection = '') {
        clearError();
        els.stateGroup.hidden = false;
        els.state.required = true;

        try {
            if (!cache.states) {
                setLoading(els.state, 'Carregando estados...');
                const data = await fetchApi('action=states');
                cache.states = data.map((s) => ({ value: s.code, label: s.name }));
            }

            if (els.scope.value !== 'brazil') return;
            fillSelect(els.state, 'Selecione um estado...', cache.states, initState);
            els.state.disabled = false;

            if (els.state.value) {
                await loadCities(els.state.value, initCity, initZone, initSection);
            } else {
                resetFrom('city');
            }
        } catch (err) {
            if (els.scope.value !== 'brazil') return;
            fillSelect(els.state, 'Selecione um estado...', []);
            els.state.disabled = false;
            showError('Não foi possível carregar os estados.');
        }
    }

    async function loadCities(uf, initCity = '', initZone = '', initSection = '') {
        clearError();
        resetFrom('zone');
        if (!uf) {
            resetFrom('city');
            return;
        }

        const stateCode = uf.toUpperCase();
        els.cityGroup.hidden = false;
        els.city.required = true;

        try {
            if (!cache.cities[stateCode]) {
                setLoading(els.city, 'Carregando cidades...');
                const data = await fetchApi(`action=cities&state=${encodeURIComponent(stateCode)}`, 'city');
                cache.cities[stateCode] = data.map((name) => ({ value: name, label: name }));
            }

            if (els.scope.value !== 'brazil' || els.state.value !== stateCode) return;
            fillSelect(els.city, 'Selecione uma cidade...', cache.cities[stateCode], initCity);
            els.city.disabled = false;

            if (els.city.value) {
                await loadZones(stateCode, els.city.value, initZone, initSection);
            }
        } catch (err) {
            if (err.name === 'AbortError' || els.scope.value !== 'brazil') return;
            fillSelect(els.city, 'Selecione uma cidade...', []);
            els.city.disabled = false;
            showError('Não foi possível carregar as cidades.');
        }
    }

    async function loadZones(uf, city, initZone = '', initSection = '') {
        clearError();
        resetFrom('section');
        if (!uf || !city) {
            resetFrom('zone');
            return;
        }

        const stateCode = uf.toUpperCase();
        const key = `${stateCode}|${city}`;

        try {
            if (!cache.zones[key]) {
                if (els.zoneEmpty) els.zoneEmpty.hidden = true;
                els.zoneGroup.hidden = false;
                setLoading(els.zone, 'Carregando zonas...');
                const data = await fetchApi(
                    `action=zones&state=${encodeURIComponent(stateCode)}&city=${encodeURIComponent(city)}`,
                    'zone'
                );
                cache.zones[key] = data.map((z) => ({ value: z, label: z }));
            }

            if (els.scope.value !== 'brazil' || els.state.value !== stateCode || els.city.value !== city) return;

            const items = cache.zones[key];
            if (items.length === 0) {
                resetFrom('zone');
                if (els.zoneEmpty) els.zoneEmpty.hidden = false;
                return;
            }

            if (els.zoneEmpty) els.zoneEmpty.hidden = true;
            els.zoneGroup.hidden = false;
            els.zone.required = true;
            fillSelect(els.zone, 'Selecione uma zona...', items, initZone);
            els.zone.disabled = false;

            if (els.zone.value) {
                await loadSections(stateCode, city, els.zone.value, initSection);
            }
        } catch (err) {
            if (err.name === 'AbortError' || els.scope.value !== 'brazil') return;
            fillSelect(els.zone, 'Selecione uma zona...', []);
            els.zone.disabled = false;
            showError('Não foi possível carregar as zonas.');
        }
    }

    async function loadSections(uf, city, zone, initSection = '') {
        clearError();
        if (!uf || !city || !zone) {
            resetFrom('section');
            return;
        }

        const stateCode = uf.toUpperCase();
        const key = `${stateCode}|${city}|${zone}`;
        els.sectionGroup.hidden = false;
        els.section.required = true;

        try {
            if (!cache.sections[key]) {
                setLoading(els.section, 'Carregando seções...');
                const data = await fetchApi(
                    `action=sections&state=${encodeURIComponent(stateCode)}&city=${encodeURIComponent(city)}&zone=${encodeURIComponent(zone)}`,
                    'section'
                );
                cache.sections[key] = data.map((s) => ({ value: s, label: s }));
            }

            if (
                els.scope.value !== 'brazil'
                || els.state.value !== stateCode
                || els.city.value !== city
                || els.zone.value !== zone
            ) return;

            fillSelect(els.section, 'Selecione uma seção...', cache.sections[key], initSection);
            els.section.disabled = false;
        } catch (err) {
            if (err.name === 'AbortError' || els.scope.value !== 'brazil') return;
            fillSelect(els.section, 'Selecione uma seção...', []);
            els.section.disabled = false;
            showError('Não foi possível carregar as seções.');
        }
    }

    async function loadCountries(initCountry = '') {
        clearError();
        els.abroadGroup.hidden = false;
        els.abroad.required = true;

        try {
            if (!cache.countries) {
                setLoading(els.abroad, 'Carregando países...');
                const data = await fetchApi('action=countries');
                cache.countries = data.map((c) => ({ value: c.code, label: c.name }));
            }

            if (els.scope.value !== 'abroad') return;
            fillSelect(els.abroad, 'Selecione um país...', cache.countries, initCountry);
            els.abroad.disabled = false;
        } catch (err) {
            if (els.scope.value !== 'abroad') return;
            fillSelect(els.abroad, 'Selecione um país...', []);
            els.abroad.disabled = false;
            showError('Não foi possível carregar os países.');
        }
    }

    async function onScopeChange(initState = '', initCity = '', initZone = '', initSection = '', initCountry = '') {
        clearError();
        if (els.scope.value === 'brazil') {
            resetFrom('abroad');
            resetFrom('city');
            syncBrowserUrl();
            await loadStates(initState, initCity, initZone, initSection);
        } else if (els.scope.value === 'abroad') {
            resetFrom('state');
            syncBrowserUrl();
            await loadCountries(initCountry);
        } else {
            resetFrom('state');
            resetFrom('abroad');
            syncBrowserUrl();
        }
    }

    function renderSummary(lines) {
        if (!resultContainer) return;
        resultContainer.textContent = '';

        const box = document.createElement('div');
        box.className = 'country-result is-success';
        box.setAttribute('role', 'status');

        const title = document.createElement('strong');
        title.textContent = 'Localização selecionada:';
        box.appendChild(title);

        const ul = document.createElement('ul');
        for (const text of lines) {
            const li = document.createElement('li');
            li.textContent = text;
            ul.appendChild(li);
        }
        box.appendChild(ul);
        resultContainer.appendChild(box);
    }

    function renderResultError(message) {
        if (!resultContainer) return;
        resultContainer.textContent = '';

        const box = document.createElement('div');
        box.className = 'country-result is-error';
        box.setAttribute('role', 'alert');
        box.textContent = message;
        resultContainer.appendChild(box);
    }

    function clearLog() {
        if (logContainer) {
            logContainer.textContent = '';
        }
    }

    function renderLogResult(log) {
        if (!logContainer) return;
        logContainer.textContent = '';

        const section = document.createElement('section');
        section.className = 'country-log-section';

        if (log.ok) {
            const header = document.createElement('div');
            header.className = 'country-log-header';
            const label = document.createElement('strong');
            label.textContent = `Arquivo: ${log.path}`;
            header.appendChild(label);
            section.appendChild(header);

            const pre = document.createElement('pre');
            pre.className = 'country-log';
            pre.textContent = log.content;
            section.appendChild(pre);
        } else {
            const errBox = document.createElement('div');
            errBox.className = 'country-result is-error';
            errBox.setAttribute('role', 'alert');

            const title = document.createElement('strong');
            title.textContent = log.error || 'Não foi possível carregar o arquivo.';
            errBox.appendChild(title);

            if (log.path) {
                const pathEl = document.createElement('p');
                pathEl.className = 'country-log-path';
                pathEl.textContent = log.path;
                errBox.appendChild(pathEl);
            }
            section.appendChild(errBox);
        }

        logContainer.appendChild(section);
    }

    async function handleFormSubmit(event) {
        if (event.submitter && event.submitter.hasAttribute('data-native-submit')) return;
        event.preventDefault();
        clearError();

        if (!form.reportValidity()) {
            return;
        }

        const scope = els.scope.value;
        if (scope === 'abroad') {
            const code = els.abroad.value;
            const label = els.abroad.options[els.abroad.selectedIndex]?.textContent || code;
            clearLog();
            renderSummary([
                'Origem: Exterior',
                `País: ${label} (${code})`
            ]);
            return;
        }

        if (scope !== 'brazil') {
            clearLog();
            renderResultError('Selecione Brasil ou Exterior.');
            return;
        }

        const uf = els.state.value;
        const city = els.city.value;
        const zone = els.zone.value;
        const section = els.section.value;

        if (!uf || !city || !zone || !section) {
            clearLog();
            renderResultError('Selecione estado, cidade, zona e seção.');
            return;
        }

        const originalBtnText = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Buscando...';
        }

        try {
            const params = `action=log&state=${encodeURIComponent(uf)}&city=${encodeURIComponent(city)}&zone=${encodeURIComponent(zone)}&section=${encodeURIComponent(section)}`;
            const payload = await fetchApi(params, 'log');
            const info = payload.selection;

            renderSummary([
                'Origem: Brasil',
                `Estado: ${info.state_name} (${info.state_code})`,
                `Cidade: ${info.city}`,
                `Zona: ${info.zone}`,
                `Seção: ${info.section}`
            ]);
            renderLogResult(payload.log);
        } catch (err) {
            if (err.name === 'AbortError') return;
            clearLog();
            renderResultError(err.message || 'Erro ao buscar o arquivo.');
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = originalBtnText;
            }
        }
    }

    els.scope.addEventListener('change', () => onScopeChange());
    els.state.addEventListener('change', () => {
        loadCities(els.state.value);
        syncBrowserUrl();
    });
    els.city.addEventListener('change', () => {
        loadZones(els.state.value, els.city.value);
        syncBrowserUrl();
    });
    els.zone.addEventListener('change', () => {
        loadSections(els.state.value, els.city.value, els.zone.value);
        syncBrowserUrl();
    });
    els.section.addEventListener('change', () => syncBrowserUrl());
    els.abroad.addEventListener('change', () => syncBrowserUrl());
    if (form) {
        form.addEventListener('submit', handleFormSubmit);
    }

    // Refresh active zones/sections from GitHub in background on every page load
    fetch(syncUrl, {
        method: 'GET',
        headers: { Accept: 'application/json' },
        cache: 'no-store'
    })
        .then((res) => (res.ok ? res.json() : null))
        .then((data) => {
            if (data && data.ok && data.changed) {
                cache.zones = {};
                cache.sections = {};
                if (els.scope.value === 'brazil' && els.state.value && els.city.value) {
                    loadZones(els.state.value, els.city.value, els.zone.value, els.section.value);
                }
            }
        })
        .catch(() => {});

    const initialScope = container.dataset.initialScope || '';
    if (initialScope === 'brazil' || initialScope === 'abroad') {
        isHydrating = true;
        els.scope.value = initialScope;
        onScopeChange(
            container.dataset.initialState || '',
            container.dataset.initialCity || '',
            container.dataset.initialZone || '',
            container.dataset.initialSection || '',
            container.dataset.initialCountry || ''
        ).finally(() => {
            isHydrating = false;
            syncBrowserUrl();
        });
    }
});
