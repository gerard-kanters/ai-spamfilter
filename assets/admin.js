(function () {
    'use strict';
    const cfg = window.aiSpamfilter;
    const $ = (id) => document.getElementById(id);
    const provider = $('ais-provider'), url = $('ais-url'), key = $('ais-key'), model = $('ais-model');
    const own = $('ais-model-own'), status = $('ais-status'), fetchButton = $('ais-fetch'), testButton = $('ais-test');
    const keyPage = $('ais-key-page'), text = cfg.i18n;
    let request = 0;

    function show(message, ok) {
        status.textContent = message;
        status.style.color = ok === undefined ? '' : (ok ? '#007017' : '#b32d2e');
    }

    async function call(action, extra) {
        const body = new URLSearchParams(Object.assign({
            action: action, _ajax_nonce: cfg.nonce, provider: provider.value, custom_url: url.value, api_key: key.value
        }, extra));
        const response = await fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body });
        const json = await response.json().catch(() => null);
        if (!json || !json.success) {
            throw new Error((json && json.data && json.data.message) || text.failed.replace('%s', response.status));
        }
        return json.data;
    }

    function fill(models, selected, automatic) {
        model.replaceChildren();
        model.add(new Option(automatic ? text.automatic.replace('%s', () => automatic) : text.choose, ''));
        if (selected && !models.some((m) => m.id === selected)) {
            model.add(new Option(selected, selected));
        }
        models.forEach((m) => model.add(new Option(m.label, m.id)));
        model.add(new Option(text.own, '__own'));
        model.value = selected;
        toggle();
    }

    function toggle() {
        $('ais-url-row').hidden = provider.value !== 'custom';
        $('ais-key-row').hidden = provider.value === 'wordpress';
        keyPage.href = provider.selectedOptions[0].dataset.keyPage;
        keyPage.hidden = !provider.selectedOptions[0].dataset.keyPage;
        own.hidden = model.value !== '__own';
        $('ais-zdr').hidden = provider.value !== 'openrouter';
        $('ais-no-zdr').hidden = provider.value === 'openrouter';
    }

    async function load(selected) {
        const current = ++request;
        fetchButton.disabled = true;
        show(text.fetching);
        try {
            const data = await call('ai_spamfilter_models', {});
            if (current !== request) { return; }
            fill(data.models, selected === undefined ? data.selected : selected, data.automatic);
            show(data.error || text.fetched.replace('%s', data.models.length), !data.error);
        } catch (e) {
            if (current === request) { show(e.message, false); }
        } finally {
            if (current === request) { fetchButton.disabled = false; }
        }
    }

    provider.addEventListener('change', function () {
        key.value = '';
        const clear = $('ais-clear');
        if (clear) { clear.checked = false; clear.parentElement.hidden = true; }
        fill([], '', '');
        if (provider.value !== 'custom' || url.value) { load(); } else { ++request; fetchButton.disabled = false; show(''); }
    });
    url.addEventListener('change', function () { fill([], '', ''); load(); });
    model.addEventListener('change', function () { toggle(); if (!own.hidden) { own.focus(); } });
    fetchButton.addEventListener('click', function () { load(model.value === '__own' ? '' : model.value); });
    testButton.addEventListener('click', async function () {
        testButton.disabled = true;
        show(text.testing);
        try {
            show((await call('ai_spamfilter_test', { model: model.value === '__own' ? own.value : model.value })).message, true);
        } catch (e) {
            show(e.message, false);
        } finally {
            testButton.disabled = false;
        }
    });
    toggle();
})();
