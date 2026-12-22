{{--
    One line of the supplier invoice form. Params: index (int or '__INDEX__' for the template), row (array).
--}}
@php($key = fn (string $field): string => 'items.'.$index.'.'.$field)
<tr class="purchase-line">
    <td>
        <input type="hidden" name="items[{{ $index }}][product_id]" value="{{ $row['product_id'] ?? '' }}" class="line-product">
        <div class="input-group">
            <span class="input-group-text line-product-badge @if(empty($row['product_id'])) d-none @endif" title="{{ __('Product') }}"><i class="las la-box"></i></span>
            <input type="text" name="items[{{ $index }}][description]" value="{{ $row['description'] ?? '' }}" maxlength="255"
                   aria-label="{{ __('Product or description') }}" placeholder="{{ __('Search a product or write a description') }}"
                   class="form-control line-description @if(is_int($index)) @error($key('description')) is-invalid @enderror @error($key('product_id')) is-invalid @enderror @endif">
        </div>
        @if(is_int($index))
            @error($key('description')) <div class="text-danger small">{{ $message }}</div> @enderror
            @error($key('product_id')) <div class="text-danger small">{{ $message }}</div> @enderror
        @endif
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" step="0.001" min="0.001" required
               aria-label="{{ __('Quantity') }}" class="form-control line-quantity @if(is_int($index)) @error($key('quantity')) is-invalid @enderror @endif">
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][unit_cost]" value="{{ $row['unit_cost'] ?? '' }}" step="0.00001" min="0" required
               aria-label="{{ __('Unit cost') }}" class="form-control line-cost @if(is_int($index)) @error($key('unit_cost')) is-invalid @enderror @endif">
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][discount]" value="{{ $row['discount'] ?? 0 }}" step="0.01" min="0" max="100"
               aria-label="{{ __('Discount') }}" class="form-control line-discount @if(is_int($index)) @error($key('discount')) is-invalid @enderror @endif">
    </td>
    <td>
        <input type="number" name="items[{{ $index }}][tax]" value="{{ $row['tax'] ?? 0 }}" step="0.01" min="0" max="100"
               aria-label="{{ __('Tax') }}" class="form-control line-tax @if(is_int($index)) @error($key('tax')) is-invalid @enderror @endif">
    </td>
    <td class="text-end line-total">0.00</td>
    <td class="text-end">
        <button type="button" class="btn btn-sm btn-outline-danger remove-line" title="{{ __('Remove line') }}"><i class="las la-trash"></i></button>
    </td>
</tr>
