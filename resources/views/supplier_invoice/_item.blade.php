<tr>
    <td><input type="text" name="items[{{ $i }}][description]" required maxlength="255" class="form-control form-control-sm" value="{{ $item['description'] ?? '' }}"></td>
    <td><input type="number" step="any" name="items[{{ $i }}][quantity]" class="form-control form-control-sm" value="{{ $item['quantity'] ?? '' }}"></td>
    <td><input type="number" step="any" name="items[{{ $i }}][unit_price]" class="form-control form-control-sm" value="{{ $item['unit_price'] ?? '' }}"></td>
    <td><input type="number" step="any" name="items[{{ $i }}][tax]" class="form-control form-control-sm" value="{{ $item['tax'] ?? '' }}"></td>
    <td><input type="number" step="0.01" name="items[{{ $i }}][amount]" class="form-control form-control-sm" value="{{ $item['amount'] ?? '' }}"></td>
    <td><button type="button" class="btn btn-sm btn-link text-danger" onclick="this.closest('tr').remove()" title="{{ __('Delete') }}"><i class="las la-times"></i></button></td>
</tr>
