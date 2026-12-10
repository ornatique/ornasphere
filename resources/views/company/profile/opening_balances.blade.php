<div class="card mb-4" id="opening-balances">
    <div class="card-header"><h3 class="mb-0">Company opening balances</h3></div>
    <div class="card-body">
        <p>Enter your starting cash, bank and metal balances. Metal quantities are fine grams. These profile balances are not yet included in stock or transaction reports.</p>
        @if(session('opening_success'))<div class="alert alert-success">{{ session('opening_success') }}</div>@endif
        <form method="POST" action="{{ route('company.profile.opening-balances', $company->slug) }}">
            @csrf @method('PUT')
            <div class="opening-date-field"><label for="opening_balance_date">Opening date</label><input id="opening_balance_date" name="opening_balance_date" type="date" class="form-control" value="{{ old('opening_balance_date', $company->opening_balance_date) }}" required>@error('opening_balance_date')<div class="text-danger">{{ $message }}</div>@enderror</div>
            <div class="opening-balance-grid">
                @foreach(['opening_cash'=>'Cash in hand (INR)', 'opening_bank'=>'Bank balance (INR)', 'opening_gold_fine'=>'Gold opening balance (fine g)', 'opening_silver_fine'=>'Silver opening balance (fine g)'] as $key=>$label)
                <div class="opening-balance-field">
                    <label for="{{ $key }}">{{ $label }}</label>
                    <input id="{{ $key }}" name="{{ $key }}" type="number" min="0" step="{{ str_contains($key,'fine') ? '0.001' : '0.01' }}" class="form-control" value="{{ old($key, abs((float) ($company->$key ?? 0))) }}" required>
                    <select id="{{ $key }}_side" name="{{ $key }}_side" class="form-control mt-2" aria-label="{{ $label }} balance side" required>
                        <option value="dr" @selected(old($key.'_side', ($company->$key ?? 0) < 0 ? 'cr' : 'dr') === 'dr')>Dr — Available balance</option>
                        <option value="cr" @selected(old($key.'_side', ($company->$key ?? 0) < 0 ? 'cr' : 'dr') === 'cr')>Cr — {{ $key === 'opening_bank' ? 'Bank overdraft' : 'Negative balance / adjustment' }}</option>
                    </select>
                    @error($key)<div class="text-danger">{{ $message }}</div>@enderror
                    @error($key.'_side')<div class="text-danger">{{ $message }}</div>@enderror
                </div>
                @endforeach
            </div>
            <div class="opening-balance-actions"><button class="btn btn-primary" type="submit">Save opening balances</button></div>
        </form>
    </div>
</div>
<style>
    #opening-balances .opening-date-field { max-width:340px; margin-bottom:24px; }
    #opening-balances .opening-balance-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:18px; }
    #opening-balances .opening-balance-field { padding:18px; border:1px solid rgba(255,255,255,.12); border-radius:10px; background:rgba(255,255,255,.025); }
    #opening-balances label { display:block; margin-bottom:8px; }
    #opening-balances .form-control { width:100%; min-width:0; }
    #opening-balances .opening-balance-actions { margin-top:24px; padding-top:20px; border-top:1px solid rgba(255,255,255,.12); }
    @media(max-width:1199px) { #opening-balances .opening-balance-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    @media(max-width:575px) { #opening-balances .opening-balance-grid { grid-template-columns:1fr; } #opening-balances .opening-date-field { max-width:none; } }
</style>
