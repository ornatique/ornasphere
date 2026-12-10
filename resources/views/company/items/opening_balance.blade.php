<div class="row mb-3">
    <div class="col-md-6 form-group">
        <label for="opening_balance_weight">Item opening balance (g)</label>
        <input type="number" id="opening_balance_weight" name="opening_balance_weight" class="form-control" min="0" max="999999999999.999" step="0.001" value="{{ old('opening_balance_weight', $item->opening_balance_weight ?? 0) }}">
    </div>
    <div class="col-md-6 form-group">
        <label for="opening_balance_side">Opening balance Dr / Cr</label>
        <select id="opening_balance_side" name="opening_balance_side" class="form-control">
            <option value="cr" @selected(old('opening_balance_side', $item->opening_balance_side ?? 'cr') === 'cr')>Cr — Stock available</option>
            <option value="dr" @selected(old('opening_balance_side', $item->opening_balance_side ?? 'cr') === 'dr')>Dr — Stock shortage</option>
        </select>
    </div>
</div>
