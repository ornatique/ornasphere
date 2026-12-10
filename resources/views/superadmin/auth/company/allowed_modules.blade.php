<div class="card-body border-top company-modules-panel" id="companyModulesPanel">
    <h4>Allowed Modules</h4>
    <p class="text-muted">Only selected modules appear for this company and its branches. Dashboard, profile, security and logout remain available.</p>
    <input type="hidden" name="modules_present" value="1">
    @php
        $selectedModules = old('modules_present')
            ? old('allowed_modules', [])
            : (isset($company) ? \App\Services\CompanyModules::allowed($company) : []);
    @endphp
    <div class="modules-toolbar">
        <label class="module-choice mb-0"><input type="checkbox" id="selectAllCompanyModules"> <span>Select all modules</span></label>
        <span id="companyModuleCount" class="text-muted" aria-live="polite"></span>
    </div>
    <div class="modules-grid">
        @foreach(config('company_modules') as $moduleKey => $moduleDefinition)
            <div>
                <label class="module-choice module-option">
                    <input type="checkbox" name="allowed_modules[]" value="{{ $moduleKey }}" @checked(in_array($moduleKey, $selectedModules, true))>
                    {{ $moduleDefinition['label'] }}
                </label>
            </div>
        @endforeach
    </div>
    @error('allowed_modules') <div class="text-danger">{{ $message }}</div> @enderror
    @error('allowed_modules.*') <div class="text-danger">{{ $message }}</div> @enderror
</div>
<style>
    .modules-toolbar { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:14px 16px; margin-bottom:16px; background:rgba(255,255,255,.04); border:1px solid rgba(255,255,255,.12); border-radius:8px; }
    .modules-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; }
    .module-choice { display:flex; align-items:center; gap:10px; cursor:pointer; }
    .module-choice input { flex:0 0 auto; width:16px; height:16px; margin:0; accent-color:#ff1769; }
    .module-option { height:100%; margin:0; padding:14px 16px; border:1px solid rgba(255,255,255,.12); border-radius:8px; }
    .module-option:has(input:checked) { background:rgba(255,23,105,.07); border-color:rgba(255,23,105,.5); }
    .company-pricing-panel { padding:24px; margin:0!important; border-top:1px solid rgba(255,255,255,.12); }
    .company-pricing-panel label { display:flex; align-items:center; gap:10px; margin-bottom:8px; }
    .company-pricing-panel input[type=checkbox] { width:16px; height:16px; margin:0; accent-color:#ff1769; }
    @media(max-width:767px) { .modules-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    @media(max-width:480px) { .modules-grid { grid-template-columns:1fr; } .modules-toolbar { flex-wrap:wrap; } }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const panel = document.getElementById('companyModulesPanel');
    const all = panel.querySelector('#selectAllCompanyModules');
    const modules = Array.from(panel.querySelectorAll('input[name="allowed_modules[]"]'));
    function updateModuleSelection() {
        const count = modules.filter(input => input.checked).length;
        all.checked = modules.length > 0 && count === modules.length;
        all.indeterminate = count > 0 && count < modules.length;
        document.getElementById('companyModuleCount').textContent = `${count} of ${modules.length} selected`;
    }
    all.addEventListener('change', function () {
        modules.forEach(input => { input.checked = all.checked; });
        updateModuleSelection();
    });
    modules.forEach(input => input.addEventListener('change', updateModuleSelection));
    updateModuleSelection();
});
</script>
