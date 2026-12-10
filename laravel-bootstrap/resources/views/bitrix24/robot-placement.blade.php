@extends('layouts.bitrix24-embedded')
@php
    $placementOptions = $placementOptions ?? request()->input('PLACEMENT_OPTIONS', []);
    $currentValues = $currentValues ?? data_get($placementOptions, 'current_values', []);
    $campaignsMeta = $campaignsMeta ?? [];
    $selectedCampaignId = (string) ($selectedCampaignId ?? '');
    $initialVariables = isset($initialVariables) ? $initialVariables : (object) [];
    if (! is_object($initialVariables)) {
        $initialVariables = (object) [];
    }
    $entityTypeMap = [
        (object) ['id' => 1, 'name' => 'Lead (1)'],
        (object) ['id' => 2, 'name' => 'Deal (2)'],
        (object) ['id' => 3, 'name' => 'Contact (3)'],
        (object) ['id' => 4, 'name' => 'Company (4)'],
    ];
@endphp
@section('content')
<script src="https://cdn.bitrix24.com/js/b24.js"></script>
<script>
// JSON_HEX_*: Laravel los quita al pasar flags propios; sin ellos "</script>" o ' en los datos rompen la página (auditoría S10).
window.__CAMPAIGNS_META__ = @json($campaignsMeta, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT);
window.__SELECTED_CAMPAIGN_ID__ = @json($selectedCampaignId, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
window.__INITIAL_VARIABLES__ = @json((array) $initialVariables, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT);
window.__CURRENT_VALUES__ = @json($currentValues, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT);
</script>

<style>
    .placement-wrap{
        padding: 1rem 1.1rem 1.2rem;
        max-width: 760px;
        margin: 0 auto;
    }
    .placement-title{
        font-size: 1.12rem;
        font-weight: 700;
        color:#0f172a;
        margin: 0 0 0.35rem;
    }
    .placement-sub{
        margin:0 0 1rem;
        color:#475569;
        font-size:0.82rem;
    }
    .placement-card{
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 0.85rem;
        padding: 1rem 1rem 1.1rem;
        margin-bottom: 0.85rem;
        box-shadow: 0 1px 2px rgba(15,23,42,.035);
    }
    .field{display:grid; gap:0.3rem; margin-bottom:0.75rem;}
    .field label{
        font-size:0.8rem;
        font-weight:600;
        color:#0f172a;
    }
    .field .hint{
        font-size:0.72rem;
        color:#64748b;
        margin-top: -0.1rem;
    }
    .field select,
    .field input,
    .field textarea{
        border:1px solid #cbd5e1;
        background:#fff;
        color:#0f172a;
        padding:0.42rem 0.55rem;
        border-radius:0.55rem;
        font-size:0.86rem;
        min-width: 0;
        width: 100%;
    }
    .fields-grid{
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.8rem 1rem;
    }
    @media (max-width: 640px){ .fields-grid{ grid-template-columns: 1fr; } }
    .var-title{
        display:flex; align-items:center; justify-content:space-between;
        margin: 0.1rem 0 0.55rem;
    }
    .var-title h3{
        margin:0;
        font-size:0.86rem;
        font-weight:700;
        color:#0f172a;
    }
    .tag-pill{
        background: #eef2ff;
        color: #4338ca;
        padding: 0.1rem 0.45rem;
        border-radius: 999px;
        font-size: 0.72rem;
        font-weight: 600;
    }
    .tag-state{
        padding:0.12rem 0.5rem;
        border-radius:999px;
        color:#fff;
        font-size:0.7rem;
        font-weight:700;
        display:inline-block;
    }
    .state-Active{ background: #10b981; }
    .state-Paused{ background: #f59e0b; }
    .state-Canceled, .state-Finished, .state-Draft{ background: #64748b; }

    .var-row{
        display:grid;
        grid-template-columns: 180px 1fr;
        gap: 0.6rem;
        padding: 0.4rem 0.2rem 0.5rem;
        border-bottom: 1px dashed #e2e8f0;
        align-items: start;
    }
    @media (max-width: 640px){ .var-row{ grid-template-columns: 1fr; } }
    .var-label{
        display:flex; flex-direction:column; gap:0.15rem; padding-top:0.35rem;
    }
    .var-label code{
        font-size: 0.82rem;
        font-weight: 700;
        color: #0f172a;
        background: #f1f5f9;
        border-radius: 0.35rem;
        padding: 0.15rem 0.4rem;
        display: inline-block;
        width: fit-content;
    }
    .var-label small{ color:#64748b; font-size:0.72rem; }
    .btn-row{
        display:flex; justify-content:space-between; gap:0.5rem;
        margin-top: 0.8rem;
        flex-wrap: wrap;
    }
    .btn{
        padding:0.5rem 0.95rem;
        border-radius:0.55rem;
        border:1px solid #cbd5e1;
        background:#fff;
        font-weight:600;
        color:#0f172a;
        cursor:pointer;
        font-size:0.85rem;
    }
    .btn.primary{
        background:#2563eb;
        border-color:#2563eb;
        color:#fff;
    }
    .btn.danger{
        background:#fff;
        border-color:#cbd5e1;
        color:#475569;
    }
    .empty-state{
        color:#64748b;
        font-size:0.82rem;
        background:#f8fafc;
        padding:0.5rem 0.65rem;
        border-radius:0.55rem;
        border:1px dashed #cbd5e1;
    }
    .json-preview{
        background:#0f172a;
        color:#e2e8f0;
        padding:0.7rem 0.85rem;
        border-radius:0.7rem;
        font-size:0.72rem;
        overflow:auto;
        max-height:160px;
        margin-top:0.8rem;
    }
    .top-row{
        display:flex; align-items:center; justify-content:space-between;
        gap:0.6rem; margin-bottom:0.75rem; flex-wrap: wrap;
    }
</style>

<div class="placement-wrap">
    <div class="top-row">
        <div>
            <h1 class="placement-title">Configuración SipCaller Dispatch</h1>
            <p class="placement-sub">Elige una campaña y rellena las variables que requiere. Todos los campos manuales antiguos han sido eliminados para que la ventana muestre SOLO lo que necesita la campaña seleccionada.</p>
        </div>
        @if(!empty($loadCampaignsError))
            <div class="tag-pill" style="background:#fef2f2;color:#b91c1c;">Error al cargar campañas: {{ $loadCampaignsError }}</div>
        @endif
    </div>

    <div class="placement-card">
        <div class="fields-grid">
            <div class="field">
                <label for="campaign_id">Campaña SipCaller *</label>
                <select id="campaign_id" name="campaign_id">
                    @if($campaignsMeta === [])
                        <option value="">(configura tu cuenta SipCaller)</option>
                    @else
                        @foreach($campaignsMeta as $c)
                            <option
                                value="{{ $c['id'] }}"
                                @selected(strval($c['id']) === $selectedCampaignId)
                                data-state="{{ $c['state'] }}"
                                data-varnames='@json($c['var_names'] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)'>
                                {{ $c['name'] }}
                                @if(!empty($c['state'])) [{{ $c['state'] }}] @endif
                                @if(!empty($c['numbers_count'])) ({{ $c['numbers_count'] }} nums) @endif
                            </option>
                        @endforeach
                    @endif
                </select>
                <div class="hint" id="campaignStateHint"></div>
            </div>

            <div class="field">
                <label for="bitrix_entity_type_id">Entidad Bitrix (entityTypeId) *</label>
                <select id="bitrix_entity_type_id" name="bitrix_entity_type_id">
                    @foreach($entityTypeMap as $e)
                        <option value="{{ $e->id }}" @selected(strval($e->id) === strval(old('bitrix_entity_type_id', $currentValues['bitrix_entity_type_id'] ?? 1)))>{{ $e->name }}</option>
                    @endforeach
                </select>
                <div class="hint">Lead = 1 · Deal = 2 · Contact = 3 · Company = 4</div>
            </div>

            <div class="field">
                <label for="phone_number">Teléfono (Phone number) *</label>
                <input id="phone_number" name="phone_number" type="text"
                    value="{{ old('phone_number', $currentValues['phone_number'] ?? '{=PHONE:lead}') }}">
                <div class="hint">Usa una variable de Business Process. Ej: <code>{=PHONE:lead}</code> o <code>[!PHONE]</code>.</div>
            </div>

            <div class="field">
                <label for="bitrix_entity_id">ID de la entidad (entity id) *</label>
                <input id="bitrix_entity_id" name="bitrix_entity_id" type="text"
                    value="{{ old('bitrix_entity_id', $currentValues['bitrix_entity_id'] ?? '{=ID:lead}') }}">
                <div class="hint">Ej: <code>{=ID:lead}</code> o <code>[!ID]</code>.</div>
            </div>

            <div class="field">
                <label for="contact_name">Nombre del contacto (opcional)</label>
                <input id="contact_name" name="contact_name" type="text"
                    value="{{ old('contact_name', $currentValues['contact_name'] ?? '{=TITLE:lead}') }}">
                <div class="hint">Se mapeará automáticamente a la variable SipCaller <code>Name</code> si no la envías en Variables.</div>
            </div>

            <div class="field">
                <label for="result_field_code">Campo CRM para guardar el resultado (opcional)</label>
                <input id="result_field_code" name="result_field_code" type="text"
                    value="{{ old('result_field_code', $currentValues['result_field_code'] ?? '') }}">
                <div class="hint">Ej: <code>UF_CRM_123456</code> o <code>COMMENTS</code>. Vacío = comentario en el Lead/Deal.</div>
            </div>
        </div>
    </div>

    <div class="placement-card">
        <div class="var-title">
            <h3>Variables de la campaña seleccionada</h3>
            <span id="varCountBadge" class="tag-pill">0 variables</span>
        </div>
        <div id="varInputsContainer">
            <div class="empty-state">Selecciona una campaña para ver aquí las variables que espera (varNames).</div>
        </div>

        <div class="json-preview"><pre id="payloadPreview" style="margin:0;">{"message":"(esperando selección...)"}</pre></div>

        <div class="btn-row">
            <button type="button" id="cancelBtn" class="btn danger">Cancelar</button>
            <div style="display:flex; gap:0.5rem; flex-wrap: wrap;">
                <button type="button" id="previewBtn" class="btn">Preview payload</button>
                <button type="button" id="saveBtn" class="btn primary">Guardar en automatización</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const CAMPAIGNS = Object.values(window.__CAMPAIGNS_META__ || {});
    const selectedId = window.__SELECTED_CAMPAIGN_ID__ || '';
    const initialVariables = window.__INITIAL_VARIABLES__ || {};
    const currentValues = window.__CURRENT_VALUES__ || {};

    const campaignSel = document.getElementById('campaign_id');
    const stateHint = document.getElementById('campaignStateHint');
    const varsContainer = document.getElementById('varInputsContainer');
    const varCountBadge = document.getElementById('varCountBadge');
    const previewBtn = document.getElementById('previewBtn');
    const saveBtn = document.getElementById('saveBtn');
    const cancelBtn = document.getElementById('cancelBtn');
    const payloadPreview = document.getElementById('payloadPreview');

    // Todo dato que venga de SipCaller o de la petición se escapa antes de ir a innerHTML (auditoría S10).
    function esc(value) {
        return String(value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function getCampaignMeta(id) {
        return CAMPAIGNS.find(function (c) { return String(c.id) === String(id); }) || null;
    }

    function buildVarInputs() {
        const id = campaignSel.value;
        const meta = getCampaignMeta(id);
        if (! meta) {
            varsContainer.innerHTML = '<div class="empty-state">Selecciona una campaña para ver aquí las variables que espera (varNames).</div>';
            varCountBadge.textContent = '0 variables';
            if (stateHint) stateHint.textContent = '';
            return;
        }

        const state = String(meta.state || 'Unknown');
        if (stateHint) {
            const stateClass = state.replace(/[^A-Za-z0-9_-]/g, '');
            stateHint.innerHTML = 'Estado: <span class="tag-state state-' + stateClass + '">' + esc(state.toUpperCase()) + '</span> · ' +
                esc(parseInt(meta.numbers_count, 10) || 0) + ' contacto(s) en cola.';
        }

        const varNames = Array.isArray(meta.var_names) ? meta.var_names : [];
        varCountBadge.textContent = varNames.length + ' variable' + (varNames.length === 1 ? '' : 's');

        if (varNames.length === 0) {
            varsContainer.innerHTML = '<div class="empty-state">Esta campaña no tiene variables definidas (varNames = []). No necesitas rellenar nada extra.</div>';
            return;
        }

        const rows = varNames.map(function (vn, idx) {
            const safeName = esc(vn);
            const existingValue = (function () {
                if (initialVariables && Object.prototype.hasOwnProperty.call(initialVariables, vn)) {
                    return esc(initialVariables[vn]);
                }
                if (vn === 'Name') {
                    return esc(currentValues.contact_name || '{=TITLE:lead}');
                }
                if (vn === 'Balance') {
                    return '';
                }
                return '';
            })();
            return '<div class="var-row">' +
                '<div class="var-label">' +
                    '<code>' + safeName + '</code>' +
                    '<small>Variable esperada por el flujo/script de SipCaller.</small>' +
                '</div>' +
                '<div class="field" style="margin:0;">' +
                    '<label for="var__' + idx + '" style="font-size:0.72rem; color:#64748b; font-weight:600;">Valor para <code>' + safeName + '</code></label>' +
                    '<input id="var__' + idx + '" type="text" data-varname="' + safeName + '" value="' + existingValue + '">' +
                    '<div class="hint">Ejemplos: <code>{=TITLE:lead}</code> · <code>{=UF_CRM_XXXX:lead}</code> · <code>"15000"</code> · <code>"Cliente nuevo"</code>.</div>' +
                '</div>' +
            '</div>';
        });

        varsContainer.innerHTML = rows.join('');
    }

    function collectProperties() {
        const campaignId = String(campaignSel.value || '');
        const meta = getCampaignMeta(campaignId);
        const varNames = meta && Array.isArray(meta.var_names) ? meta.var_names : [];

        const variablesDict = {};
        document.querySelectorAll('#varInputsContainer input[data-varname]').forEach(function (inp) {
            const vn = String(inp.getAttribute('data-varname'));
            if (!vn) return;
            variablesDict[vn] = String(inp.value || '');
        });

        if (!Object.prototype.hasOwnProperty.call(variablesDict, 'Name') && document.getElementById('contact_name').value) {
            variablesDict.Name = String(document.getElementById('contact_name').value);
        }

        const additionalVars = {};
        Object.keys(variablesDict).forEach(function (k) {
            if (varNames.indexOf(k) >= 0) {
                additionalVars[k] = variablesDict[k];
            }
        });

        return {
            campaign_id: campaignId,
            phone_number: String(document.getElementById('phone_number').value || ''),
            contact_name: String(document.getElementById('contact_name').value || ''),
            bitrix_entity_type_id: Number(document.getElementById('bitrix_entity_type_id').value || 1),
            bitrix_entity_id: String(document.getElementById('bitrix_entity_id').value || ''),
            result_field_code: String(document.getElementById('result_field_code').value || ''),
            additional_variables_json: JSON.stringify(additionalVars) // antes pasaba constantes de PHP: ReferenceError en JS
        };
    }

    function renderPreview() {
        const props = collectProperties();
        try {
            let parsed = JSON.parse(props.additional_variables_json || '{}');
            props.__additional_parsed_preview = parsed;
        } catch (e) {
            props.__additional_parsed_preview = { error: 'JSON inválido: ' + String(e.message) };
        }
        payloadPreview.textContent = JSON.stringify(props, null, 2);
    }

    function resizeWindow() {
        try {
            if (typeof BX24 !== 'undefined' && BX24.fitWindow) BX24.fitWindow();
        } catch (e) { /* ignore */ }
    }

    function save() {
        const props = collectProperties();
        if (!props.campaign_id) {
            alert('Debes seleccionar una campaña SipCaller.');
            return;
        }
        if (!props.phone_number) {
            alert('Teléfono es obligatorio.');
            return;
        }
        if (!String(props.bitrix_entity_id)) {
            alert('Entity id es obligatorio.');
            return;
        }
        try {
            if (typeof BX24 !== 'undefined' && BX24.placement && typeof BX24.placement.call === 'function') {
                BX24.placement.call('submitActivity', { properties: props }, function (res) {
                    if (typeof window.console !== 'undefined') console.log('submitActivity result:', res);
                });
            } else {
                alert('No estamos dentro de Bitrix (placement SDK no detectado). Preview:\n\n' +
                    JSON.stringify(props, null, 2));
            }
        } catch (e) {
            alert('Error al guardar:\n' + String(e.message));
        }
    }

    function cancel() {
        try {
            if (typeof BX24 !== 'undefined' && BX24.placement && typeof BX24.placement.call === 'function') {
                BX24.placement.call('closeActivity');
                return;
            }
        } catch (e) { /* ignore */ }
        if (typeof window.history !== 'undefined' && window.history.length > 1) {
            window.history.back();
        }
    }

    if (campaignSel) {
        campaignSel.addEventListener('change', function () {
            buildVarInputs();
            renderPreview();
            resizeWindow();
        });
    }

    previewBtn && previewBtn.addEventListener('click', function () {
        renderPreview();
        resizeWindow();
    });

    saveBtn && saveBtn.addEventListener('click', function () { save(); });
    cancelBtn && cancelBtn.addEventListener('click', function () { cancel(); });

    buildVarInputs();
    renderPreview();
    setTimeout(resizeWindow, 250);
    setTimeout(resizeWindow, 1000);
})();
</script>
@endsection
